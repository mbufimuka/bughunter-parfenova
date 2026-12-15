"""Проверки карточек дефектов на временной базе."""
import os
from pathlib import Path
import runpy
import socket
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parent
Client = runpy.run_path(str(ROOT.parent / "pr15" / "test.py"))["Client"]


def main():
    with tempfile.TemporaryDirectory() as temp:
        env = dict(os.environ, BUGHUNTER_DB=str(Path(temp) / "test.db"))
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        subprocess.run(["php", "create-admin.php", "admin@example.test", "Администратор"],
                       cwd=ROOT.parent / "pr15", env=env, input="AdminPass123\n",
                       text=True, check=True, capture_output=True)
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
                        raise RuntimeError("PHP server stopped")
                    time.sleep(.05)
            base = f"http://127.0.0.1:{port}"
            count = 0

            def check(ok, label):
                nonlocal count
                assert ok, label
                count += 1
                print("[OK]", label)

            guest = Client(base)
            check(guest.request("bugs")[0] == 303, "Гость перенаправлен")
            for email in ("owner@example.test", "other@example.test"):
                check(guest.post("register", name=email, email=email, password="Password123",
                                 csrf=guest.token("register"))[0] == 303, "Регистрация")

            def login(email, password="Password123"):
                client = Client(base)
                assert client.post("login", email=email, password=password, csrf=client.token("login"))[0] == 303
                return client

            owner, other = login("owner@example.test"), login("other@example.test")
            admin = login("admin@example.test", "AdminPass123")
            token = owner.token("project-create")
            check(owner.post("project-create", code="PR-01", name="Учебный портал", csrf=token)[0] == 303, "Проект")
            fields = dict(project=1, title="Ошибка входа", description="Описание", steps="Открыть форму",
                          expected_result="Вход выполнен", actual_result="Ошибка", priority="High", assignee="")
            check(owner.post("bug-create", **fields, csrf=token)[0] == 303, "Создание карточки")
            check("Ошибка входа" in owner.request("bugs")[1], "Список")
            check("Открыть форму" in owner.request("/?page=bug-view&id=1")[1], "Просмотр")
            check(owner.post("bug-create", **dict(fields, steps=""), csrf=token)[0] == 422, "Обязательные поля")
            check(owner.post("bug-create", **dict(fields, project=999), csrf=token)[0] == 422, "Несуществующий проект")
            check(owner.post("bug-create", **dict(fields, assignee=999), csrf=token)[0] == 422, "Исполнитель")
            check(owner.post("bug-create", **dict(fields, priority="bad"), csrf=token)[0] == 422, "Приоритет")
            check(owner.request("/?page=bug-view&id=999")[0] == 404, "Несуществующая карточка")
            check(other.request("/?page=bug-edit&id=1")[0] == 403, "Чужая карточка")
            check(other.post("bug-edit", id=1, **fields, csrf=other.token("bugs"))[0] == 403, "Чужое изменение")
            check(owner.post("bug-edit", id=1, **fields, csrf="bad")[0] == 403, "CSRF")
            check(owner.post("bug-edit", id=1, **dict(fields, title="<script>alert(1)</script>"), csrf=token)[0] == 303, "Изменение автором")
            html = owner.request("/?page=bug-view&id=1")[1]
            check("&lt;script&gt;" in html and "<script>alert(1)</script>" not in html, "Экранирование HTML")
            check(admin.post("bug-edit", id=1, **dict(fields, title="'; DROP TABLE bugs; --"), csrf=admin.token("bugs"))[0] == 303, "Изменение администратором и SQL-параметры")
            check("DROP TABLE" in owner.request("bugs")[1], "Таблица сохранена")
            check(other.request("bugs")[1].find("DROP TABLE") == -1, "Фильтрация списка")
            check(owner.request("/?page=bugs&theme=dark")[0] == 303, "Переключение темы")
            check('class="dark"' in owner.request("bugs")[1], "Тёмная тема сохранена")
            print(f"Успешно {count} проверок")
        finally:
            server.terminate()
            server.wait(timeout=5)

        old = Path(temp) / "old.db"
        subprocess.run(["php", "init.php"], cwd=ROOT.parent / "pr16",
                       env=dict(os.environ, BUGHUNTER_DB=str(old)), check=True, capture_output=True)
        subprocess.run(["php", "init.php", "--from", str(old)], cwd=ROOT,
                       env=dict(os.environ, BUGHUNTER_DB=str(Path(temp) / "copy.db")), check=True, capture_output=True)
        print("[OK] Миграция копии базы ПР 16")


if __name__ == "__main__":
    main()
