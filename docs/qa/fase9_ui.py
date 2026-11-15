"""QA de la Fase 9: recorrido «¿Cómo leer esto?» en las 9 vistas, capa de cultivos del mapa y barrido del
texto renderizado (incluido lo plegado en «Ver más») buscando español en EN y claves i18n sin traducir.
Uso: python -I fase9_ui.py [BASE]   (BASE por defecto http://localhost:8765)"""
import re, sys
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8765'
VISTAS = {'landing': '/?', 'panel': '/?route=dashboard&', 'mapa': '/?route=mapa&', 'ficha': '/?route=parcela&id=1&',
          'calendario': '/?route=calendario&', 'rotacion': '/?route=rotacion&', 'prototipos': '/?route=prototipos&',
          'fuentes': '/?route=fuentes&', 'sobre': '/?route=sobre&'}
# Palabras españolas que no deberían aparecer en EN (nombres propios aparte)
ES = re.compile(r'\b(siembra|sembrar|parcela|parcelas|lluvia|cultivo|cultivos|semana|semanas|también|según|después|'
                r'próximo|estado del agua|información|ubicación|recomendación|ver más|cómo|qué|está|están)\b', re.I)
CLAVE = re.compile(r'\b(?:[a-z]{2,6}\.){1,3}[a-z_]{3,}\b')  # p. ej. dash.p.calibracion
LIBRES = {'broker.hivemq.com', 'leafletjs.com', 'open-meteo.com', 'power.larc', 'gpm.nasa', 'cdn.jsdelivr', 'gemini-3.5',
          'gemini-3.8', 'gemini-3.5-flash', 'api.whatsapp', 'wa.me', 'podaac.jpl', 'lpdaac.usgs', 'aquaviva.vercel'}
PROPIOS = re.compile(r'Laguna Salada|Boca de Mao|Jaibón|Esperanza|Amina|Mao Centro|Río Mao|río Mao|Puente río|Canal|'
                     r'Arrozal|Platanal|Bananal|Guineal|INDOMET|Defensa Civil|IDIAF|Yaque del Norte|Valverde', re.I)
fallos = []
with sync_playwright() as p:
    b = p.chromium.launch()
    for w in (375, 1366):
        for lang in ('es', 'en'):
            for v, ruta in VISTAS.items():
                pg = b.new_page(viewport={'width': w, 'height': 860})
                errs = []
                pg.on('pageerror', lambda e, errs=errs: errs.append(str(e)))
                pg.on('console', lambda m, errs=errs: errs.append(m.text) if m.type == 'error' else None)
                pg.goto(BASE + ruta + 'lang=' + lang, wait_until='networkidle', timeout=120000)
                pg.wait_for_timeout(1200)
                # Barrido de texto con todo lo plegado abierto
                pg.evaluate("document.querySelectorAll('details').forEach(d => d.open = true)")
                txt = pg.evaluate("document.querySelector('main') ? document.querySelector('main').textContent : document.body.textContent")
                txt = re.sub(r'\s+', ' ', txt)
                claves = [k for k in set(CLAVE.findall(txt)) if not any(x in k for x in LIBRES) and not re.match(r'^\d', k)
                          and '.' in k and not k.endswith(('.com', '.org', '.gov', '.php', '.json', '.png', '.js'))]
                if claves:
                    fallos.append(f'{v} {lang} {w}: claves sin traducir? {sorted(claves)[:6]}')
                if lang == 'en':
                    limpio = PROPIOS.sub('', txt)
                    hits = sorted(set(m.group(0).lower() for m in ES.finditer(limpio)))
                    if hits:
                        ctx = [limpio[max(0, m.start() - 40):m.end() + 40] for m in ES.finditer(limpio)][:3]
                        fallos.append(f'{v} en {w}: español {hits[:8]} · ej.: {ctx}')
                # Recorrido
                pg.evaluate("document.querySelectorAll('details').forEach(d => d.open = false)")
                fab = pg.locator('.rec-fab')
                if fab.count():
                    fab.first.click()
                    pasos = 0
                    for _ in range(8):
                        pg.wait_for_timeout(350)
                        caja = pg.locator('.rec-caja')
                        if not caja.count() or not caja.first.is_visible():
                            break
                        pasos += 1
                        resaltado = pg.evaluate("(() => { const e = document.querySelector('.rec-resalta'); return !!e && e.getClientRects().length > 0; })()")
                        if not resaltado:
                            fallos.append(f'{v} {lang} {w}: paso {pasos} del recorrido sin elemento visible resaltado')
                        pg.locator('.rec-caja [x-ref="sig"]').click()
                    if pasos == 0:
                        fallos.append(f'{v} {lang} {w}: el recorrido no abrió')
                if errs:
                    fallos.append(f'{v} {lang} {w}: consola {errs[:2]}')
                pg.close()
        # Capa de cultivos con filtro (checklist: mapa por cultivo)
        pg = b.new_page(viewport={'width': w, 'height': 860})
        pg.goto(BASE + '/?route=mapa&capa=cultivos&cultivo=arroz', wait_until='networkidle', timeout=120000)
        pg.wait_for_timeout(1500)
        panel = pg.locator('#pan-parcela').inner_text()
        ok = ('Arroz' in panel or 'Rice' in panel) and ('Medidas' in panel or 'medidas' in panel.lower() or 'Sensibilidad' in panel)
        pg.screenshot(path=f'C:/AquaViva/docs/capturas/mapa_cultivo_arroz_{w}.png')
        if not ok:
            fallos.append(f'mapa cultivos {w}: el panel del cultivo no se ve completo: {panel[:160]!r}')
        pg.close()
    b.close()
print('\n'.join(fallos) or 'todo OK: recorridos, capa de cultivos y textos')
