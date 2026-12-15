-- ПР 18. Сохраняем карточки ПР 17 при обновлении статусов.
CREATE TABLE bugs_new (
    bug_id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(project_id),
    author_id INTEGER NOT NULL REFERENCES users(user_id),
    title TEXT NOT NULL CHECK (length(trim(title)) > 0),
    description TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'New'
        CHECK (status IN ('New','Review','Confirmed','Rejected','In Progress','Fixed','Closed')),
    priority TEXT NOT NULL DEFAULT 'Medium' CHECK (priority IN ('Critical','High','Medium','Low')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assignee_id INTEGER REFERENCES users(user_id),
    steps TEXT NOT NULL DEFAULT '',
    expected_result TEXT NOT NULL DEFAULT '',
    actual_result TEXT NOT NULL DEFAULT ''
);
INSERT INTO bugs_new
SELECT bug_id, project_id, author_id, title, description,
    CASE status WHEN 'Assigned' THEN 'Confirmed' WHEN 'Reopened' THEN 'In Progress' ELSE status END,
    priority, created_at, assignee_id, steps, expected_result, actual_result FROM bugs;
DROP TABLE bugs;
ALTER TABLE bugs_new RENAME TO bugs;
CREATE INDEX bugs_project_idx ON bugs(project_id);
CREATE INDEX bugs_author_idx ON bugs(author_id);
CREATE INDEX bugs_assignee_idx ON bugs(assignee_id);
CREATE TABLE bug_history (
    history_id INTEGER PRIMARY KEY,
    bug_id INTEGER NOT NULL REFERENCES bugs(bug_id),
    changed_by INTEGER NOT NULL REFERENCES users(user_id),
    old_status TEXT NOT NULL,
    new_status TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX history_bug_idx ON bug_history(bug_id);
CREATE TRIGGER history_no_update BEFORE UPDATE ON bug_history
BEGIN SELECT RAISE(ABORT, 'History is read only'); END;
CREATE TRIGGER history_no_delete BEFORE DELETE ON bug_history
BEGIN SELECT RAISE(ABORT, 'History is read only'); END;
CREATE TABLE comments (
    comment_id INTEGER PRIMARY KEY,
    bug_id INTEGER NOT NULL REFERENCES bugs(bug_id),
    user_id INTEGER NOT NULL REFERENCES users(user_id),
    body TEXT NOT NULL CHECK (length(trim(body)) > 0 AND length(body) <= 4000),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX comments_bug_idx ON comments(bug_id);
