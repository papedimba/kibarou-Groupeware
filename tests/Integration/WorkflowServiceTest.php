<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Workflows\WorkflowService;

final class WorkflowServiceTest extends IntegrationTestCase
{
    private WorkflowService $wf;
    private int $travaux;
    private int $chantier;
    private int $chef;
    private int $sousChef;
    private int $ouvrier;
    private int $dir;
    private int $autre;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->app->db();
        $this->wf = $this->app->workflows();
        $dep = fn (string $n, ?int $parent = null) => $db->insert('departments', ['name' => $n, 'parent_id' => $parent, 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $this->travaux = $dep('Travaux');
        $this->chantier = $dep('Chantier Sotuba', $this->travaux);
        $this->chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $this->travaux]);
        $this->sousChef = $this->createUser('souschef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $this->chantier]);
        $this->ouvrier = $this->createUser('ouvrier@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $this->chantier]);
        $this->autre = $this->createUser('autre@kibarou.test', ['collaborateur']);
        $this->dir = $this->createUser('dir@kibarou.test', ['directeur']);
        $db->update('departments', ['manager_user_id' => $this->chef], ['id' => $this->travaux]);
        $db->update('departments', ['manager_user_id' => $this->sousChef], ['id' => $this->chantier]);
        // Les administrateurs de la base de test ne doivent pas brouiller « la direction ».
        $db->run("UPDATE users SET status = 'disabled' WHERE id NOT IN (?, ?, ?, ?, ?)", [$this->chef, $this->sousChef, $this->ouvrier, $this->autre, $this->dir]);
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function typeId(string $name): int
    {
        return (int) $this->app->db()->value('SELECT id FROM wf_types WHERE name = ?', [$name]);
    }

    private function leave(int $user, string $from, string $to): int
    {
        return $this->wf->submit($this->u($user), $this->typeId('Congé / absence'), ['f' => ['f1' => ['from' => $from, 'to' => $to], 'f2' => 'Congé annuel']], []);
    }

    private function req(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM wf_requests WHERE id = ?', [$id]);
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

    private function notified(string $type): array
    {
        return array_map('intval', array_column($this->app->db()->fetchAll('SELECT user_id FROM notifications WHERE type = ? ORDER BY id', [$type]), 'user_id'));
    }

    private function day(string $modify): string
    {
        return (new \DateTimeImmutable($modify, new \DateTimeZone('Africa/Bamako')))->format('Y-m-d');
    }

    public function testCircuitApproversAndDecisions(): void
    {
        // Congé court (≤ 5 jours ouvrés) : seulement le responsable du sous-service ; l'étape direction est sautée.
        $from = $this->day('next monday');
        $id = $this->leave($this->ouvrier, $from, $this->day('next monday +2 days'));
        $r = $this->req($id);
        $this->assertSame('pending', $r['status']);
        $this->assertSame($this->sousChef, (int) $r['current_approver_id']);
        $this->assertSame([$this->sousChef], $this->notified('workflow.to_approve'));
        $this->assertStringStartsWith('Congé / absence — du ', $r['title']);

        // Lecture : demandeur, validateur, direction ; 404 pour les autres. Décision : seulement le validateur.
        $this->assertStatus(404, fn () => $this->wf->show($this->u($this->autre), $id));
        $this->assertTrue($this->wf->show($this->u($this->sousChef), $id)['canDecide']);
        $this->assertFalse($this->wf->show($this->u($this->dir), $id)['canDecide']);
        $this->assertStatus(403, fn () => $this->wf->decide($this->u($this->dir), $id, 'approve', '', 0));
        $this->assertSame(1, $this->wf->todoCount($this->u($this->sousChef)));

        // Refus et renvoi demandent un commentaire ; renvoi puis reprise à la même étape.
        try {
            $this->wf->decide($this->u($this->sousChef), $id, 'reject', ' ', 0);
            $this->fail('commentaire obligatoire');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('comment', $e->errors);
        }
        $this->wf->decide($this->u($this->sousChef), $id, 'return', 'Précisez le motif.', 0);
        $this->assertSame('returned', $this->req($id)['status']);
        $this->assertStatus(404, fn () => $this->wf->resubmit($this->u($this->autre), $id, [], []));
        $this->wf->resubmit($this->u($this->ouvrier), $id, ['f' => ['f1' => ['from' => $from, 'to' => $from], 'f2' => 'Autre', 'f3' => 'Mariage']], []);
        $this->assertSame(['pending', 0], [$this->req($id)['status'], (int) $this->req($id)['current_step']]);

        // Décision unique : la seconde (même étape) est refusée.
        $this->wf->decide($this->u($this->sousChef), $id, 'approve', '', 0);
        try {
            $this->wf->decide($this->u($this->sousChef), $id, 'approve', '', 0);
            $this->fail('décision en double');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors);
        }
        $this->assertSame('approved', $this->req($id)['status']);
        $this->assertContains('skipped', array_column($this->app->db()->fetchAll('SELECT action FROM wf_events WHERE request_id = ?', [$id]), 'action'));
        $this->assertContains($this->ouvrier, $this->notified('workflow.decided'));

        // Congé à venir approuvé : annulable ; pas encore de statut dans l'annuaire.
        $this->assertTrue($this->wf->show($this->u($this->ouvrier), $id)['canCancel']);
        $this->wf->cancel($this->u($this->ouvrier), $id);
        $this->assertSame('cancelled', $this->req($id)['status']);

        // Congé long : responsable puis direction ; un responsable n'est jamais son propre validateur (remonte au parent).
        $long = $this->leave($this->sousChef, $from, $this->day('next monday +9 days'));
        $this->assertSame($this->chef, (int) $this->req($long)['current_approver_id']);
        $this->wf->decide($this->u($this->chef), $long, 'approve', 'OK', 0);
        $r = $this->req($long);
        $this->assertSame([1, null], [(int) $r['current_step'], $r['current_approver_id']], 'étape direction');
        $this->assertSame(1, $this->wf->todoCount($this->u($this->dir)));
        // La direction réattribue, puis la personne désignée refuse.
        $this->wf->reassign($this->u($this->dir), $long, $this->autre, '');
        $this->assertStatus(403, fn () => $this->wf->decide($this->u($this->dir), $long, 'approve', '', 1));
        $this->wf->decide($this->u($this->autre), $long, 'reject', 'Période chargée.', 1);
        $this->assertSame('rejected', $this->req($long)['status']);
        $this->assertSame(3, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action IN ('workflow.approved', 'workflow.reassigned', 'workflow.rejected') AND entity_id = ?", [$long]));

        // Le directeur qui demande : l'étape « direction » sans autre directeur actif est sautée, jamais validée par lui-même.
        $self = $this->wf->submit($this->u($this->dir), $this->typeId('Informatique'), ['f' => ['f1' => 'Logiciel', 'f2' => 'Licence', 'f3' => 'Normale']], []);
        $this->assertSame('approved', $this->req($self)['status'], 'aucun validateur disponible');
    }

    public function testSnapshotLeavePresenceRemindersAndForm(): void
    {
        $db = $this->app->db();
        // Formulaire contrôlé : champs obligatoires, dates impossibles, choix hors liste.
        try {
            $this->wf->submit($this->u($this->ouvrier), $this->typeId('Congé / absence'), ['f' => ['f1' => ['from' => '2026-02-30', 'to' => '2026-03-02'], 'f2' => 'Vacances']], []);
            $this->fail('formulaire invalide');
        } catch (ValidationException $e) {
            $this->assertSame(['f1', 'f2'], array_keys($e->errors));
        }

        // Type modifié après dépôt : la demande garde son circuit.
        $today = $this->day('now');
        $id = $this->leave($this->ouvrier, $today, $this->day('+1 day'));
        $type = $this->wf->type($this->typeId('Congé / absence'));
        $this->wf->saveType($this->u($this->createUser('adm@kibarou.test', ['admin'])), $type['id'], ['name' => $type['name'], 'icon' => 'plane', 'is_leave' => '1', 'is_active' => '1',
            'fields' => $type['fields'], 'steps' => [['label' => 'Direction seule', 'approver' => 'direction', 'min_days' => 0]]]);
        $this->assertSame('Direction seule', $this->wf->type($type['id'])['steps'][0]['label']);
        $this->assertSame($this->sousChef, (int) $this->req($id)['current_approver_id']);
        $this->assertStatus(403, fn () => $this->wf->saveType($this->u($this->dir), $type['id'], []));

        // Congé en cours approuvé : statut « Congé » dans l'annuaire jusqu'à la fin, une seule fois.
        $this->wf->decide($this->u($this->sousChef), $id, 'approve', '', 0);
        $p = $db->fetch('SELECT * FROM user_presence WHERE user_id = ?', [$this->ouvrier]);
        $this->assertSame(['leave', $this->day('+1 day')], [$p['status'], $p['until_date']]);
        $this->assertSame(0, $this->wf->runScheduled()['leaves']);
        $this->assertFalse($this->wf->show($this->u($this->ouvrier), $id)['canCancel'], 'congé commencé');

        // Congé futur approuvé : posé par cron:run le premier jour ; annulé avant, rien n'est posé.
        $later = $this->leave($this->autre, $this->day('+3 days'), $this->day('+4 days'));
        $this->assertNull($this->req($later)['current_approver_id'], 'sans service : la direction');
        $this->wf->decide($this->u($this->dir), $later, 'approve', '', 0);
        $this->assertSame('approved', $this->req($later)['status']);
        $this->assertNull($db->fetch('SELECT * FROM user_presence WHERE user_id = ?', [$this->autre]));
        $this->wf->cancel($this->u($this->autre), $later);
        $db->run('UPDATE wf_requests SET leave_from = ?, status = ? WHERE id = ?', [$today, 'approved', $later]);
        $this->assertSame(1, $this->wf->runScheduled()['leaves'], 'premier jour du congé');
        $this->assertSame('leave', $db->value('SELECT status FROM user_presence WHERE user_id = ?', [$this->autre]));
    }

    public function testRemindersAfterTwoWorkdaysAndAttachments(): void
    {
        $db = $this->app->db();
        $tmp = tempnam(sys_get_temp_dir(), 'kbw');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $id = $this->wf->submit($this->u($this->ouvrier), $this->typeId('Matériel / fourniture'),
            ['f' => ['f1' => 'Casques', 'f2' => '12', 'f4' => 'Urgente']], ['f6' => [['name' => 'devis.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 40]]]);
        $file = (int) $db->value('SELECT id FROM wf_attachments WHERE request_id = ?', [$id]);
        $this->assertSame('devis.pdf', $this->wf->attachment($this->u($this->sousChef), $file)['original_name']);
        $this->assertStatus(404, fn () => $this->wf->attachment($this->u($this->autre), $file));

        // Pas de relance avant 2 jours ouvrés ; ensuite une seule par jour.
        $this->assertSame(0, $this->wf->runScheduled()['reminded']);
        $db->run('UPDATE wf_requests SET step_since = UTC_TIMESTAMP() - INTERVAL 7 DAY WHERE id = ?', [$id]);
        $weekday = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Bamako')))->format('N') <= 5;
        $this->assertSame($weekday ? 1 : 0, $this->wf->runScheduled()['reminded'], 'relance les jours ouvrés seulement');
        $this->assertSame(0, $this->wf->runScheduled()['reminded'], 'une par jour');
        if ($weekday) {
            $this->assertSame([$this->sousChef], $this->notified('workflow.reminder'));
        }

        // Annulation par le demandeur : le validateur est prévenu.
        $this->wf->cancel($this->u($this->ouvrier), $id);
        $this->assertContains($this->sousChef, $this->notified('workflow.decided'));
        $this->assertStatus(403, fn () => $this->wf->cancel($this->u($this->ouvrier), $id));
    }

    public function testReviewFixes(): void
    {
        $db = $this->app->db();
        $it = $this->typeId('Informatique');
        $input = ['f' => ['f1' => 'Logiciel', 'f2' => 'Licence', 'f3' => 'Normale']];

        // Champ falsifié (tableau) : traité comme vide, pas d'erreur PHP.
        try {
            $this->wf->submit($this->u($this->ouvrier), $it, ['f' => ['f1' => 'Logiciel', 'f2' => ['x'], 'f3' => 'Normale']], []);
            $this->fail('champ falsifié');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('f2', $e->errors);
        }

        // Le directeur responsable du service ne valide pas deux fois : l'étape « direction » suivante est sautée.
        $db->update('departments', ['manager_user_id' => $this->dir], ['id' => $this->travaux]);
        $twice = $this->wf->submit($this->u($this->sousChef), $this->typeId('Matériel / fourniture'), ['f' => ['f1' => 'Gants', 'f2' => '5', 'f4' => 'Normale']], []);
        $this->assertSame($this->dir, (int) $this->req($twice)['current_approver_id']);
        $this->wf->decide($this->u($this->dir), $twice, 'approve', '', 0);
        $this->assertSame('approved', $this->req($twice)['status']);

        // Validateur désactivé : la direction voit la demande et peut décider (plus de demande bloquée).
        $stuck = $this->wf->submit($this->u($this->ouvrier), $it, $input, []);
        $this->assertSame($this->sousChef, (int) $this->req($stuck)['current_approver_id']);
        $db->update('users', ['status' => 'disabled'], ['id' => $this->sousChef]);
        $this->assertSame(1, $this->wf->todoCount($this->u($this->dir)));
        $this->assertTrue($this->wf->show($this->u($this->dir), $stuck)['canDecide']);
        $this->wf->decide($this->u($this->dir), $stuck, 'approve', '', 0);
        $this->assertSame('approved', $this->req($stuck)['status']);

        // Un congé approuvé ne raccourcit pas un congé déjà posé plus long.
        $until = $this->day('+10 days');
        $db->run("REPLACE INTO user_presence (user_id, status, start_date, until_date, updated_at) VALUES (?, 'leave', ?, ?, UTC_TIMESTAMP())", [$this->ouvrier, $this->day('now'), $until]);
        $short = $this->leave($this->ouvrier, $this->day('now'), $this->day('+1 day'));
        $this->wf->decide($this->u($this->dir), $short, 'approve', '', 0);
        $this->assertSame($until, $db->value('SELECT until_date FROM user_presence WHERE user_id = ?', [$this->ouvrier]));
    }
}
