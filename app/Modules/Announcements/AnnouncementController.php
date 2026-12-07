<?php

declare(strict_types=1);

namespace App\Modules\Announcements;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;

/** Pages des annonces : liste (en cours, archives, mes brouillons), annonce, formulaire, confirmation, relance, retrait. */
final class AnnouncementController extends Controller
{
    private const TABS = ['current' => 'En cours', 'archives' => 'Archives', 'mine' => 'Mes brouillons et programmées'];

    public function index(Request $request): Response
    {
        $canPublish = $this->service()->canPublish($this->user());
        $tab = isset(self::TABS[$request->str('tab')]) ? $request->str('tab') : 'current';
        $tabs = $canPublish ? self::TABS : array_diff_key(self::TABS, ['mine' => 1]);
        if (!isset($tabs[$tab])) {
            $tab = 'current';
        }
        // Compteurs et filtres calculés sur la même liste « En cours » : le chiffre correspond toujours à la liste filtrée.
        $current = $this->service()->list($this->user(), 'current');
        $mine = static fn (array $a): bool => $a['status'] === 'published' && (int) $a['is_recipient'] === 1;
        $filters = [
            'unread' => static fn (array $a): bool => $mine($a) && $a['read_at'] === null,
            'confirm' => static fn (array $a): bool => $mine($a) && (int) $a['important'] === 1 && $a['acknowledged_at'] === null,
        ];
        $show = $tab === 'current' && isset($filters[$request->str('show')]) ? $request->str('show') : '';
        $items = $tab === 'current' && $request->str('q') === '' ? $current : $this->service()->list($this->user(), $tab, $request->str('q'));
        if ($show !== '') {
            $items = array_values(array_filter($items, $filters[$show]));
        }
        return $this->view('announcements/index', ['currentPath' => '/announcements', 'tab' => $tab, 'tabs' => $tabs, 'q' => $request->str('q'),
            'items' => $items, 'canPublish' => $canPublish, 'show' => $show,
            'counters' => [
                ['n' => count(array_filter($current, $filters['unread'])), 'label' => 'Annonces non lues', 'short' => 'Non lues', 'url' => '/announcements?show=unread', 'icon' => 'mail', 'tone' => 'orange'],
                ['n' => count(array_filter($current, $filters['confirm'])), 'label' => 'Importantes à confirmer', 'short' => 'À confirmer', 'url' => '/announcements?show=confirm', 'icon' => 'badge-alert', 'tone' => 'red'],
            ]]);
    }

    public function show(Request $request): Response
    {
        return $this->view('announcements/show', $this->service()->show($this->user(), $this->id($request)) + ['currentPath' => '/announcements']);
    }

    public function newForm(Request $request): Response
    {
        if (!$this->service()->canPublish($this->user())) {
            throw new HttpException(403, 'Votre rôle ne permet pas de publier des annonces.');
        }
        return $this->form(null, ['audience' => $this->service()->targetable($this->user()) !== [] && !$this->app->rbac()->can($this->user(), 'announcements.publish_all') ? 'departments' : 'all',
            'departments' => [], 'when' => 'now']);
    }

    public function create(Request $request): Response
    {
        try {
            $id = $this->service()->save($this->user(), null, $request->post, $this->uploads($request->files['files'] ?? null));
        } catch (ValidationException $e) {
            return $this->back('/announcements/new', $e->errors, $request->post);
        }
        return $this->redirect('/announcements/' . $id, $this->done($id));
    }

