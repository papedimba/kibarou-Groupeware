<?php

declare(strict_types=1);

namespace App\Modules\Projects;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Users\UserRepository;

/** Pages des projets : liste, projet (vue d'ensemble, tâches, jalons), formulaire, jalons. */
final class ProjectController extends Controller
{
    private const TABS = ['overview' => 'Vue d\'ensemble', 'tasks' => 'Tâches', 'milestones' => 'Jalons'];

    public function index(Request $request): Response
    {
        $done = $request->str('tab') === 'done';
        $me = (int) $this->user()['id'];
        $today = (new \DateTimeImmutable('now', new \DateTimeZone((string) $this->app->config('app.timezone'))))->format('Y-m-d');
        $active = $this->app->projects()->list($me, false);
        // En retard : une tâche en retard ou un prochain jalon dépassé (comme sur la carte du projet).
        $isLate = static fn (array $p): bool => (int) $p['overdue_count'] > 0 || ($p['next_milestone'] && explode('|', (string) $p['next_milestone'], 2)[0] < $today);
        $late = !$done && $request->str('late') === '1';
        $projects = $done ? $this->app->projects()->list($me, true) : ($late ? array_values(array_filter($active, $isLate)) : $active);
        return $this->view('projects/index', ['currentPath' => '/projects', 'done' => $done, 'late' => $late,
            'projects' => $projects, 'canCreate' => $this->app->projects()->canCreate($this->user()), 'today' => $today,
            'counters' => [
                ['n' => count($active), 'label' => 'Projets en cours', 'short' => 'En cours', 'url' => '/projects', 'icon' => 'folder-kanban', 'tone' => 'teal'],
                ['n' => count(array_filter($active, $isLate)), 'label' => 'Projets en retard', 'short' => 'En retard', 'url' => '/projects?late=1', 'icon' => 'alarm-clock', 'tone' => 'red'],
            ]]);
    }

    public function newForm(Request $request): Response
    {
        if (!$this->app->projects()->canCreate($this->user())) {
            throw new HttpException(403, 'Votre rôle ne permet pas de créer un projet.');
        }
        return $this->form(null, ['status' => 'preparing', 'lead' => (string) $this->user()['id'], 'members' => []]);
    }

    public function create(Request $request): Response
    {
        try {
            $id = $this->app->projects()->create($this->user(), $request->post);
        } catch (ValidationException $e) {
            return $this->back('/projects/new', $e->errors, $request->post);
        }
        return $this->redirect('/projects/' . $id, 'Projet créé.');
    }

    public function show(Request $request): Response
    {
        $id = $this->id($request);
        $data = $this->app->projects()->show($this->user(), $id);
        $tab = isset(self::TABS[$request->str('tab')]) ? $request->str('tab') : 'overview';
        $extra = [];
        if ($tab === 'tasks') {
            $session = $this->app->session();
            if (in_array($request->str('view'), ['list', 'board'], true)) {
                $session->set('tasks_view', $request->str('view'));
            }
            $assignee = $request->int('assignee') ?: null;
            $milestone = $request->int('milestone') ?: null;
            $extra = ['mode' => (string) $session->get('tasks_view', 'list'), 'assignee' => $assignee, 'milestone' => $milestone,
                'tasks' => $this->app->tasks()->forProject($id, $assignee, $milestone)];
        } elseif ($tab === 'overview') {
            $extra = ['overdue' => array_values(array_filter($this->app->tasks()->forProject($id), static fn ($t) => (int) $t['overdue'] === 1))];
        }
        $docSpace = $this->app->rbac()->can($this->user(), 'documents.use') ? $this->app->documents()->projectSpaceId($this->user(), $id) : null;
        return $this->view('projects/show', $data + $extra + ['currentPath' => '/projects', 'tab' => $tab, 'tabs' => self::TABS, 'docSpace' => $docSpace]);
    }

    public function editForm(Request $request): Response
    {
        $data = $this->app->projects()->show($this->user(), $this->id($request));
        if (!$data['canChangeLead']) {
            throw new HttpException(403, 'Seul le chef de projet modifie le projet.');
        }
        $p = $data['project'];
        return $this->form($data, ['name' => $p['name'], 'code' => $p['code'], 'description' => $p['description'], 'client' => $p['client'], 'location' => $p['location'],
            'status' => $p['status'], 'lead' => (string) $p['lead_id'], 'start' => (string) $p['start_date'], 'end' => (string) $p['end_date'],
            'members' => array_column($data['members'], 'id')]);
    }

    public function update(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->projects()->update($this->user(), $id, $request->post);
        } catch (ValidationException $e) {
            return $this->back("/projects/$id/edit", $e->errors, $request->post);
        }
        return $this->redirect('/projects/' . $id, 'Projet enregistré.');
    }

    public function delete(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->projects()->delete($this->user(), $id);
        } catch (ValidationException $e) {
            return $this->redirect("/projects/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect('/projects', 'Projet supprimé.');
    }

    public function addMilestone(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->projects()->addMilestone($this->user(), $id, $request->post);
        } catch (ValidationException $e) {
            return $this->back("/projects/$id?tab=milestones", $e->errors, $request->post);
        }
        return $this->redirect("/projects/$id?tab=milestones", 'Jalon ajouté.');
    }

    public function updateMilestone(Request $request): Response
    {
        try {
            $pid = $this->app->projects()->updateMilestone($this->user(), $this->id($request), $request->post);
        } catch (ValidationException $e) {
            $pid = (int) $this->app->db()->value('SELECT project_id FROM project_milestones WHERE id = ?', [$this->id($request)]); // droits déjà vérifiés par le service
            return $this->redirect("/projects/$pid?tab=milestones", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/projects/$pid?tab=milestones", 'Jalon enregistré.');
    }

    public function milestoneReached(Request $request): Response
    {
        $reached = $request->str('reached') === '1';
        $pid = $this->app->projects()->setMilestoneReached($this->user(), $this->id($request), $reached);
        return $this->redirect("/projects/$pid?tab=milestones", $reached ? 'Jalon atteint.' : 'Jalon rouvert.');
    }

    public function deleteMilestone(Request $request): Response
    {
        $pid = $this->app->projects()->deleteMilestone($this->user(), $this->id($request));
        return $this->redirect("/projects/$pid?tab=milestones", 'Jalon supprimé.');
    }

    /** @param array<string,mixed>|null $data @param array<string,mixed> $values */
    private function form(?array $data, array $values): Response
    {
        return $this->view('projects/form', [
            'currentPath' => '/projects', 'edit' => $data, 'values' => $values,
            'people' => (new UserRepository($this->app->db()))->options(),
        ]);
    }
}
