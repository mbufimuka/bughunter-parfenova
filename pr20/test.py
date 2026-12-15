"""Итоговые HTTP- и SQLite-проверки BugHunter на временной базе."""
from contextlib import closing
import http.cookiejar
import json
import os
from pathlib import Path
import re
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())

    def request(self, page, data=None, query=None):
        params = dict(page=page, **(query or {}))
        url = self.base + "/?" + urllib.parse.urlencode(params)
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = self.opener.open(urllib.request.Request(url, data=body), timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read().decode("utf-8"), response.headers

    def token(self, page="projects"):
        status, html, _ = self.request(page)
        if status != 200:
            raise RuntimeError(f"Форма {page}: HTTP {status}")
        return re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)

    def post(self, page, **data):
        return self.request(page, data)[0]


def main():
    results = []

    def check(name, pre, steps, data, expected, action):
        try:
            actual = str(action())
        except Exception as error:
            actual = f"{type(error).__name__}: {error}"
        passed = actual == str(expected)
        results.append(dict(id=f"TC-{len(results)+1:02}", name=name, precondition=pre,
                            steps=steps, data=data, expected=str(expected), actual=actual,
                            status="PASS" if passed else "FAIL"))
        print(results[-1]["status"], results[-1]["id"], name, actual)

    def found(client, page, text, query=None):
        status, html, _ = client.request(page, query=query)
        return f"{status}: {'да' if text in html else 'нет'}"

    with tempfile.TemporaryDirectory() as temp:
        db = Path(temp) / "audit.db"
        env = dict(os.environ, BUGHUNTER_DB=str(db))
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "router.php"],
                                  cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.1):
                        break
                except OSError:
                    if server.poll() is not None:
                        raise RuntimeError("PHP не запущен")
                    time.sleep(.05)
            base = f"http://127.0.0.1:{port}"
            guest = Client(base)
            check("Закрытая страница", "Гость", "Открыть список", "bugs", 303,
                  lambda: guest.request("bugs")[0])
            token = guest.token("register")
            reg = dict(name="Тестер", email="tester@example.test", password="Password123", csrf=token)
            check("Регистрация", "Гость", "Отправить форму", "tester@example.test", 303,
                  lambda: guest.post("register", **reg))
            check("Дубликат email", "Пользователь создан", "Повторить регистрацию", "TESTER@example.test", 422,
                  lambda: guest.post("register", **dict(reg, email="TESTER@example.test")))
            check("Неверный email", "Гость", "Отправить форму", "bad", 422,
                  lambda: guest.post("register", **dict(reg, email="bad")))
            check("Короткий пароль", "Гость", "Отправить форму", "123", 422,
                  lambda: guest.post("register", **dict(reg, password="123")))
            check("CSRF регистрации", "Гость", "Удалить токен и отправить", "пустой токен", 403,
                  lambda: guest.post("register", **dict(reg, csrf="")))
            login_token = guest.token("login")
            check("Неверный пароль", "Тестер создан", "Войти", "неверный пароль", 422,
                  lambda: guest.post("login", email=reg["email"], password="Incorrect123", csrf=login_token))
            check("Вход", "Тестер создан", "Войти", "верный пароль", 303,
                  lambda: guest.post("login", email=reg["email"], password=reg["password"], csrf=login_token))
            tester = guest
            csrf = tester.token()

            def account(role):
                client = Client(base)
                t = client.token("register")
                email = role + "@example.test"
                if client.post("register", name=role, email=email, password="Password123", csrf=t) != 303:
                    raise RuntimeError("Регистрация тестовой роли")
                subprocess.run(["php", "set-role.php", email, role], cwd=ROOT, env=env,
                               check=True, capture_output=True)
                t = client.token("login")
                if client.post("login", email=email, password="Password123", csrf=t) != 303:
                    raise RuntimeError("Вход тестовой роли")
                return client, client.token()

            developer, dev_csrf = account("developer")
            customer, customer_csrf = account("customer")
            admin, admin_csrf = account("admin")
            other = Client(base)
            t = other.token("register")
            assert other.post("register", name="Другой", email="other@example.test", password="Password123", csrf=t) == 303
            t = other.token("login")
            assert other.post("login", email="other@example.test", password="Password123", csrf=t) == 303
            other_csrf = other.token()
            project = dict(code="AUD-01", name="Учебный портал", description="Тестовый проект", csrf=csrf)
            check("Создание проекта", "Тестер вошёл", "Отправить форму", "AUD-01", 303,
                  lambda: tester.post("project-create", **project))
            check("Дубликат кода", "Проект создан", "Повторить создание", "AUD-01", 422,
                  lambda: tester.post("project-create", **project))
            check("Чужой проект", "Другой тестер вошёл", "Подменить ID при изменении", "id=1", 403,
                  lambda: other.post("project-edit", id=1, **dict(project, csrf=other_csrf)))
            check("Заказчик создаёт проект", "Заказчик вошёл", "Отправить форму", "AUD-02", 403,
                  lambda: customer.post("project-create", **dict(project, code="AUD-02", csrf=customer_csrf)))
            check("Разработчик создаёт проект", "Разработчик вошёл", "Отправить форму", "AUD-03", 403,
                  lambda: developer.post("project-create", **dict(project, code="AUD-03", csrf=dev_csrf)))
            check("Доступ к аудиту", "Тестер вошёл", "Открыть аудит", "audit", 403,
                  lambda: tester.request("audit")[0])
            check("Аудит администратора", "Администратор вошёл", "Открыть аудит", "audit", 200,
                  lambda: admin.request("audit")[0])
            fields = dict(project="1", assignee="", title="Ошибка входа", description="Форма входа",
                          steps="Открыть форму", expected_result="Вход выполнен", actual_result="Ошибка",
                          priority="High", csrf=csrf)
            check("Создание дефекта", "Проект создан", "Сохранить карточку", "High", 303,
                  lambda: tester.post("bug-create", **fields))
            check("Несуществующий проект", "Тестер вошёл", "Подменить проект", "999", 422,
                  lambda: tester.post("bug-create", **dict(fields, project="999")))
            check("Недопустимый приоритет", "Тестер вошёл", "Подменить приоритет", "Urgent", 422,
                  lambda: tester.post("bug-create", **dict(fields, priority="Urgent")))
            check("Чужая карточка", "Другой тестер вошёл", "Подменить ID", "id=1", 403,
                  lambda: other.post("bug-edit", id=1, **dict(fields, csrf=other_csrf)))
            check("Заказчик меняет карточку", "Заказчик вошёл", "Отправить изменение", "id=1", 403,
                  lambda: customer.post("bug-edit", id=1, **dict(fields, csrf=customer_csrf)))
            check("CSRF изменения", "Дефект создан", "Отправить без токена", "id=1", 403,
                  lambda: tester.post("bug-edit", id=1, **dict(fields, csrf="")))
            check("Просмотр карточки", "Дефект создан", "Открыть карточку", "id=1", "200: да",
                  lambda: found(tester, "bug-view", "Ошибка входа", {"id": 1}))
            check("Изменение карточки", "Автор вошёл", "Изменить описание", "Обновлено", 303,
                  lambda: tester.post("bug-edit", id=1, **dict(fields, description="Обновлено")))
            check("SQL в поиске", "Есть один дефект", "Ввести строку SQL", "' OR 1=1 --", "200: да",
                  lambda: found(tester, "bugs", "Найдено записей: 0", {"q": "' OR 1=1 --"}))
            check("Фильтр и сортировка", "Есть один дефект", "Выбрать фильтры", "High, New", "200: да",
                  lambda: found(tester, "bugs", "Найдено записей: 1",
                                {"priority": "High", "status": "New", "sort": "priority", "dir": "asc"}))
            check("Некорректная сортировка", "Тестер вошёл", "Передать параметр", "sort=bad", 422,
                  lambda: tester.request("bugs", query={"sort": "bad"})[0])
            check("Некорректный ID", "Тестер вошёл", "Открыть карточку", "id=abc", 422,
                  lambda: tester.request("bug-view", query={"id": "abc"})[0])
            check("Несуществующий ID", "Тестер вошёл", "Открыть карточку", "id=999", 404,
                  lambda: tester.request("bug-view", query={"id": 999})[0])
            check("Запрет пропуска статуса", "Статус New", "Передать Closed", "Closed", 403,
                  lambda: tester.post("status", bug=1, status="Closed", csrf=csrf))
            check("Заказчик меняет статус", "Статус New", "Передать Review", "Review", 403,
                  lambda: customer.post("status", bug=1, status="Review", csrf=customer_csrf))
            check("Начало проверки", "Статус New", "Перевести в Review", "Review", 303,
                  lambda: tester.post("status", bug=1, status="Review", csrf=csrf))
            check("Подтверждение", "Статус Review", "Перевести в Confirmed", "Confirmed", 303,
                  lambda: tester.post("status", bug=1, status="Confirmed", csrf=csrf))
            check("Просмотр чужого дефекта разработчиком", "Дефект не назначен", "Открыть карточку", "id=1", 403,
                  lambda: developer.request("bug-view", query={"id": 1})[0])
            check("Поиск разработчика", "Дефект не назначен", "Открыть список", "нет назначений", "200: да",
                  lambda: found(developer, "bugs", "Найдено записей: 0"))
            check("Dashboard разработчика", "Дефект не назначен", "Открыть панель", "total=0", "200: да",
                  lambda: found(developer, "dashboard", "Всего дефектов <b>0</b>"))
            check("Комментарий к чужому дефекту", "Дефект не назначен", "Отправить комментарий", "id=1", 403,
                  lambda: developer.post("comment", bug=1, comment="Проверка", csrf=dev_csrf))
            check("Разработчик меняет карточку", "Разработчик вошёл", "Отправить изменение", "id=1", 403,
                  lambda: developer.post("bug-edit", id=1, **dict(fields, csrf=dev_csrf)))
            check("Неназначенный разработчик", "Статус Confirmed", "Изменить статус", "In Progress", 403,
                  lambda: developer.post("status", bug=1, status="In Progress", csrf=dev_csrf))
            def assign():
                with closing(sqlite3.connect(db)) as con:
                    dev_id = con.execute("SELECT user_id FROM users WHERE role='developer'").fetchone()[0]
                return tester.post("bug-edit", id=1, **dict(fields, assignee=str(dev_id)))
            check("Назначение разработчика", "Статус Confirmed", "Изменить исполнителя", "developer", 303, assign)
            check("Назначенная карточка", "Разработчик назначен", "Открыть карточку", "id=1", 200,
                  lambda: developer.request("bug-view", query={"id": 1})[0])
            check("Поиск назначенного дефекта", "Разработчик назначен", "Открыть список", "total=1", "200: да",
                  lambda: found(developer, "bugs", "Найдено записей: 1"))
            check("Работа над дефектом", "Разработчик назначен", "Перевести в In Progress", "In Progress", 303,
                  lambda: developer.post("status", bug=1, status="In Progress", csrf=dev_csrf))
            check("Исправление", "Статус In Progress", "Перевести в Fixed", "Fixed", 303,
                  lambda: developer.post("status", bug=1, status="Fixed", csrf=dev_csrf))
            check("Закрытие", "Статус Fixed", "Перевести в Closed", "Closed", 303,
                  lambda: tester.post("status", bug=1, status="Closed", csrf=csrf))
            check("История", "Статус Closed", "Открыть историю", "Closed", "200: да",
                  lambda: found(tester, "bug-view", "Closed", {"id": 1}))
            check("Пустой комментарий", "Дефект создан", "Отправить пробелы", "пусто", 422,
                  lambda: customer.post("comment", bug=1, comment="  ", csrf=customer_csrf))
            check("Комментарий", "Заказчик вошёл", "Добавить комментарий", "Проверено", 303,
                  lambda: customer.post("comment", bug=1, comment="Проверено", csrf=customer_csrf))
            check("XSS", "Заказчик вошёл", "Добавить HTML в комментарий", "<script>", 303,
                  lambda: customer.post("comment", bug=1, comment="<script>alert(1)</script>", csrf=customer_csrf))
            check("Экранирование XSS", "HTML сохранён", "Открыть карточку", "HTML entities", "200: да",
                  lambda: found(tester, "bug-view", "&lt;script&gt;alert(1)&lt;/script&gt;", {"id": 1}))
            check("Удаление проекта с дефектом", "Проект содержит дефект", "Удалить проект", "id=1", 422,
                  lambda: tester.post("project-delete", id=1, csrf=csrf))
            check("Администратор", "Администратор вошёл", "Открыть проект", "AUD-01", "200: да",
                  lambda: found(admin, "project-view", "AUD-01", {"id": 1}))
            check("Dashboard", "Один закрытый дефект", "Открыть панель", "total=1", "200: да",
                  lambda: found(tester, "dashboard", "Всего дефектов <b>1</b>", None))

            def dbvalue(sql):
                with closing(sqlite3.connect(db)) as con:
                    return con.execute(sql).fetchone()[0]
            def dbrows(sql):
                with closing(sqlite3.connect(db)) as con:
                    return con.execute(sql).fetchall()
            check("Целостность SQLite", "Тестовые данные сохранены", "PRAGMA integrity_check", "SQLite", "ok",
                  lambda: dbvalue("PRAGMA integrity_check"))
            check("Внешние ключи", "Тестовые данные сохранены", "PRAGMA foreign_key_check", "SQLite", 0,
                  lambda: len(dbrows("PRAGMA foreign_key_check")))
            check("Записи истории", "Выполнены 5 переходов", "Посчитать записи", "bug_history", 5,
                  lambda: dbvalue("SELECT COUNT(*) FROM bug_history"))
            def constraint(sql):
                with closing(sqlite3.connect(db)) as con:
                    con.execute("PRAGMA foreign_keys=ON")
                    try:
                        con.execute(sql)
                        con.rollback()
                        return "разрешено"
                    except sqlite3.IntegrityError:
                        return "отклонено"
            for name, sql in [
                ("Ограничение статуса", "UPDATE bugs SET status='Unknown' WHERE bug_id=1"),
                ("Ограничение приоритета", "UPDATE bugs SET priority='Unknown' WHERE bug_id=1"),
                ("Внешний ключ проекта", "UPDATE bugs SET project_id=999 WHERE bug_id=1"),
                ("История только для чтения", "UPDATE bug_history SET old_status='New' WHERE history_id=1"),
            ]:
                check(name, "База заполнена", "Попытаться нарушить ограничение", sql, "отклонено",
                      lambda sql=sql: constraint(sql))
            check("Выход", "Тестер вошёл", "Завершить сессию", "logout", 303,
                  lambda: tester.post("logout", csrf=csrf))
            check("Сессия завершена", "Выполнен выход", "Открыть Dashboard", "dashboard", 303,
                  lambda: tester.request("dashboard")[0])
            def migrate():
                source, target = Path(temp) / "source.db", Path(temp) / "copy.db"
                subprocess.run(["php", str(ROOT.parent / "pr19" / "init.php")],
                               env=dict(env, BUGHUNTER_DB=str(source)), check=True, capture_output=True)
                subprocess.run(["php", "init.php", "--from", str(source)], cwd=ROOT,
                               env=dict(env, BUGHUNTER_DB=str(target)), check=True, capture_output=True)
                with closing(sqlite3.connect(target)) as con:
                    return con.execute("PRAGMA user_version").fetchone()[0]
            check("Перенос базы ПР 19", "Новая временная база", "Скопировать базу в новый файл",
                  "версия 5", 5, migrate)
        finally:
            server.terminate()
            server.wait(timeout=5)
    (ROOT / "test-results.json").write_text(json.dumps(results, ensure_ascii=False, indent=2), encoding="utf-8")
    failed = sum(r["status"] != "PASS" for r in results)
    print(f"Всего {len(results)}, успешно {len(results)-failed}, ошибок {failed}")
    return bool(failed)


if __name__ == "__main__":
    raise SystemExit(main())
