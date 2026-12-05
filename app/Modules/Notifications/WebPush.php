<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Web Push sans bibliothèque : identification VAPID (RFC 8292, JWT ES256), chiffrement du contenu
 * « aes128gcm » (RFC 8291 + RFC 8188), envois parallèles par curl_multi.
 * Le chiffrement est vérifié par le vecteur de test de la RFC 8291 (annexe A).
 */
final class WebPush
{
    /** En-tête DER SubjectPublicKeyInfo d'une clé publique P-256 non compressée (65 octets à la suite). */
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @var array<int,string> erreur réseau ou réponse du service push, par message, du dernier envoi (diagnostic) */
    public array $errors = [];

    public function __construct(
        private readonly string $publicKey,  // clé publique VAPID, 65 octets bruts en base64url
        private readonly string $privatePem, // clé privée VAPID au format PEM
        private readonly string $subject,    // « mailto:… » ou URL du site
    ) {
    }

    /** @return array{public:string,private:string} nouvelle paire VAPID (publique en base64url, privée en PEM) */
    public static function generateKeys(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            ?: throw new RuntimeException('Génération de clé EC impossible : ' . openssl_error_string());
        openssl_pkey_export($key, $pem);
        return ['public' => self::b64u(self::rawPublic($key)), 'private' => (string) $pem];
    }

    public function publicKey(): string
    {
        return $this->publicKey;
    }

    /**
     * Corps chiffré pour un abonné. $ephemeral et $salt ne servent qu'aux tests (vecteur de la RFC).
     * Un seul enregistrement de 4096 octets : le contenu envoyé reste court (titre et lien).
     */
    public static function encrypt(string $plaintext, string $uaPublicB64, string $authB64, ?OpenSSLAsymmetricKey $ephemeral = null, ?string $salt = null): string
    {
        $uaPublic = self::b64uDecode($uaPublicB64);
        $auth = self::b64uDecode($authB64);
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($auth) !== 16) {
            throw new RuntimeException('Clés d\'abonnement invalides.');
        }
        if (strlen($plaintext) > 3993) { // 4096 - 16 (tag) - 1 (délimiteur) - 86 (en-tête)
            throw new RuntimeException('Contenu trop long pour une notification.');
        }
        $ephemeral ??= openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            ?: throw new RuntimeException('Clé éphémère impossible.');
        $salt ??= random_bytes(16);
        $asPublic = self::rawPublic($ephemeral);
        $peer = openssl_pkey_get_public(self::pemFromRaw($uaPublic)) ?: throw new RuntimeException('Clé publique de l\'abonné invalide.');
        $ecdh = openssl_pkey_derive($peer, $ephemeral, 32) ?: throw new RuntimeException('Échange de clés impossible.');

        $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPublic . $asPublic, $auth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Chiffrement impossible.');
        }
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
    }

    /** En-tête Authorization VAPID pour l'origine de l'adresse d'envoi (valable 12 h). */
    public function authorization(string $endpoint, ?int $now = null): string
    {
        $parts = parse_url($endpoint);
        $aud = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $data = self::b64u('{"typ":"JWT","alg":"ES256"}') . '.'
            . self::b64u((string) json_encode(['aud' => $aud, 'exp' => ($now ?? time()) + 12 * 3600, 'sub' => $this->subject], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($data, $der, $this->privatePem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signature VAPID impossible.');
        }
        return 'vapid t=' . $data . '.' . self::b64u(self::derToRaw($der)) . ', k=' . $this->publicKey;
    }

    /**
     * Envoie en parallèle. Chaque message : endpoint, p256dh, auth, payload, ttl, urgency.
     * @param list<array{endpoint:string,p256dh:string,auth:string,payload:string,ttl:int,urgency:string}> $messages
     * @return list<int> code HTTP par message (0 = erreur réseau ou de chiffrement)
     */
    public function send(array $messages): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $statuses = array_fill(0, count($messages), 0);
        $this->errors = [];
        foreach ($messages as $i => $m) {
            try {
                $body = self::encrypt($m['payload'], $m['p256dh'], $m['auth']);
                $auth = $this->authorization($m['endpoint']);
                $h = curl_init($m['endpoint']);
                curl_setopt_array($h, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_HTTPHEADER => [
                        'Authorization: ' . $auth,
                        'Content-Encoding: aes128gcm',
                        'Content-Type: application/octet-stream',
                        'TTL: ' . $m['ttl'],
                        'Urgency: ' . $m['urgency'],
                    ],
                ]);
            } catch (\Throwable $e) {
                $this->errors[$i] = $e->getMessage();
                continue; // un abonnement défectueux ne bloque pas les autres
            }
            curl_multi_add_handle($multi, $h);
            $handles[$i] = $h;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && $status === CURLM_OK);
        foreach ($handles as $i => $h) {
            $statuses[$i] = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
            $this->errors[$i] = curl_error($h) ?: ($statuses[$i] >= 300 ? mb_substr(trim((string) curl_multi_getcontent($h)), 0, 200) : '');
            curl_multi_remove_handle($multi, $h);
            curl_close($h);
        }
        curl_multi_close($multi);
        return $statuses;
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }

    private static function rawPublic(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'] ?? throw new RuntimeException('Clé EC attendue.');
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function pemFromRaw(string $raw): string
    {
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin(self::P256_SPKI_PREFIX) . $raw), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /** Signature ECDSA DER (SEQUENCE de deux INTEGER) → R||S de 64 octets attendus par JWS. */
    private static function derToRaw(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $out = '';
        for ($n = 0; $n < 2; $n++) {
            $len = ord($der[$offset + 1]);
            $int = ltrim(substr($der, $offset + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $len;
        }
        return $out;
    }
}
