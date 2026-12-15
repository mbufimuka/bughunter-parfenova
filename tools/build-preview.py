"""Generate the static design preview from the specification files."""
from pathlib import Path
from html import escape
import re
root = Path(__file__).resolve().parents[1]

def inline(text):
    text = escape(text)
    text = re.sub(r'`([^`]+)`', r'<code>\1</code>', text)
    text = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', r'<a href="\2">\1</a>', text)
    return text

def render(path, skip_first_heading=True):
    lines = (root/path).read_text(encoding="utf-8").splitlines()
    out, i = [], 0
    while i < len(lines):
        s = lines[i].strip()
        if not s:
            i += 1
        elif s.startswith("# "):
            if not skip_first_heading: out.append("<h2>"+inline(s[2:])+"</h2>")
            i += 1
        elif s.startswith("## "):
            out.append("<h2>"+inline(s[3:])+"</h2>"); i += 1
        elif s.startswith("|"):
            rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                cells = [c.strip() for c in lines[i].strip().strip("|").split("|")]
                if not all(re.fullmatch(r":?-+:?", c) for c in cells): rows.append(cells)
                i += 1
            out.append('<div class="table-wrap"><table>')
            for n, cells in enumerate(rows):
                tag = "th" if n == 0 else "td"
                out.append("<tr>"+"".join(f"<{tag}>{inline(c)}</{tag}>" for c in cells)+"</tr>")
            out.append("</table></div>")
        elif re.match(r"^\d+\. ", s):
            out.append("<ol>")
            while i < len(lines) and re.match(r"^\d+\. ", lines[i].strip()):
                out.append("<li>"+inline(re.sub(r"^\d+\. ", "", lines[i].strip()))+"</li>"); i += 1
            out.append("</ol>")
        else:
            if not s.startswith("!["): out.append("<p>"+inline(s)+"</p>")
            i += 1
    return "\n".join(out)

requirements = render("docs/requirements.md")
permissions = render("docs/permissions.md")
relations = render("docs/er.md").replace('href="../database/', 'href="database/').replace('href="relations.mmd"', 'href="docs/relations.mmd"')
html = f'''<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>BugHunter — проектирование</title><link rel="stylesheet" href="web/style.css">
<script src="web/theme.js" defer></script></head><body>
<nav aria-label="Разделы"><a href="#home">Главная</a><a href="#requirements">Требования</a>
<a href="#permissions">Права</a><a href="#er">ER-диаграмма</a><button type="button" id="theme" aria-pressed="false">Тёмная тема</button></nav>
<hr><main><section id="home"><h1>BugHunter</h1><p class="muted">Практическая работа № 13 · Парфёнова Д. Г.</p>
<p>Анализ предметной области и проектирование системы учёта дефектов.</p></section>
<section id="requirements"><h2>Спецификация требований</h2>{requirements}</section><hr>
<section id="permissions"><h2>Матрица прав</h2>{permissions}</section><hr>
<section id="er"><h2>Логическая ER-диаграмма</h2>
<img class="diagram" src="docs/er.svg" alt="Пять сущностей BugHunter и восемь связей, перечисленных ниже">
{relations}</section></main></body></html>'''
(root/"index.html").write_text(html, encoding="utf-8")
