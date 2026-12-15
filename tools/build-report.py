"""Build the PR 13 report from the project specification."""
from pathlib import Path
import re
from docx import Document
from docx.shared import Inches, Pt, RGBColor

root = Path(__file__).resolve().parents[1]
doc = Document()
section = doc.sections[0]
section.page_width, section.page_height = Inches(8.5), Inches(11)
section.top_margin = section.bottom_margin = section.left_margin = section.right_margin = Inches(1)
for style in doc.styles:
    if style.type == 1:
        style.font.name = "Arial"
        style.font.color.rgb = RGBColor.from_string("23384A")
doc.styles["Normal"].font.size = Pt(11)
doc.styles["Normal"].paragraph_format.space_after = Pt(6)
doc.styles["Title"].font.size = Pt(22)
doc.styles["Title"].font.color.rgb = RGBColor.from_string("1265A5")
doc.styles["Heading 1"].font.color.rgb = RGBColor.from_string("1265A5")
doc.add_heading("Практическая работа № 13", 0)
doc.add_paragraph("Анализ предметной области и проектирование ИС BugHunter")
doc.add_paragraph("Выполнила студентка Парфёнова Д. Г.")
doc.add_page_break()

def plain(text):
    return re.sub(r"`([^`]+)`", r"\1", text)

def add_markdown(path):
    lines = (root/path).read_text(encoding="utf-8").splitlines()
    i = 0
    while i < len(lines):
        s = lines[i].strip()
        if not s or s.startswith("# "):
            i += 1
        elif s.startswith("## "):
            doc.add_heading(s[3:], 2); i += 1
        elif s.startswith("|"):
            rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                cells = [c.strip() for c in lines[i].strip().strip("|").split("|")]
                if not all(re.fullmatch(r":?-+:?", c) for c in cells):
                    rows.append(cells)
                i += 1
            table = doc.add_table(rows=0, cols=len(rows[0]))
            table.style = "Table Grid"
            for n, values in enumerate(rows):
                cells = table.add_row().cells
                for cell, value in zip(cells, values):
                    cell.text = plain(value)
                    for run in cell.paragraphs[0].runs:
                        run.font.size = Pt(9)
                        run.bold = n == 0
        else:
            doc.add_paragraph(plain(s), style="List Number" if re.match(r"^\d+\. ", s) else None)
            i += 1

doc.add_heading("1. Спецификация требований", 1)
add_markdown("docs/requirements.md")
doc.add_page_break()
doc.add_heading("2. Матрица прав", 1)
add_markdown("docs/permissions.md")
doc.add_page_break()
doc.add_heading("3. Логическая ER-диаграмма", 1)
doc.add_picture(str(root/"docs/er.png"), width=Inches(6.3))
doc.add_paragraph("Связи 1:M по номерам")
table = doc.add_table(rows=0, cols=2)
table.style = "Table Grid"
for a,b in [
    ("1", "users → projects · lead_id"),
    ("2", "users → bugs · author_id"),
    ("3", "users → bugs · assignee_id"),
    ("4", "projects → bugs · project_id"),
    ("5", "users → comments · user_id"),
    ("6", "users → bug_history · changed_by"),
    ("7", "bugs → comments · bug_id"),
    ("8", "bugs → bug_history · bug_id"),
]:
    cells = table.add_row().cells
    cells[0].text, cells[1].text = a,b
doc.save(root/"docs/PR13_Parfenova.docx")
