"""QA: panel del sensor en el mapa (clic en la gota AR-001) a 1366 y 375 px, ES y EN. Servidor local en :8765."""
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
errs, fallos = [], []
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 800), (375, 812)]:
            pg = b.new_page(viewport={'width': w, 'height': h})
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' else None)
            pg.goto(f'http://localhost:8765/?route=mapa&lang={lang}', wait_until='networkidle')
            pg.wait_for_timeout(1200)
            pg.locator('.leaflet-marker-icon .m-gota').first.click()
            pg.wait_for_selector('#sen-graf-mapa', state='attached', timeout=15000)
            pg.wait_for_timeout(1500)
            if w == 375:
                pg.locator('.mp-asa').click()  # med → full
                pg.wait_for_timeout(500)
            txt = pg.locator('.mp-sen').inner_text()
            esperado = ['AR-001', 'Valores actuales' if lang == 'es' else 'Current values',
                        'Parcela vinculada' if lang == 'es' else 'Linked plot',
                        'Ver en Prototipos' if lang == 'es' else 'View in Prototypes']
            for e in esperado:
                if e.lower() not in txt.lower():
                    fallos.append(f'{lang} {w}: falta «{e}»')
            if '{' in txt or 'mapa.sen_' in txt:
                fallos.append(f'{lang} {w}: clave sin traducir')
            ancho = pg.evaluate('document.documentElement.scrollWidth')
            if ancho > w:
                fallos.append(f'{lang} {w}: desborde horizontal {ancho}')
            pg.screenshot(path=O + f'mapa_sensor_{lang}_{w}.png')
            pg.locator('.mp-cuerpo').evaluate('e => e.scrollTop = e.scrollHeight')
            pg.wait_for_timeout(300)
            pg.screenshot(path=O + f'mapa_sensor_{lang}_{w}_abajo.png')
            # Prototipo inactivo (AR-002): mensaje claro, sin error
            if w == 1366:
                pg.locator('.leaflet-marker-icon[title^="AR-002"]').click()
                pg.wait_for_timeout(800)
                t2 = pg.locator('.mp-sen').inner_text()
                if ('inactivo' if lang == 'es' else 'Inactive') not in t2 or 'insuficiente' in t2.lower() or 'insufficient' in t2.lower():
                    fallos.append(f'{lang} {w}: AR-002 sin el mensaje de inactivo')
                pg.screenshot(path=O + f'mapa_sensor_{lang}_{w}_inactivo.png')
            # Elegir una parcela cierra el sensor
            if w == 1366:
                pg.locator('#tab-lista').click()
                pg.locator('.mp-fila-b').first.click()
                pg.locator('#tab-parcela').click()
                if pg.locator('.mp-sen').count():
                    fallos.append(f'{lang} {w}: el sensor sigue abierto al elegir parcela')
            pg.close()
    b.close()
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
