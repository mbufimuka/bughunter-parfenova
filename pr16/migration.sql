-- ПР 16. Выполняется один раз для базы версии 1.
ALTER TABLE projects ADD COLUMN owner_id INTEGER REFERENCES users(user_id);
CREATE INDEX projects_owner_idx ON projects(owner_id);
-- Старые проекты могут не иметь владельца. Новые требуют владельца.
CREATE TRIGGER projects_require_owner
BEFORE INSERT ON projects WHEN NEW.owner_id IS NULL
BEGIN
    SELECT RAISE(ABORT, 'owner_id is required');
END;
