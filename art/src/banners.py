"""Paperwing banners: a cut-paper invoice world seen from above.

python3 banners.py free|pro <out-dir> [fonts-dir]
Writes one HTML file per banner into <out-dir>/html and renders each to PNG with headless Chrome.
Every banner is drawn in one 1544x500 scene; each size picks a viewBox on it (no raster scaling).
Colours: desk #003D2E (light desk #E3ECE7), wing #FFE600. No brown. Work Sans (OFL), shipped in fonts/.
"""
import math, os, subprocess, sys, tempfile

GREEN, YELLOW, PAPER = "#003D2E", "#FFE600", "#F6F7F2"
CHROME = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"


def defs(light):
    a = ".22" if light else ".55"
    a2 = ".28" if light else ".45"
    return f'''<defs>
 <filter id="grain" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="0.9" numOctaves="3" seed="7"/><feColorMatrix values="0 0 0 0 0.1  0 0 0 0 0.15  0 0 0 0 0.12  0 0 0 .09 0"/><feComposite in2="SourceGraphic" operator="in"/></filter>
 <filter id="fibre" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="0.02 0.35" numOctaves="2" seed="11"/><feColorMatrix values="0 0 0 0 0.2  0 0 0 0 0.25  0 0 0 0 0.22  0 0 0 .045 0"/><feComposite in2="SourceGraphic" operator="in"/></filter>
 <filter id="desk" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="0.01 0.5" numOctaves="3" seed="3"/><feColorMatrix values="0 0 0 0 0  0 0 0 0 {'.3' if light else '.06'}  0 0 0 0 {'.25' if light else '.05'}  0 0 0 {'.10' if light else '.35'} 0"/><feComposite in2="SourceGraphic" operator="in"/></filter>
 <filter id="sh1" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur in="SourceAlpha" stdDeviation="8"/><feOffset dx="6" dy="10"/><feComponentTransfer><feFuncA type="linear" slope="{a}"/></feComponentTransfer><feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge></filter>
 <filter id="sh2" x="-30%" y="-80%" width="160%" height="300%"><feGaussianBlur in="SourceAlpha" stdDeviation="12"/><feOffset dx="18" dy="30"/><feComponentTransfer><feFuncA type="linear" slope="{a2}"/></feComponentTransfer><feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge></filter>
 <linearGradient id="flap" x1="0" x2="1"><stop offset="0" stop-color="#F3DB00"/><stop offset=".3" stop-color="{YELLOW}"/><stop offset="1" stop-color="#FFEB33"/></linearGradient>
 <linearGradient id="fold" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity="0"/><stop offset=".47" stop-color="{GREEN}" stop-opacity=".07"/><stop offset=".5" stop-color="{GREEN}" stop-opacity=".16"/><stop offset=".505" stop-color="#fff" stop-opacity=".9"/><stop offset=".53" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="{GREEN}" stop-opacity="0"/></linearGradient>
</defs>'''


def desk(light):
    c = "#E3ECE7" if light else GREEN
    return f'<rect x="-400" y="-400" width="2400" height="1400" fill="{c}"/><rect x="-400" y="-400" width="2400" height="1400" fill="{c}" filter="url(#desk)"/>'


