"""HTTP и транзакционные проверки ПР 18."""
from contextlib import closing
import os
from pathlib import Path
import runpy
import socket
import sqlite3
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parent
Client = runpy.run_path(str(ROOT.parent / "pr15" / "test.py"))["Client"]


def main():
    with tempfile.TemporaryDirectory() as temp:
        db = Path(temp) / "test.db"
        env = dict(os.environ, BUGHUNTER_DB=str(db))

        def php(*args):
            subprocess.run(["php", *args], cwd=ROOT, env=env, check=True, capture_output=True)

        php("init.php")
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "router.php"], cwd=ROOT,
                                  env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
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
            guest = Client(base)
            clients = {}
            for role in ("tester", "developer", "customer", "admin"):
                email = role + "@example.test"
                assert guest.post("register", name=role, email=email, password="Password123",
                                  csrf=guest.token("register"))[0] == 303
                php("set-role.php", email, role)
                client = Client(base)
                assert client.post("login", email=email, password="Password123", csrf=client.token("login"))[0] == 303
                clients[role] = client
            tester, dev, customer, admin = (clients[r] for r in ("tester", "developer", "customer", "admin"))
            token = tester.token("project-create")
            assert tester.post("project-create", code="PR18", name="Портал", csrf=token)[0] == 303
            fields = dict(project=1, title="Ошибка", description="Описание", steps="Шаги",
                          expected_result="Ожидание", actual_result="Результат", priority="High", assignee="")
            assert tester.post("bug-create", **fields, csrf=token)[0] == 303

            def status(client, value, csrf=None):
                return client.post("status", bug=1, status=value, csrf=csrf or client.token("bugs"))[0]

            assert status(customer, "Review") == 403
            assert status(dev, "Review") == 403
            assert status(tester, "Closed") == 403
            assert status(tester, "Review", "bad") == 403
            assert status(tester, "Review") == 303
            assert status(tester, "Confirmed") == 303
            assert status(tester, "In Progress") == 403
            assert status(dev, "In Progress") == 303
            assert status(dev, "Fixed") == 303
            assert status(tester, "In Progress") == 303
            assert status(dev, "Fixed") == 303
            assert status(admin, "Closed") == 303
            assert customer.request("/?page=bug-view&id=1")[0] == 200
            assert customer.post("comment", bug=1, comment="<script>alert(1)</script>", csrf=customer.token("bugs"))[0] == 303
            html = customer.request("/?page=bug-view&id=1")[1]
            assert "&lt;script&gt;" in html and "<script>alert(1)</script>" not in html
            assert customer.post("comment", bug=1, comment="x", csrf="bad")[0] == 403
            assert customer.post("comment", bug=1, comment=" ", csrf=customer.token("bugs"))[0] == 422
            with closing(sqlite3.connect(db)) as connection:
                assert connection.execute("SELECT COUNT(*) FROM bug_history").fetchone()[0] == 7
                try:
                    connection.execute("DELETE FROM bug_history")
                    raise AssertionError("История должна быть доступна только для чтения")
                except sqlite3.IntegrityError:
                    pass
            print("Все проверки переходов, комментариев, истории и защиты пройдены.")
        finally:
            server.terminate()
            server.wait(timeout=5)


if __name__ == "__main__":
    main()
