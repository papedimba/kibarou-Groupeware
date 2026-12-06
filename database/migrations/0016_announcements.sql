-- Lot 8 : annonces (ciblage par service, publication différée, expiration, lecture et confirmation).
CREATE TABLE announcements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    important TINYINT(1) NOT NULL DEFAULT 0,
    pinned TINYINT(1) NOT NULL DEFAULT 0,
    audience ENUM('all', 'departments') NOT NULL DEFAULT 'all',
    status ENUM('draft', 'scheduled', 'published', 'withdrawn') NOT NULL DEFAULT 'draft',
    publish_at DATETIME NULL,
    published_at DATETIME NULL,
    expires_at DATETIME NULL,
    author_id INT UNSIGNED NULL,
    edited_at DATETIME NULL,
    reminded_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_announcements_status (status, publish_at),
    KEY idx_announcements_author (author_id),
    CONSTRAINT fk_announcements_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcement_departments (
    announcement_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (announcement_id, department_id),
    CONSTRAINT fk_adepts_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (id) ON DELETE CASCADE,
    CONSTRAINT fk_adepts_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcement_recipients (
    announcement_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    read_at DATETIME NULL,
    acknowledged_at DATETIME NULL,
    PRIMARY KEY (announcement_id, user_id),
    KEY idx_arecipients_user (user_id, read_at),
    CONSTRAINT fk_arecipients_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (id) ON DELETE CASCADE,
    CONSTRAINT fk_arecipients_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcement_attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    announcement_id INT UNSIGNED NOT NULL,
    kind ENUM('image', 'file') NOT NULL,
    original_name VARCHAR(160) NOT NULL,
    stored_path VARCHAR(120) NOT NULL,
    thumb_path VARCHAR(120) NULL,
    mime VARCHAR(100) NOT NULL,
    size INT UNSIGNED NOT NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_aattach (announcement_id),
    CONSTRAINT fk_aattach_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, module, description) VALUES
('announcements.view', 'announcements', 'Lire les annonces'),
('announcements.publish', 'announcements', 'Publier des annonces pour son service'),
('announcements.publish_all', 'announcements', 'Publier des annonces pour toute l''entreprise et suivre toutes les annonces');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug IN ('admin', 'directeur', 'chef_service', 'collaborateur') AND p.slug = 'announcements.view')
   OR (r.slug = 'chef_service' AND p.slug = 'announcements.publish')
   OR (r.slug IN ('admin', 'directeur') AND p.slug = 'announcements.publish_all');
UPDATE modules SET is_enabled = 1 WHERE slug = 'announcements';
