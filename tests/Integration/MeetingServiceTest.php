<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;

final class MeetingServiceTest extends IntegrationTestCase
{
    private int $org;
    private int $sec;
    private int $bob;
    private int $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->createUser('org@kibarou.test');
        $this->sec = $this->createUser('sec@kibarou.test');
        $this->bob = $this->createUser('bob@kibarou.test');
        $this->out = $this->createUser('out@kibarou.test');
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** Réunion commencée il y a une heure (compte rendu saisissable), préparée, avec un secrétaire. */
    private function meeting(string $start = '-1 hour', array $extra = []): int
    {
        $tz = $this->app->events()->timezone();
        $s = new \DateTimeImmutable($start, $tz);
        $id = $this->app->events()->create($this->u($this->org), $extra + ['title' => 'Point chantier', 'all_day' => '0',
            'start' => $s->format('Y-m-d H:i'), 'end' => $s->modify('+1 hour')->format('Y-m-d H:i'), 'location' => '', 'description' => '',
            'is_private' => '0', 'reminder' => '', 'participants' => [$this->sec, $this->bob], 'departments' => []]);
        $this->app->meetings()->prepare($this->u($this->org), $id);
        $this->app->meetings()->setSecretary($this->u($this->org), $id, $this->sec);
        return $id;
    }

    private function version(int $id): int
    {
        return (int) $this->app->db()->value('SELECT version FROM meetings WHERE event_id = ?', [$id]);
    }

    private function agenda(int $id, int $actor, array $titles): void
    {
        $this->app->meetings()->saveAgenda($this->u($actor), $id, ['items' => array_map(fn ($t) => ['title' => $t, 'duration' => '10', 'presenter' => ''], $titles), 'version' => $this->version($id)]);
    }

    private function items(int $id): array
    {
        return $this->app->db()->fetchAll('SELECT * FROM meeting_items WHERE event_id = ? ORDER BY position', [$id]);
    }

    private function notifs(int $user, string $type): int
    {
        return (int) $this->app->db()->value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ?', [$user, $type]);
    }

    private function minutes(int $id, int $actor, array $input): void
    {
        $this->app->meetings()->saveMinutes($this->u($actor), $id, $input + ['version' => $this->version($id)]);
    }

