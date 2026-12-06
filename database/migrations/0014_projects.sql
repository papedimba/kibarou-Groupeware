-- Lot 6b : projets (membres, jalons, journal) ; les tâches s'y rattachent.
CREATE TABLE projects (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(30) NULL,
    description TEXT NULL,
    client VARCHAR(150) NULL,
    location VARCHAR(150) NULL,
    status ENUM('preparing', 'active', 'paused', 'done') NOT NULL DEFAULT 'preparing',
    lead_id INT UNSIGNED NOT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    created_by INT UNSIGNED NULL,
    done_at DATETIME NULL,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_projects_code (code),
    KEY idx_projects_status (status),
    CONSTRAINT fk_projects_lead FOREIGN KEY (lead_id) REFERENCES users (id),
    CONSTRAINT fk_projects_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_members (
    project_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    added_by INT UNSIGNED NULL,
    added_at DATETIME NOT NULL,
    PRIMARY KEY (project_id, user_id),
    KEY idx_pmembers_user (user_id),
    CONSTRAINT fk_pmembers_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
    CONSTRAINT fk_pmembers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_pmembers_by FOREIGN KEY (added_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_milestones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    due_date DATE NOT NULL,
    reached_at DATETIME NULL,
    reminded_on DATE NULL,
    created_at DATETIME NOT NULL,
    KEY idx_milestones_project (project_id, due_date),
    KEY idx_milestones_due (reached_at, due_date),
    CONSTRAINT fk_milestones_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    field VARCHAR(20) NOT NULL,
    old_value VARCHAR(255) NULL,
    new_value VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    KEY idx_phistory_project (project_id, id),
    CONSTRAINT fk_phistory_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
    CONSTRAINT fk_phistory_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tasks
    ADD COLUMN project_id INT UNSIGNED NULL AFTER meeting_action_id,
    ADD COLUMN milestone_id INT UNSIGNED NULL AFTER project_id,
    ADD KEY idx_tasks_project (project_id, status),
    ADD CONSTRAINT fk_tasks_project FOREIGN KEY (project_id) REFERENCES projects (id),
    ADD CONSTRAINT fk_tasks_milestone FOREIGN KEY (milestone_id) REFERENCES project_milestones (id) ON DELETE SET NULL;

INSERT INTO permissions (slug, module, description) VALUES
('projects.create', 'projects', 'Créer des projets'),
('projects.view_all', 'projects', 'Consulter tous les projets et leurs tâches');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE (r.slug IN ('admin', 'directeur', 'chef_service') AND p.slug = 'projects.create')
   OR (r.slug IN ('admin', 'directeur') AND p.slug = 'projects.view_all');
UPDATE modules SET is_enabled = 1 WHERE slug = 'projects';
