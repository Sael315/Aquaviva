"""QA de la sección «Cultivos» (Rotación) a 1366 y 375 px, ES y EN. Visitante: lista + enlace de login.
   Equipo simulado (AV_EQUIPO inventado, sin sesión real): formulario con etapas; guardar → «sesión caducada» (401)."""
import re
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
B = 'http://localhost:8765'
errs, fallos = [], []
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 900), (375, 812)]:
            for equipo in [False, True]:
                ctx = b.new_context(viewport={'width': w, 'height': h})
                if equipo:
                    ctx.add_init_script("Object.defineProperty(window, 'AV_EQUIPO', {get(){return {correo:'qa@prueba.invalid'}}, set(){} })")
                pg = ctx.new_page()
                pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
                pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' else None)
                pg.goto(f'{B}/?route=rotacion&lang={lang}#cultivos', wait_until='domcontentloaded', timeout=120000)
                pg.wait_for_selector('#rot-cult', timeout=90000)
                pg.locator('#rot-cult').scroll_into_view_if_needed()
                pg.wait_for_timeout(800)
                n = pg.locator('#cultivos li.tarjeta').count()
                if n < 11:
                    fallos.append(f'{lang} {w}: solo {n} cultivos en la lista')
                if not equipo:
                    if pg.locator('#cultivos a', has_text='Inicia sesión' if lang == 'es' else 'Sign in').count() != 1:
                        fallos.append(f'{lang} {w}: falta el enlace de login')
                    pg.screenshot(path=O + f'cultivos_{lang}_{w}.png')
                else:
                    pg.locator('#cultivos button.btn-pill').click()
                    pg.wait_for_selector('#cult-form')
                    pg.locator('#cult-form input[type=text]').first.fill('Sorgo')
                    pg.locator('#cult-form').scroll_into_view_if_needed()
                    pg.screenshot(path=O + f'cultivos_form_{lang}_{w}.png')
                    if pg.locator('#cult-form ol li').count() != 4:
                        fallos.append(f'{lang} {w}: no propone 4 etapas')
                    pg.locator('#cult-form button[type=submit]').click()
                    pg.wait_for_function("() => { const a = document.querySelector('#cult-form [role=alert]'); return a && a.offsetParent && a.textContent.trim().length > 0; }", timeout=90000)
                txt = pg.locator('body').inner_text()
                if re.search(r'\b(?:pp|cal|ges|cul)\.[a-z_]{3,}\b', txt):
                    fallos.append(f'{lang} {w}: clave sin traducir')
                if pg.evaluate('document.documentElement.scrollWidth') > w + 1:
                    fallos.append(f'{lang} {w}: desborde horizontal')
                ctx.close()
    b.close()
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
