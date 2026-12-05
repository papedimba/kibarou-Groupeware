-- Lot 5b : réunions (ordre du jour, compte rendu, décisions, actions) rattachées à un évènement du calendrier.
CREATE TABLE meetings (
    event_id INT UNSIGNED NOT NULL PRIMARY KEY,
    secretary_id INT UNSIGNED NULL,
    convened_at DATETIME NULL,
    minutes_status ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    published_by INT UNSIGNED NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_meetings_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_meetings_secretary FOREIGN KEY (secretary_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_meetings_publisher FOREIGN KEY (published_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_meetings_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    duration_minutes SMALLINT UNSIGNED NULL,
    presenter_id INT UNSIGNED NULL,
    notes TEXT NULL,
    KEY idx_items_meeting (event_id, position),
    CONSTRAINT fk_items_meeting FOREIGN KEY (event_id) REFERENCES meetings (event_id) ON DELETE CASCADE,
    CONSTRAINT fk_items_presenter FOREIGN KEY (presenter_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_decisions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NULL,
    text VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_decisions_meeting (event_id),
    CONSTRAINT fk_decisions_meeting FOREIGN KEY (event_id) REFERENCES meetings (event_id) ON DELETE CASCADE,
    CONSTRAINT fk_decisions_item FOREIGN KEY (item_id) REFERENCES meeting_items (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_actions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    assignee_id INT UNSIGNED NOT NULL,
    due_date DATE NULL,
    status ENUM('open', 'done') NOT NULL DEFAULT 'open',
    done_at DATETIME NULL,
    done_by INT UNSIGNED NULL,
    notified_at DATETIME NULL,
    task_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_actions_meeting (event_id),
    KEY idx_actions_assignee (assignee_id, status, due_date),
    CONSTRAINT fk_actions_meeting FOREIGN KEY (event_id) REFERENCES meetings (event_id) ON DELETE CASCADE,
    CONSTRAINT fk_actions_item FOREIGN KEY (item_id) REFERENCES meeting_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_actions_assignee FOREIGN KEY (assignee_id) REFERENCES users (id),
    CONSTRAINT fk_actions_done_by FOREIGN KEY (done_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_actions_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE event_participants ADD COLUMN attendance ENUM('present', 'absent', 'excused') NULL;

UPDATE modules SET is_enabled = 1 WHERE slug = 'meetings';
