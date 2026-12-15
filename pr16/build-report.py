"""Сборка отчёта ПР 16. Требуется python-docx."""
from pathlib import Path
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

root = Path(__file__).resolve().parent
doc = Document()
section = doc.sections[0]
section.top_margin = section.bottom_margin = section.left_margin = section.right_margin = Inches(1)
for style in doc.styles:
    if style.type == 1:
        style.font.name = "Times New Roman"
        style.font.color.rgb = RGBColor.from_string("000000")
        fonts = style.element.xpath("./w:rPr/w:rFonts")
        if fonts:
            for attr in ("asciiTheme", "hAnsiTheme", "eastAsiaTheme", "cstheme"):
                fonts[0].attrib.pop(qn("w:" + attr), None)
doc.styles["Normal"].font.size = Pt(12)
doc.styles["Normal"].paragraph_format.space_after = Pt(6)
doc.styles["Normal"].paragraph_format.line_spacing = 1.1
doc.styles["Title"].font.size = Pt(18)
doc.styles["Heading 1"].font.size = Pt(15)
for border in doc.styles["Title"].element.xpath("./w:pPr/w:pBdr"):
    border.getparent().remove(border)
doc.add_heading("Практическая работа № 16", 0)
doc.add_paragraph("Управление проектами BugHunter")
doc.add_paragraph("Выполнила студентка Парфёнова Д. Г.")
doc.add_heading("Цель работы", 1)
doc.add_paragraph("Реализовать управление проектами через PHP, SQLite и PDO. Настроить права владельца и администратора и запретить удаление проектов с дефектами.")
doc.add_heading("База данных и права", 1)
doc.add_paragraph("Миграция добавляет projects.owner_id с внешним ключом на users.user_id. ID владельца берётся из сессии. Старые проекты без владельца может изменять администратор.")
table = doc.add_table(rows=0, cols=3)
table.style = "Table Grid"
for row in (
    ("Действие", "user", "admin"), ("Создание и просмотр", "Да", "Да"),
    ("Редактирование", "Свои", "Любые"), ("Удаление", "Свои без дефектов", "Любые без дефектов")
):
    for cell, value in zip(table.add_row().cells, row):
        cell.text = value
doc.add_heading("Защита и проверки", 1)
doc.add_paragraph("Запросы выполняются через PDO. Формы используют CSRF-токены, вывод экранируется. Условие отсутствия дефектов проверяется в DELETE. Успешно выполнены 23 HTTP-проверки и проверка миграции.")
images = [
    ("00-files.png", "Структура каталога pr16"),
    ("01-schema.png", "Структура таблицы projects из SQLite"),
    ("02-create.png", "Форма создания проекта"),
    ("03-list.png", "Список проектов"),
    ("04-edit.png", "Редактирование проекта"),
    ("05-delete.png", "Подтверждение удаления"),
    ("06-permissions.png", "Отказ в редактировании чужого проекта"),
]
for start in range(0, len(images), 2):
    doc.add_page_break()
    doc.add_heading("Снимки интерфейса и структуры", 1)
    for index, (filename, caption) in enumerate(images[start:start + 2], start + 1):
        doc.add_picture(str(root / "screenshots" / filename), width=Inches(5.5))
        p = doc.add_paragraph(f"Рисунок {index}. {caption}", style="Caption")
        p.paragraph_format.space_after = Pt(8)
doc.save(root / "PR16_Parfenova.docx")
