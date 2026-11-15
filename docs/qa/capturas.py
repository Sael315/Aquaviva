"""Capturas de las vistas de AquaViva a 375/768/1366 px + errores de consola.
Uso: python capturas.py <prefijo> [vista ...]   (prefijo '' -> <vista>_<ancho>.png; 'antes_' -> antes_<vista>_<ancho>.png)
Opciones por env: LANG=en, BASE=http://localhost:8765, FULL=1 (página completa)."""
import os, sys
from playwright.sync_api import sync_playwright

BASE = os.environ.get('BASE', 'http://localhost:8765')
LANG = os.environ.get('AVLANG', 'es')
OUT = r'C:\AquaViva\docs\capturas'
VISTAS = {
    'landing': '/?lang={l}',
    'panel': '/?route=dashboard&lang={l}',
    'mapa': '/?route=mapa&lang={l}',
    'ficha': '/?route=parcela&id=5&lang={l}',
    'calendario': '/?route=calendario&lang={l}',
    'rotacion': '/?route=rotacion&lang={l}',
    'prototipos': '/?route=prototipos&lang={l}',
    'fuentes': '/?route=fuentes&lang={l}',
    'sobre': '/?route=sobre&lang={l}',
}
pref = sys.argv[1] if len(sys.argv) > 1 else ''
sel = sys.argv[2:] or list(VISTAS)
suf = '' if LANG == 'es' else '_en'
errores = []
with sync_playwright() as p:
    b = p.chromium.launch()
    for v in sel:
        for w, h in [(375, 812), (768, 1024), (1366, 800)]:
            ctx = b.new_context(viewport={'width': w, 'height': h}, device_scale_factor=1)
            pg = ctx.new_page()
            errs = []
            pg.on('console', lambda m, errs=errs: errs.append(m.text) if m.type == 'error' else None)
            pg.on('pageerror', lambda e, errs=errs: errs.append(str(e)))
            pg.goto(BASE + VISTAS[v].format(l=LANG), wait_until='networkidle', timeout=90000)
            pg.wait_for_timeout(1500)
            ancho = pg.evaluate('document.documentElement.scrollWidth')
            f = os.path.join(OUT, f'{pref}{v}{suf}_{w}.png')
            pg.screenshot(path=f, full_page=(v != 'mapa'))
            try:
                from PIL import Image
                im = Image.open(f).convert('RGB').quantize(256)
                im.save(f, optimize=True)
            except Exception:
                pass
            if ancho > w + 1:
                errs.append(f'DESBORDE horizontal: scrollWidth={ancho}')
            for e in errs:
                errores.append(f'{v} {w}: {e}')
            ctx.close()
    b.close()
print('\n'.join(errores) or 'sin errores de consola')
