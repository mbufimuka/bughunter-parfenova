"""Generate the PR 14 report. Requires python-docx."""
from pathlib import Path
from docx import Document
from docx.shared import Pt, RGBColor

root = Path(__file__).resolve().parent
doc = Document()
normal = doc.styles["Normal"]
normal.font.name = "Arial"
normal.font.size = Pt(11)
for name in ("Title", "Heading 1", "Heading 2"):
    doc.styles[name].font.color.rgb = RGBColor.from_string("1767A6")
doc.add_heading("Практическая работа № 14", 0)
doc.add_paragraph("BugHunter · SQLite и PHP PDO")
doc.add_paragraph("Выполнила студентка Парфёнова Д. Г.")
doc.add_page_break()
doc.add_heading("Цель работы", 1)
doc.add_paragraph("Создать реляционную базу BugHunter, настроить связи и ограничения, подключить PHP через PDO и выполнить проверочную выборку.")
doc.add_heading("Схема базы данных", 1)
doc.add_paragraph("users (1) ── (N) bugs (N) ── (1) projects")
table = doc.add_table(rows=1, cols=3)
table.style = "Table Grid"
for cell, value in zip(table.rows[0].cells, ("Таблица", "Ключи", "Поля")):
    cell.text = value
for values in (
    ("users", "user_id PK", "full_name, email, password_hash, role"),
    ("projects", "project_id PK", "code, name, description"),
    ("bugs", "bug_id PK; project_id, author_id FK", "title, description, status, priority"),
):
    for cell, value in zip(table.add_row().cells, values):
        cell.text = value
doc.add_paragraph("NOT NULL задаёт обязательные поля, UNIQUE обеспечивает уникальность email и кода проекта, CHECK ограничивает значения статуса и приоритета. DEFAULT задаёт начальные значения.")
doc.add_heading("Подключение и проверка", 1)
doc.add_paragraph("PDO работает в режиме исключений. В каждом подключении включены внешние ключи. Выборка соединяет три таблицы и принимает поисковую строку через параметр.")
doc.add_paragraph("Команды проверки: php init.php и php test.php. Автоматические проверки используют отдельную базу в памяти.")
doc.add_heading("Обработка ошибок", 1)
doc.add_paragraph("При ошибке инициализации транзакция откатывается. Веб-страница выводит нейтральное сообщение, технические сведения направляются в журнал. HTML-вывод экранируется.")
doc.add_heading("Листинги", 1)
for filename in ("schema.sql", "db.php", "init.php", "index.php", "test.php"):
    doc.add_heading(filename, 2)
    paragraph = doc.add_paragraph()
    run = paragraph.add_run((root / filename).read_text(encoding="utf-8"))
    run.font.name = "Consolas"
    run.font.size = Pt(8)
doc.add_heading("Вывод", 1)
doc.add_paragraph("Создана база с тремя связанными таблицами. Реализованы подключение PDO, проверочная выборка и обработка ошибок. Результаты можно проверить в браузере и командой php test.php.")
doc.save(root / "PR14_Parfenova.docx")