    public function editForm(Request $request): Response
    {
        $data = $this->service()->show($this->user(), $this->id($request));
        $a = $data['announcement'];
        if (!$data['canManage'] || $a['status'] === 'withdrawn') {
            throw new HttpException(403, 'Vous ne pouvez pas modifier cette annonce.');
        }
        $tz = new \DateTimeZone((string) $this->app->config('app.timezone'));
        $local = static fn (?string $utc, string $f): string => $utc ? (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($tz)->format($f) : '';
        return $this->form($data, ['title' => $a['title'], 'body' => $a['body'], 'important' => (int) $a['important'], 'pinned' => (int) $a['pinned'],
            'audience' => $a['audience'], 'departments' => array_column($data['departments'], 'id'),
            'when' => $a['status'] === 'scheduled' ? 'later' : 'now', 'publish_at' => $a['status'] === 'scheduled' ? $local($a['publish_at'], 'Y-m-d\TH:i') : '',
            // Une expiration à minuit (heure locale) s'affiche comme le jour précédent : le dernier jour d'affichage.
            'expires' => $a['expires_at'] ? (new \DateTimeImmutable($a['expires_at'], new \DateTimeZone('UTC')))->setTimezone($tz)->modify('-1 second')->format('Y-m-d') : '']);
    }

    public function update(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service()->save($this->user(), $id, $request->post, $this->uploads($request->files['files'] ?? null));
        } catch (ValidationException $e) {
            return $this->back("/announcements/$id/edit", $e->errors, $request->post);
        }
        return $this->redirect('/announcements/' . $id, $this->done($id));
    }

    public function acknowledge(Request $request): Response
    {
        $id = $this->id($request);
        $this->service()->acknowledge($this->user(), $id);
        $back = $request->str('back') === '/' ? '/' : "/announcements/$id";
        return $this->redirect($back, 'Merci : votre prise de connaissance est enregistrée.');
    }

    public function remind(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $n = $this->service()->remind($this->user(), $id);
        } catch (ValidationException $e) {
            return $this->redirect("/announcements/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/announcements/$id", $n > 0 ? "Rappel envoyé à $n personne(s)." : 'Tout le monde est à jour : aucun rappel envoyé.');
    }

    public function withdraw(Request $request): Response
    {
        $this->service()->withdraw($this->user(), $this->id($request));
        return $this->redirect('/announcements', 'Annonce retirée.');
    }

    public function attachment(Request $request): Response
    {
        return $this->serve($request, false);
    }

    public function thumb(Request $request): Response
    {
        return $this->serve($request, true);
    }

    private function service(): AnnouncementService
    {
        return $this->app->announcements();
    }

    private function done(int $id): string
    {
        return match ((string) $this->app->db()->value('SELECT status FROM announcements WHERE id = ?', [$id])) {
            'draft' => 'Brouillon enregistré.',
            'scheduled' => 'Annonce programmée.',
            default => 'Annonce publiée.',
        };
    }

    /** @param array<string,mixed>|null $data @param array<string,mixed> $values */
    private function form(?array $data, array $values): Response
    {
        $user = $this->user();
        return $this->view('announcements/form', ['currentPath' => '/announcements', 'edit' => $data, 'values' => $values,
            'targets' => $this->service()->targetable($user), 'canAll' => $this->app->rbac()->can($user, 'announcements.publish_all'),
            'maxFiles' => AnnouncementService::MAX_FILES]);
    }

    private function serve(Request $request, bool $thumb): Response
    {
        $row = $this->service()->attachment($this->user(), $this->id($request));
        $path = $this->service()->filePath($thumb ? ($row['thumb_path'] ?? null) : $row['stored_path']);
        if ($path === null) {
            throw new HttpException(404);
        }
        $response = new Response();
        $response->file = $path;
        $response->headers['Cache-Control'] = 'private, max-age=86400';
        if ($row['kind'] === 'image') {
            $response->headers['Content-Type'] = 'image/webp';
            return $response;
        }
        $name = (string) $row['original_name'];
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?? 'fichier';
        $response->headers['Content-Type'] = 'application/octet-stream';
        $response->headers['Content-Disposition'] = 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
        return $response;
    }

    /** $_FILES['files'] (champ multiple) → une entrée par fichier. @return list<array<string,mixed>> */
    private function uploads(mixed $field): array
    {
        if (!is_array($field) || !is_array($field['name'] ?? null)) {
            return [];
        }
        $out = [];
        foreach (array_keys($field['name']) as $i) {
            $out[] = ['name' => $field['name'][$i], 'type' => $field['type'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '',
                'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $field['size'][$i] ?? 0];
        }
        return $out;
    }
}
