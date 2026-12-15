-- Логическая модель ПР 13 для SQLite
PRAGMA foreign_keys = ON;
CREATE TABLE users (
    user_id INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('customer','tester','developer','admin')),
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0,1))
);
CREATE TABLE projects (
    project_id INTEGER PRIMARY KEY,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    lead_id INTEGER REFERENCES users(user_id)
);
CREATE TABLE bugs (
    bug_id INTEGER PRIMARY KEY,
    project_id INTEGER NOT NULL REFERENCES projects(project_id),
    author_id INTEGER NOT NULL REFERENCES users(user_id),
    assignee_id INTEGER REFERENCES users(user_id),
    title TEXT NOT NULL,
    description TEXT NOT NULL,
    steps TEXT NOT NULL,
    expected_result TEXT NOT NULL,
    actual_result TEXT NOT NULL,
    severity TEXT NOT NULL CHECK (severity IN ('Critical','High','Medium','Low')),
    priority TEXT NOT NULL CHECK (priority IN ('Critical','High','Medium','Low')),
    status TEXT NOT NULL DEFAULT 'New' CHECK (status IN ('New','Assigned','In Progress','Fixed','Closed','Reopened')),
    attachments TEXT NOT NULL DEFAULT '[]',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE comments (
    comment_id INTEGER PRIMARY KEY,
    bug_id INTEGER NOT NULL REFERENCES bugs(bug_id),
    user_id INTEGER NOT NULL REFERENCES users(user_id),
    body TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE bug_history (
    history_id INTEGER PRIMARY KEY,
    bug_id INTEGER NOT NULL REFERENCES bugs(bug_id),
    changed_by INTEGER NOT NULL REFERENCES users(user_id),
    field TEXT NOT NULL,
    old_val TEXT,
    new_val TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
