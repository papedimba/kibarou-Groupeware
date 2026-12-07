<?php

declare(strict_types=1);

namespace App\Modules\Meetings;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;

/** Pages des réunions : listes, réunion, ordre du jour, compte rendu, actions, registre des décisions. */
final class MeetingController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->str('tab') === 'past' ? 'past' : 'upcoming';
        $me = (int) $this->user()['id'];
        $upcoming = $this->app->meetings()->list($me, true);
        $todo = $this->minutesTodo($me, $this->app->meetings()->list($me, false));
        $todoOnly = $tab === 'past' && $request->str('minutes') === 'todo';
        return $this->view('meetings/index', ['currentPath' => '/meetings', 'tab' => $tab, 'calendar' => $this->app->events(), 'todoOnly' => $todoOnly,
            'meetings' => $tab === 'upcoming' ? $upcoming : ($todoOnly ? $todo : $this->app->meetings()->list($me, false)), 'counters' => $this->counters(count($upcoming), count($todo))]);
    }

    /**
     * Comptes rendus que je dois rédiger : réunions passées des 60 derniers jours dont je suis l'organisateur ou le secrétaire,
     * ni annulées ni diffusées (les plus anciennes, jamais rédigées, ne gonflent pas le compteur indéfiniment).
     * @param list<array<string,mixed>> $past @return list<array<string,mixed>>
     */
    private function minutesTodo(int $me, array $past): array
    {
        $since = gmdate('Y-m-d', time() - 60 * 86400);
        return array_values(array_filter($past, static fn ($m) => $m['status'] !== 'cancelled' && $m['minutes_status'] !== 'published'
            && ((int) $m['organizer_id'] === $me || (int) $m['secretary_id'] === $me) && (string) ($m['start_at'] ?? $m['start_date']) >= $since));
    }

    /** Compteurs du bandeau des réunions. @return list<array<string,mixed>> */
    private function counters(int $upcoming, int $todo): array
    {
        return [
            ['n' => $upcoming, 'label' => 'Réunions à venir', 'short' => 'À venir', 'url' => '/meetings', 'icon' => 'calendar-clock', 'tone' => 'sky'],
            ['n' => $todo, 'label' => 'Comptes rendus à rédiger', 'short' => 'Comptes rendus', 'url' => '/meetings?tab=past&minutes=todo', 'icon' => 'file-pen-line', 'tone' => 'orange'],
        ];
    }

    public function actions(Request $request): Response
    {
        return $this->redirect('/tasks?source=meeting'); // les actions de réunion sont des tâches (lot 6a)
    }

    public function decisions(Request $request): Response
    {
        $q = mb_substr($request->str('q'), 0, 100);
        return $this->view('meetings/decisions', ['currentPath' => '/meetings', 'tab' => 'decisions', 'q' => $q, 'calendar' => $this->app->events(),
            'decisions' => $this->app->meetings()->decisions((int) $this->user()['id'], $q),
            'counters' => $this->counters(count($this->app->meetings()->list((int) $this->user()['id'], true)),
                count($this->minutesTodo((int) $this->user()['id'], $this->app->meetings()->list((int) $this->user()['id'], false))))]);
    }

    public function prepare(Request $request): Response
    {
        $this->app->meetings()->prepare($this->user(), $this->id($request));
        return $this->redirect('/meetings/' . $this->id($request) . '/agenda', 'Réunion créée : préparez l\'ordre du jour.');
    }

    public function show(Request $request): Response
    {
        return $this->view('meetings/show', ['currentPath' => '/meetings', 'calendar' => $this->app->events()] + $this->app->meetings()->show($this->user(), $this->id($request)));
    }

    public function agendaForm(Request $request): Response
    {
        return $this->view('meetings/agenda', ['currentPath' => '/meetings'] + $this->app->meetings()->show($this->user(), $this->id($request)));
    }

    public function saveAgenda(Request $request): Response
    {
        $id = $this->id($request);
        $input = $request->post;
        $items = array_values(array_filter((array) ($input['items'] ?? []), 'is_array'));
        // Ordre choisi par le champ « N° » ; à égalité, l'ordre du formulaire.
        $keys = array_keys($items);
        usort($keys, static fn ($a, $b) => [(int) ($items[$a]['order'] ?? 0) ?: 999, $a] <=> [(int) ($items[$b]['order'] ?? 0) ?: 999, $b]);
        $input['items'] = array_map(static fn ($k) => $items[$k], $keys);
        try {
            $this->app->meetings()->saveAgenda($this->user(), $id, $input);
        } catch (ValidationException $e) {
            return $this->back("/meetings/$id/agenda", $e->errors, $request->post);
        }
        return $request->str('more') !== ''
            ? $this->redirect("/meetings/$id/agenda", 'Ordre du jour enregistré : des lignes vides ont été ajoutées.')
            : $this->redirect("/meetings/$id", 'Ordre du jour enregistré.');
    }

    public function secretary(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->meetings()->setSecretary($this->user(), $id, $request->int('secretary') ?: null);
        } catch (ValidationException $e) {
            return $this->back("/meetings/$id", $e->errors);
        }
        return $this->redirect("/meetings/$id", 'Secrétaire de séance enregistré.');
    }

    public function convene(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->app->meetings()->convene($this->user(), $id);
        } catch (ValidationException $e) {
            return $this->back("/meetings/$id", $e->errors);
        }
        return $this->redirect("/meetings/$id", 'Convocation envoyée aux participants.');
    }

    public function minutesForm(Request $request): Response
    {
        return $this->view('meetings/minutes', ['currentPath' => '/meetings'] + $this->app->meetings()->show($this->user(), $this->id($request)));
    }

    public function saveMinutes(Request $request): Response
    {
        $id = $this->id($request);
        $svc = $this->app->meetings();
        try {
            $svc->saveMinutes($this->user(), $id, $request->post);
            if ($request->str('publish') !== '') {
                $svc->publish($this->user(), $id, (int) $request->post['version'] + 1);
                return $this->redirect("/meetings/$id", 'Compte rendu diffusé aux participants.');
            }
        } catch (ValidationException $e) {
            return $this->back("/meetings/$id/minutes", $e->errors, $request->post);
        }
        return $this->redirect("/meetings/$id/minutes", 'Brouillon enregistré.');
    }

    public function reopen(Request $request): Response
    {
        $this->app->meetings()->reopen($this->user(), $this->id($request));
        return $this->redirect('/meetings/' . $this->id($request) . '/minutes', 'Compte rendu rouvert : il repasse en brouillon.');
    }

    public function actionDone(Request $request): Response
    {
        $done = $request->str('done') === '1';
        $eventId = $this->app->meetings()->setActionDone($this->user(), $this->id($request), $done);
        $from = $request->int('from'); // page de réunion d'où l'on vient (l'action peut venir d'une occurrence précédente)
        $back = $request->str('back') === 'meeting' ? '/meetings/' . ($from ?: $eventId) : '/tasks?source=meeting';
        return $this->redirect($back, $done ? 'Action marquée comme faite.' : 'Action rouverte.');
    }
}
