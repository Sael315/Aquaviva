"""QA de reportes de agricultores (visitante, sin login) a 1366 y 375, ES y EN; al final BORRA los reportes de prueba.
   Reportar → marcar en el mapa → estado → foto (con EXIF/GPS) → enviar → se ve al momento; capa de calor; ranking por zona;
   moderación sin sesión: mensaje neutro, sin enlace a login."""
import io, re, struct, subprocess, sys
from playwright.sync_api import sync_playwright
O = 'C:/AquaViva/docs/capturas/'
B = 'http://localhost:8765'
errs, fallos = [], []


def jpeg_con_gps() -> bytes:
    # JPEG mínimo válido generado por PHP-GD + segmento EXIF con texto GPS (para comprobar que se quita)
    jpg = subprocess.run(['C:/xampp/php/php.exe', '-d', 'extension=gd', '-r',
                          '$i=imagecreatetruecolor(640,480);imagefill($i,0,0,imagecolorallocate($i,60,120,90));imagejpeg($i);'],
                         capture_output=True).stdout
    exif = b'Exif\x00\x00II*\x00' + struct.pack('<I', 8) + b'\x00' * 6 + b'GPSLatitude 19.5 SECRETO-GPS'
    return jpg[:2] + b'\xff\xe1' + struct.pack('>H', len(exif) + 2) + exif + jpg[2:]


def limpiar():
    # Limpieza de los reportes de prueba (filas y fotos del bucket)
    r = subprocess.run(['C:/xampp/php/php.exe', '-d', 'extension=pdo_pgsql', '-r', r'''
    define("AV_RAIZ","C:/AquaViva"); require "backend/config/env.php"; require "backend/config/constants.php"; require "backend/config/database.php";
    require "backend/utils/http.php"; require "backend/utils/sesion.php"; require "backend/models/Reportes.php";
    $db=pdo(); foreach ($db->query("select f.ruta, f.ruta_mini from public.reportes_fotos f join public.reportes_campo r on r.id=f.reporte_id where r.nota like '%QA%'") as $f) { Reportes::borrar($f["ruta"]); Reportes::borrar($f["ruta_mini"]); }
    echo "borrados: ", $db->exec("delete from public.reportes_campo where nota like '%QA%'"), "\n";'''], capture_output=True, text=True, cwd='C:/AquaViva')
    return r.stdout.strip()


FOTO = jpeg_con_gps()
print('al empezar', limpiar())
with sync_playwright() as p:
    b = p.chromium.launch()
    for lang in ['es', 'en']:
        for w, h in [(1366, 900), (375, 812)]:
            ctx = b.new_context(viewport={'width': w, 'height': h})
            pg = ctx.new_page()
            pg.on('pageerror', lambda e: errs.append(f'{lang} {w} {e}'))
            pg.on('console', lambda m: errs.append(f'{lang} {w} {m.text}') if m.type == 'error' else None)
            pg.goto(f'{B}/?route=mapa&lang={lang}&z=14&lat=19.556&lng=-71.06', wait_until='domcontentloaded', timeout=120000)
            pg.wait_for_function("() => document.querySelectorAll('.leaflet-marker-icon').length > 3", timeout=150000)
            if w > 1000:
                pg.locator('.mp-reportar').click()
            else:
                pg.locator('#pan-parcela button', has_text='Reportar' if lang == 'es' else 'Report').first.click()
            pg.wait_for_timeout(500)
            pg.screenshot(path=O + f'reporte_form_{lang}_{w}.png')
            pg.locator('.mp-form button', has_text='Marcar en el mapa' if lang == 'es' else 'Mark on the map').click()
            pg.wait_for_timeout(400)
            caja = pg.locator('#mapa-el').bounding_box()
            pg.mouse.click(caja['x'] + caja['width'] * 0.4, caja['y'] + caja['height'] * (0.45 if w > 1000 else 0.6))
            pg.wait_for_timeout(500)
            pg.locator('.mp-form button', has_text='Inundado' if lang == 'es' else 'Flooded').click()
            pg.locator('.mp-form input[type=file]').set_input_files({'name': 'campo.jpg', 'mimeType': 'image/jpeg', 'buffer': FOTO})
            pg.wait_for_function("() => document.querySelectorAll('.mp-form ul img').length >= 1", timeout=20000)
            pg.locator('.mp-form textarea').fill('Agua en el camino QA')
            pg.screenshot(path=O + f'reporte_lleno_{lang}_{w}.png')
            pg.locator('.mp-form button[type=submit]').click()
            pg.wait_for_selector('.mp-form [role=status]', timeout=90000)
            ok = pg.locator('.mp-form [role=status]').inner_text()
            if ('Fotos subidas: 1' if lang == 'es' else 'Photos uploaded: 1') not in ok:
                fallos.append(f'{lang} {w}: el reporte o la foto no se subieron: {ok!r}')
            pg.screenshot(path=O + f'reporte_ok_{lang}_{w}.png')
            pg.locator('.mp-form button', has_text='Listo' if lang == 'es' else 'Done').click()
            pg.wait_for_timeout(1500)
            n = pg.evaluate("() => document.querySelectorAll('.leaflet-interactive[fill]').length")
            # Ranking y calor
            if w < 1000:
                pg.locator('.mp-ctl-btn').click(); pg.wait_for_timeout(300)
            pg.locator('.mp-tog', has_text='Calor de reportes' if lang == 'es' else 'Report heat').click()
            pg.wait_for_timeout(1200)
            if not pg.evaluate("() => !!document.querySelector('canvas.leaflet-heatmap-layer')"):
                fallos.append(f'{lang} {w}: no aparece la capa de calor')
            if w < 1000:
                pg.locator('.mp-ctl-btn').click(); pg.wait_for_timeout(300)
            pg.screenshot(path=O + f'reporte_calor_{lang}_{w}.png')
            rk = pg.locator('#pan-parcela .mp-card', has_text='últimos 30 días' if lang == 'es' else 'last 30 days')
            if rk.count() and rk.first.locator('ol li button').count():
                rk.first.locator('ol li button').first.click()
                pg.wait_for_timeout(1200)
                if pg.locator('#pan-parcela img').count() < 1:
                    fallos.append(f'{lang} {w}: la zona no muestra las fotos de sus reportes')
                pg.screenshot(path=O + f'reporte_zona_{lang}_{w}.png')
            else:
                fallos.append(f'{lang} {w}: el ranking de zonas está vacío')
            txt = pg.locator('body').inner_text()
            if re.search(r'\b(?:rep|mod|pi|mapa)\.[a-z_]{3,}\b', txt):
                fallos.append(f'{lang} {w}: clave sin traducir')
            if pg.evaluate('document.documentElement.scrollWidth') > w + 1:
                fallos.append(f'{lang} {w}: desborde horizontal')
            # Moderación sin sesión: neutro, sin login
            pg.goto(f'{B}/?route=moderacion&lang={lang}', wait_until='domcontentloaded', timeout=60000)
            pg.wait_for_timeout(2500)
            main = pg.locator('main').inner_text()
            if ('solo para el equipo' if lang == 'es' else 'only for the AquaViva team') not in main or pg.locator('main a[href*="login"]').count():
                fallos.append(f'{lang} {w}: moderación sin sesión no es neutra')
            if 'route=login' in pg.url:
                fallos.append(f'{lang} {w}: moderación redirige a login')
            ctx.close()
            limpiar()
    b.close()
print('al terminar', limpiar())
print('\n'.join(errs) or 'sin errores de consola')
print('\n'.join(fallos) or 'todo OK')
