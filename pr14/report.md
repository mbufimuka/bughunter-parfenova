# Практическая работа № 14

**Тема** — проектирование реляционной базы данных и подключение PHP к SQLite через PDO.

**Выполнила** — Парфёнова Д. Г.

## Цель

Создать базу BugHunter, настроить связи и ограничения, выполнить проверочную выборку через PDO и обработать возможные ошибки.

## Структура базы

| Таблица | Первичный ключ | Внешние ключи | Основные поля |
|---|---|---|---|
| users | user_id | — | full_name, email, password_hash, role |
| projects | project_id | — | code, name, description |
| bugs | bug_id | project_id → projects, author_id → users | title, description, status, priority |

```mermaid
erDiagram
    users ||--o{ bugs : creates
    projects ||--o{ bugs : contains
    users {
        INTEGER user_id PK
        TEXT email UK
        TEXT full_name
    }
    projects {
        INTEGER project_id PK
        TEXT code UK
        TEXT name
    }
    bugs {
        INTEGER bug_id PK
        INTEGER project_id FK
        INTEGER author_id FK
        TEXT title
        TEXT status
    }
```

Первичные ключи идентифицируют записи. Внешние ключи обеспечивают существование проекта и автора дефекта. NOT NULL задаёт обязательные поля, UNIQUE защищает email и код проекта от повторений, CHECK ограничивает значения статуса и приоритета. DEFAULT задаёт начальные значения.

## Подключение и выборка

В `db.php` создаётся PDO с режимом ERRMODE_EXCEPTION и выборкой FETCH_ASSOC. Для каждого подключения включается `PRAGMA foreign_keys = ON`. Запрос объединяет bugs, projects и users через JOIN. Поисковая строка передаётся параметром подготовленного запроса.

```php
$pdo = connectDatabase();
$bugs = findBugs($pdo, '');
```

## Обработка ошибок

При ошибке инициализации транзакция откатывается. Веб-страница записывает техническую ошибку в журнал и показывает нейтральное сообщение. Значения при выводе в HTML экранируются.

## Проверка

Запустите `php init.php`, затем `php test.php`. Проверки используют отдельную базу в памяти и проверяют связи, ограничения, значения по умолчанию, поиск и обработку SQL в поисковой строке. Полные листинги приведены в файлах `schema.sql`, `db.php`, `init.php` и `index.php`.

## Вывод

Создана база SQLite с тремя связанными таблицами. Реализованы подключение через PDO, проверочная выборка и обработка ошибок. Демонстрационные данные позволяют проверить результат в браузере.
