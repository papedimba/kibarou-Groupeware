<?php

declare(strict_types=1);

namespace App\Modules\Documents;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Users\UserRepository;

/** Pages des documents : espaces, dossiers, fiche fichier, corbeille, recherche, envoi (direct et découpé). */
final class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $recent = $this->docs()->recent($this->user());
        $weekAgo = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        // shortcut: compté parmi les 30 derniers fichiers (« 30+ » impossible à distinguer), suffisant pour 50 personnes.
        $week = count(array_filter($recent, static fn ($f) => $f['updated_at'] >= $weekAgo));
        return $this->page('documents/index', ['recent' => $recent, 'counters' => [
            ['n' => $week, 'label' => 'Ajoutés ou modifiés cette semaine', 'short' => 'Cette semaine', 'url' => '/documents', 'icon' => 'folder-clock', 'tone' => 'amber'],
        ]]);
    }

    public function search(Request $request): Response
    {
        $q = $request->str('q');
        return $this->page('documents/search', ['q' => $q, 'results' => $this->docs()->search($this->user(), $q)]);
    }

    public function space(Request $request): Response
    {
        $folder = $request->int('folder') ?: null;
        return $this->page('documents/space', $this->docs()->browse($this->user(), $this->id($request), $folder));
    }

    public function file(Request $request): Response
    {
        $data = $this->docs()->file($this->user(), $this->id($request));
        $data['doc'] = $data['file']; // « $file » est une variable interne de View
        unset($data['file']);
        return $this->page('documents/file', $data);
    }

    public function trash(Request $request): Response
    {
        return $this->page('documents/trash', $this->docs()->trash($this->user(), $this->id($request)));
    }

    // --- Téléchargements (droits vérifiés à chaque fois) ---

    public function download(Request $request): Response
    {
        return $this->send($this->docs()->download($this->user(), $this->id($request)), false);
    }

    public function open(Request $request): Response
    {
        return $this->send($this->docs()->download($this->user(), $this->id($request)), true);
    }

    public function downloadVersion(Request $request): Response
    {
        return $this->send($this->docs()->download($this->user(), null, $this->id($request)), false);
    }

    public function thumb(Request $request): Response
    {
        $row = $this->docs()->download($this->user(), $this->id($request));
        if ($row['thumb'] === null) {
            throw new HttpException(404);
        }
        $response = new Response();
        $response->file = $row['thumb'];
        $response->headers['Content-Type'] = 'image/webp';
        $response->headers['Cache-Control'] = 'private, max-age=3600';
        return $response;
    }

    // --- Dossiers ---

    public function createFolder(Request $request): Response
    {
        $space = $this->id($request);
        $parent = $request->int('parent') ?: null;
        try {
            $id = $this->docs()->createFolder($this->user(), $space, $parent, $request->str('name'));
        } catch (ValidationException $e) {
            return $this->back($this->where($space, $parent), $e->errors, $request->post);
        }
        return $this->redirect($this->where($space, $id), 'Dossier créé.');
    }

    public function renameFolder(Request $request): Response
    {
        return $this->folderAction($request, fn (int $id) => $this->docs()->renameFolder($this->user(), $id, $request->str('name')), 'Dossier renommé.');
    }

    public function moveFolder(Request $request): Response
    {
        return $this->folderAction($request, fn (int $id) => $this->docs()->moveFolder($this->user(), $id, $request->int('target') ?: null), 'Dossier déplacé.');
    }

    public function deleteFolder(Request $request): Response
    {
        return $this->folderAction($request, fn (int $id) => $this->docs()->deleteFolder($this->user(), $id), 'Dossier mis à la corbeille.');
    }

    // --- Fichiers ---

    /** Envoi direct (sans JavaScript) : limité par l'hébergement. */
    public function upload(Request $request): Response
    {
        $space = $this->id($request);
        $folder = $request->int('folder') ?: null;
        $files = $this->uploads($request->files['files'] ?? null);
        if ($files === []) {
            return $this->redirect($this->where($space, $folder), 'Choisissez au moins un fichier (ou il dépasse la limite d\'envoi du serveur).', 'danger');
        }
        $errors = [];
        foreach ($files as $f) {
            try {
                $this->checkUpload($f);
                $this->docs()->store($this->user(), $space, $folder, (string) $f['tmp_name'], (string) $f['name'], null, $request->str('description'));
            } catch (ValidationException $e) {
                $errors[] = $f['name'] . ' : ' . implode(' ', $e->errors);
            }
        }
        return $errors === []
            ? $this->redirect($this->where($space, $folder), count($files) > 1 ? count($files) . ' fichiers envoyés.' : 'Fichier envoyé.')
            : $this->redirect($this->where($space, $folder), implode(' — ', $errors), 'danger');
    }

    public function newVersion(Request $request): Response
    {
        $id = $this->id($request);
        $file = $this->uploads($request->files['files'] ?? null)[0] ?? null;
        try {
            if ($file === null) {
                throw new ValidationException(['file' => 'Choisissez le fichier de la nouvelle version (ou il dépasse la limite d\'envoi du serveur).']);
            }
            $this->checkUpload($file);
            $this->docs()->store($this->user(), 0, null, (string) $file['tmp_name'], (string) $file['name'], $id, '', $request->str('note'));
        } catch (ValidationException $e) {
            return $this->redirect("/documents/files/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/documents/files/$id", 'Nouvelle version enregistrée.');
    }

    public function updateFile(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->docs()->updateFile($this->user(), $id, $request->str('name'), $request->str('description'));
        } catch (ValidationException $e) {
            return $this->back("/documents/files/$id", $e->errors, $request->post);
        }
        return $this->redirect("/documents/files/$id", 'Fichier enregistré.');
    }

    public function moveFile(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->docs()->moveFile($this->user(), $id, $request->int('target') ?: null);
        } catch (ValidationException $e) {
            return $this->redirect("/documents/files/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/documents/files/$id", 'Fichier déplacé.');
    }

    public function deleteFile(Request $request): Response
    {
        $file = $this->docs()->deleteFile($this->user(), $this->id($request));
        return $this->redirect($this->where((int) $file['space_id'], $file['folder_id'] !== null ? (int) $file['folder_id'] : null), 'Fichier mis à la corbeille.');
    }

    public function restoreVersion(Request $request): Response
    {
        $id = $this->docs()->restoreVersion($this->user(), $this->id($request));
        return $this->redirect("/documents/files/$id", 'Version rétablie : elle est désormais la plus récente.');
    }

    // --- Envoi découpé (JavaScript) ---

    public function startUpload(Request $request): Response
    {
        try {
            return Response::json(['id' => $this->docs()->startUpload($this->user(), $request->post), 'chunk' => DocumentService::chunkSize()]);
        } catch (ValidationException $e) {
            return Response::json(['error' => implode(' ', $e->errors)], 422);
        }
    }

    public function chunk(Request $request): Response
    {
        try {
            return Response::json(['received' => $this->docs()->chunk($this->user(), $this->id($request), $request->int('offset', -1), $request->body())]);
        } catch (ValidationException $e) {
            return Response::json(['error' => implode(' ', $e->errors)], 422);
        }
    }

    public function finishUpload(Request $request): Response
    {
        try {
            $id = $this->docs()->finishUpload($this->user(), $this->id($request), $request->post);
        } catch (ValidationException $e) {
            return Response::json(['error' => implode(' ', $e->errors)], 422);
        }
        return Response::json(['file' => $id, 'url' => url("/documents/files/$id")]);
    }

    // --- Corbeille, suivi ---

    public function restoreFile(Request $request): Response
    {
        return $this->trashAction($request, 'file', true);
    }

    public function restoreFolder(Request $request): Response
    {
        return $this->trashAction($request, 'folder', true);
    }

    public function purgeFile(Request $request): Response
    {
        return $this->trashAction($request, 'file', false);
    }

    public function purgeFolder(Request $request): Response
    {
        return $this->trashAction($request, 'folder', false);
    }

    public function follow(Request $request): Response
    {
        $space = $this->id($request);
        $folder = $request->int('folder') ?: null;
        $on = $request->str('on') === '1';
        $this->docs()->follow($this->user(), $space, $folder, $on);
        return $this->redirect($this->where($space, $folder), $on ? 'Vous serez prévenu des fichiers ajoutés ici.' : 'Vous ne suivez plus ce dossier.');
    }

    // --- Espaces libres, espace d'un projet ---

    public function newSpace(Request $request): Response
    {
        if (!$this->app->rbac()->can($this->user(), 'admin.access')) {
            throw new HttpException(403, 'Seul un administrateur crée un espace libre.');
        }
        return $this->page('documents/new_space', []);
    }

    public function createSpace(Request $request): Response
    {
        try {
            $id = $this->docs()->createSpace($this->user(), $request->str('name'));
        } catch (ValidationException $e) {
            return $this->back('/documents/spaces/new', $e->errors, $request->post);
        }
        return $this->redirect("/documents/spaces/$id/settings", 'Espace créé : ajoutez ses membres.');
    }

    public function settings(Request $request): Response
    {
        $id = $this->id($request);
        $members = $this->docs()->spaceMembers($this->user(), $id);
        return $this->page('documents/settings', ['space' => $this->docs()->space($this->user(), $id, 'manage'),
            'roles' => array_column($members, 'role', 'user_id'), 'people' => (new UserRepository($this->app->db()))->options()]);
    }

    public function saveSettings(Request $request): Response
    {
        $id = $this->id($request);
        $roles = $request->input('roles', []);
        try {
            $this->docs()->saveSpace($this->user(), $id, $request->str('name'), is_array($roles) ? $roles : []);
        } catch (ValidationException $e) {
            return $this->back("/documents/spaces/$id/settings", $e->errors, $request->post);
        }
        return $this->redirect("/documents/spaces/$id", 'Espace enregistré.');
    }

    public function projectSpace(Request $request): Response
    {
        $id = $this->docs()->createProjectSpace($this->user(), $this->id($request));
        return $this->redirect("/documents/spaces/$id");
    }

    // --- Interne ---

    private function docs(): DocumentService
    {
        return $this->app->documents();
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data): Response
    {
        return $this->view($template, $data + ['currentPath' => '/documents', 'spaces' => $this->docs()->spaces($this->user()),
            'canCreateSpace' => $this->app->rbac()->can($this->user(), 'admin.access')]);
    }

    private function where(int $space, ?int $folder): string
    {
        return "/documents/spaces/$space" . ($folder !== null ? "?folder=$folder" : '');
    }

    private function folderAction(Request $request, callable $action, string $done): Response
    {
        $id = $this->id($request);
        $folder = $this->app->db()->fetch('SELECT space_id, parent_id FROM doc_folders WHERE id = ?', [$id]) ?? throw new HttpException(404);
        $back = $this->where((int) $folder['space_id'], $folder['parent_id'] !== null ? (int) $folder['parent_id'] : null);
        try {
            $action($id); // vérifie les droits ; 404 sans accès à l'espace
        } catch (ValidationException $e) {
            return $this->redirect($back, implode(' ', $e->errors), 'danger');
        }
        return $this->redirect($back, $done);
    }

    private function trashAction(Request $request, string $type, bool $restore): Response
    {
        $id = $this->id($request);
        $space = $restore ? $this->docs()->restore($this->user(), $type, $id) : $this->docs()->purge($this->user(), $type, $id);
        return $this->redirect("/documents/spaces/$space/trash", $restore ? 'Élément restauré.' : 'Élément supprimé définitivement.');
    }

    /** @param array<string,mixed> $f */
    private function checkUpload(array $f): void
    {
        $error = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ValidationException(['file' => 'Fichier trop lourd pour un envoi direct : activez JavaScript pour envoyer jusqu\'à 100 Mo.']);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new ValidationException(['file' => 'Fichier non reçu : réessayez.']);
        }
    }

    /** @param array<string,mixed> $row */
    private function send(array $row, bool $inline): Response
    {
        $response = new Response();
        $response->file = $row['path'];
        $name = (string) $row['name'];
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?? 'fichier';
        $mime = DocumentService::INLINE[$row['ext']] ?? null;
        // PDF et photos (type vérifié sur le contenu) s'ouvrent dans le navigateur ; le reste est toujours téléchargé.
        $inline = $inline && $mime !== null;
        $response->headers['Content-Type'] = $inline ? $mime : 'application/octet-stream';
        if ($inline && $mime === 'application/pdf') {
            // Lecteur PDF du navigateur : la politique globale (object-src 'none') peut l'empêcher de s'afficher.
            $response->headers['Content-Security-Policy'] = "default-src 'none'; object-src 'self'; style-src 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'";
        }
        $response->headers['Content-Disposition'] = ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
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
            if (($field['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $field['name'][$i], 'tmp_name' => $field['tmp_name'][$i] ?? '', 'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE];
        }
        return $out;
    }
}
