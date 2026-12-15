"""Сборка отчёта ПР 17. Требуется python-docx."""
from pathlib import Path
from docx import Document
from docx.shared import Inches, Pt

root = Path(__file__).resolve().parent
doc = Document()
doc.styles["Normal"].font.name = "Times New Roman"
doc.styles["Normal"].font.size = Pt(12)
doc.add_heading("Практическая работа № 17", 0)
doc.add_paragraph("Карточки дефектов BugHunter")
doc.add_paragraph("Выполнила студентка Парфёнова Д. Г.")
for line in (root / "report.md").read_text(encoding="utf-8").splitlines():
    if line.startswith("## "):
        doc.add_heading(line[3:], 1)
    elif line and not line.startswith(("# ", "**")):
        doc.add_paragraph(line)
for file in sorted((root / "screenshots").glob("*.png")):
    doc.add_page_break()
    doc.add_picture(str(file), width=Inches(6))
    doc.add_paragraph(file.stem.replace("-", " "), style="Caption")
doc.save(root / "PR17_Parfenova.docx")
