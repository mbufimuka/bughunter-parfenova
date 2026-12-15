"""Generate the DOCX report with python-docx."""
from pathlib import Path
from docx import Document
from docx.shared import Pt, RGBColor

root = Path(__file__).resolve().parent
doc = Document()
doc.styles["Normal"].font.name = "Arial"
doc.styles["Normal"].font.size = Pt(11)
for style in ("Title", "Heading 1", "Heading 2"):
    doc.styles[style].font.color.rgb = RGBColor.from_string("1767A6")
doc.add_heading("Практическая работа № 15", 0)
doc.add_paragraph("BugHunter · Регистрация и авторизация на PHP")
doc.add_paragraph("Выполнила студентка Парфёнова Д. Г.")
doc.add_page_break()
for line in (root / "report.md").read_text(encoding="utf-8").splitlines():
    if not line or line.startswith("# ") or line.startswith("**") or line.startswith("|"):
        continue
    if line.startswith("## "):
        doc.add_heading(line[3:], 1)
    else:
        doc.add_paragraph(line.replace("**", ""))
    if line == "## Разграничение прав":
        table = doc.add_table(rows=0, cols=3)
        table.style = "Table Grid"
        for values in (
            ("Действие", "user", "admin"), ("Создание дефекта", "Да", "Да"),
            ("Просмотр", "Свои", "Все"), ("Смена статуса", "Нет", "Да")
        ):
            for cell, value in zip(table.add_row().cells, values):
                cell.text = value
doc.add_heading("Листинги", 1)
for filename in ("auth.php", "db.php", "bugs.php", "index.php"):
    doc.add_heading(filename, 2)
    run = doc.add_paragraph().add_run((root / filename).read_text(encoding="utf-8"))
    run.font.name = "Consolas"
    run.font.size = Pt(8)
doc.save(root / "PR15_Parfenova.docx")
