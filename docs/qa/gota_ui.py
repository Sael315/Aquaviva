"""QA del analista «Gota» en la ficha (1366 y 375, ES y EN): título, ícono de gota del logo, etiqueta y transparencia
siempre visible en el bloque de análisis y en el plan; «Sobre» con «Gota… Google Gemini»."""
import re
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
B = 'http://localhost:8765'
errs, fallos = [], []
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 900), (375, 812)]:
            pg = b.new_page(viewport={'width': w, 'height': h})
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' else None)
            pg.goto(f'{B}/?route=parcela&id=1&lang={lang}', wait_until='domcontentloaded', timeout=120000)
            pg.wait_for_selector('#ia-t', state='attached', timeout=120000)
            pg.wait_for_function("() => { const s = document.querySelector('#ia-t').closest('section'); return s && !s.innerText.includes('…'); }", timeout=120000)
            sec = pg.locator('#ia-t').locator('xpath=ancestor::section[1]')
            sec.scroll_into_view_if_needed()
            pg.wait_for_timeout(500)
            t = sec.inner_text()
            for x in (['Análisis de Gota', 'Gota es un asistente de IA que funciona con Google Gemini'] if lang == 'es'
                      else ["Gota's analysis", 'Gota is an AI assistant powered by Google Gemini']):
                if x not in t:
                    fallos.append(f'{lang} {w}: falta «{x}»')
            if not re.search(r'Generado con IA|Plantilla sin IA|Generated with AI|Template without AI', t):
                fallos.append(f'{lang} {w}: falta la etiqueta IA / plantilla')
            if not sec.locator('img[src*="gota.png"]').count():
                fallos.append(f'{lang} {w}: falta el ícono de gota')
            pg.screenshot(path=O + f'gota_{lang}_{w}.png')
            if pg.locator('#plan-t').count():
                tp = pg.locator('#plan-t').locator('xpath=ancestor::section[1]').inner_text()
                if ('Gota es un asistente' if lang == 'es' else 'Gota is an AI assistant') not in tp:
                    fallos.append(f'{lang} {w}: el plan no lleva la transparencia de Gota')
            pg.goto(f'{B}/?route=sobre&lang={lang}', wait_until='domcontentloaded')
            pg.wait_for_timeout(1500)
            if ('Gota, la analista de AquaViva' if lang == 'es' else 'Gota, the AquaViva analyst, powered by Google Gemini') not in pg.locator('main').inner_text():
                fallos.append(f'{lang} {w}: «Sobre» sin Gota')
            if pg.evaluate('document.documentElement.scrollWidth') > w + 1:
                fallos.append(f'{lang} {w}: desborde')
            pg.close()
    b.close()
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
