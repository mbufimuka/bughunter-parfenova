"""HTTP и миграционные проверки на временных базах SQLite."""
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
        env = dict(os.environ, BUGHUNTER_DB=str(Path(temp) / "pr16.db"))
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        subprocess.run(
            ["php", "create-admin.php", "admin@example.test", "Администратор"],
            cwd=ROOT.parent / "pr15", env=env, input="AdminPass123\n", text=True, check=True, capture_output=True
        )
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{port}", "router.php"], cwd=ROOT, env=env,
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL
        )
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    if server.poll() is not None:
                        raise RuntimeError("PHP server stopped")
                    time.sleep(0.05)
            base = f"http://127.0.0.1:{port}"
            count = 0

            def check(condition, name):
                nonlocal count
                if not condition:
                    raise AssertionError(name)
                count += 1
                print("[OK]", name)

            def login(email, password="Password123"):
                client = Client(base)
                token = client.token("login")
                if client.post("login", email=email, password=password, csrf=token)[0] != 303:
                    raise AssertionError("Login failed")
                return client

            guest = Client(base)
            check(guest.request("projects")[0] == 303, "Гость перенаправлен")
            check(guest.request("/data/bughunter.db")[0] == 404, "База закрыта")
            for email in ("owner@example.test", "other@example.test"):
                token = guest.token("register")
                check(guest.post("register", name=email, email=email, password="Password123", csrf=token)[0] == 303, "Регистрация " + email)
            owner, other = login("owner@example.test"), login("other@example.test")
            admin = login("admin@example.test", "AdminPass123")
            token = owner.token("project-create")
            check(owner.post("project-create", code="PR-01", name="Проект", description="Описание", csrf=token)[0] == 303, "Создание")
            check("Проект" in owner.request("projects")[1], "Список")
            check("Описание" in owner.request("/?page=project-view&id=1")[1], "Просмотр")
            check(owner.post("project-create", code="PR-01", name="Дубликат", csrf=token)[0] == 422, "Уникальный код")
            check(owner.post("project-create", code="!", name="", csrf=token)[0] == 422, "Валидация")
            check(owner.post("project-edit", id=1, code="PR-01", name="Изменённый", csrf=token)[0] == 303, "Редактирование владельцем")
            ot = other.token("projects")
            check(other.post("project-edit", id=1, code="PR-01", name="Чужой", csrf=ot)[0] == 403, "Чужое редактирование запрещено")
            check(other.post("project-delete", id=1, csrf=ot)[0] == 403, "Чужое удаление запрещено")
            check(owner.post("project-delete", id=1, csrf="bad")[0] == 403, "CSRF")
            at = admin.token("projects")
            check(admin.post("project-edit", id=1, code="PR-01", name="От администратора", csrf=at)[0] == 303, "Администратор редактирует")
            check(owner.post("bug-create", project=1, title="Дефект", description="", csrf=token)[0] == 303, "Связанный дефект")
            check(owner.post("project-delete", id=1, csrf=token)[0] == 422, "Удаление с дефектом запрещено")
            check(admin.post("project-delete", id=1, csrf=at)[0] == 422, "Ограничение действует для администратора")
            check(owner.post("project-create", code="PR-02", name="<script>alert(1)</script>", csrf=token)[0] == 303, "Создание второго проекта")
            html = owner.request("/?page=project-view&id=2")[1]
            check("&lt;script&gt;" in html and "<script>alert(1)</script>" not in html, "HTML экранирован")
            check(owner.post("project-delete", id=2, csrf=token)[0] == 303, "Удаление своего проекта")
            check(owner.request("/?page=project-view&id=2")[0] == 404, "Удалённый проект отсутствует")
            status, _, headers = admin.post("project-create", code="PR-03", name="Пустой", csrf=at)
            check(status == 303, "Создание администратором")
            created_id = headers["Location"].split("id=")[-1]
            check(admin.post("project-delete", id=created_id, csrf=at)[0] == 303, "Удаление администратором")
            print(f"Успешно {count} проверок")
        finally:
            server.terminate()
            server.wait(timeout=5)

        old = Path(temp) / "pr15.db"
        subprocess.run(["php", "init.php"], cwd=ROOT.parent / "pr15",
                       env=dict(os.environ, BUGHUNTER_DB=str(old)), check=True, capture_output=True)
        migrated = Path(temp) / "copy.db"
        subprocess.run(["php", "init.php", "--from", str(old)], cwd=ROOT,
                       env=dict(os.environ, BUGHUNTER_DB=str(migrated)), check=True, capture_output=True)
        print("[OK] Копирование и миграция базы ПР 15")


if __name__ == "__main__":
    main()
