<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Clé secrète de l'application (sauvegardes chiffrées, secrets de double authentification).
 * APP_KEY dans .env si présente (64 caractères hexadécimaux), sinon storage/private/app.key créé au premier besoin.
 * Sans cette clé, une sauvegarde ne peut pas être relue : à copier hors du serveur (voir docs/DEPLOYMENT.md).
 */
final class AppKey
{
    public function __construct(private readonly string $privateDir, private readonly string $envKey = '')
    {
    }

    /** Sous-clé de 32 octets propre à un usage (« backup », « totp »). */
    public function derive(string $purpose): string
    {
        return hash_hmac('sha256', 'kb-' . $purpose, $this->master(), true);
    }

    public function master(): string
    {
        if (preg_match('/^[a-f0-9]{64}$/i', $this->envKey)) {
            return (string) hex2bin($this->envKey);
        }
        $file = $this->privateDir . '/app.key';
        if (!is_file($file)) {
            if (!is_dir($this->privateDir)) {
                mkdir($this->privateDir, 0750, true);
            }
            // x : jamais d'écrasement si deux processus créent la clé en même temps.
            $h = @fopen($file, 'x');
            if ($h !== false) {
                fwrite($h, bin2hex(random_bytes(32)));
                fclose($h);
                @chmod($file, 0600);
            }
        }
        $hex = trim((string) file_get_contents($file));
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            throw new \RuntimeException('Clé de l\'application illisible (storage/private/app.key).');
        }
        return (string) hex2bin($hex);
    }

    /** Chiffrement AES-256-GCM : « KB1 » + nonce (12) + étiquette (16) + données. */
    public function encrypt(string $plain, string $purpose): string
    {
        $nonce = random_bytes(12);
        $box = openssl_encrypt($plain, 'aes-256-gcm', $this->derive($purpose), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($box === false) {
            throw new \RuntimeException('Chiffrement impossible.');
        }
        return 'KB1' . $nonce . $tag . $box;
    }

    public function decrypt(string $data, string $purpose): string
    {
        if (strlen($data) < 31 || !str_starts_with($data, 'KB1')) {
            throw new \RuntimeException('Données chiffrées illisibles.');
        }
        $plain = openssl_decrypt(substr($data, 31), 'aes-256-gcm', $this->derive($purpose), OPENSSL_RAW_DATA, substr($data, 3, 12), substr($data, 15, 16));
        if ($plain === false) {
            throw new \RuntimeException('Déchiffrement impossible : mauvaise clé ou fichier abîmé.');
        }
        return $plain;
    }
}
