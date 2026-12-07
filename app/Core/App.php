<?php

declare(strict_types=1);

namespace App\Core;

use App\Modules\Auth\AuthService;
use App\Modules\Auth\PasswordResetService;
use App\Modules\Calendar\EventRepository;
use App\Modules\Calendar\EventService;
use App\Modules\Meetings\MeetingService;
use App\Modules\Projects\ProjectService;
use App\Modules\Documents\DocumentService;
use App\Modules\Announcements\AnnouncementService;
use App\Modules\Workflows\WorkflowService;
use App\Modules\Tasks\TaskService;
use App\Modules\Chat\ChannelService;
use App\Modules\Chat\ChatAttachmentService;
use App\Modules\Chat\ChatRepository;
use App\Modules\Chat\ChatService;
use App\Modules\Directory\AvatarService;
use App\Modules\Directory\DirectoryRepository;
use App\Modules\Directory\PresenceService;
use App\Modules\Notifications\Notifier;
use App\Modules\Notifications\PushService;
use App\Services\AuditLogger;
use App\Services\MailQueue;
use App\Services\Rbac;
use Throwable;

/**
 * Point d'entrée de l'application : configuration, services partagés (créés à la demande)
 * et traitement d'une requête HTTP.
 */
final class App
{
    private static ?self $instance = null;
    /** @var array<string,object> */
    private array $services = [];

    /** @param array<string,mixed> $config */
    private function __construct(private array $config)
    {
    }

    /** @param array<string,mixed> $overrides surcharges (tests) fusionnées par section */
    public static function boot(string $root, array $overrides = []): self
    {
        Env::load($root . '/.env');
        $config = require $root . '/config/app.php';
        foreach ($overrides as $section => $values) {
            $config[$section] = array_replace($config[$section] ?? [], $values);
        }
        date_default_timezone_set('UTC');
        self::$instance = new self($config);
        return self::$instance;
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new \LogicException('Application non initialisée.');
    }

    public function config(string $key, mixed $default = null): mixed
    {
        $value = $this->config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @param callable():T $factory
     * @return T
     */
    private function service(string $id, callable $factory): object
    {
        /** @var T */
        return $this->services[$id] ??= $factory();
    }

    public function db(): Database
    {
        return $this->service(Database::class, fn () => new Database($this->config['db']));
    }

    public function session(): Session
    {
        return $this->service(Session::class, fn () => new Session($this->db(), $this->config['session']));
    }

    public function view(): View
    {
        return $this->service(View::class, fn () => new View($this->config['paths']['views']));
    }

    public function logger(): Logger
    {
        return $this->service(Logger::class, fn () => new Logger($this->config['paths']['storage'] . '/logs'));
    }

    public function rbac(): Rbac
    {
        return $this->service(Rbac::class, fn () => new Rbac($this->db()));
    }

    public function audit(): AuditLogger
    {
        return $this->service(AuditLogger::class, fn () => new AuditLogger($this->db()));
    }

    public function mailQueue(): MailQueue
    {
        return $this->service(MailQueue::class, fn () => new MailQueue($this->db()));
    }

    public function auth(): AuthService
    {
        return $this->service(AuthService::class, fn () => new AuthService(
            $this->db(),
            $this->session(),
            $this->audit(),
            $this->config['auth'],
            $this->notifier(),
            $this->twoFactor(),
        ));
    }

    public function twoFactor(): \App\Modules\Auth\TwoFactorService
    {
        return $this->service(\App\Modules\Auth\TwoFactorService::class, fn () => new \App\Modules\Auth\TwoFactorService($this->db(), $this->appKey()));
    }

    public function passwordResets(): PasswordResetService
    {
        return $this->service(PasswordResetService::class, fn () => new PasswordResetService(
            $this->db(),
            $this->mailQueue(),
            $this->audit(),
            (int) $this->config['auth']['reset_token_minutes'],
            (int) $this->config['auth']['password_min_length'],
            $this->notifier(),
        ));
    }

    public function chat(): ChatService
    {
        return $this->service(ChatService::class, fn () => new ChatService($this->db(), new ChatRepository($this->db()), $this->rbac(), $this->audit(), $this->notifier(), $this->chatAttachments()));
    }

    public function events(): EventService
    {
        return $this->service(EventService::class, fn () => new EventService($this->db(), new EventRepository($this->db()), $this->rbac(), $this->audit(), $this->notifier(), (string) $this->config['app']['timezone']));
    }

    public function meetings(): MeetingService
    {
        return $this->service(MeetingService::class, fn () => new MeetingService($this->db(), new EventRepository($this->db()), $this->events(), $this->audit(), $this->notifier(), $this->tasks()));
    }

    public function tasks(): TaskService
    {
        return $this->service(TaskService::class, fn () => new TaskService($this->db(), $this->audit(), $this->notifier(), $this->chatAttachments(), $this->projects(), (string) $this->config['app']['timezone']));
    }

    public function projects(): ProjectService
    {
        return $this->service(ProjectService::class, fn () => new ProjectService($this->db(), $this->audit(), $this->notifier(), $this->rbac(), (string) $this->config['app']['timezone']));
    }

    public function documents(): DocumentService
    {
        return $this->service(DocumentService::class, fn () => new DocumentService($this->db(), $this->audit(), $this->notifier(), $this->rbac(), $this->config['paths']['storage'] . '/private'));
    }

    public function announcements(): AnnouncementService
    {
        return $this->service(AnnouncementService::class, fn () => new AnnouncementService($this->db(), $this->audit(), $this->notifier(), $this->chatAttachments(), $this->rbac(), (string) $this->config['app']['timezone']));
    }

    public function workflows(): WorkflowService
    {
        return $this->service(WorkflowService::class, fn () => new WorkflowService($this->db(), $this->audit(), $this->notifier(), $this->chatAttachments(), $this->rbac(), (string) $this->config['app']['timezone']));
    }

    public function channels(): ChannelService
    {
        return $this->service(ChannelService::class, fn () => new ChannelService($this->db(), $this->chat(), $this->rbac(), $this->audit()));
    }

    public function appKey(): \App\Services\AppKey
    {
        return $this->service(\App\Services\AppKey::class, fn () => new \App\Services\AppKey($this->config['paths']['storage'] . '/private', (string) \App\Core\Env::get('APP_KEY', '')));
    }

    public function backups(): \App\Services\BackupService
    {
        return $this->service(\App\Services\BackupService::class, fn () => new \App\Services\BackupService($this->db(), $this->appKey(), $this->config['paths']['storage'] . '/private/backups', (string) $this->config['app']['timezone']));
    }

    public function chatAttachments(): ChatAttachmentService
    {
        return $this->service(ChatAttachmentService::class, fn () => new ChatAttachmentService($this->db(), $this->config['paths']['storage'] . '/private'));
    }

    public function avatars(): AvatarService
    {
        return $this->service(AvatarService::class, fn () => new AvatarService($this->db(), $this->config['paths']['storage'] . '/private'));
    }

    public function notifier(): Notifier
    {
        return $this->service(Notifier::class, fn () => new Notifier($this->db(), $this->mailQueue(), (string) $this->config['app']['url']));
    }

    public function push(): PushService
    {
        return $this->service(PushService::class, fn () => new PushService(
            $this->db(),
            $this->audit(),
            $this->logger(),
            // Apple n'accepte que « mailto: » ou « https: » comme contact VAPID.
            (string) ($this->config['mail']['from_address'] ?? '') !== '' ? 'mailto:' . $this->config['mail']['from_address'] : 'mailto:noreply@kibarouconstruction.com',
        ));
    }

    /** Après l'envoi de la réponse : notifications push mises en file par cette requête (l'utilisateur n'attend pas). */
    public function afterResponse(): void
    {
        if (!isset($this->services[Notifier::class]) || !$this->notifier()->pushQueued()) {
            return;
        }
        // Sans moyen de libérer le navigateur avant l'envoi, l'utilisateur attendrait : le CRON s'en charge.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            return;
        }
        ignore_user_abort(true);
        try {
            $this->push()->flush();
        } catch (Throwable $e) {
            $this->logger()->error('Envoi push : ' . $e->getMessage()); // le CRON reprendra
        }
    }

