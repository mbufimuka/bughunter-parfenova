from pathlib import Path
from docx import Document
from docx.shared import Inches, Pt

root = Path(__file__).resolve().parent
doc = Document()
doc.styles["Normal"].font.name = "Times New Roman"
doc.styles["Normal"].font.size = Pt(12)
doc.add_heading("Практическая работа № 19", 0)
doc.add_paragraph("BugHunter · Парфёнова Д. Г.")
for line in (root / "report.md").read_text(encoding="utf-8").splitlines():
    if line.startswith("## "):
        doc.add_heading(line[3:], 1)
    elif line and not line.startswith("# "):
        doc.add_paragraph(line)
table = doc.add_table(rows=0, cols=3)
table.style = "Table Grid"
for row in [("Из", "В", "Роль"), ("New", "Review", "tester"),
            ("Review", "Confirmed / Rejected", "tester"), ("Confirmed", "In Progress", "developer"),
            ("In Progress", "Fixed", "developer"), ("Fixed", "Closed / In Progress", "tester")]:
    for cell, value in zip(table.add_row().cells, row):
        cell.text = value
for image in sorted((root / "screenshots").glob("*.png")):
    doc.add_page_break()
    doc.add_picture(str(image), width=Inches(4.5))
    doc.add_paragraph(image.stem.replace("-", " "), style="Caption")
doc.save(root / "PR19_Parfenova.docx")
