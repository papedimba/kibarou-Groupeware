-- Lot 9 : demandes avec circuit de validation (workflows).
-- Un type de demande décrit son formulaire (fields) et ses étapes (steps) en JSON ; une demande en garde une copie (type_snapshot).
CREATE TABLE wf_types (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    icon VARCHAR(40) NOT NULL DEFAULT 'clipboard-list',
    description VARCHAR(255) NULL,
    is_leave TINYINT(1) NOT NULL DEFAULT 0,
    fields TEXT NOT NULL,
    steps TEXT NOT NULL,
    notify_user_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort SMALLINT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_wftypes_notify FOREIGN KEY (notify_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wf_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type_id INT UNSIGNED NULL,
    type_snapshot MEDIUMTEXT NOT NULL,
    requester_id INT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    data MEDIUMTEXT NOT NULL,
    status ENUM('pending', 'returned', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    current_step TINYINT UNSIGNED NULL,
    current_approver_id INT UNSIGNED NULL,
    step_since DATETIME NULL,
    reminded_at DATETIME NULL,
    decided_at DATETIME NULL,
    leave_from DATE NULL,
    leave_to DATE NULL,
    leave_applied TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_wfreq_requester (requester_id, status),
    KEY idx_wfreq_approver (current_approver_id, status),
    KEY idx_wfreq_status (status, step_since),
    CONSTRAINT fk_wfreq_type FOREIGN KEY (type_id) REFERENCES wf_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_wfreq_requester FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_wfreq_approver FOREIGN KEY (current_approver_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personnes qui ont accès à une demande en plus du demandeur et de la direction (validateurs, personne prévenue).
CREATE TABLE wf_participants (
    request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (request_id, user_id),
    KEY idx_wfpart_user (user_id),
    CONSTRAINT fk_wfpart_request FOREIGN KEY (request_id) REFERENCES wf_requests (id) ON DELETE CASCADE,
    CONSTRAINT fk_wfpart_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wf_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    action ENUM('submitted', 'approved', 'rejected', 'returned', 'resubmitted', 'cancelled', 'reassigned', 'skipped', 'reminded') NOT NULL,
    step TINYINT UNSIGNED NULL,
    comment TEXT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_wfevents_request (request_id, id),
    CONSTRAINT fk_wfevents_request FOREIGN KEY (request_id) REFERENCES wf_requests (id) ON DELETE CASCADE,
    CONSTRAINT fk_wfevents_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wf_attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(10) NOT NULL,
    kind ENUM('image', 'file') NOT NULL,
    original_name VARCHAR(160) NOT NULL,
    stored_path VARCHAR(120) NOT NULL,
    thumb_path VARCHAR(120) NULL,
    mime VARCHAR(100) NOT NULL,
    size INT UNSIGNED NOT NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_wfattach (request_id),
    CONSTRAINT fk_wfattach_request FOREIGN KEY (request_id) REFERENCES wf_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO wf_types (name, icon, description, is_leave, fields, steps, sort, created_at, updated_at) VALUES
('Congé / absence', 'plane', 'Congé annuel, maladie, événement familial ou autre absence.', 1,
 '[{"key":"f1","label":"Période","type":"period","required":true,"options":[]},{"key":"f2","label":"Motif","type":"choice","required":true,"options":["Congé annuel","Maladie","Événement familial","Autre"]},{"key":"f3","label":"Commentaire","type":"textarea","required":false,"options":[]},{"key":"f4","label":"Justificatif","type":"file","required":false,"options":[]}]',
 '[{"label":"Responsable du service","approver":"manager","user_id":null,"min_days":0},{"label":"Direction (au-delà de 5 jours ouvrés)","approver":"direction","user_id":null,"min_days":6}]',
 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Matériel / fourniture', 'package', 'Outillage, équipement de protection, fournitures de bureau ou de chantier.', 0,
 '[{"key":"f1","label":"Article","type":"text","required":true,"options":[]},{"key":"f2","label":"Quantité","type":"number","required":true,"options":[]},{"key":"f3","label":"Chantier ou usage","type":"text","required":false,"options":[]},{"key":"f4","label":"Urgence","type":"choice","required":true,"options":["Normale","Urgente"]},{"key":"f5","label":"Précisions","type":"textarea","required":false,"options":[]},{"key":"f6","label":"Devis ou photo","type":"file","required":false,"options":[]}]',
 '[{"label":"Responsable du service","approver":"manager","user_id":null,"min_days":0},{"label":"Direction","approver":"direction","user_id":null,"min_days":0}]',
 2, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Véhicule', 'car', 'Utilisation d''un véhicule de l''entreprise.', 0,
 '[{"key":"f1","label":"Période","type":"period","required":true,"options":[]},{"key":"f2","label":"Destination","type":"text","required":true,"options":[]},{"key":"f3","label":"Motif","type":"textarea","required":true,"options":[]},{"key":"f4","label":"Nombre de passagers","type":"number","required":false,"options":[]}]',
 '[{"label":"Responsable du service","approver":"manager","user_id":null,"min_days":0},{"label":"Direction","approver":"direction","user_id":null,"min_days":0}]',
 3, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
('Informatique', 'monitor', 'Nouveau matériel, panne, accès ou logiciel.', 0,
 '[{"key":"f1","label":"Objet","type":"choice","required":true,"options":["Nouveau matériel","Panne / réparation","Accès / compte","Logiciel","Autre"]},{"key":"f2","label":"Description","type":"textarea","required":true,"options":[]},{"key":"f3","label":"Urgence","type":"choice","required":true,"options":["Normale","Urgente"]},{"key":"f4","label":"Capture ou photo","type":"file","required":false,"options":[]}]',
 '[{"label":"Responsable du service","approver":"manager","user_id":null,"min_days":0}]',
 4, UTC_TIMESTAMP(), UTC_TIMESTAMP());

INSERT INTO permissions (slug, module, description) VALUES
('workflows.use', 'workflows', 'Faire des demandes et valider celles qui nous sont confiées'),
('workflows.oversee', 'workflows', 'Voir toutes les demandes, valider les étapes « direction », réattribuer'),
('workflows.manage', 'workflows', 'Gérer les types de demande');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug IN ('admin', 'directeur', 'chef_service', 'collaborateur') AND p.slug = 'workflows.use')
   OR (r.slug IN ('admin', 'directeur') AND p.slug = 'workflows.oversee')
   OR (r.slug = 'admin' AND p.slug = 'workflows.manage');
UPDATE modules SET is_enabled = 1 WHERE slug = 'workflows';
