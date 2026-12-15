"""Build the ER diagram in SVG and PNG from the same layout."""
from pathlib import Path
from xml.sax.saxutils import escape
from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[1]
S = 2
W, H = 960, 910
im = Image.new("RGB", (W*S, H*S), "#f4faff")
draw = ImageDraw.Draw(im)
font_dir = Path("C:/Windows/Fonts")
def font(size, bold=False):
    return ImageFont.truetype(str(font_dir / ("arialbd.ttf" if bold else "arial.ttf")), size*S)
svg = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" role="img" aria-labelledby="title">',
       '<title id="title">ER-диаграмма BugHunter</title>',
       f'<rect width="{W}" height="{H}" fill="#f4faff"/>']
def line(points, color="#5288b0", width=2):
    draw.line([(x*S, y*S) for x,y in points], fill=color, width=width*S)
    coords = " ".join(f"{x},{y}" for x,y in points)
    svg.append(f'<polyline points="{coords}" fill="none" stroke="{color}" stroke-width="{width}"/>')
def rect(x,y,w,h,fill,stroke):
    draw.rectangle((x*S,y*S,(x+w)*S,(y+h)*S),fill=fill,outline=stroke,width=2*S)
    svg.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{fill}" stroke="{stroke}" stroke-width="2"/>')
def label(x,y,text,size=16,bold=False,color="#183b56"):
    draw.text((x*S,y*S),text,font=font(size,bold),fill=color,anchor="lt")
    svg.append(f'<text x="{x}" y="{y+size}" font-family="Arial,sans-serif" font-size="{size}" font-weight="{700 if bold else 400}" fill="{color}">{escape(text)}</text>')

edges = [
    ([(165,60),(165,22),(775,22),(775,60)],(450,5)),
    ([(290,130),(333,130),(333,295),(405,295),(405,330)],(340,148)),
    ([(290,195),(310,195),(310,310),(365,310),(365,330)],(292,245)),
    ([(775,215),(775,275),(545,275),(545,330)],(680,252)),
    ([(40,160),(16,160),(16,755),(40,755)],(19,455)),
    ([(165,60),(165,8),(932,8),(932,765),(900,765)],(912,470)),
    ([(400,600),(400,640),(165,640),(165,690)],(245,615)),
    ([(540,600),(540,640),(775,640),(775,690)],(675,615)),
]
for points, _ in edges:
    line(points)
tables = [
    (40,60,250,200,"users",["PK user_id","full_name","email (UNIQUE)","password_hash","role","active"]),
    (650,60,250,155,"projects",["PK project_id","code (UNIQUE)","name","FK lead_id"]),
    (345,330,250,270,"bugs",["PK bug_id","FK project_id","FK author_id","FK assignee_id","title, description","steps, results","severity, priority","status","attachments","created_at"]),
    (40,690,250,180,"comments",["PK comment_id","FK bug_id","FK user_id","body","created_at"]),
    (650,690,250,205,"bug_history",["PK history_id","FK bug_id","FK changed_by","field","old_val, new_val","created_at"]),
]
for x,y,w,h,name,fields in tables:
    rect(x,y,w,h,"#ffffff","#5288b0")
    rect(x,y,w,34,"#d4ebff","#5288b0")
    label(x+12,y+7,name,19,True)
    for i,field in enumerate(fields):
        label(x+12,y+43+i*21,field,15)
for i, (_, (x,y)) in enumerate(edges,1):
    rect(x,y,25,22,"#e4f3ff","#5288b0")
    label(x+5,y+2,str(i),14,True)
svg.append("</svg>")
(ROOT/"docs/er.svg").write_text("\n".join(svg), encoding="utf-8")
im.save(ROOT/"docs/er.png")
