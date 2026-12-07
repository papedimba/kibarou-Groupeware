<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Users\UserRepository;

/** Pages des tâches : listes et Kanban, fiche, formulaire, état, commentaires et pièces jointes. */
final class TaskController extends Controller
{
    private const TABS = ['mine' => 'Mes tâches', 'delegated' => 'Confiées', 'team' => 'Mon équipe', 'done' => 'Terminées'];

    public function index(Request $request): Response
    {
        $me = (int) $this->user()['id'];
        $svc = $this->app->tasks();
        $tabs = self::TABS;
        if (!$svc->hasTeam($me)) {
            unset($tabs['team']);
        }
        $tab = isset($tabs[$request->str('tab')]) ? $request->str('tab') : 'mine';
        $session = $this->app->session();
        if (in_array($request->str('view'), ['list', 'board'], true)) {
            $session->set('tasks_view', $request->str('view'));
        }
        $meetingOnly = $request->str('source') === 'meeting';
        $projects = $this->app->projects()->choicesFor($me);
        $projectId = in_array($request->int('project'), array_map('intval', array_column($projects, 'id')), true) ? $request->int('project') : null;
        $today = $this->today();
        $tasks = $svc->list($me, $tab, $meetingOnly, $projectId);
        // Compteurs du bandeau : toutes mes tâches ouvertes, quels que soient l'onglet et les filtres.
        $open = array_values(array_filter($tab === 'mine' && !$meetingOnly && $projectId === null ? $tasks : $svc->list($me, 'mine'), static fn ($t) => $t['status'] !== 'done'));
        $isLate = static fn (array $t): bool => $t['due_date'] !== null && $t['due_date'] < $today;
        $isToday = static fn (array $t): bool => $t['due_date'] === $today;
        $due = $tab === 'mine' && in_array($request->str('due'), ['late', 'today'], true) ? $request->str('due') : '';
        if ($due !== '') {
            $tasks = array_values(array_filter($tasks, static fn ($t) => $t['status'] !== 'done' && ($due === 'late' ? $isLate($t) : $isToday($t))));
        }
        return $this->view('tasks/index', [
            'currentPath' => '/tasks', 'tabs' => $tabs, 'tab' => $tab, 'meetingOnly' => $meetingOnly, 'projects' => $projects, 'projectId' => $projectId,
            'mode' => $tab === 'done' ? 'list' : (string) $session->get('tasks_view', 'list'), 'due' => $due, 'tabCounts' => ['mine' => count($open)],
            'tasks' => $tasks, 'today' => $today,
            'counters' => [
                ['n' => count(array_filter($open, $isLate)), 'label' => 'En retard', 'url' => '/tasks?due=late', 'icon' => 'alarm-clock', 'tone' => 'red'],
                ['n' => count(array_filter($open, $isToday)), 'label' => 'À faire aujourd\'hui', 'short' => 'Aujourd\'hui', 'url' => '/tasks?due=today', 'icon' => 'calendar-check', 'tone' => 'orange'],
                ['n' => count($open), 'label' => 'Tâches en cours', 'short' => 'En cours', 'url' => '/tasks', 'icon' => 'list-checks', 'tone' => 'blue'],
            ],
        ]);
    }

    public function newForm(Request $request): Response
    {
        return $this->form(null, ['assignee' => (string) $this->user()['id'], 'priority' => 'normal', 'watchers' => [],
            'project' => (string) $request->int('project'), 'milestone' => (string) $request->int('milestone'), 'return' => $request->str('return') === 'project' ? 'project' : '']);
    }

    public function create(Request $request): Response
    {
        try {
            $id = $this->app->tasks()->create($this->user(), $request->post);
        } catch (ValidationException $e) {
            return $this->back('/tasks/new', $e->errors, $request->post);
        }
        if ($request->str('return') === 'project' && $request->int('project') > 0) { // créée depuis la page du projet : on y revient
            return $this->redirect('/projects/' . $request->int('project') . '?tab=tasks', 'Tâche créée.');
        }
        return $this->redirect('/tasks/' . $id, 'Tâche créée.');
    }

    public function show(Request $request): Response
    {
        $data = $this->app->tasks()->show($this->user(), $this->id($request));
        return $this->view('tasks/show', $data + ['currentPath' => '/tasks', 'today' => $this->today()]);
    }

