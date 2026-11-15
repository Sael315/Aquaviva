"""La app es 100 % pública: cada vista abre sin login (ventana nueva, sin cookies = incógnito), sin redirigir a login,
y el único acceso del equipo visible es el enlace pequeño del pie. Uso: python docs/qa/publico.py [base] [base2 ...]"""
import re, sys
from playwright.sync_api import sync_playwright

BASES = sys.argv[1:] or ['http://localhost:8765']
RUTAS = ['', 'dashboard', 'mapa', 'parcela&id=1', 'calendario', 'rotacion', 'prototipos', 'fuentes', 'sobre']
fallos, errs = [], []
with sync_playwright() as p:
    b = p.chromium.launch()
    for base in BASES:
        for lang in ['es', 'en']:
            for ruta in RUTAS:
                ctx = b.new_context(viewport={'width': 1366, 'height': 900})   # contexto nuevo = sin cookies (incógnito)
                pg = ctx.new_page()
                pg.on('pageerror', lambda e: errs.append(f'{base} {ruta} {e}'))
                url = f'{base}/?route={ruta}&lang={lang}' if ruta else f'{base}/?lang={lang}'
                r = pg.goto(url, wait_until='domcontentloaded', timeout=120000)
                pg.wait_for_timeout(2500)
                final = pg.url
                if r is None or r.status != 200:
                    fallos.append(f'{url}: HTTP {r.status if r else "?"}')
                if 'route=login' in final or final.rstrip('/').endswith('/login'):
                    fallos.append(f'{url}: redirige a login ({final})')
                # Enlaces visibles al login: solo el del pie
                vis = pg.evaluate("""() => [...document.querySelectorAll('a[href*="login"]')]
                    .filter(a => a.getClientRects().length && getComputedStyle(a).visibility !== 'hidden')
                    .map(a => (a.closest('footer') ? 'pie' : 'fuera') + ':' + a.textContent.trim())""")
                fuera = [v for v in vis if v.startswith('fuera')]
                if fuera:
                    fallos.append(f'{url}: enlace a login fuera del pie: {fuera}')
                if not [v for v in vis if v.startswith('pie')]:
                    fallos.append(f'{url}: falta «Acceso del equipo» en el pie')
                txt = pg.locator('main').inner_text() if pg.locator('main').count() else ''
                if re.search(r'inicia sesión|sign in', txt, re.I):
                    fallos.append(f'{url}: el contenido invita a iniciar sesión')
                ctx.close()
    b.close()
print('\n'.join(errs) or 'sin errores de página')
print('\n'.join(fallos) or f'todo OK: {len(RUTAS) * 2 * len(BASES)} vistas abren sin login')
