"""App de un solo usuario (sin login): lo esencial. Uso: python backend/tests/sin_login_test.py [base]
   - La clave pública por REST NO ejecuta las RPC de escritura (42501): todo pasa por el servidor.
   - Sin sesión: crear parcela → borrar (va a la papelera) → restaurar → borrar; restaurar demo deja 9 parcelas de ejemplo.
   - Límite de escrituras por IP y minuto → 429. Limpia lo que crea (papelera de prueba)."""
import json, os, subprocess, sys, urllib.request, urllib.error

B = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8765'
env = {l.split('=', 1)[0]: l.split('=', 1)[1].strip().strip('"') for l in open('C:/AquaViva/.env', encoding='utf8') if '=' in l and not l.startswith('#')}
ok = mal = 0


def caso(n, c, x=''):
    global ok, mal
    ok, mal = (ok + 1, mal) if c else (ok, mal + 1)
    print(('OK    ' if c else 'FALLA ') + n + (f' — {x}' if x != '' else ''))


def post(url, body, cab):
    req = urllib.request.Request(url, data=json.dumps(body).encode(), method='POST', headers=cab)
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e:
        try:
            return e.code, json.loads(e.read() or b'{}')
        except Exception:
            return e.code, {}


anon = {'apikey': env['SUPABASE_ANON_KEY'], 'Authorization': 'Bearer ' + env['SUPABASE_ANON_KEY'], 'Content-Type': 'application/json'}
for fn, b in [('guardar_parcela', {}), ('borrar_parcela', {'p_id': 1}), ('restaurar_demo', {}), ('papelera_lista', {}), ('calibrar_prototipo', {}), ('moderar_reporte', {})]:
    c, j = post(f"{env['SUPABASE_URL']}/rest/v1/rpc/{fn}", b, anon)
    caso(f'la clave pública no ejecuta {fn}', c in (401, 403, 404) and j.get('code') in ('42501', 'PGRST202'), f"{c} {j.get('code')}")

G = B + '/api/gestion'
H = {'Origin': B, 'Content-Type': 'application/json'}
poly = {'type': 'Polygon', 'coordinates': [[[-71.06, 19.555], [-71.055, 19.555], [-71.055, 19.56], [-71.06, 19.56], [-71.06, 19.555]]]}
c, j = post(G, {'accion': 'parcela_guardar', 'nombre': 'QA sin login', 'geojson': poly, 'cultivo_actual': 'maiz', 'prioridad': 'ingreso'}, H)
caso('sin sesión: agregar parcela guarda directo', c == 200 and j.get('id'), c)
pid = j.get('id')
c, j = post(G, {'accion': 'parcela_borrar', 'id': pid}, H)
caso('borrar → papelera', c == 200, c)
c, j = post(G, {'accion': 'papelera_lista'}, H)
item = next((x for x in j.get('papelera', []) if x['nombre'] == 'QA sin login'), None)
caso('la parcela está en la papelera (30 días)', item is not None)
c, j = post(G, {'accion': 'papelera_restaurar', 'id': item['id'] if item else 0}, H)
caso('restaurar desde la papelera', c == 200 and j.get('tipo') == 'parcela', c)
c, j = post(G, {'accion': 'restaurar_demo'}, H)
caso('restaurar demo manda lo agregado a la papelera', c == 200 and j.get('resultado', {}).get('parcelas_a_papelera', 0) >= 1, j.get('resultado'))
c, m = (lambda r: (r.status, json.loads(r.read())))(urllib.request.urlopen(B + '/api/mapa?lang=es', timeout=120))
demo = [f for f in m['parcelas']['features'] if f['properties'].get('es_demo')]
caso('quedan las 9 parcelas de ejemplo', len(m['parcelas']['features']) == 9 and len(demo) == 9, len(m['parcelas']['features']))
c, j = post(G, {'accion': 'parcela_guardar'}, {'Content-Type': 'application/json'})
caso('sin Origin → 403', c == 403, c)
codes = [post(G, {'accion': 'papelera_lista'}, H)[0] for _ in range(32)]
caso('límite de escrituras por IP y minuto → 429', 429 in codes, f'{codes.count(429)} × 429')
r = subprocess.run(['C:/xampp/php/php.exe', '-d', 'extension=pdo_pgsql', '-r',
    'define("AV_RAIZ","C:/AquaViva"); require "backend/config/env.php"; require "backend/config/constants.php"; require "backend/config/database.php";'
    ' $d=pdo(); echo $d->exec("delete from public.papelera where nombre = \'QA sin login\'"), " ", $d->exec("delete from public.escrituras_limite where true");'],
    capture_output=True, text=True, cwd='C:/AquaViva')
print('limpieza:', r.stdout.strip())
print(f'\n{ok} OK, {mal} fallas')
sys.exit(1 if mal else 0)
