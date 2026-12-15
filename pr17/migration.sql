-- ПР 17. Дополнение карточки дефекта для базы версии 2.
ALTER TABLE bugs ADD COLUMN assignee_id INTEGER REFERENCES users(user_id);
ALTER TABLE bugs ADD COLUMN steps TEXT NOT NULL DEFAULT '';
ALTER TABLE bugs ADD COLUMN expected_result TEXT NOT NULL DEFAULT '';
ALTER TABLE bugs ADD COLUMN actual_result TEXT NOT NULL DEFAULT '';
CREATE INDEX bugs_assignee_idx ON bugs(assignee_id);
