"""Проверки поиска и аналитики на временной базе."""
import os
from pathlib import Path
import runpy
import socket
import subprocess
import tempfile
import time
from urllib.parse import quote

ROOT = Path(__file__).resolve().parent
Client = runpy.run_path(str(ROOT.parent / "pr15" / "test.py"))["Client"]


def main():
    with tempfile.TemporaryDirectory() as temp:
        env = dict(os.environ, BUGHUNTER_DB=str(Path(temp) / "test.db"))
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "router.php"],
                                  cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.1): break
                except OSError:
                    if server.poll() is not None: raise RuntimeError("PHP stopped")
                    time.sleep(.05)
            client = Client(f"http://127.0.0.1:{port}")
            assert client.post("register", name="Тестер", email="test@example.test", password="Password123", csrf=client.token("register"))[0] == 303
            assert client.post("login", email="test@example.test", password="Password123", csrf=client.token("login"))[0] == 303
            token = client.token("project-create")
            assert client.post("project-create", code="PR19", name="Портал", csrf=token)[0] == 303
            fields = dict(project=1, title="Ошибка входа", description="Описание", steps="Открыть форму",
                          expected_result="Вход", actual_result="Ошибка", priority="High", assignee="")
            for i in range(12):
                assert client.post("bug-create", **dict(fields, title=f"Ошибка входа {i}"), csrf=token)[0] == 303
            def get(query): return client.request("/?page=bugs&" + quote(query, safe="=&[]"))
            assert "Найдено записей: 12" in get("q=вход")[1]
            assert "Найдено записей: 12" in get("project=1&status=New&priority=High")[1]
            assert "Найдено записей: 0" in get("priority=Low")[1]
            assert "Найдено записей: 0" in get("q=несуществующий")[1]
            assert "Страница 2 из 2" in get("p=2")[1]
            assert "Страница 2 из 2" in get("p=999")[1]
            for query in ("sort=bad", "dir=bad", "status=bad", "p=0", "project=x", "q[]=x"):
                assert get(query)[0] == 422, query
            html = client.request("dashboard")[1]
            assert "Dashboard" in html and "Всего дефектов <b>12</b>" in html
            assert "Портал" in html and "High" in html
            print("Поиск, фильтры, сортировка, пагинация, валидация и Dashboard проверены.")
        finally:
            server.terminate()
            server.wait(timeout=5)


if __name__ == "__main__":
    main()
