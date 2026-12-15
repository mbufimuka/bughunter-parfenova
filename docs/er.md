# Логическая ER-диаграмма

![ER-диаграмма BugHunter](er.svg)

PK — первичный ключ, FK — внешний ключ. Номера на линиях обозначают связи 1:M.

| № | Родитель → дочерняя таблица | Внешний ключ |
|---|---|---|
| 1 | users → projects | projects.lead_id |
| 2 | users → bugs | bugs.author_id |
| 3 | users → bugs | bugs.assignee_id |
| 4 | projects → bugs | bugs.project_id |
| 5 | users → comments | comments.user_id |
| 6 | users → bug_history | bug_history.changed_by |
| 7 | bugs → comments | comments.bug_id |
| 8 | bugs → bug_history | bug_history.bug_id |

У проекта может не быть руководителя, у дефекта — исполнителя. Остальные внешние ключи обязательны. Один пользователь может быть автором нескольких дефектов и комментариев.

Полный перечень полей находится в [schema.sql](../database/schema.sql). Текстовое описание связей для Mermaid находится в [relations.mmd](relations.mmd).
