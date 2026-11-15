"""QA de la gestión en la interfaz (servidor local :8765), a 1366 y 375 px, ES y EN.
   Visitante: «Agregar parcela» → dibujar 4 puntos → nombre → «Probar mi parcela» → resultado → ficha de prueba (solo en este navegador).
   Prototipos y mapa: el visitante ve el historial y el enlace de login, no el formulario de calibración.
   Equipo simulado (window.AV_EQUIPO inventado, SIN sesión real): el formulario aparece y guardar responde «sesión caducada» (401).
   Comprueba: consola sin errores, sin desborde horizontal, claves sin traducir."""
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
B = 'http://localhost:8765'
errs, fallos = [], []


def ok(cond, msg):
    if not cond:
        fallos.append(msg)


def revisar(pg, etiqueta, w):
    txt = pg.locator('body').inner_text()
    import re
    ok(not re.search(r'(?:pp|cal|ges|mapa|sen)\.[a-z_]{3,}', txt), f'{etiqueta}: clave sin traducir')
    ancho = pg.evaluate('document.documentElement.scrollWidth')
    ok(ancho <= w + 1, f'{etiqueta}: desborde horizontal {ancho}')


with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 860), (375, 812)]:
            ctx = b.new_context(viewport={'width': w, 'height': h})
            pg = ctx.new_page()
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' and 'favicon' not in m.text else None)
            pg.goto(f'{B}/?route=mapa&lang={lang}&z=15&lat=19.556&lng=-71.058', wait_until='networkidle')
            pg.wait_for_timeout(1200)
            # Agregar parcela
            pg.locator('.mp-agregar').first.click() if w == 1366 else pg.locator('#pan-parcela button.btn-pill').first.click()
            pg.wait_for_timeout(600)
            pg.screenshot(path=O + f'gestion_form_{lang}_{w}.png')
            pg.locator('.mp-form button', has_text='Dibujar en el mapa' if lang == 'es' else 'Draw on the map').click()
            pg.wait_for_timeout(400)
            caja = pg.locator('#mapa-el').bounding_box()
            cx, cy = caja['x'] + caja['width'] * 0.45, caja['y'] + (min(caja['height'] * 0.35, 220) if w > 1000 else caja['height'] * 0.55)
            for dx, dy in [(0, 0), (60, 0), (60, 50), (0, 50)]:
                pg.mouse.click(cx + dx, cy + dy)
                pg.wait_for_timeout(150)
            pg.screenshot(path=O + f'gestion_dibujo_{lang}_{w}.png')
            pg.locator('.mp-dibujo button', has_text='Listo' if lang == 'es' else 'Done').click()
            pg.wait_for_timeout(400)
            area = pg.locator('.mp-form').inner_text()
            ok('ha' in area, f'{lang} {w}: no muestra el área')
            pg.locator('.mp-form input[type=text]').first.fill('Conuco de prueba QA')
            pg.locator('.mp-form select').first.select_option('maiz')
            pg.locator('.mp-form button[type=submit]').click()
            pg.wait_for_selector('.mp-form a.btn-pill', timeout=180000)
            pg.wait_for_timeout(400)
            pg.screenshot(path=O + f'gestion_probar_{lang}_{w}.png')
            res = pg.locator('.mp-form').inner_text()
            ok(('dispositivo' in res) if lang == 'es' else ('device' in res), f'{lang} {w}: resultado sin el rótulo de prueba')
            revisar(pg, f'{lang} {w} mapa', w)
            n_local = pg.evaluate("JSON.parse(localStorage.getItem('av_parcelas_prueba_v1') || '[]').length")
            ok(n_local >= 1, f'{lang} {w}: no quedó en localStorage')
            # Ficha de la parcela de prueba
            pg.locator('.mp-form a.btn-pill').click()
            pg.wait_for_selector('#rec-titulo', timeout=180000)
            pg.wait_for_timeout(1500)
            pg.screenshot(path=O + f'gestion_ficha_prueba_{lang}_{w}.png')
            ficha = pg.locator('main').inner_text()
            ok(('Parcela de prueba' in ficha) if lang == 'es' else ('Test plot' in ficha), f'{lang} {w}: ficha sin el rótulo')
            revisar(pg, f'{lang} {w} ficha prueba', w)
            # Prototipos: visitante ve el enlace de login, no el formulario
            pg.goto(f'{B}/?route=prototipos&lang={lang}', wait_until='networkidle')
            pg.wait_for_timeout(1500)
            ok(pg.locator('.cal form').count() == 0 or not pg.locator('.cal form').first.is_visible(), f'{lang} {w}: visitante ve el formulario de calibración')
            ok(pg.locator('.cal a', has_text='Inicia sesión' if lang == 'es' else 'Sign in').count() >= 1, f'{lang} {w}: falta el enlace de login para calibrar')
            revisar(pg, f'{lang} {w} prototipos', w)
            # Equipo simulado (solo interfaz): el formulario aparece; guardar → 401 controlado
            if w == 1366:
                pg.add_init_script("window.__eq = true")
                pg.evaluate("window.AV_EQUIPO = {correo: 'qa@prueba.invalid'}")
                pg.goto(f'{B}/?route=prototipos&lang={lang}', wait_until='networkidle')
                pg.evaluate("window.AV_EQUIPO = {correo: 'qa@prueba.invalid'}")
            pg.close()
            ctx.close()
    # Equipo simulado en Prototipos: inyecta AV_EQUIPO antes de que arranque Alpine
    ctx = b.new_context(viewport={'width': 1366, 'height': 900})
    ctx.add_init_script("Object.defineProperty(window, 'AV_EQUIPO', {get(){return {correo:'qa@prueba.invalid'}}, set(){} })")
    pg = ctx.new_page()
    pg.on('pageerror', lambda e: errs.append(f'equipo {e}'))
    pg.goto(f'{B}/?route=prototipos&lang=es', wait_until='networkidle')
    pg.wait_for_timeout(1500)
    pg.locator('.cal button', has_text='Calibrar el sensor').first.click()
    pg.wait_for_timeout(500)
    pg.locator('.cal button[role=radio]', has_text='Maqueta de prueba').first.click()
    f = pg.locator('.cal form').first
    f.locator('input[type=number]').nth(0).fill('100')
    f.locator('input[type=number]').nth(1).fill('40')
    pg.screenshot(path=O + 'gestion_calibrar_1366.png', full_page=False)
    f.locator('button[type=submit]').click()
    pg.wait_for_function("() => { const a = document.querySelector('.cal [role=alert]'); return a && a.textContent.trim().length > 0; }", timeout=90000)
    alerta = pg.locator('.cal [role=alert]').first.inner_text()
    ok('sesión' in alerta.lower(), f'equipo simulado: guardar sin sesión debería decir «sesión caducada», dijo: {alerta!r}')
    pg.locator('.cal form').first.scroll_into_view_if_needed()
    pg.screenshot(path=O + 'gestion_calibrar_401_1366.png')
    ctx.close()
    b.close()
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
