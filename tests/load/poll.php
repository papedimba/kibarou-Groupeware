<?php
// Test de charge du polling : N sessions interrogent /api/notifications en même temps (pire cas : toutes à la même seconde).
// Usage : php tests/load/poll.php http://127.0.0.1:8081 [sessions=50] [tours=10]
// Les sessions sont créées directement en base pour des comptes actifs (réutilisés en boucle), puis supprimées.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = App\Core\App::boot(dirname(__DIR__, 2));
$db = $app->db();
[$base, $n, $rounds] = [rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/'), (int) ($argv[2] ?? 50), (int) ($argv[3] ?? 10)];

$users = array_column($db->fetchAll("SELECT id FROM users WHERE status = 'active' AND deleted_at IS NULL AND must_change_password = 0"), 'id');
$tokens = [];
for ($i = 0; $i < $n; $i++) {
    $tokens[$i] = bin2hex(random_bytes(32));
    $db->insert('sessions', ['id' => hash('sha256', $tokens[$i]), 'user_id' => $users[$i % count($users)], 'ip_address' => '127.0.0.1',
        'user_agent' => 'load-test', 'data' => '{}', 'created_at' => now_utc(), 'last_activity_at' => now_utc()]);
}
$times = [];
$errors = 0;
try {
    for ($r = 0; $r < $rounds; $r++) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($tokens as $t) {
            $h = curl_init($base . '/api/notifications?since=0');
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => 'kb_session=' . $t, CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']]);
            curl_multi_add_handle($mh, $h);
            $handles[] = $h;
        }
        do {
            curl_multi_exec($mh, $running);
            curl_multi_select($mh);
        } while ($running > 0);
        foreach ($handles as $h) {
            $ok = curl_getinfo($h, CURLINFO_HTTP_CODE) === 200 && is_array(json_decode((string) curl_multi_getcontent($h), true));
            $errors += $ok ? 0 : 1;
            if (!$ok && $errors <= 3) {
                fwrite(STDERR, curl_getinfo($h, CURLINFO_HTTP_CODE) . " " . substr((string) curl_multi_getcontent($h), 0, 200) . "\n");
            }
            $times[] = curl_getinfo($h, CURLINFO_TOTAL_TIME) * 1000;
            curl_multi_remove_handle($mh, $h);
        }
        curl_multi_close($mh);
    }
} finally {
    $db->run("DELETE FROM sessions WHERE user_agent = 'load-test'");
}
sort($times);
$pct = static fn (float $p) => $times[(int) floor($p * (count($times) - 1))];
printf("%d sessions x %d tours = %d requêtes, %d erreur(s)\nmédiane %.0f ms, 95e centile %.0f ms, max %.0f ms\n",
    $n, $rounds, count($times), $errors, $pct(0.5), $pct(0.95), end($times));
exit($errors > 0 ? 1 : 0);
