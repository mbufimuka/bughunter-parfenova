CREATE INDEX IF NOT EXISTS bugs_status_idx ON bugs(status);
CREATE INDEX IF NOT EXISTS bugs_priority_idx ON bugs(priority);
CREATE INDEX IF NOT EXISTS bugs_created_idx ON bugs(created_at);
CREATE INDEX IF NOT EXISTS bugs_project_status_idx ON bugs(project_id, status);
