<?php

declare(strict_types=1);

namespace App\Modules\Webmail;

use App\Core\HttpException;
use App\Core\Logger;
use App\Services\AuditLogger;
use RuntimeException;
use Throwable;

/**
 * Webmail de cPanel ouvert depuis l'intranet (lot 14). Avec un jeton d'API cPanel, l'intranet demande une session webmail
 * pour la boîte de la personne (UAPI Session::create_webmail_session_for_mail_user) : elle arrive connectée. Sans jeton,
 * ou si cPanel refuse, simple lien vers le webmail.
 */
final class WebmailService
{
    /** @var (callable(string, string): string)|null requête GET authentifiée vers cPanel (remplaçable dans les tests) */
    private $http;

    /** @param array{url:string,domain:string,cpanel_url:string,cpanel_user:string,cpanel_token:string} $config */
    public function __construct(private readonly array $config, private readonly AuditLogger $audit, private readonly Logger $logger)
    {
    }

    /** @param callable(string, string): string $http */
    public function useHttp(callable $http): void
    {
        $this->http = $http;
    }

    public function url(): string
    {
        // Saisie tolérée sans « https:// » (ex. webmail.kibarouconstruction.com).
        $url = rtrim(trim((string) $this->config['url']), '/');
        return $url === '' || preg_match('#^https?://#i', $url) ? $url : 'https://' . $url;
    }

    /** Boîte de la personne sur le domaine de l'entreprise : celle indiquée par l'administrateur, sinon l'email du compte. */
    public function mailboxFor(array $user): ?string
    {
        $domain = $this->domain();
        if ($this->url() === '' || $domain === '') {
            return null;
        }
        $box = mb_strtolower(trim((string) ($user['mailbox'] ?? '')));
        $box = $box !== '' ? $box : mb_strtolower((string) ($user['email'] ?? ''));
        return str_ends_with($box, '@' . $domain) ? $box : null;
    }

    /**
     * Mails non lus de la boîte de réception (lot 15), comptés dans le Maildir du compte cPanel sans ouvrir aucun mail :
     * new/ = pas encore vus, cur/ sans drapeau S (« Seen ») = non lus. null : pas de boîte ou dossier illisible.
     */
    public function unread(array $user): ?int
    {
        $box = $this->mailboxFor($user);
        $root = rtrim((string) ($this->config['maildir'] ?? ''), '/');
        if ($box === null || $root === '') {
            return null;
        }
        [$login, $domain] = explode('@', $box, 2);
        // Aucun « .. » ni « / » : on ne sort jamais du dossier de la boîte.
        if (!preg_match('/^[a-z0-9][a-z0-9._+-]*$/', $login) || !preg_match('/^[a-z0-9][a-z0-9.-]*$/', $domain) || str_contains($login . $domain, '..')) {
            return null;
        }
        $dir = $root . '/' . $domain . '/' . $login;
        $new = @scandir($dir . '/new');
        $cur = @scandir($dir . '/cur');
        if ($new === false || $cur === false) {
            return null;
        }
        $unseen = static fn (string $f): bool => !str_contains((string) strstr($f, ':2,'), 'S');
        return count(array_filter($new, static fn ($f) => $f[0] !== '.'))
            + count(array_filter($cur, static fn ($f) => $f[0] !== '.' && $unseen($f)));
    }

    /** Le compteur de non-lus peut-il lire les boîtes du domaine ? (état du système) */
    public function counterReady(): bool
    {
        return is_readable(rtrim((string) ($this->config['maildir'] ?? ''), '/') . '/' . $this->domain());
    }

    public function domain(): string
    {
        // Saisie tolérée avec l'arobase (ex. @kibarouconstruction.com).
        return ltrim(mb_strtolower(trim((string) $this->config['domain'])), '@');
    }

