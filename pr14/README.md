# BugHunter · ПР 14

Практическая работа Парфёновой Д. Г. по SQLite и PHP PDO.

## Запуск

Требуется PHP 8.1+ с PDO SQLite и mbstring.

```powershell
cd pr14
php init.php
php test.php
php -S 127.0.0.1:8000 router.php
```

Откройте http://127.0.0.1:8000. Маршрутизатор закрывает прямой доступ к файлу базы.

## Материалы

- [Схема](schema.sql) и [демонстрационная база](data/bughunter.db)
- [Подключение PDO](db.php) и [инициализация](init.php)
- [Проверки](test.php) и [отчёт](report.md)
- [Отчёт DOCX](PR14_Parfenova.docx)
