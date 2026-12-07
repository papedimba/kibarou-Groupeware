<?php

declare(strict_types=1);

namespace Tests\Integration;

final class GlobalSearchTest extends IntegrationTestCase
{
    /** @return array<string,mixed> */
    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function testSearchShowsOnlyWhatICanSee(): void
    {
        $a = $this->createUser('a@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Radier', 'last_name' => 'Personne']);
        $b = $this->createUser('b@kibarou.test');
        $c = $this->createUser('c@kibarou.test');
        $me = $this->createUser('moi@kibarou.test');
        // Message entre B et C (je ne suis pas membre), puis un message qui m'est adressé.
        $this->app->chat()->send($this->u($b), $this->app->chat()->directWith($this->u($b), $c), 'radier secret');
        $this->app->chat()->send($this->u($a), $this->app->chat()->directWith($this->u($a), $me), 'radier de la villa');
        // Tâche entre B et C : invisible ; tâche qui m'est confiée : visible.
        $this->app->tasks()->create($this->u($b), ['title' => 'Radier confidentiel', 'assignee' => (string) $c, 'priority' => 'normal']);
        $this->app->tasks()->create($this->u($a), ['title' => 'Radier à couler', 'assignee' => (string) $me, 'priority' => 'normal']);

        $this->login('moi@kibarou.test', 'Motdepasse123');
        $body = $this->get('/search', ['q' => 'radier'])->body;
        $this->assertStringContainsString('Radier Personne', $body, 'personne');
        $this->assertStringContainsString('<mark>radier</mark> de la villa', $body, 'mon message, surligné');
        $this->assertStringContainsString('Radier à couler', $body);
        $this->assertStringNotContainsString('secret', $body);
        $this->assertStringNotContainsString('Radier confidentiel', $body);
        $this->assertStringContainsString('Tapez au moins 2 caractères', $this->get('/search', ['q' => 'r'])->body);
        $this->assertStringContainsString('Aucun résultat', $this->get('/search', ['q' => '<script>zzz'])->body);
        $this->assertStringNotContainsString('<script>zzz', $this->get('/search', ['q' => '<script>zzz'])->body, 'échappé');
    }
}