    /**
     * Ouvre la boîte de $user (jamais celle d'un autre). Audit à chaque ouverture.
     * @return array{action:string,session:string}|null formulaire de connexion directe, ou null = lien simple
     */
    public function open(array $user, string $ip): ?array
    {
        $box = $this->mailboxFor($user) ?? throw new HttpException(404);
        $sso = null;
        if ($this->config['cpanel_url'] !== '' && $this->config['cpanel_user'] !== '' && $this->config['cpanel_token'] !== '') {
            try {
                $sso = $this->session($box, $ip);
                // Trace du diagnostic : si l'écran de connexion revient malgré cette ligne, c'est le webmail qui refuse la session.
                $this->logger->info('Webmail : session cPanel obtenue pour ' . $box . ', envoi vers ' . (string) parse_url($sso['action'], PHP_URL_HOST));
            } catch (Throwable $e) {
                $this->logger->error('Webmail : connexion directe impossible, lien simple (' . $e->getMessage() . ')');
            }
        }
        $this->audit->log((int) $user['id'], 'webmail.opened', 'user', (int) $user['id'], ['mailbox' => $box, 'direct' => $sso !== null]);
        return $sso;
    }

    /**
     * Boîtes du domaine existant dans cPanel (lot 16 : création des comptes), via UAPI Email::list_pops.
     * @return list<string> adresses en minuscules, triées
     * @throws RuntimeException jeton absent ou refus de cPanel (message lisible pour l'administrateur)
     */
    public function mailboxes(): array
    {
        if ($this->config['cpanel_url'] === '' || $this->config['cpanel_user'] === '' || $this->config['cpanel_token'] === '' || $this->domain() === '') {
            throw new RuntimeException('connexion à cPanel non configurée (CPANEL_URL, CPANEL_USER, CPANEL_TOKEN, WEBMAIL_DOMAIN dans .env)');
        }
        $raw = ($this->http ?? self::get(...))(
            rtrim((string) $this->config['cpanel_url'], '/') . '/execute/Email/list_pops',
            'cpanel ' . $this->config['cpanel_user'] . ':' . $this->config['cpanel_token'],
        );
        $json = json_decode($raw, true);
        if (!is_array($json) || (int) ($json['status'] ?? 0) !== 1 || !is_array($json['data'] ?? null)) {
            $errors = is_array($json) ? implode(' ', array_map('strval', (array) ($json['errors'] ?? []))) : 'réponse illisible';
            throw new RuntimeException('cPanel refuse la liste des boîtes : ' . mb_substr($errors, 0, 200));
        }
        $boxes = [];
        foreach ($json['data'] as $row) {
            $box = mb_strtolower(trim((string) ($row['email'] ?? '')));
            if (str_ends_with($box, '@' . $this->domain()) && filter_var($box, FILTER_VALIDATE_EMAIL)) {
                $boxes[$box] = true;
            }
        }
        $boxes = array_keys($boxes);
        sort($boxes);
        return $boxes;
    }

    /** @return array{action:string,session:string} */
    private function session(string $box, string $ip): array
    {
        [$login, $domain] = explode('@', $box, 2);
        $query = http_build_query(['login' => $login, 'domain' => $domain] + (filter_var($ip, FILTER_VALIDATE_IP) ? ['remote_address' => $ip] : []));
        $raw = ($this->http ?? self::get(...))(
            rtrim((string) $this->config['cpanel_url'], '/') . '/execute/Session/create_webmail_session_for_mail_user?' . $query,
            'cpanel ' . $this->config['cpanel_user'] . ':' . $this->config['cpanel_token'],
        );
        $json = json_decode($raw, true);
        $session = is_array($json) ? (string) ($json['data']['session'] ?? '') : '';
        $token = is_array($json) ? (string) ($json['data']['token'] ?? '') : '';
        if (!is_array($json) || (int) ($json['status'] ?? 0) !== 1 || $session === '' || !preg_match('#^/cpsess\d+$#', $token)) {
            $errors = is_array($json) ? implode(' ', array_map('strval', (array) ($json['errors'] ?? []))) : 'réponse illisible';
            throw new RuntimeException('réponse cPanel inattendue : ' . mb_substr($errors, 0, 200));
        }
        return ['action' => $this->url() . $token . '/login/', 'session' => $session];
    }

    private static function get(string $url, string $authorization): string
    {
        $h = curl_init($url);
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: ' . $authorization],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($h);
        $status = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        $error = curl_error($h);
        curl_close($h);
        if (!is_string($body) || $status !== 200) {
            throw new RuntimeException('HTTP ' . $status . ($error !== '' ? ' ' . $error : ''));
        }
        return $body;
    }
}