def paper(path, cid, box, fold=True):
    """A sheet: shadowed shape, clipped grain and fibre, optional fold."""
    x, y, w, h = box
    f = f'<rect x="{x}" y="{y}" width="{w}" height="560" fill="url(#fold)"/>' if fold else ""
    return (f'<clipPath id="{cid}"><path d="{path}" clip-rule="evenodd"/></clipPath>'
            f'<g filter="url(#sh1)"><path d="{path}" fill="{PAPER}" fill-rule="evenodd"/></g>'
            f'<g clip-path="url(#{cid})"><rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{PAPER}" filter="url(#fibre)"/>'
            f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="{PAPER}" filter="url(#grain)" opacity=".9"/>{f}</g>')


def free_scene(simple):
    L, R, T, B = 282, 1262, 28, 900
    H, w = 1150, 56
    ys = [192, 264, 336]
    sheet = f"M{L} {T} H{R} V{B} H{L} Z " + " ".join(f"M{H} {y} H{R + 1} V{y + w} H{H} Z" for y in ys)
    flaps, creases = "", ""
    for y, (a, ln) in zip(ys, [(-30, 520), (-19, 370), (-9, 280)]):
        c, s = math.cos(math.radians(a)), math.sin(math.radians(a))
        k = 46
        pts = [(H, y), (H + ln * c, y + ln * s), (H + (ln - k) * c, y + w + (ln - k) * s), (H, y + w)]
        flaps += '<path d="M' + " L".join(f"{px:.1f} {py:.1f}" for px, py in pts) + ' Z" fill="url(#flap)"/>'
        creases += f'<path d="M{H} {y} V{y + w}" stroke="#D4C000" stroke-width="2"/>'
    body = f'''<text x="772" y="118" text-anchor="middle" font-size="68" font-weight="700" letter-spacing="12" fill="{GREEN}">PAPERWING</text>
 <rect x="342" y="144" width="860" height="3" fill="{GREEN}"/>
 <text x="342" y="190" font-size="21" font-weight="700" fill="{GREEN}">INVOICE 2026-00142</text>'''
    if not simple:
        body += f'''<text x="1100" y="190" text-anchor="end" font-size="21" fill="#33564B">EN 16931</text>
 <g fill="#C3D1CA"><rect x="342" y="226" width="300" height="10"/><rect x="342" y="292" width="240" height="10"/><rect x="342" y="358" width="330" height="10"/><rect x="960" y="226" width="110" height="10"/><rect x="980" y="292" width="90" height="10"/><rect x="950" y="358" width="120" height="10"/></g>'''
    else:
        body += '<g fill="#C3D1CA"><rect x="342" y="240" width="360" height="14"/><rect x="342" y="330" width="280" height="14"/></g>'
    body += f'''<rect x="342" y="412" width="728" height="2" fill="#9FB4AC"/>
 <text x="1070" y="456" text-anchor="end" font-size="26" font-weight="700" fill="{GREEN}">EUR 386.20</text>'''
    return (f'<g transform="rotate(4 772 300)" filter="url(#sh1)"><rect x="360" y="60" width="960" height="900" fill="#D5E0D9"/></g>'
            f'<g transform="rotate(-1.6 772 300)">{paper(sheet, "s0", (L, T, R - L, B - T))}{body}'
            f'<g filter="url(#sh2)">{flaps}</g>{creases}</g>')


def pro_scene(simple):
    """A stack of invoices fanned out and held by a yellow paper band, and a separate credit note."""
    out = []
    for i, ang in enumerate([-13, -8.5, -4, 3.5]):
        sid = f"f{i}"
        p = "M330 40 H950 V900 H330 Z"
        num = ""
        out.append(f'<g transform="rotate({ang} 640 760)">{paper(p, sid, (330, 40, 620, 860), fold=False)}{num}</g>')
    top = f'''<g transform="rotate(-1 640 760)">{paper("M330 30 H950 V900 H330 Z", "ft", (330, 30, 620, 870))}
 <text x="610" y="104" text-anchor="middle" font-size="58" font-weight="700" letter-spacing="9" fill="{GREEN}">PAPERWING</text>
 <rect x="372" y="128" width="536" height="3" fill="{GREEN}"/>
 <g filter="url(#sh1)"><rect x="838" y="66" width="74" height="36" fill="url(#flap)"/></g><text x="875" y="92" text-anchor="middle" font-size="20" font-weight="700" letter-spacing="3" fill="{GREEN}">PRO</text>
 <text x="372" y="172" font-size="20" font-weight="700" fill="{GREEN}">INVOICE 2026-00142</text>
 {'' if simple else '<g fill="#C3D1CA"><rect x="372" y="206" width="250" height="10"/><rect x="800" y="206" width="100" height="10"/></g>'}
</g>'''
    out.append(top)
    # yellow band holding the stack (bulk export), with a crease where it wraps each side
    band = (f'<g filter="url(#sh2)"><path d="M250 300 L1030 282 L1032 350 L252 368 Z" fill="url(#flap)"/></g>'
            f'<path d="M318 298 L320 366 M962 284 L964 352" stroke="#D4C000" stroke-width="2"/>'
            f'<text x="640" y="336" text-anchor="middle" font-size="22" font-weight="700" letter-spacing="6" fill="{GREEN}" transform="rotate(-1.3 640 330)">EXPORT · DECEMBER 2026</text>')
    out.append(band)
    cn = f'''<g transform="rotate(6 1250 300)">{paper("M1085 70 H1435 V900 H1085 Z", "cn", (1085, 70, 350, 830), fold=False)}
 <text x="1260" y="130" text-anchor="middle" font-size="30" font-weight="700" letter-spacing="3" fill="{GREEN}">CREDIT NOTE</text>
 <rect x="1115" y="150" width="290" height="2" fill="{GREEN}"/>
 <text x="1115" y="190" font-size="19" font-weight="700" fill="{GREEN}">CN-2026-00001</text>
 {'' if simple else '<text x="1115" y="216" font-size="17" fill="#33564B">for 2026-00138</text><g fill="#C3D1CA"><rect x="1115" y="250" width="200" height="10"/><rect x="1115" y="300" width="150" height="10"/></g>'}
 <text x="1405" y="{400 if not simple else 300}" text-anchor="end" font-size="24" font-weight="700" fill="{GREEN}">EUR −54.34</text>
</g>'''
    out.append(cn)
    return "".join(out)


SIZES = {
    "free": [
        ("banner-1544x500", 1544, 500, "0 0 1544 500", False, False),
        ("banner-772x250", 772, 250, "0 0 1544 500", True, False),
        ("banner-dark", 1280, 400, "0 9 1544 482", False, False),
        ("banner-light", 1280, 400, "0 9 1544 482", False, True),
        ("social-preview", 1280, 640, "110 -60 1360 680", False, False),
    ],
    "pro": [
        ("banner-dark", 1280, 400, "0 9 1544 482", False, False),
        ("banner-light", 1280, 400, "0 9 1544 482", False, True),
        ("social-preview", 1280, 640, "140 -60 1360 680", False, False),
    ],
}


def main():
    product, out = sys.argv[1], os.path.abspath(sys.argv[2])
    fonts = os.path.abspath(sys.argv[3] if len(sys.argv) > 3 else os.path.join(os.path.dirname(__file__), "fonts"))
    os.makedirs(os.path.join(out, "html"), exist_ok=True)
    scene = free_scene if product == "free" else pro_scene
    for name, w, h, vb, simple, light in SIZES[product]:
        svg = (f'<svg width="{w}" height="{h}" viewBox="{vb}" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">'
               f'{defs(light)}{desk(light)}{scene(simple)}</svg>')
        page = (f'<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
                f'@font-face{{font-family:WS;src:url("file://{fonts}/WorkSans-Regular.ttf");font-weight:400}}'
                f'@font-face{{font-family:WS;src:url("file://{fonts}/WorkSans-Bold.ttf");font-weight:700}}'
                f'html,body{{margin:0;width:{w}px;height:{h}px;overflow:hidden}}svg{{display:block}}text{{font-family:WS}}'
                f'</style></head><body>{svg}</body></html>')
        hp = os.path.join(out, "html", name + ".html")
        open(hp, "w").write(page)
        for attempt in range(3):  # headless Chrome now and then exits early; a fresh profile and a retry fix it
            with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as prof:
                r = subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--no-first-run",
                                    f"--user-data-dir={prof}", "--allow-file-access-from-files", f"--window-size={w},{h}",
                                    f"--screenshot={os.path.join(out, name + '.png')}", "file://" + hp],
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            if r.returncode == 0:
                break
        else:
            sys.exit(f"Chrome could not render {name}")
        print(name, w, h)


if __name__ == "__main__":
    main()
