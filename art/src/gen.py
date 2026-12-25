"""Paperwing art from one geometry. python gen.py (fonttools) -> SVGs in this folder and out/."""
import os, math
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
H = os.path.dirname(os.path.abspath(__file__))
FONT = "WorkSans"   # swap to SpaceGrotesk once the OFL files are in fonts/
GREEN, YELLOW, INK, PAPER, MINT = "#003D2E", "#FFE600", "#0B1F19", "#FFFFFF", "#CFE3DB"
T30 = math.tan(math.radians(30))

def mark_paths(s=1.0, dx=0.0, dy=0.0):
    """Page (with three cut text lines) and a wing of three paper strips rising at 30 degrees. 256 box."""
    P = lambda x, y: f"{(x - 8) * s + dx:.2f} {(y + 4) * s + dy:.2f}"
    page = (f"M{P(36,72)}L{P(136,72)}L{P(136,216)}L{P(36,216)}Z "
            f"M{P(56,96)}L{P(112,96)}L{P(112,110)}L{P(56,110)}Z "
            f"M{P(56,124)}L{P(100,124)}L{P(100,138)}L{P(56,138)}Z "
            f"M{P(56,182)}L{P(118,182)}L{P(118,196)}L{P(56,196)}Z")
    wing = ""
    for k, L in enumerate((90, 70, 50)):
        y0 = 84 + k * 30; r = L * T30
        wing += f"M{P(146,y0+20)}L{P(146,y0)}L{P(146+L,y0-r)}L{P(146+L,y0+20-r)}Z "
    return page, wing

def glyphs(text, size, x, y, weight="Bold"):
    f = TTFont(os.path.join(H, "fonts", f"{FONT}-{weight}.ttf")); gs = f.getGlyphSet(); cm = f.getBestCmap()
    k = size / f["head"].unitsPerEm; out = []; cx = x
    for ch in text:
        g = cm[ord(ch)]; pen = SVGPathPen(gs); gs[g].draw(TransformPen(pen, (k, 0, 0, -k, cx, y)))
        out.append(pen.getCommands()); cx += f["hmtx"][g][0] * k
    return " ".join(out), cx - x

def svg(w, h, body, bg=None):
    r = f'<rect width="{w}" height="{h}" fill="{bg}"/>' if bg else ""
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}">{r}{body}</svg>\n'

def mark(pf, wf, edge=None, **kw):
    p, w = mark_paths(**kw)
    st = f' stroke="{edge}" stroke-width="{5*kw.get("s",1):.2f}" stroke-linejoin="miter"' if edge else ""
    return f'<path fill="{pf}" fill-rule="evenodd" d="{p}"/><path fill="{wf}"{st} d="{w}"/>'

def W(name, s):
    path = os.path.join(H, name); os.makedirs(os.path.dirname(path), exist_ok=True); open(path, "w").write(s)

W("logo.svg", svg(256, 256, mark(GREEN, GREEN)))
W("logo-colour.svg", svg(256, 256, mark(GREEN, YELLOW, edge=GREEN)))
W("logo-reversed.svg", svg(256, 256, mark(PAPER, YELLOW), GREEN))
W("icon.svg", svg(256, 256, mark(PAPER, YELLOW, s=0.9, dx=12, dy=8), GREEN))
for pro in (False, True):
    name = "Paperwing Pro" if pro else "Paperwing"
    wm, ww = glyphs(name, 150, 290, 186)
    W(f"lockup{'-pro' if pro else ''}.svg", svg(int(290 + ww + 24), 256, mark(GREEN, YELLOW, edge=GREEN) + f'<path fill="{INK}" d="{wm}"/>'))

def banner(w, h, dark=True, title=110, line=28, tag="EU e-invoices from every WooCommerce order", pro=False, stack=False):
    bg, fg, sub = (GREEN, PAPER, MINT) if dark else (PAPER, INK, "#2E4A40")
    pf, edge = (PAPER, None) if dark else (GREEN, GREEN)
    m = round(min(w, h) * (0.12 if stack else 0.16))
    name = "Paperwing Pro" if pro else "Paperwing"
    if stack:
        ms = (h * 0.50) / 256; mk = mark(pf, YELLOW, edge, s=ms, dx=m - 28 * ms, dy=m - 32 * ms)
        base = h - m - line * 2.2
    else:
        ms = (h - 2 * m) / 256 * 1.12
        mk = mark(pf, YELLOW, edge, s=ms, dx=w - m - 228 * ms, dy=(h - 256 * ms) / 2 - 2 * ms)
        base = h / 2 + title * 0.12
    t, tw = glyphs(name, title, m, base)
    tl, _ = glyphs(tag, line, m + title * 0.03, base + line * 1.9, "Regular")
    cb, cw = glyphs("Codeboiler", max(11, line * 0.6), 0, 0, "Regular")
    cb, _ = glyphs("Codeboiler", max(11, line * 0.6), (w - m - cw) if stack else m + title * 0.03,
                   (base + line * 1.9) if stack else h - m * 0.55, "Regular")
    return svg(w, h, mk + f'<path fill="{fg}" d="{t}"/><path fill="{sub}" d="{tl}"/><path fill="{sub}" d="{cb}"/>', bg)

for pro, suf in ((False, ""), (True, "-pro")):
    tag = "Peppol sending, credit notes and exports" if pro else "EU e-invoices from every WooCommerce order"
    W(f"out/banner-1544x500{suf}.svg", banner(1544, 500, title=112, line=30, tag=tag, pro=pro))
    W(f"out/banner-772x250{suf}.svg", banner(772, 250, title=60, line=16, pro=pro,
      tag="Peppol for Paperwing" if pro else "EU e-invoices for WooCommerce"))
    W(f"out/social-preview{suf}.svg", banner(1280, 640, title=112, line=30, tag=tag, pro=pro, stack=True))
    W(f"out/banner-dark{suf}.svg", banner(1280, 400, title=92, line=25, tag=tag, pro=pro))
    W(f"out/banner-light{suf}.svg", banner(1280, 400, dark=False, title=92, line=25, tag=tag, pro=pro))
print("ok")
