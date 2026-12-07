<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;

/** Pages des demandes : listes, dépôt, demande (décision, annulation, réattribution), types de demande (administration). */
final class WorkflowController extends Controller
{
    private const STATUSES = ['pending' => 'En attente', 'returned' => 'À compléter', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'cancelled' => 'Annulée'];

    public function index(Request $request): Response
    {
        $user = $this->user();
        $tabs = ['mine' => 'Mes demandes', 'todo' => 'À valider'];
        if ($this->app->rbac()->can($user, 'workflows.oversee')) {
            $tabs['all'] = 'Toutes';
        }
        $todo = $this->service()->todoCount($user);
        $tab = isset($tabs[$request->str('tab')]) ? $request->str('tab') : ($todo > 0 && $request->str('tab') === '' ? 'todo' : 'mine');
        $status = isset(self::STATUSES[$request->str('status')]) ? $request->str('status') : '';
        $mine = $this->service()->myCounts((int) $user['id']);
        $counters = array_values(array_filter([
            $todo > 0 ? ['n' => $todo, 'label' => 'À valider', 'url' => '/workflows?tab=todo', 'icon' => 'stamp', 'tone' => 'violet'] : null,
            ($mine['returned'] ?? 0) > 0 ? ['n' => $mine['returned'], 'label' => 'Mes demandes à compléter', 'short' => 'À compléter', 'url' => '/workflows?tab=mine&status=returned', 'icon' => 'file-pen-line', 'tone' => 'red'] : null,
            ['n' => $mine['pending'] ?? 0, 'label' => 'Mes demandes en attente', 'short' => 'En attente', 'url' => '/workflows?tab=mine&status=pending', 'icon' => 'hourglass', 'tone' => 'orange'],
            ['n' => $mine['approved'] ?? 0, 'label' => 'Mes demandes approuvées', 'short' => 'Approuvées', 'url' => '/workflows?tab=mine&status=approved', 'icon' => 'circle-check', 'tone' => 'green'],
        ]));
        return $this->view('workflows/index', ['currentPath' => '/workflows', 'tab' => $tab, 'tabs' => $tabs, 'status' => $status, 'statuses' => self::STATUSES,
            'items' => $this->service()->list($user, $tab, $status), 'counters' => $counters, 'tabCounts' => ['todo' => $todo]]);
    }

    public function choose(Request $request): Response
    {
        return $this->view('workflows/choose', ['currentPath' => '/workflows', 'types' => $this->service()->types()]);
    }

    public function newForm(Request $request): Response
    {
        $type = $this->service()->type($this->id($request));
        return $this->view('workflows/form', ['currentPath' => '/workflows', 'snapshot' => $type, 'action' => '/workflows/new/' . (int) $type['id'],
            'values' => [], 'attachments' => [], 'maxFiles' => WorkflowService::MAX_FILES, 'heading' => $type['name'], 'cancel' => '/workflows/new']);
    }

    public function create(Request $request): Response
    {
        $typeId = $this->id($request);
        try {
            $id = $this->service()->submit($this->user(), $typeId, $request->post, $this->uploads($request));
        } catch (ValidationException $e) {
            return $this->back('/workflows/new/' . $typeId, $e->errors, $request->post);
        }
        return $this->redirect('/workflows/' . $id, 'Demande envoyée.');
    }

    public function show(Request $request): Response
    {
        return $this->view('workflows/show', $this->service()->show($this->user(), $this->id($request)) + ['currentPath' => '/workflows',
            'statuses' => self::STATUSES, 'people' => $this->app->rbac()->can($this->user(), 'workflows.oversee') ? $this->service()->people() : []]);
    }

    public function editForm(Request $request): Response
    {
        $data = $this->service()->show($this->user(), $this->id($request));
        if (!$data['canEdit']) {
            throw new HttpException(403, 'Cette demande ne peut pas être modifiée.');
        }
        $id = (int) $data['request']['id'];
        return $this->view('workflows/form', ['currentPath' => '/workflows', 'snapshot' => $data['snapshot'], 'action' => "/workflows/$id",
            'values' => $data['answers'], 'attachments' => $data['attachments'], 'maxFiles' => WorkflowService::MAX_FILES,
            'heading' => 'Compléter : ' . $data['request']['title'], 'cancel' => "/workflows/$id"]);
    }

