"""QA de la capa «Prob. de inundación» del mapa (1366 y 375, ES y EN): etiquetas con % en regiones, sectores y parcelas;
panel con desglose al tocar; aviso de que no es oficial; sin errores de consola ni desborde."""
import re
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
B = 'http://localhost:8765'
errs, fallos = [], []
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 860), (375, 812)]:
            pg = b.new_page(viewport={'width': w, 'height': h})
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' else None)
            for v in ['regiones', 'sectores', 'parcelas']:
                pg.goto(f'{B}/?route=mapa&lang={lang}&capa=inundacion&v={v}', wait_until='domcontentloaded', timeout=120000)
                pg.wait_for_function("() => [...document.querySelectorAll('.leaflet-marker-icon .m-pct')].filter(x => x.textContent.includes('%')).length > 2", timeout=150000)
                n = pg.locator('.leaflet-marker-icon .m-pct').count()
                if n < 3:
                    fallos.append(f'{lang} {w} {v}: solo {n} etiquetas con %')
                pg.screenshot(path=O + f'prob_{v}_{lang}_{w}.png')
            # Tocar una parcela (vista parcelas): desglose
            pg.locator('.leaflet-marker-icon:has(.m-pct)').last.dispatch_event('click')
            pg.wait_for_timeout(800)
            if w < 1000:
                pg.locator('.mp-asa').click(); pg.wait_for_timeout(400)
            txt = pg.locator('.mp-cuerpo').inner_text()
            if 'INDOMET' not in txt:
                fallos.append(f'{lang} {w}: falta el aviso INDOMET/COE en el panel')
            pg.locator('.mp-cuerpo details summary', has_text='Qué aportó' if lang == 'es' else 'What each').first.click()
            pg.wait_for_timeout(300)
            pg.screenshot(path=O + f'prob_panel_{lang}_{w}.png')
            if re.search(r'\b(?:pi|fpi|mapa)\.[a-z_]{3,}\b', pg.locator('body').inner_text()):
                fallos.append(f'{lang} {w}: clave sin traducir')
            if pg.evaluate('document.documentElement.scrollWidth') > w + 1:
                fallos.append(f'{lang} {w}: desborde horizontal')
            pg.goto(f'{B}/?route=fuentes&lang={lang}#probabilidad', wait_until='domcontentloaded', timeout=120000)
            pg.wait_for_timeout(1500)
            pg.locator('#s-prob').scroll_into_view_if_needed()
            pg.screenshot(path=O + f'prob_metodo_{lang}_{w}.png')
            pg.close()
    b.close()
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
