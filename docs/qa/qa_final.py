"""QA final (una sola pasada): ES/EN, 375 y 1366 px, contexto nuevo por vista (= incógnito). Uso: python docs/qa/qa_final.py [base]
   - Todas las vistas abren (200), sin login ni enlaces a login, sin errores de consola, sin desborde ni claves sin traducir.
   - Panel: prototipo AR-001 desplegable (en vivo / última lectura), fuentes desplegables con frescura, papelera y demo.
   - Mapa: «Agregar parcela» guarda directo (botón «Guardar parcela», sin «Probar»)."""
import re, sys
from playwright.sync_api import sync_playwright
B = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8765'
O = 'C:/AquaViva/docs/capturas/'
RUTAS = ['', 'dashboard', 'mapa', 'parcela&id=1', 'calendario', 'rotacion', 'prototipos', 'fuentes', 'sobre', 'moderacion']
errs, fallos = [], []
CLAVES = re.compile(r'\b(?:pp|cal|ges|cul|rep|mod|pi|fpi|mapa|sen|dp|df|pap|dash|ia)\.[a-z_]{3,}\b')
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 900), (375, 812)]:
            for ruta in RUTAS:
                ctx = b.new_context(viewport={'width': w, 'height': h})
                pg = ctx.new_page()
                pg.on('pageerror', lambda e, r=ruta: errs.append(f'{lang} {w} {r}: {e}'))
                pg.on('console', lambda m, r=ruta: errs.append(f'{lang} {w} {r}: {m.text}') if m.type == 'error' else None)
                url = f'{B}/?route={ruta}&lang={lang}' if ruta else f'{B}/?lang={lang}'
                r = None
                for intento in range(4):   # la red local puede cortarse: reintenta la carga
                    try:
                        r = pg.goto(url, wait_until='domcontentloaded', timeout=120000)
                        break
                    except Exception:
                        pg.wait_for_timeout(15000)
                pg.wait_for_timeout(3000)
                if not r or r.status != 200:
                    fallos.append(f'{url}: HTTP {r.status if r else "?"}')
                if 'login' in pg.url or pg.locator('a[href*="login"]').count():
                    fallos.append(f'{url}: hay login')
                if ruta == 'dashboard':
                    pg.wait_for_selector('#dash-proto', timeout=120000)
                    pg.locator('#dash-proto').locator('xpath=ancestor::section[1]').locator('button[aria-expanded]').first.click()
                    pg.wait_for_timeout(1500)
                    t = pg.locator('#dash-proto').locator('xpath=ancestor::section[1]').inner_text()
                    if 'AR-002' in t or 'AR-003' in t:
                        fallos.append(f'{lang} {w}: siguen AR-002/AR-003')
                    if not re.search(r'En vivo|Sin datos en vivo|Live ·|No live data', t):
                        fallos.append(f'{lang} {w}: el prototipo no muestra el estado en vivo')
                    if re.search(r'calibración pendiente|calibration pending', t, re.I):
                        fallos.append(f'{lang} {w}: AR-001 sale con calibración pendiente')
                    pg.locator('details.df summary').first.click()
                    pg.wait_for_timeout(300)
                    if not pg.locator('.df-chip').count():
                        fallos.append(f'{lang} {w}: fuentes sin frescura')
                    if 'DSWX_S1_HIST' in pg.locator('body').inner_text():
                        fallos.append(f'{lang} {w}: aparece DSWX_S1_HIST')
                    pg.locator('#dash-proto').scroll_into_view_if_needed()
                    pg.screenshot(path=O + f'final_panel_{lang}_{w}.png')
                if ruta == 'mapa':
                    pg.wait_for_function("() => document.querySelectorAll('.leaflet-marker-icon').length > 3", timeout=150000)
                    pg.evaluate("() => { const b = [...document.querySelectorAll('#pan-parcela button')].find(x => /Agregar parcela|Add plot/.test(x.textContent)); b && b.click(); }")
                    pg.wait_for_timeout(800)
                    f = pg.locator('.mp-form').inner_text() if pg.locator('.mp-form').count() else ''
                    if not re.search(r'Guardar parcela|Save plot', f) or re.search(r'Probar mi parcela|Try my plot|Solo probar', f):
                        fallos.append(f'{lang} {w}: «Agregar parcela» no guarda directo')
                    pg.screenshot(path=O + f'final_mapa_{lang}_{w}.png')
                txt = pg.locator('body').inner_text()
                if CLAVES.search(txt):
                    fallos.append(f'{url} {w}: clave sin traducir: {CLAVES.search(txt).group(0)}')
                if pg.evaluate('document.documentElement.scrollWidth') > w + 1:
                    fallos.append(f'{url} {w}: desborde horizontal')
                ctx.close()
    b.close()
print('\n'.join(sorted(set(errs))) or 'sin errores de consola')
print('\n'.join(fallos) or f'todo OK: {len(RUTAS) * 4} vistas')
