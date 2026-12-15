"""HTTP integration tests with an isolated, temporary SQLite database."""
import http.cookiejar
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Client:
    def __init__(self, base):
        self.base = base
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.cookies), NoRedirect()
        )

    def request(self, page, data=None):
        url = self.base + "/?page=" + page if not page.startswith("/") else self.base + page
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            response = self.opener.open(urllib.request.Request(url, data=body), timeout=5)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read().decode("utf-8"), response.headers

    def token(self, page):
        status, html, _ = self.request(page)
        if status != 200:
            raise AssertionError(f"Cannot read form {page}: {status}")
        return re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)

    def post(self, page, **data):
        return self.request(page, data)


def main():
    with tempfile.TemporaryDirectory() as directory:
        env = dict(os.environ, BUGHUNTER_DB=str(Path(directory) / "test.db"))
        subprocess.run(["php", "init.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        subprocess.run(
            ["php", "create-admin.php", "admin@example.test", "Администратор"],
            cwd=ROOT, env=env, input="AdminPass123\n", text=True, check=True, capture_output=True
        )
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        server = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{port}", "router.php"], cwd=ROOT, env=env,
            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL
        )
        try:
            base = f"http://127.0.0.1:{port}"
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    if server.poll() is not None:
                        raise RuntimeError("PHP server stopped")
                    time.sleep(0.05)
            checks = 0

            def check(condition, name):
                nonlocal checks
                if not condition:
                    raise AssertionError(name)
                checks += 1
                print("[OK]", name)

            guest = Client(base)
            status, _, headers = guest.request("bugs")
            check(status == 303 and "page=login" in headers["Location"], "Гость перенаправлен")
            check(guest.request("/data/bughunter.db")[0] == 404, "База закрыта")
            token = guest.token("register")
            check(guest.post("register", name="Тест", email="bad", password="12345678", csrf=token)[0] == 422, "Проверка email")
            check(guest.post("register", name="Тест", email="a@example.test", password="short", csrf=token)[0] == 422, "Проверка пароля")
            check(guest.post("register", name="Тест", email="a@example.test", password="Password123", csrf="bad")[0] == 403, "Проверка CSRF")
            check(guest.post("register", name="Тест", email="a@example.test", password="Password123", csrf=token)[0] == 303, "Регистрация")
            check(guest.post("register", name="Тест", email="A@example.test", password="Password123", csrf=token)[0] == 422, "Дубликат email")
            login_token = guest.token("login")
            check(guest.post("login", email="a@example.test", password="Incorrect123", csrf=login_token)[0] == 422, "Неверный пароль")
            check(guest.post("login", email="a@example.test", password="Password123", csrf=login_token)[0] == 303, "Вход")
            create_token = guest.token("create")
            check(guest.post("create", project=1, title="Ошибка первого", description="Описание", csrf=create_token)[0] == 303, "Создание дефекта")
            check("Ошибка первого" in guest.request("bugs")[1], "Свои дефекты видны")
            check(guest.post("status", bug=1, status="Closed", csrf=create_token)[0] == 403, "Пользователь не меняет статус")

            second = Client(base)
            token2 = second.token("register")
            second.post("register", name="Другой", email="b@example.test", password="Password456", csrf=token2)
            token2 = second.token("login")
            second.post("login", email="b@example.test", password="Password456", csrf=token2)
            check("Ошибка первого" not in second.request("bugs")[1], "Чужие дефекты скрыты")
            admin = Client(base)
            admin_token = admin.token("login")
            check(admin.post("login", email="admin@example.test", password="AdminPass123", csrf=admin_token)[0] == 303, "Вход администратора")
            check("Ошибка первого" in admin.request("bugs")[1], "Администратор видит все дефекты")
            admin_token = admin.token("create")
            check(admin.post("status", bug=1, status="Closed", csrf=admin_token)[0] == 303, "Администратор меняет статус")
            check("Closed" in admin.request("bugs")[1], "Статус сохранён")
            check(guest.post("logout", csrf=create_token)[0] == 303, "Выход")
            check(guest.request("bugs")[0] == 303, "Сессия завершена")
            print(f"Успешно {checks} проверок")
        finally:
            server.terminate()
            server.wait(timeout=5)


if __name__ == "__main__":
    main()
