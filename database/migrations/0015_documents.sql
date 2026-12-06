-- Lot 7 : documents (espaces, dossiers, fichiers versionnés, corbeille, envoi découpé, suivi).
CREATE TABLE doc_spaces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('company', 'department', 'project', 'custom') NOT NULL,
    name VARCHAR(150) NOT NULL,
    department_id INT UNSIGNED NULL,
    project_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_doc_spaces_department (department_id),
    UNIQUE KEY uq_doc_spaces_project (project_id),
    CONSTRAINT fk_doc_spaces_department FOREIGN KEY (department_id) REFERENCES departments (id),
    CONSTRAINT fk_doc_spaces_project FOREIGN KEY (project_id) REFERENCES projects (id),
    CONSTRAINT fk_doc_spaces_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_space_members (
    space_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role ENUM('read', 'write', 'manage') NOT NULL,
    PRIMARY KEY (space_id, user_id),
    KEY idx_doc_space_members_user (user_id),
    CONSTRAINT fk_doc_smembers_space FOREIGN KEY (space_id) REFERENCES doc_spaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_smembers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_folders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    space_id INT UNSIGNED NOT NULL,
    parent_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    deleted_by INT UNSIGNED NULL,
    trash_root TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_doc_folders_parent (space_id, parent_id),
    CONSTRAINT fk_doc_folders_space FOREIGN KEY (space_id) REFERENCES doc_spaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_folders_parent FOREIGN KEY (parent_id) REFERENCES doc_folders (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_folders_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_doc_folders_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    space_id INT UNSIGNED NOT NULL,
    folder_id INT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    description VARCHAR(500) NULL,
    current_version_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    deleted_by INT UNSIGNED NULL,
    trash_root TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_doc_files_folder (space_id, folder_id),
    KEY idx_doc_files_updated (updated_at),
    CONSTRAINT fk_doc_files_space FOREIGN KEY (space_id) REFERENCES doc_spaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_files_folder FOREIGN KEY (folder_id) REFERENCES doc_folders (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_files_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_doc_files_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    file_id INT UNSIGNED NOT NULL,
    number SMALLINT UNSIGNED NOT NULL,
    stored_path VARCHAR(120) NOT NULL,
    thumb_path VARCHAR(120) NULL,
    ext VARCHAR(8) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    size BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    note VARCHAR(255) NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_doc_versions_number (file_id, number),
    KEY idx_doc_versions_path (stored_path),
    CONSTRAINT fk_doc_versions_file FOREIGN KEY (file_id) REFERENCES doc_files (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_versions_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE doc_files ADD CONSTRAINT fk_doc_files_version FOREIGN KEY (current_version_id) REFERENCES doc_versions (id) ON DELETE SET NULL;

CREATE TABLE doc_uploads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    space_id INT UNSIGNED NOT NULL,
    folder_id INT UNSIGNED NULL,
    file_id INT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    size BIGINT UNSIGNED NOT NULL,
    received BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY idx_doc_uploads_created (created_at),
    CONSTRAINT fk_doc_uploads_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_uploads_space FOREIGN KEY (space_id) REFERENCES doc_spaces (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- folder_id = 0 : racine de l'espace.
CREATE TABLE doc_follows (
    space_id INT UNSIGNED NOT NULL,
    folder_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (space_id, folder_id, user_id),
    KEY idx_doc_follows_user (user_id),
    CONSTRAINT fk_doc_follows_space FOREIGN KEY (space_id) REFERENCES doc_spaces (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_follows_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    file_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    action VARCHAR(20) NOT NULL,
    detail VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    KEY idx_doc_history_file (file_id, id),
    CONSTRAINT fk_doc_history_file FOREIGN KEY (file_id) REFERENCES doc_files (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_history_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO doc_spaces (kind, name, created_at) VALUES ('company', 'Entreprise', UTC_TIMESTAMP());

INSERT INTO permissions (slug, module, description) VALUES
('documents.use', 'documents', 'Utiliser les documents'),
('documents.manage_company', 'documents', 'Gérer l''espace documentaire Entreprise');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug IN ('admin', 'directeur', 'chef_service', 'collaborateur') AND p.slug = 'documents.use')
   OR (r.slug IN ('admin', 'directeur') AND p.slug = 'documents.manage_company');
UPDATE modules SET is_enabled = 1 WHERE slug = 'documents';
