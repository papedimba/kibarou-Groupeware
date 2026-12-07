<?php

declare(strict_types=1);

namespace Tests\Integration;

/** Lot 13 : filtres et favoris de la messagerie, fiche contact, barre « Plus » du téléphone. */
final class MobileChatTest extends IntegrationTestCase
{
    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function testFiltersFavoritesAndContactCard(): void
    {
        $db = $this->app->db();
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('awa@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Awa', 'last_name' => 'Diarra', 'phone' => '+225 07 58 32 14 26']);
        $c = $this->createUser('c@kibarou.test');
        $direct = $this->app->chat()->directWith($this->u($b), $a);
        $this->app->chat()->send($this->u($b), $direct, 'Le dossier est prêt.');
        $this->app->chat()->createGroup($this->u($a), 'Équipe chantier', [$b, $c]);
        $db->run("INSERT INTO sessions (id, user_id, ip_address, data, created_at, last_activity_at) VALUES (?, ?, '10.0.0.9', '', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [str_repeat('b', 64), $b]);
        $this->login('a@kibarou.test', 'Motdepasse123');

        $all = $this->get('/chat')->body;
        $this->assertStringContainsString('Non lus<span class="kb-tab-n">(1)</span>', $all);
        $this->assertStringContainsString('kb-online-dot', $all, 'Awa est en ligne');
        $unread = $this->get('/chat', ['f' => 'unread'])->body;
        $this->assertStringContainsString('Awa Diarra', $unread);
        $this->assertStringNotContainsString(e('Équipe chantier'), $unread);
        $groups = $this->get('/chat', ['f' => 'groups'])->body;
        $this->assertStringContainsString(e('Équipe chantier'), $groups);
        $this->assertStringNotContainsString('>Awa Diarra<', $groups);
        $this->assertStringContainsString('Aucun favori', $this->get('/chat', ['f' => 'favorites'])->body);

        $this->assertRedirect($this->post("/chat/$direct/favorite", ['on' => '1', 'f' => 'unread']), "/chat/$direct?f=unread", 'le filtre est conservé');
        $fav = $this->get('/chat', ['f' => 'favorites'])->body;
        $this->assertStringContainsString('Awa Diarra', $fav);
        $this->assertStringContainsString('href="/chat/' . $direct . '?f=favorites"', $fav, 'le filtre suit la conversation choisie');
        $this->assertSame(0, (int) $db->value('SELECT favorite FROM conversation_members WHERE conversation_id = ? AND user_id = ?', [$direct, $b]), 'étoile propre à chaque membre');

        $conv = $this->get("/chat/$direct")->body;
        $this->assertStringNotContainsString('class="kb-tabbar"', $conv, 'pas d\'onglets dans une conversation ouverte');
        $this->assertStringContainsString('En ligne · Infos du contact', $conv);
        $this->assertStringContainsString('href="tel:+2250758321426"', $conv);
        $this->assertStringContainsString('mailto:awa@kibarou.test', $conv);
        $this->assertStringContainsString('aria-pressed="true" aria-label="Favori"', $conv);

        // Pas membre : ni étoile ni lecture.
        $other = $this->app->chat()->directWith($this->u($b), $c);
        $this->assertSame(404, $this->post("/chat/$other/favorite", ['on' => '1'])->status);
    }

    public function testMoreSheetFollowsPermissions(): void
    {
        $this->createUser('collab@kibarou.test');
        $this->login('collab@kibarou.test', 'Motdepasse123');
        $body = $this->get('/')->body;
        $this->assertStringContainsString('id="kb-more"', $body);
        $this->assertStringContainsString('>Plus</button>', $body);
        $this->assertStringNotContainsString('>Administration</a>', $body, 'administration réservée');
        $this->assertStringContainsString('class="kb-hero-search"', $body);
        $tasks = $this->get('/meetings')->body;
        $this->assertMatchesRegularExpression('#<button type="button" class="active"[^>]*data-bs-target="\#kb-more"#', $tasks, '« Plus » actif hors des quatre onglets');
    }
}
