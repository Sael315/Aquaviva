"""Pruebas HTTP de la gestión (servidor local :8765). Sin cuentas: comprueba lo que un VISITANTE puede y no puede hacer.
   - api/gestion: sin sesión → 401; sin JSON u otro origen → 403; GET → 405.
   - api/probar: calcula con datos reales y NO guarda (cuenta de parcelas igual antes y después).
   - Cookie inventada (JWT falso) → la base lo rechaza (401/403), nunca 200.
Uso: python backend/tests/gestion_http_test.py [base]"""
import json, sys, urllib.request, urllib.error

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8765'
ok = mal = 0


def pedir(ruta, cuerpo=None, metodo='POST', origen=True, tipo='application/json', cookie=None):
    datos = None if cuerpo is None else (json.dumps(cuerpo).encode() if tipo == 'application/json' else cuerpo.encode())
    req = urllib.request.Request(BASE + ruta, data=datos, method=metodo)
    if datos is not None:
        req.add_header('Content-Type', tipo)
    if origen:
        req.add_header('Origin', BASE)
    if cookie:
        req.add_header('Cookie', cookie)
    try:
        with urllib.request.urlopen(req, timeout=90) as r:
            return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        try:
            return e.code, json.loads(e.read() or b'{}')
        except Exception:
            return e.code, {}


def caso(nombre, cumple, extra=''):
    global ok, mal
    ok, mal = (ok + 1, mal) if cumple else (ok, mal + 1)
    print(('OK   ' if cumple else 'FALLA') + ' ' + nombre + (' — ' + str(extra) if extra != '' else ''))


poly = {'type': 'Polygon', 'coordinates': [[[-71.06, 19.555], [-71.055, 19.555], [-71.055, 19.56], [-71.06, 19.56], [-71.06, 19.555]]]}
form = {'nombre': 'Mi parcela de prueba', 'geojson': poly, 'cultivo_actual': 'arroz', 'previos': ['arroz', 'arroz'], 'fecha_siembra': '2026-08-01',
        'tiene_riego': True, 'meses_inundacion': [9, 10], 'prioridad': 'suelo', 'maquinaria': 'manual', 'mercado': 'molino'}

for acc, extra in [('parcela_guardar', form), ('parcela_borrar', {'id': 1}), ('cultivo_guardar', {'slug': 'x'}), ('cultivo_borrar', {'slug': 'x'}),
                   ('calibrar', {'codigo': 'AR-001', 'tipo': 'maqueta', 'altura_cm': 100, 'umbral_cm': 40})]:
    c, j = pedir('/api/gestion', {'accion': acc, **extra})
    caso(f'visitante no puede {acc} (401)', c == 401, c)
c, j = pedir('/api/gestion', {'accion': 'calibrar', 'codigo': 'AR-001'}, cookie='av_at=eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJ4IiwiZXhwIjo5OTk5OTk5OTk5fQ.firmafalsa')
caso('JWT inventado → rechazado por la base', c in (401, 403), c)
c, j = pedir('/api/gestion', {'accion': 'calibrar'}, origen=False)
caso('sin Origin → 403', c == 403, c)
c, j = pedir('/api/gestion', 'accion=calibrar', tipo='application/x-www-form-urlencoded')
caso('formulario (no JSON) → 403', c == 403, c)
c, j = pedir('/api/gestion', metodo='GET')
caso('GET → 405', c == 405, c)

c0, m0 = pedir('/api/mapa?lang=es', metodo='GET')
n0 = len(m0.get('parcelas', {}).get('features', []))
c, j = pedir('/api/probar?lang=es', form)
caso('probar calcula (200)', c == 200 and j.get('ok'), c)
eh = j.get('estado_hidrico', {})
caso('probar trae estado, recomendación, estrategias y calendario',
     bool(eh.get('estado')) and bool(j.get('recomendacion')) and len(j.get('estrategias', [])) >= 1 and j.get('calendario') is not None,
     f"{eh.get('estado')} {eh.get('indice')} · {len(j.get('estrategias', []))} estrategias")
caso('probar usa datos de la zona (rotulados)', bool(j.get('datos_zona')), j.get('datos_zona'))
caso('con datos de la zona la confianza es «baja»', eh.get('confianza') == 'baja' and (j.get('restriccion') or {}).get('confianza') in (None, 'baja'),
     f"estado {eh.get('confianza')} · restricción {(j.get('restriccion') or {}).get('confianza')}")
caso('probar asigna sector y región por ubicación', bool(j.get('parcela', {}).get('sector_nombre')), j.get('parcela', {}).get('sector_nombre'))
c1, m1 = pedir('/api/mapa?lang=es', metodo='GET')
caso('probar no guarda nada', len(m1.get('parcelas', {}).get('features', [])) == n0, f'{n0} parcelas antes y después')
c, j = pedir('/api/probar', {**form, 'geojson': {'type': 'Polygon', 'coordinates': [[[-70.0, 19.5], [-70.01, 19.5], [-70.01, 19.51], [-70.0, 19.5]]]}})
caso('probar: polígono fuera de Valverde → 422', c == 422, c)
c, j = pedir('/api/probar', {**form, 'punto': {'lat': 19.556, 'lon': -71.058, 'radio': 80}})
caso('probar con punto GPS + radio', c == 200 and j.get('parcela', {}).get('area_ha'), j.get('parcela', {}).get('area_ha'))
c, j = pedir('/api/probar', {**form, 'sensor': {'nivel_agua_cm': 999}, 'cultivo_actual': 'cicuta'})
caso('probar: cultivo inexistente → 422 (y no acepta bloque sensor)', c == 422, c)
c, j = pedir('/api/probar', form, origen=False)
caso('probar sin Origin → 403', c == 403, c)
print(f'\n{ok} OK, {mal} fallas')
sys.exit(1 if mal else 0)