    public function update(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service()->resubmit($this->user(), $id, $request->post, $this->uploads($request));
        } catch (ValidationException $e) {
            return isset($e->errors['request']) ? $this->redirect("/workflows/$id", $e->errors['request'], 'danger') : $this->back("/workflows/$id/edit", $e->errors, $request->post);
        }
        return $this->redirect("/workflows/$id", 'Demande renvoyée au validateur.');
    }

    public function decide(Request $request): Response
    {
        $id = $this->id($request);
        $decision = $request->str('decision');
        try {
            $this->service()->decide($this->user(), $id, $decision, (string) ($request->post['comment'] ?? ''), (int) $request->str('step'));
        } catch (ValidationException $e) {
            // Décision déjà prise par un autre : le formulaire n'est plus affiché, le message passe en bandeau.
            return isset($e->errors['decision']) ? $this->redirect("/workflows/$id", $e->errors['decision'], 'danger') : $this->back("/workflows/$id", $e->errors, $request->post);
        }
        return $this->redirect("/workflows/$id", ['approve' => 'Décision enregistrée : approuvée.', 'reject' => 'Décision enregistrée : refusée.', 'return' => 'Demande renvoyée pour complément.'][$decision]);
    }

    public function cancel(Request $request): Response
    {
        $id = $this->id($request);
        $this->service()->cancel($this->user(), $id);
        return $this->redirect("/workflows/$id", 'Demande annulée.');
    }

    public function reassign(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service()->reassign($this->user(), $id, (int) $request->str('user_id'), (string) ($request->post['comment'] ?? ''));
        } catch (ValidationException $e) {
            return $this->redirect("/workflows/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/workflows/$id", 'Demande réattribuée.');
    }

    public function attachment(Request $request): Response
    {
        return $this->serve($request, false);
    }

    public function thumb(Request $request): Response
    {
        return $this->serve($request, true);
    }

    // --- Types de demande (administration) ---

    public function types(Request $request): Response
    {
        return $this->view('workflows/types', ['currentPath' => '/admin/workflow-types', 'types' => $this->service()->types(true)]);
    }

    public function typeForm(Request $request): Response
    {
        $id = $this->id($request);
        $type = $id > 0 ? $this->service()->type($id, false) : ['id' => 0, 'name' => '', 'icon' => 'clipboard-list', 'description' => '', 'is_leave' => 0,
            'fields' => [], 'steps' => [['label' => 'Responsable du service', 'approver' => 'manager', 'user_id' => null, 'min_days' => 0]], 'notify_user_id' => null, 'is_active' => 1];
        return $this->view('workflows/type_form', ['currentPath' => '/admin/workflow-types', 'type' => $type, 'people' => $this->service()->people()]);
    }

    public function saveType(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service()->saveType($this->user(), $id > 0 ? $id : null, $request->post);
        } catch (ValidationException $e) {
            return $this->back($id > 0 ? "/admin/workflow-types/$id" : '/admin/workflow-types/new', $e->errors, $request->post);
        }
        return $this->redirect('/admin/workflow-types', 'Type de demande enregistré. Les demandes déjà déposées gardent leur circuit.');
    }

    private function service(): WorkflowService
    {
        return $this->app->workflows();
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

    /** $_FILES['file_<clé>'] (champ multiple) → fichiers par clé de champ. @return array<string,list<array<string,mixed>>> */
    private function uploads(Request $request): array
    {
        $out = [];
        foreach ($request->files as $name => $field) {
            if (!preg_match('/^file_(f\d{1,2})$/', (string) $name, $m) || !is_array($field['name'] ?? null)) {
                continue;
            }
            foreach (array_keys($field['name']) as $i) {
                $out[$m[1]][] = ['name' => $field['name'][$i], 'type' => $field['type'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '',
                    'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $field['size'][$i] ?? 0];
            }
        }
        return $out;
    }
}
