# BugHunter · ПР 18

Жизненный цикл дефекта. Выполнила Парфёнова Д. Г.

## Запуск

```powershell
cd pr18
php init.php
php -S 127.0.0.1:8000 router.php
```

Откройте http://127.0.0.1:8000. Зарегистрируйтесь, создайте проект и карточку. Новые пользователи получают роль тестировщика. Для смены роли выполните `php set-role.php email developer` или укажите `customer`, `tester`, `admin`. Команда работает с локальной базой ПР 18 или с файлом из переменной BUGHUNTER_DB.

Для копирования базы ПР 17 выполните `php init.php --from ..\pr17\data\bughunter.db`. Исходная база сохраняется. Старые Assigned и Reopened переводятся в Confirmed и In Progress соответственно.

## Переходы

| Из | В | Роль |
|---|---|---|
| New | Review | tester |
| Review | Confirmed, Rejected | tester |
| Confirmed | In Progress | developer |
| In Progress | Fixed | developer |
| Fixed | Closed, In Progress | tester |

Администратор выполняет любые разрешённые переходы. Заказчик просматривает карточки и добавляет комментарии. Изменение статуса и запись истории выполняются в одной транзакции. Историю нельзя изменять или удалять.

## Проверки и отчёт

`py -3 test.py` запускает проверки на временной базе. [Отчёт](report.md) · [DOCX](PR18_Parfenova.docx)