    public function editForm(Request $request): Response
    {
        $data = $this->app->tasks()->show($this->user(), $this->id($request));
        if (!$data['canEdit']) {
            throw new HttpException(403, 'Seuls le créateur et le responsable modifient la tâche.');
        }
        $t = $data['task'];
        return $this->form($data, ['title' => $t['title'], 'description' => $t['description'], 'assignee' => (string) $t['assignee_id'],
            'due' => (string) $t['due_date'], 'priority' => $t['priority'], 'watchers' => array_column($data['watchers'], 'id'),
            'project' => (string) $t['project_id'], 'milestone' => (string) $t['milestone_id']]);
    }

    public function update(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->tasks()->update($this->user(), $id, $request->post);
        } catch (ValidationException $e) {
            return $this->back("/tasks/$id/edit", $e->errors, $request->post);
        }
        return $this->redirect('/tasks/' . $id, 'Tâche enregistrée.');
    }

    /** Bouton d'état, menu « Déplacer vers » ou glisser-déposer (JSON). */
    public function status(Request $request): Response
    {
        $id = $this->id($request);
        $status = $request->str('status');
        $this->app->tasks()->setStatus($this->user(), $id, $status);
        if ($request->wantsJson()) {
            return Response::json(['ok' => true]);
        }
        $back = $request->str('back');
        $internal = $back === '/' || ((str_starts_with($back, '/tasks') || str_starts_with($back, '/projects/')) && !str_contains($back, '//'));
        $target = $internal ? $back : '/tasks/' . $id; // retour interne seulement
        return $this->redirect($target, 'Tâche : ' . mb_strtolower(TaskService::STATUSES[$status]) . '.');
    }

    public function delete(Request $request): Response
    {
        $this->app->tasks()->delete($this->user(), $this->id($request));
        return $this->redirect('/tasks?tab=delegated', 'Tâche supprimée.');
    }

    public function comment(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->tasks()->comment($this->user(), $id, $request->str('body'), $this->uploads($request->files['files'] ?? []));
        } catch (ValidationException $e) {
            return $this->back("/tasks/$id#comment", $e->errors, ['body' => $request->str('body')]);
        }
        return $this->redirect("/tasks/$id#comments", 'Commentaire ajouté.');
    }

    public function attachment(Request $request): Response
    {
        return $this->serve($request, false);
    }

    public function thumb(Request $request): Response
    {
        return $this->serve($request, true);
    }

    private function serve(Request $request, bool $thumb): Response
    {
        $row = $this->app->tasks()->attachment((int) $this->user()['id'], $this->id($request));
        $path = $this->app->tasks()->filePath($thumb ? ($row['thumb_path'] ?? null) : $row['stored_path']);
        if ($path === null) {
            throw new HttpException(404);
        }
        $response = new Response((string) file_get_contents($path));
        $response->headers['X-Content-Type-Options'] = 'nosniff';
        $response->headers['Cache-Control'] = 'private, max-age=86400';
        if ($row['kind'] === 'image') {
            $response->headers['Content-Type'] = 'image/webp';
            return $response;
        }
        // Jamais affiché dans le navigateur : toujours téléchargé, sous son nom d'origine.
        $name = (string) $row['original_name'];
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?? 'fichier';
        $response->headers['Content-Type'] = 'application/octet-stream';
        $response->headers['Content-Disposition'] = 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
        return $response;
    }

    /** $_FILES['files'] (champ multiple) → liste d'entrées une par fichier. @return list<array<string,mixed>> */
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

    /** @param array<string,mixed>|null $data @param array<string,mixed> $values */
    private function form(?array $data, array $values): Response
    {
        return $this->view('tasks/form', [
            'currentPath' => '/tasks', 'edit' => $data, 'values' => $values, 'projects' => $this->projectChoices($data),
            'people' => (new UserRepository($this->app->db()))->options(),
            'priorities' => TaskService::PRIORITIES,
        ]);
    }

    /** Mes projets ouverts, plus le projet actuel de la tâche s'il n'y figure pas. @return list<array<string,mixed>> */
    private function projectChoices(?array $data): array
    {
        $projects = $this->app->projects()->choicesFor((int) $this->user()['id']);
        $current = $data['task']['project_id'] ?? null;
        if ($current !== null && !in_array((int) $current, array_map('intval', array_column($projects, 'id')), true)) {
            $projects[] = ['id' => $current, 'name' => $data['task']['project_name'], 'code' => $data['task']['project_code'],
                'milestones' => $this->app->db()->fetchAll('SELECT id, title, due_date FROM project_milestones WHERE project_id = ? ORDER BY due_date, id', [$current])];
        }
        return $projects;
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone((string) $this->app->config('app.timezone'))))->format('Y-m-d');
    }
}
