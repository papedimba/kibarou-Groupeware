<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Database;
use App\Services\AppKey;

/**
 * Double authentification facultative : application d'authentification (TOTP RFC 6238 : SHA-1, 30 s, 6 chiffres,
 * tolérance d'un pas), 10 codes de secours à usage unique, appareils de confiance pendant 30 jours.
 * Le secret est chiffré avec la clé de l'application ; codes de secours et jetons d'appareil ne sont gardés que hachés.
 */
final class TwoFactorService
{
    public const DEVICE_COOKIE = 'kb_device';
    public const DEVICE_DAYS = 30;
    public const RECOVERY_COUNT = 10;
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private readonly Database $db, private readonly AppKey $key)
    {
    }

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function otpauthUri(string $secret, string $email): string
    {
        return 'otpauth://totp/' . rawurlencode('Kibarou:' . $email) . '?secret=' . $secret . '&issuer=Kibarou&algorithm=SHA1&digits=6&period=30';
    }

    /** Code à 6 chiffres pour un pas de 30 s (HOTP RFC 4226 sur le compteur de temps). */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::unbase32($secret), true);
        $o = ord($hash[19]) & 0x0f;
        $bin = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string) ($bin % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Pas accepté pour ce code (maintenant ±1), ou null. */
    public static function matchStep(string $secret, string $code, ?int $now = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $step = intdiv($now ?? time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $s) {
            if (hash_equals(self::code($secret, $s), $code)) {
                return $s;
            }
        }
        return null;
    }

    /**
     * Activation : le code saisi prouve que l'application est bien réglée. @param array<string,mixed> $user
     * @return list<string>|null codes de secours (affichés une seule fois), null si le code est faux
     */
    public function enable(array $user, string $secret, string $code): ?array
    {
        $step = self::matchStep($secret, $code);
        if ($step === null || $user['totp_enabled_at'] !== null) {
            return null;
        }
        $this->db->update('users', ['totp_secret' => base64_encode($this->key->encrypt($secret, 'totp')), 'totp_enabled_at' => now_utc(), 'totp_last_step' => $step], ['id' => $user['id']]);
        return $this->regenerateCodes((int) $user['id']);
    }

    /** Retire la double authentification, ses codes de secours et ses appareils de confiance. */
    public function disable(int $userId): void
    {
        $this->db->update('users', ['totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null], ['id' => $userId]);
        $this->db->run('DELETE FROM user_recovery_codes WHERE user_id = ?', [$userId]);
        $this->forgetDevices($userId);
    }

    /**
     * Vérifie un code de l'application (anti-rejeu) ou un code de secours (usage unique).
     * @param array<string,mixed> $user
     * @return string|null 'totp', 'recovery' ou null
     */
    public function verify(array $user, string $input): ?string
    {
        if ($user['totp_enabled_at'] === null || $user['totp_secret'] === null) {
            return null;
        }
        $step = self::matchStep($this->key->decrypt((string) base64_decode((string) $user['totp_secret']), 'totp'), $input);
        if ($step !== null) {
            // Un code déjà utilisé (ou plus ancien) est refusé, même s'il est encore dans sa fenêtre de validité.
            $ok = $this->db->run('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', [$step, $user['id'], $step])->rowCount() === 1;
            return $ok ? 'totp' : null;
        }
        $hash = hash('sha256', self::normalizeRecovery($input));
        $used = $this->db->run('UPDATE user_recovery_codes SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND code_hash = ? AND used_at IS NULL LIMIT 1', [$user['id'], $hash])->rowCount();
        return $used === 1 ? 'recovery' : null;
    }

    /** @return list<string> 10 nouveaux codes (les anciens ne fonctionnent plus) */
    public function regenerateCodes(int $userId): array
    {
        $codes = [];
        $this->db->transaction(function () use ($userId, &$codes) {
            $this->db->run('DELETE FROM user_recovery_codes WHERE user_id = ?', [$userId]);
            for ($i = 0; $i < self::RECOVERY_COUNT; $i++) {
                $raw = strtolower(substr(self::base32(random_bytes(7)), 0, 10));
                $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
                $this->db->insert('user_recovery_codes', ['user_id' => $userId, 'code_hash' => hash('sha256', $raw)]);
            }
        });
        return $codes;
    }

    public function remainingCodes(int $userId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL', [$userId]);
    }

    /** @return string jeton à poser dans le cookie (seule son empreinte est gardée) */
    public function trustDevice(int $userId, string $label): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->insert('trusted_devices', [
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'label' => mb_substr($label, 0, 120),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::DEVICE_DAYS * 86400),
            'created_at' => now_utc(),
        ]);
        return $token;
    }

    public function isTrusted(int $userId, ?string $token): bool
    {
        return $token !== null && preg_match('/^[a-f0-9]{64}$/', $token) === 1 && $this->db->value(
            'SELECT 1 FROM trusted_devices WHERE user_id = ? AND token_hash = ? AND expires_at > UTC_TIMESTAMP()',
            [$userId, hash('sha256', $token)],
        ) !== null;
    }

    public function trustedCount(int $userId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM trusted_devices WHERE user_id = ? AND expires_at > UTC_TIMESTAMP()', [$userId]);
    }

    public function forgetDevices(int $userId): int
    {
        return $this->db->run('DELETE FROM trusted_devices WHERE user_id = ?', [$userId])->rowCount();
    }

    /** Nettoyage (cron:run) : appareils expirés. */
    public function purgeExpired(): int
    {
        return $this->db->run('DELETE FROM trusted_devices WHERE expires_at <= UTC_TIMESTAMP()')->rowCount();
    }

    private static function normalizeRecovery(string $code): string
    {
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function unbase32(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($b32, '='))) as $c) {
            $i = strpos(self::B32, $c);
            if ($i === false) {
                throw new \InvalidArgumentException('Clé invalide.');
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
