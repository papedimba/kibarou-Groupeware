-- Lot 10 : double authentification facultative (application TOTP), sauvegardes de la base.
ALTER TABLE users
    ADD COLUMN totp_secret VARCHAR(255) NULL AFTER password_hash,
    ADD COLUMN totp_enabled_at DATETIME NULL AFTER totp_secret,
    ADD COLUMN totp_last_step BIGINT UNSIGNED NULL AFTER totp_enabled_at;

-- Codes de secours : 10 par personne, à usage unique, seule leur empreinte est gardée.
CREATE TABLE user_recovery_codes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    code_hash CHAR(64) NOT NULL,
    used_at DATETIME NULL,
    KEY idx_recovery_user (user_id),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- « Se souvenir de cet appareil 30 jours » : jeton du cookie, seule son empreinte est gardée.
CREATE TABLE trusted_devices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    label VARCHAR(120) NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_trusted_token (token_hash),
    KEY idx_trusted_user (user_id),
    CONSTRAINT fk_trusted_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sauvegardes : réservées au super administrateur (qui a implicitement toutes les permissions).
INSERT INTO permissions (slug, module, description) VALUES
('backups.manage', 'admin', 'Télécharger et lancer les sauvegardes de la base (super administrateur)');
