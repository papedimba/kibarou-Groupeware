-- Lot 6a : tâches (suivi, commentaires, pièces jointes, historique) ; les actions de réunion deviennent des tâches.
CREATE TABLE tasks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    status ENUM('todo', 'doing', 'waiting', 'done') NOT NULL DEFAULT 'todo',
    priority ENUM('normal', 'high', 'urgent') NOT NULL DEFAULT 'normal',
    assignee_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    due_date DATE NULL,
    source ENUM('manual', 'meeting') NOT NULL DEFAULT 'manual',
    event_id INT UNSIGNED NULL,
    meeting_action_id INT UNSIGNED NULL,
    done_at DATETIME NULL,
    due_notified_on DATE NULL,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tasks_action (meeting_action_id),
    KEY idx_tasks_assignee (assignee_id, status, due_date),
    KEY idx_tasks_creator (created_by, status),
    KEY idx_tasks_due (status, due_date),
    CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users (id),
    CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE SET NULL,
    CONSTRAINT fk_tasks_action FOREIGN KEY (meeting_action_id) REFERENCES meeting_actions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_watchers (
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (task_id, user_id),
    KEY idx_watchers_user (user_id),
    CONSTRAINT fk_watchers_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE,
    CONSTRAINT fk_watchers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_comments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_comments_task (task_id, id),
    CONSTRAINT fk_comments_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE,
    CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task_id INT UNSIGNED NOT NULL,
    comment_id INT UNSIGNED NULL,
    uploader_id INT UNSIGNED NULL,
    kind ENUM('image', 'file') NOT NULL,
    original_name VARCHAR(160) NOT NULL,
    stored_path VARCHAR(120) NOT NULL,
    thumb_path VARCHAR(120) NULL,
    mime VARCHAR(100) NOT NULL,
    size INT UNSIGNED NOT NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_task_attachments (task_id, comment_id),
    CONSTRAINT fk_tattach_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE,
    CONSTRAINT fk_tattach_comment FOREIGN KEY (comment_id) REFERENCES task_comments (id) ON DELETE CASCADE,
    CONSTRAINT fk_tattach_uploader FOREIGN KEY (uploader_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    field VARCHAR(20) NOT NULL,
    old_value VARCHAR(255) NULL,
    new_value VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    KEY idx_history_task (task_id, id),
    CONSTRAINT fk_history_task FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, module, description) VALUES ('tasks.use', 'tasks', 'Utiliser les tâches');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.slug IN ('admin', 'directeur', 'chef_service', 'collaborateur') AND p.slug = 'tasks.use';
UPDATE modules SET is_enabled = 1 WHERE slug = 'tasks';

-- Actions de réunion déjà diffusées : elles deviennent des tâches (créateur = organisateur, qui les suit).
INSERT INTO tasks (title, status, priority, assignee_id, created_by, due_date, source, event_id, meeting_action_id, done_at, created_at, updated_at)
SELECT LEFT(a.title, 200), IF(a.status = 'done', 'done', 'todo'), 'normal', a.assignee_id, e.organizer_id, a.due_date, 'meeting', a.event_id, a.id, a.done_at, a.created_at, UTC_TIMESTAMP()
FROM meeting_actions a JOIN events e ON e.id = a.event_id
WHERE a.notified_at IS NOT NULL;
INSERT IGNORE INTO task_watchers (task_id, user_id)
SELECT t.id, t.created_by FROM tasks t WHERE t.source = 'meeting' AND t.created_by IS NOT NULL AND t.created_by <> t.assignee_id;
INSERT INTO task_history (task_id, user_id, field, old_value, new_value, created_at)
SELECT t.id, t.created_by, 'created', NULL, NULL, t.created_at FROM tasks t WHERE t.source = 'meeting';
