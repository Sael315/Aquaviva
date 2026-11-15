"""Mapa: clic real en cada botón y en cada tipo de división (región, sector, parcela) a 1366 y 375 px, ES y EN.
   Comprueba el efecto de cada clic, que los controles ocupen ≤ 2 filas y no tapen el mapa, las etiquetas «Nombre X %»
   y la consola. Uso: python docs/qa/mapa_botones.py [base]"""
import sys
from playwright.sync_api import sync_playwright
B = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8765'
O = 'C:/AquaViva/docs/capturas/'
errs, fallos = [], []
EST = """() => { const d = Alpine.$data(document.querySelector('main.vista-mapa'));
  return {repForm: !!d.repForm, form: !!d.form, verReportes: d.verReportes, calor: d.calor, selId: d.selId, divSel: !!d.selDiv, capa: d.capa, abierto: d.ctlAbierto}; }"""


def ir(pg, url):
    for _ in range(4):
        try:
            pg.goto(url, wait_until='domcontentloaded', timeout=120000)
            return
        except Exception:
            pg.wait_for_timeout(10000)


with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 860), (375, 812)]:
            T = (lambda es, en: es if lang == 'es' else en)
            ctx = b.new_context(viewport={'width': w, 'height': h})
            pg = ctx.new_page()
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w}: {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w}: {m.text}') if m.type == 'error' else None)
            ir(pg, f'{B}/?route=mapa&lang={lang}&v=regiones')
            pg.wait_for_function("() => [...document.querySelectorAll('.m-pct-div')].some(x => x.textContent.includes('%'))", timeout=180000)
            et = pg.evaluate("() => [...document.querySelectorAll('.m-pct-div')].map(x => x.textContent)")
            if not et or not all('%' in x or 's/d' in x or 'n/a' in x for x in et):
                fallos.append(f'{lang} {w}: etiquetas de región sin %: {et}')
            # Controles: alto total ≤ 2 filas (≈ 130 px) con el desplegable cerrado
            alto = pg.evaluate("() => document.querySelector('.mp-ctl').getBoundingClientRect().height")
            if alto > 140:
                fallos.append(f'{lang} {w}: los controles ocupan {round(alto)} px (> 2 filas)')
            # Región: clic en su etiqueta/área → desglose
            reg = pg.locator('.leaflet-regiones-pane path.leaflet-interactive, .leaflet-pane path.leaflet-interactive').first
            box = pg.locator('.m-pct-div').first.bounding_box()
            pg.mouse.click(box['x'] + box['width'] / 2, box['y'] + box['height'] + 25)
            pg.wait_for_timeout(700)
            e = pg.evaluate(EST)
            if not e['divSel']:
                fallos.append(f'{lang} {w}: tocar una región no abre su desglose')
            pg.screenshot(path=O + f'botones_region_{lang}_{w}.png')
            # Sector
            ir(pg, f'{B}/?route=mapa&lang={lang}&v=sectores')
            pg.wait_for_function("() => [...document.querySelectorAll('.m-pct-div')].some(x => x.textContent.includes('%'))", timeout=180000)
            vis = pg.evaluate("() => [...document.querySelectorAll('.m-pct-div')].map(x => x.getBoundingClientRect()).filter(r => r.top > 230 && r.bottom < innerHeight - 130).map(r => [r.left + r.width / 2, r.top + r.height / 2])")
            if vis:
                pg.mouse.click(vis[0][0], vis[0][1])
            pg.wait_for_timeout(700)
            if not pg.evaluate(EST)['divSel'] and not pg.evaluate(EST)['selId']:
                fallos.append(f'{lang} {w}: tocar un sector no abre nada')
            # Parcela: clic en el polígono (no en el pin)
            ir(pg, f'{B}/?route=mapa&lang={lang}&v=parcelas&z=15&lat=19.556&lng=-71.058')
            pg.wait_for_function("() => document.querySelectorAll('.leaflet-marker-icon').length > 3", timeout=180000)
            pg.wait_for_timeout(1500)
            clic = pg.evaluate("""() => { const ps = [...document.querySelectorAll('.leaflet-parcelas-pane path.leaflet-interactive')];
                for (const q of ps) { const r = q.getBoundingClientRect(); if (r.width > 20 && r.top > 160 && r.left > 10) return [r.left + r.width * 0.25, r.top + r.height * 0.3]; } return null; }""")
            if clic:
                pg.mouse.click(clic[0], clic[1])
                pg.wait_for_timeout(700)
                if not pg.evaluate(EST)['selId']:
                    fallos.append(f'{lang} {w}: tocar el área de una parcela no abre su ficha en el panel')
            else:
                fallos.append(f'{lang} {w}: no encontré el polígono de una parcela para tocar')
            pg.screenshot(path=O + f'botones_parcela_{lang}_{w}.png')
            # Botones
            if w < 1000:
                pg.locator('.mp-asa').click() if pg.evaluate("() => Alpine.$data(document.querySelector('main.vista-mapa')).hoja") == 'full' else None
            pg.locator('.mp-ctl-btn').click()
            pg.wait_for_timeout(400)
            for txt, k in [(T('Reportes', 'Reports'), 'verReportes'), (T('Calor de reportes', 'Report heat'), 'calor'), (T('Inundación', 'Flooding'), 'capa')]:
                bt = pg.locator('#mp-opciones button', has_text=txt).first
                bt.click(timeout=5000)
                pg.wait_for_timeout(500)
                v = pg.evaluate(EST)[k]
                if (k == 'capa' and v != 'inundacion') or (k != 'capa' and not v):
                    fallos.append(f'{lang} {w}: «{txt}» no responde')
            pg.screenshot(path=O + f'botones_capas_{lang}_{w}.png')
            pg.locator('.mp-ctl-btn').click()
            pg.wait_for_timeout(300)
            for txt, k in [(T('Reportar', 'Report'), 'repForm'), (T('Agregar parcela', 'Add plot'), 'form')]:
                bt = [x for x in [pg.locator('.mp-der button', has_text=txt).nth(i) for i in range(pg.locator('.mp-der button', has_text=txt).count())] if x.is_visible()]
                if not bt:
                    fallos.append(f'{lang} {w}: «{txt}» no visible'); continue
                bt[0].click(timeout=5000)
                pg.wait_for_timeout(600)
                if not pg.evaluate(EST)[k]:
                    fallos.append(f'{lang} {w}: «{txt}» no responde')
                pg.screenshot(path=O + f'botones_{k}_{lang}_{w}.png')
                pg.evaluate("() => { const d = Alpine.$data(document.querySelector('main.vista-mapa')); d.repForm = null; d.form = null; d.hoja = 'min'; window.scrollTo(0, 0); }")
                pg.wait_for_timeout(400)
            ctx.close()
    b.close()
print('\n'.join(sorted(set(errs))) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