    private function assertStatus(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("HTTP $code attendu");
        } catch (HttpException $e) {
            $this->assertSame($code, $e->status);
        }
    }

    public function testOnlyOrganizerPreparesAndNonParticipantGets404(): void
    {
        $id = $this->app->events()->create($this->u($this->org), ['title' => 'R', 'all_day' => '0', 'start' => date('Y-m-d', strtotime('+1 day')) . ' 09:00',
            'end' => date('Y-m-d', strtotime('+1 day')) . ' 10:00', 'location' => '', 'description' => '', 'is_private' => '0', 'reminder' => '',
            'participants' => [$this->bob], 'departments' => []]);
        $this->assertStatus(403, fn () => $this->app->meetings()->prepare($this->u($this->bob), $id));
        $this->assertStatus(404, fn () => $this->app->meetings()->prepare($this->u($this->out), $id));
        $this->app->meetings()->prepare($this->u($this->org), $id);
        $this->app->meetings()->prepare($this->u($this->org), $id); // idempotent
        $this->assertStatus(404, fn () => $this->app->meetings()->show($this->u($this->out), $id));
        $this->assertSame($id, (int) $this->app->meetings()->show($this->u($this->bob), $id)['event']['id']);
    }

    public function testSecretaryWritesButCannotReopenOrDelegate(): void
    {
        $id = $this->meeting();
        $this->assertStatus(403, fn () => $this->agenda($id, $this->bob, ['X']));
        $this->agenda($id, $this->sec, ['Sécurité', 'Planning']);
        $this->assertSame(['Sécurité', 'Planning'], array_column($this->items($id), 'title'));
        $this->assertStatus(403, fn () => $this->app->meetings()->setSecretary($this->u($this->sec), $id, $this->bob));
        $this->app->meetings()->publish($this->u($this->sec), $id, $this->version($id));
        $this->assertStatus(403, fn () => $this->app->meetings()->reopen($this->u($this->sec), $id));
        $this->expectException(ValidationException::class);
        $this->app->meetings()->setSecretary($this->u($this->org), $id, $this->out); // pas participant
    }

    public function testAgendaKeepsNotesOfKeptItems(): void
    {
        $id = $this->meeting();
        $this->agenda($id, $this->org, ['A', 'B']);
        [$a, $b] = $this->items($id);
        $this->minutes($id, $this->org, ['notes' => [$a['id'] => 'notes A']]);
        $this->app->meetings()->saveAgenda($this->u($this->org), $id, ['version' => $this->version($id), 'items' => [
            ['id' => $b['id'], 'title' => 'B', 'duration' => '', 'presenter' => ''],
            ['id' => $a['id'], 'title' => 'A bis', 'duration' => '', 'presenter' => (string) $this->bob],
            ['title' => 'C', 'duration' => '', 'presenter' => ''],
        ]]);
        $items = $this->items($id);
        $this->assertSame(['B', 'A bis', 'C'], array_column($items, 'title'));
        $this->assertSame('notes A', $items[1]['notes']);
        $this->assertSame($this->bob, (int) $items[1]['presenter_id']);
    }

    public function testAgendaValidation(): void
    {
        $id = $this->meeting();
        foreach ([
            ['presenter' => (string) $this->out],
            ['title' => str_repeat('x', 201)],
            ['duration' => '-5'],
        ] as $bad) {
            try {
                $this->app->meetings()->saveAgenda($this->u($this->org), $id, ['version' => $this->version($id), 'items' => [$bad + ['title' => 'T', 'duration' => '', 'presenter' => '']]]);
                $this->fail('Validation attendue : ' . json_encode($bad));
            } catch (ValidationException) {
                $this->assertSame([], $this->items($id));
            }
        }
        $this->expectException(ValidationException::class);
        $this->agenda($id, $this->org, array_fill(0, 31, 'x'));
    }

    public function testConveneNotifiesNonDeclinedParticipants(): void
    {
        $id = $this->meeting('+1 day');
        try {
            $this->app->meetings()->convene($this->u($this->org), $id);
            $this->fail('Ordre du jour vide : convocation refusée');
        } catch (ValidationException) {
        }
        $this->agenda($id, $this->org, ['Point']);
        $this->app->events()->respond($this->u($this->bob), $id, 'no');
        $this->app->meetings()->convene($this->u($this->sec), $id);
        $this->assertSame(1, $this->notifs($this->org, 'meeting.convened'));
        $this->assertSame(0, $this->notifs($this->sec, 'meeting.convened'), 'pas à soi-même');
        $this->assertSame(0, $this->notifs($this->bob, 'meeting.convened'), 'pas à ceux qui ont décliné');
        $this->assertNotNull($this->app->db()->value('SELECT convened_at FROM meetings WHERE event_id = ?', [$id]));
    }

    public function testMinutesNotBeforeStartMinusOneHour(): void
    {
        $id = $this->meeting('+3 hours');
        $this->agenda($id, $this->org, ['A']);
        $this->expectException(ValidationException::class);
        $this->minutes($id, $this->org, ['notes' => [$this->items($id)[0]['id'] => 'trop tôt']]);
    }

    public function testMinutesSaveAndPublishFlow(): void
    {
        $id = $this->meeting();
        $this->agenda($id, $this->org, ['A']);
        $item = (int) $this->items($id)[0]['id'];
        $this->minutes($id, $this->sec, [
            'notes' => [$item => 'On a parlé du béton.'],
            'attendance' => [$this->org => 'present', $this->sec => 'present', $this->bob => 'excused'],
            'decisions' => [['item_id' => (string) $item, 'text' => 'Commander 20 m³'], ['item_id' => '', 'text' => '  ']],
            'actions' => [['item_id' => (string) $item, 'title' => 'Appeler le fournisseur', 'assignee' => (string) $this->bob, 'due' => date('Y-m-d', strtotime('+3 days'))]],
        ]);
        $db = $this->app->db();
        $this->assertSame('excused', $db->value('SELECT attendance FROM event_participants WHERE event_id = ? AND user_id = ?', [$id, $this->bob]));
        $this->assertSame(['Commander 20 m³'], array_column($db->fetchAll('SELECT text FROM meeting_decisions WHERE event_id = ?', [$id]), 'text'));
        $this->assertSame(0, $this->notifs($this->bob, 'task.assigned'), 'pas de notification pendant la rédaction');
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM tasks'), 'pas de tâche avant la diffusion');

        // Réenregistrement : l'action garde son identité.
        $action = $db->fetch('SELECT * FROM meeting_actions WHERE event_id = ?', [$id]);
        $this->minutes($id, $this->sec, ['actions' => [['id' => $action['id'], 'item_id' => '', 'title' => 'Appeler le fournisseur (béton)', 'assignee' => (string) $this->bob, 'due' => '']]]);
        $this->assertSame((int) $action['id'], (int) $db->value('SELECT id FROM meeting_actions WHERE event_id = ?', [$id]));

        $this->app->events()->respond($this->u($this->bob), $id, 'no');
        $this->app->meetings()->publish($this->u($this->sec), $id, $this->version($id));
        $this->assertSame(1, $this->notifs($this->org, 'meeting.minutes'));
        $this->assertSame(0, $this->notifs($this->sec, 'meeting.minutes'), 'pas à soi-même');
        $this->assertSame(0, $this->notifs($this->bob, 'meeting.minutes'), 'pas à ceux qui ont décliné');
        $this->assertSame(1, $this->notifs($this->bob, 'task.assigned'), 'mais son action, oui (devenue tâche)');
        $task = $db->fetch('SELECT * FROM tasks WHERE meeting_action_id = ?', [$action['id']]);
        $this->assertSame(['meeting', $id, $this->bob, 'Appeler le fournisseur (béton)'], [$task['source'], (int) $task['event_id'], (int) $task['assignee_id'], $task['title']]);

        // Verrouillé.
        $this->assertStatus(409, fn () => $this->minutes($id, $this->org, ['notes' => [$item => 'modifié']]));
        $this->assertStatus(409, fn () => $this->agenda($id, $this->org, ['Z']));

        // Réouverture puis rediffusion : seules les actions nouvelles sont notifiées.
        $this->app->meetings()->reopen($this->u($this->org), $id);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'meeting.minutes_reopened' AND entity_id = ?", [$id]));
        $this->minutes($id, $this->org, ['actions' => [
            ['id' => $action['id'], 'item_id' => '', 'title' => 'Appeler le fournisseur (béton)', 'assignee' => (string) $this->bob, 'due' => ''],
            ['item_id' => '', 'title' => 'Mettre à jour le planning', 'assignee' => (string) $this->bob, 'due' => ''],
        ]]);
        $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id));
        $this->assertSame(2, $this->notifs($this->bob, 'task.assigned'));
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM tasks WHERE event_id = ?', [$id]), 'pas de doublon à la rediffusion');

        // Réouverture : l'action retirée emporte sa tâche si personne n'y a touché ; sinon la tâche reste.
        $this->app->tasks()->comment($this->u($this->bob), (int) $task['id'], 'Appelé, en attente du devis', []);
        $this->app->meetings()->reopen($this->u($this->org), $id);
        $this->minutes($id, $this->org, ['actions' => []]);
        $this->assertSame([(int) $task['id']], array_map('intval', array_column($db->fetchAll('SELECT id FROM tasks WHERE event_id = ? AND deleted_at IS NULL', [$id]), 'id')));
        $this->assertSame(2, $this->notifs($this->sec, 'meeting.minutes') + $this->notifs($this->org, 'meeting.minutes'));
    }

    public function testStaleVersionRefused(): void
    {
        $id = $this->meeting();
        $this->agenda($id, $this->org, ['A']);
        $old = $this->version($id);
        $this->minutes($id, $this->sec, ['notes' => [$this->items($id)[0]['id'] => 'secrétaire']]);
        try {
            $this->app->meetings()->saveMinutes($this->u($this->org), $id, ['version' => $old, 'notes' => [$this->items($id)[0]['id'] => 'organisateur']]);
            $this->fail('Conflit attendu');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('modifiée entre-temps par Test Sec', $e->errors['version']);
        }
        $this->assertSame('secrétaire', $this->items($id)[0]['notes']);
    }

    public function testActionAssigneeMustBeParticipant(): void
    {
        $id = $this->meeting();
        $this->expectException(ValidationException::class);
        $this->minutes($id, $this->org, ['actions' => [['item_id' => '', 'title' => 'X', 'assignee' => (string) $this->out, 'due' => '']]]);
    }

    public function testActionStatusByAssigneeOrOrganizerEvenAfterPublication(): void
    {
        $id = $this->meeting();
        $this->minutes($id, $this->org, ['actions' => [
            ['item_id' => '', 'title' => 'En retard', 'assignee' => (string) $this->bob, 'due' => date('Y-m-d', strtotime('-2 days'))],
            ['item_id' => '', 'title' => 'Plus tard', 'assignee' => (string) $this->bob, 'due' => date('Y-m-d', strtotime('+9 days'))],
            ['item_id' => '', 'title' => 'Sans date', 'assignee' => (string) $this->bob, 'due' => ''],
        ]]);
        $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id));
        $mine = $this->app->tasks()->list($this->bob, 'mine', true);
        $this->assertSame(['En retard', 'Plus tard', 'Sans date'], array_column($mine, 'title'));
        $this->assertTrue((bool) $mine[0]['overdue']);
        $first = (int) $this->app->db()->value("SELECT id FROM meeting_actions WHERE event_id = ? AND title = 'En retard'", [$id]);
        $this->assertStatus(404, fn () => $this->app->meetings()->setActionDone($this->u($this->sec), $first, true));
        // « Fait » sur la réunion = tâche terminée, et inversement.
        $this->app->meetings()->setActionDone($this->u($this->bob), $first, true);
        $this->assertSame('done', $this->app->db()->value('SELECT status FROM tasks WHERE meeting_action_id = ?', [$first]));
        $this->assertSame(['Plus tard', 'Sans date', 'En retard'], array_column($this->app->tasks()->list($this->bob, 'mine', true), 'title'), 'terminée : en dernier');
        $this->app->meetings()->setActionDone($this->u($this->org), $first, false);
        $this->assertSame('open', $this->app->db()->value('SELECT status FROM meeting_actions WHERE id = ?', [$first]));
        $this->assertSame('todo', $this->app->db()->value('SELECT status FROM tasks WHERE meeting_action_id = ?', [$first]));
        $this->app->tasks()->setStatus($this->u($this->bob), (int) $this->app->db()->value('SELECT id FROM tasks WHERE meeting_action_id = ?', [$first]), 'done');
        $this->assertSame('done', $this->app->db()->value('SELECT status FROM meeting_actions WHERE id = ?', [$first]));
    }

    public function testTaskReassignedOutsideMeetingOrDeletedDoesNotBlockRepublish(): void
    {
        $id = $this->meeting();
        $long = str_repeat('Vérifier les coffrages ', 10) . 'fin'; // > 200 caractères : l'action garde son intitulé complet
        $this->minutes($id, $this->org, ['actions' => [
            ['item_id' => '', 'title' => 'Appeler le grutier', 'assignee' => (string) $this->bob, 'due' => ''],
            ['item_id' => '', 'title' => $long, 'assignee' => (string) $this->bob, 'due' => ''],
        ]]);
        $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id));
        $db = $this->app->db();
        [$a1, $a2] = array_map('intval', array_column($db->fetchAll('SELECT id FROM meeting_actions WHERE event_id = ? ORDER BY id', [$id]), 'id'));
        $t1 = (int) $db->value('SELECT id FROM tasks WHERE meeting_action_id = ?', [$a1]);
        $t2 = (int) $db->value('SELECT id FROM tasks WHERE meeting_action_id = ?', [$a2]);

        // Le créateur (organisateur, qui a diffusé) confie la 1re hors des participants et supprime la 2e.
        $this->app->tasks()->update($this->u($this->org), $t1, ['title' => 'Appeler le grutier', 'description' => '', 'assignee' => (string) $this->out, 'due' => '', 'priority' => 'normal', 'watchers' => []]);
        $this->assertSame($this->out, (int) $db->value('SELECT assignee_id FROM meeting_actions WHERE id = ?', [$a1]));
        $this->app->tasks()->update($this->u($this->org), $t2, ['title' => mb_substr($long, 0, 200), 'description' => '', 'assignee' => (string) $this->bob, 'due' => '2027-03-01', 'priority' => 'high', 'watchers' => []]);
        $this->assertSame($long, $db->value('SELECT title FROM meeting_actions WHERE id = ?', [$a2]), 'titre long de l\'action conservé');
        $this->app->tasks()->delete($this->u($this->org), $t2);

        // Réouverture : le formulaire reprend les actions telles quelles, l'enregistrement et la rediffusion passent.
        $this->app->meetings()->reopen($this->u($this->org), $id);
        $this->minutes($id, $this->org, ['actions' => [
            ['id' => (string) $a1, 'item_id' => '', 'title' => 'Appeler le grutier', 'assignee' => (string) $this->out, 'due' => ''],
            ['id' => (string) $a2, 'item_id' => '', 'title' => $long, 'assignee' => (string) $this->bob, 'due' => ''],
        ]]);
        $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id));
        $this->assertSame($this->out, (int) $db->value('SELECT assignee_id FROM tasks WHERE id = ?', [$t1]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM tasks WHERE meeting_action_id = ? AND deleted_at IS NULL', [$a2]), 'tâche supprimée non recréée');
        // Une action nouvelle confiée hors des participants reste refusée.
        $this->app->meetings()->reopen($this->u($this->org), $id);
        try {
            $this->minutes($id, $this->org, ['actions' => [['item_id' => '', 'title' => 'Nouvelle', 'assignee' => (string) $this->out, 'due' => '']]]);
            $this->fail('Responsable hors des participants refusé pour une nouvelle action');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('actions.0.assignee', $e->errors);
        }
    }

    public function testDecisionRegisterOnlyPublishedAndMine(): void
    {
        $id = $this->meeting();
        $this->minutes($id, $this->org, ['decisions' => [['item_id' => '', 'text' => 'Fermer le chantier le samedi']]]);
        $this->assertSame([], $this->app->meetings()->decisions($this->bob, ''), 'brouillon invisible');
        $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id));
        $this->assertCount(1, $this->app->meetings()->decisions($this->bob, 'samedi'));
        $this->assertSame([], $this->app->meetings()->decisions($this->bob, 'dimanche'));
        $this->assertSame([], $this->app->meetings()->decisions($this->out, ''));
        $this->assertSame([], $this->app->meetings()->decisions($this->bob, '%'), 'joker échappé');
    }

    public function testCancelledEventIsReadOnly(): void
    {
        $id = $this->meeting();
        $this->minutes($id, $this->org, ['actions' => [['item_id' => '', 'title' => 'X', 'assignee' => (string) $this->bob, 'due' => '']]]);
        $this->app->events()->cancel($this->u($this->org), $id);
        $this->assertStatus(409, fn () => $this->app->meetings()->reopen($this->u($this->org), $id));
        $this->assertStatus(409, fn () => $this->app->meetings()->setSecretary($this->u($this->org), $id, $this->bob));
        $this->assertStatus(409, fn () => $this->agenda($id, $this->org, ['A']));
        $this->assertStatus(409, fn () => $this->app->meetings()->convene($this->u($this->org), $id));
        $this->assertStatus(409, fn () => $this->app->meetings()->publish($this->u($this->org), $id, $this->version($id)));
        $action = (int) $this->app->db()->value('SELECT id FROM meeting_actions WHERE event_id = ?', [$id]);
        $this->app->meetings()->setActionDone($this->u($this->bob), $action, true);
        $this->assertSame('done', $this->app->db()->value('SELECT status FROM meeting_actions WHERE id = ?', [$action]));
    }

    public function testSeriesShowsOpenActionsOfPreviousOccurrences(): void
    {
        $tz = $this->app->events()->timezone();
        $s = (new \DateTimeImmutable('-8 days', $tz))->setTime(9, 0);
        $first = $this->app->events()->create($this->u($this->org), ['title' => 'Hebdo', 'all_day' => '0', 'start' => $s->format('Y-m-d H:i'),
            'end' => $s->format('Y-m-d') . ' 10:00', 'location' => '', 'description' => '', 'is_private' => '0', 'reminder' => '',
            'participants' => [$this->bob], 'departments' => [], 'repeat' => 'weekly', 'weekdays' => [(int) $s->format('N')],
            'until' => $s->modify('+20 days')->format('Y-m-d')]);
        $ids = array_map('intval', array_column($this->app->db()->fetchAll('SELECT id FROM events WHERE series_id = (SELECT series_id FROM events WHERE id = ?) ORDER BY start_at', [$first]), 'id'));
        $this->app->meetings()->prepare($this->u($this->org), $ids[0]);
        $this->app->meetings()->saveMinutes($this->u($this->org), $ids[0], ['version' => 1, 'actions' => [
            ['item_id' => '', 'title' => 'Ouverte', 'assignee' => (string) $this->bob, 'due' => ''],
            ['item_id' => '', 'title' => 'Faite', 'assignee' => (string) $this->bob, 'due' => ''],
        ]]);
        $done = (int) $this->app->db()->value("SELECT id FROM meeting_actions WHERE title = 'Faite'");
        $this->app->meetings()->setActionDone($this->u($this->bob), $done, true);
        $this->app->meetings()->prepare($this->u($this->org), $ids[1]);
        $this->assertSame([], $this->app->meetings()->show($this->u($this->bob), $ids[1])['previousActions'], 'brouillon de la séance précédente invisible');
        $this->app->meetings()->publish($this->u($this->org), $ids[0], 2);
        // Une personne invitée à la seule 2e séance ne voit pas les actions de la 1re.
        $this->app->db()->insert('event_participants', ['event_id' => $ids[1], 'user_id' => $this->out, 'response' => 'pending']);
        $this->assertSame([], $this->app->meetings()->show($this->u($this->out), $ids[1])['previousActions']);
        $this->assertSame(['Ouverte'], array_column($this->app->meetings()->show($this->u($this->bob), $ids[1])['previousActions'], 'title'));
        $this->assertSame([], $this->app->meetings()->show($this->u($this->bob), $ids[0])['previousActions']);
    }
}
