"""Сборка отчёта из report.md, результатов тестов и снимков."""
import json
from pathlib import Path
from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor
from PIL import Image

root = Path(__file__).resolve().parent
doc = Document()
section = doc.sections[0]
section.page_width, section.page_height = Cm(21), Cm(29.7)
section.top_margin = section.bottom_margin = Cm(2)
section.left_margin, section.right_margin = Cm(2.2), Cm(1.8)
for style in doc.styles:
    if style.type == 1:
        style.font.name = "Times New Roman"
        style.font.color.rgb = RGBColor.from_string("18352C")
normal = doc.styles["Normal"]
normal.font.size = Pt(12)
normal.paragraph_format.space_after = Pt(6)
for name in ("Title", "Heading 1", "Heading 2"):
    doc.styles[name].font.size = Pt(18 if name == "Title" else 15 if name == "Heading 1" else 13)
for border in doc.styles["Title"].element.xpath("./w:pPr/w:pBdr"):
    border.getparent().remove(border)
footer = section.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
footer.add_run("BugHunter  ·  ПР 20  |  ")
field = OxmlElement("w:fldSimple")
field.set(qn("w:instr"), "PAGE")
footer._p.append(field)

sections = []
for line in (root / "report.md").read_text(encoding="utf-8").splitlines():
    if line.startswith("## "):
        sections.append([line[3:], []])
    elif line and not line.startswith("# ") and sections:
        sections[-1][1].append(line)

def section_text(item):
    title, paragraphs = item
    doc.add_heading(title, 1)
    for paragraph in paragraphs:
        doc.add_paragraph(paragraph)

doc.add_paragraph("ПРОЕКТИРОВАНИЕ ВЕБ-ПРИЛОЖЕНИЙ").alignment = WD_ALIGN_PARAGRAPH.CENTER
doc.add_paragraph()
p = doc.add_heading("Практическая работа № 20", 0)
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
p = doc.add_paragraph("Итоговое тестирование и аудит BugHunter")
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
doc.add_paragraph()
doc.add_paragraph("Выполнила Парфёнова Д. Г.").alignment = WD_ALIGN_PARAGRAPH.CENTER
doc.add_page_break()
for item in sections[1:6]:
    section_text(item)
cases = json.loads((root / "test-results.json").read_text(encoding="utf-8"))
widths = [Cm(3.6), Cm(7.7), Cm(5.7)]
for start in [0]:
    if start:
        doc.add_page_break()
    table = doc.add_table(rows=0, cols=3)
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    for col, width in zip(table.columns, widths):
        col.width = width
    rows = [("ID и сценарий", "Предусловия, шаги, данные", "Результат")] + [
        (c["id"] + "\n" + c["name"],
         "До: " + c["precondition"] + "\nШаги: " + c["steps"] + "\nДанные: " + c["data"],
         "Ожидалось: " + c["expected"] + "\nПолучено: " + c["actual"] + "\n" + c["status"])
        for c in cases]
    for i, values in enumerate(rows):
        row = table.add_row()
        row._tr.get_or_add_trPr().append(OxmlElement("w:cantSplit"))
        if i == 0:
            row._tr.get_or_add_trPr().append(OxmlElement("w:tblHeader"))
        for cell, value, width in zip(row.cells, values, widths):
            cell.width = width
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
            cell.text = value
            for para in cell.paragraphs:
                para.paragraph_format.space_after = Pt(2)
                for run in para.runs:
                    run.font.size = Pt(10)
                    run.bold = i == 0
            if i == 0:
                shade = OxmlElement("w:shd")
                shade.set(qn("w:fill"), "DDEBE3")
                cell._tc.get_or_add_tcPr().append(shade)
for item in sections[6:9]:
    section_text(item)
doc.add_paragraph(f"Всего случаев {len(cases)}. Успешно {sum(c['status'] == 'PASS' for c in cases)}.")
section_text(sections[9])
for path in sorted((root / "screenshots").glob("*.png")):
    doc.add_page_break()
    with Image.open(path) as image:
        w, h = image.size
    width = min(16.5, 21.5 * w / h)
    doc.add_picture(str(path), width=Cm(width))
    doc.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
    doc.add_paragraph({
        "01": "Рисунок 1. Список дефектов",
        "02": "Рисунок 2. Карточка, комментарий и история",
        "03": "Рисунок 3. Dashboard",
        "04": "Рисунок 4. Результаты аудита",
    }[path.name[:2]], style="Caption")
section_text(sections[10])
doc.save(root / "PR20_Parfenova.docx")