    public function webmail(): \App\Modules\Webmail\WebmailService
    {
        return $this->service(\App\Modules\Webmail\WebmailService::class, fn () => new \App\Modules\Webmail\WebmailService(
            $this->config['webmail'], $this->audit(), $this->logger()));
    }

    public function presence(): PresenceService
    {
        return $this->service(PresenceService::class, fn () => new PresenceService(
            $this->db(),
            new DirectoryRepository($this->db()),
            $this->rbac(),
            $this->audit(),
            (string) $this->config['app']['timezone'],
            $this->notifier(),
        ));
    }

    /** Réinitialise les services liés à une requête (utile pour enchaîner des requêtes en test). */
    public function resetRequestState(): void
    {
        unset($this->services[Session::class], $this->services[AuthService::class], $this->services[Rbac::class], $this->services[PresenceService::class], $this->services[ChatService::class], $this->services[ChannelService::class]);
    }

    /**
     * Requêtes automatiques (interrogation, accusé de lecture sans interaction) : elles ne prolongent pas
     * la session et ne consomment pas les messages flash, sinon une page ouverte garderait la session vivante.
     */
    private static function isPassive(Request $request): bool
    {
        return ($request->method === 'GET' && str_starts_with($request->path, '/api/'))
            || ($request->method === 'POST' && preg_match('#^/api/chat/conversations/\d+/(read|viewing)$#', $request->path) === 1 && (string) $request->input('active', '') !== '1');
    }

    public function handle(Request $request, Router $router): Response
    {
        $this->resetRequestState();
        try {
            $this->audit()->setIp($request->ip());
            // Session démarrée avant le routage, pour qu'une URL inconnue s'affiche dans l'interface.
            // L'installateur tourne avant que la table des sessions n'existe.
            if ($request->path !== '/install') {
                $this->session()->start($request, self::isPassive($request));
            }
            $route = $router->match($request->method, $request->path);
            $request->params = $route['params'];
            $response = (new Middleware($this))->run($route['middleware'], $request, function (Request $req) use ($route) {
                [$class, $method] = $route['handler'];
                return (new $class($this))->$method($req);
            });
        } catch (Throwable $e) {
            $response = (new ErrorHandler($this))->render($e, $request);
        }
        try {
            $this->session()->save($response);
        } catch (Throwable $e) {
            $this->logger()->error('Échec de sauvegarde de session : ' . $e->getMessage());
            // Sans session enregistrée, tout formulaire échouerait en 419 « session expirée » : on dit la vraie cause.
            $response = (new ErrorHandler($this))->render(
                new HttpException(503, 'Service indisponible : la base de données ne répond pas. Réessayez dans quelques minutes ; si cela persiste, prévenez l\'administrateur.'),
                $request,
            );
        }
        SecurityHeaders::apply($response, (bool) $this->config['session']['secure']);
        return $response;
    }
}
