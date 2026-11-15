# Genera database/seed.sql. Uso: python database/generar_seed.py C:/AquaViva  (crea firmware/secrets.local.txt si no existe)
import json, secrets, hashlib, math, os, sys

raiz = sys.argv[1]


def geo(f):
    return json.load(open(os.path.join(raiz, 'frontend/assets/geo', f), encoding='utf8'))['features']


def q(s):
    return "'" + str(s).replace("'", "''") + "'"


out = [
    "-- =====================================================================",
    "-- AquaViva · Datos semilla. Generado por script; idempotente.",
    "-- Poligonos APROXIMADOS (dibujados a mano): reemplazar por limites oficiales de la ONE.",
    "-- Cultivos revisados con imagen Esri y GLAD 2020: 1, 3 y 7 son plantaciones (no arroz); 2 son campos anuales; 5 y 9 son parcelas mixtas con arrozal.",
    "-- Fechas de siembra del arroz (5 y 9) estimadas a partir de las campañas que observa DSWx-S1 (dic-jun y sep-nov).",
    "-- Parcelas = EJEMPLOS (es_demo = true), no fincas reales. Ubicadas sobre campos reales: arrozales donde OPERA DSWx-S1 ve agua estacional (36 pasadas, 2025-26) y platanales/bananales en campos vecinos sin agua detectada, verificados con imagen Esri.",
    "-- Tokens de prototipos: aqui solo va su sha256. El texto plano esta en firmware/secrets.local.txt (ignorado por git).",
    "-- =====================================================================",
    "",
]
nombres_reg = {'mao': 'Mao', 'esperanza': 'Esperanza', 'laguna-salada': 'Laguna Salada'}
for f in geo('regiones.geojson'):
    p = f['properties']
    out.append(
        f"insert into public.regiones (slug, nombre, geojson) values ({q(p['id'])}, {q(nombres_reg[p['id']])}, {q(json.dumps(f['geometry']))}::jsonb)\n"
        f"  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson;")

nombres_sec = {'mao-centro': 'Mao Centro – Río Mao', 'amina': 'Amina', 'boca-de-mao': 'Boca de Mao',
               'esperanza': 'Esperanza', 'jaibon': 'Jaibón', 'laguna-salada': 'Laguna Salada'}
centros = {}
for f in geo('sectores.geojson'):
    p = f['properties']
    c = f['geometry']['coordinates'][0][:-1]
    centros[p['id']] = (sum(x for x, y in c) / len(c), sum(y for x, y in c) / len(c))
    out.append(
        f"insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = {q(p['region_id'])}), {q(p['id'])}, {q(nombres_sec[p['id']])}, {q(json.dumps(f['geometry']))}::jsonb)\n"
        f"  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;")
out.append("")

# sector, nombre, dx_m, dy_m, cultivo, anterior, ciclos, siembra, prioridad, prioridades, riego, maquinaria, mercado, rotacion
CENTROS = {1: (19.56153, -71.04639), 2: (19.56596, -71.05002), 3: (19.55854, -71.0232), 4: (19.55867, -71.02787), 5: (19.57641, -71.02428), 6: (19.57946, -71.02599), 7: (19.61863, -71.09944), 8: (19.59569, -71.10058), 9: (19.59793, -71.06229)}
NOMBRES = {1: 'Parcela de ejemplo 1 · Platanal al este de Mao', 2: 'Parcela de ejemplo 2 · Campos de maíz al este de Mao', 3: 'Parcela de ejemplo 3 · Bananal de Amina', 4: 'Parcela de ejemplo 4 · Guineal de Amina', 5: 'Parcela de ejemplo 5 · Arrozal de Esperanza (parcela mixta)', 6: 'Parcela de ejemplo 6 · Bananal de Esperanza', 7: 'Parcela de ejemplo 7 · Platanal de Laguna Salada', 8: 'Parcela de ejemplo 8 · Platanal de Jaibón', 9: 'Parcela de ejemplo 9 · Arrozal de Boca de Mao (parcela mixta)'}
parcelas = [
    ('mao-centro', 'Parcela de ejemplo 1 · Platanal al este de Mao', -300, -200, 'platano', 'platano', 1, '2025-08-10', 'ingreso', ['ingreso', 'mercado'], True, 'manual', 'mercado local y exportación', ['platano']),
    ('mao-centro', 'Parcela de ejemplo 2 · Campos de maíz al este de Mao', 350, 250, 'maiz', 'habichuela', 0, '2026-09-20', 'ingreso', ['ingreso', 'forraje'], True, 'tractor alquilado', 'mercado local', ['habichuela', 'maiz']),
    ('amina', 'Parcela de ejemplo 3 · Bananal de Amina', 0, 0, 'guineo', 'guineo', 1, '2025-05-15', 'suelo', ['estructura_suelo', 'materia_organica'], True, 'manual', 'exportación', ['guineo']),
    ('amina', 'Parcela de ejemplo 4 · Guineal de Amina', 400, -250, 'guineo', 'guineo', 1, '2025-03-01', 'agua', ['agua', 'erosion'], False, 'manual', 'exportación (orgánico)', ['guineo']),
    ('esperanza', 'Parcela de ejemplo 5 · Llanura de Esperanza', -250, 150, 'arroz', 'arroz', 2, '2026-09-05', 'agua', ['agua', 'ingreso'], False, 'tractor propio', 'molinos de Esperanza', ['arroz', 'arroz']),
    ('esperanza', 'Parcela de ejemplo 6 · Bananal de Esperanza', 300, -150, 'guineo', 'arroz', 0, '2026-02-10', 'ingreso', ['ingreso', 'materia_organica'], True, 'manual', 'exportación', ['arroz', 'guineo']),
    ('laguna-salada', 'Parcela de ejemplo 7 · Platanal de Laguna Salada', 0, 0, 'platano', 'platano', 1, '2025-10-01', 'agua', ['agua', 'erosion'], True, 'manual', 'mercado local', ['platano']),
    ('jaibon', 'Parcela de ejemplo 8 · Canal de Jaibón', 200, 100, 'platano', 'yuca', 0, '2026-04-05', 'agua', ['agua', 'ingreso'], True, 'manual', 'mercado local', ['yuca', 'platano']),
    ('boca-de-mao', 'Parcela de ejemplo 9 · Boca de Mao', -150, -100, 'arroz', 'habichuela', 1, '2026-09-15', 'ingreso', ['ingreso', 'nitrogeno'], True, 'tractor alquilado', 'mercado local', ['arroz', 'habichuela', 'arroz']),
]
for n_, (sec, nom, dx, dy, cul, ant, cic, fs, pri, pris, riego, maq, mer, rot) in enumerate(parcelas, 1):
    nom = NOMBRES[n_]
    lat0, lon0 = CENTROS[n_]
    dx = dy = 0
    mlat = 1 / 110574
    mlon = 1 / (111320 * math.cos(math.radians(lat0)))
    cx, cy = lon0 + dx * mlon, lat0 + dy * mlat
    w, h = 125 * mlon, 100 * mlat
    anillo = [[round(cx - w, 6), round(cy - h, 6)], [round(cx + w, 6), round(cy - h, 6)],
              [round(cx + w, 6), round(cy + h, 6)], [round(cx - w, 6), round(cy + h, 6)],
              [round(cx - w, 6), round(cy - h, 6)]]
    g = json.dumps({'type': 'Polygon', 'coordinates': [anillo]})
    arr = "array[" + ",".join(q(x) for x in pris) + "]::text[]"
    out.append(
        "insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)\n"
        f"select s.id, {q(nom)}, {q(g)}::jsonb, 5.0, {q(cul)}, {q(ant)}, {cic}, {q(fs)}, {q(pri)}, {arr}, {str(riego).lower()}, {q(maq)}, {q(mer)}, {q(json.dumps(rot))}::jsonb, true\n"
        f"from public.sectores s where s.slug = {q(sec)}\n"
        f"  and not exists (select 1 from public.parcelas p where p.nombre like {q('Parcela de ejemplo '+str(n_)+' %')});")
out.append("")

protos = [
    ('AR-001', 'Puente río Mao', 'mao-centro', NOMBRES[1], 19.5552, -71.0812, 200, 150, True),
    ('AR-002', 'Canal río Amina', 'amina', NOMBRES[3], 19.5328, -71.0030, 180, 130, False),
    ('AR-003', 'Canal de riego Jaibón', 'jaibon', NOMBRES[8], 19.6172, -71.1368, 120, 90, False),
]
ruta_sec = os.path.join(raiz, 'firmware', 'secrets.local.txt')
tokens = {}
if os.path.exists(ruta_sec):
    for linea in open(ruta_sec, encoding='utf8'):
        if '=' in linea and not linea.startswith('#'):
            k, v = linea.strip().split('=', 1)
            tokens[k] = v
nuevo = False
for c, *_ in protos:
    if c not in tokens:
        tokens[c] = secrets.token_hex(32)
        nuevo = True
if nuevo:
    with open(ruta_sec, 'w', encoding='utf8') as fh:
        fh.write("# AquaViva - tokens de prototipos (NO subir a git, NO pegar en el chat).\n")
        fh.write("# Formato CODIGO=token. Usalos en firmware/puente_mqtt/.env (TOKENS=AR-001=...) o en el firmware.\n")
        for c, *_ in protos:
            fh.write(f"{c}={tokens[c]}\n")
for (c, nom, sec, par, lat, lon, alt, umb, act) in protos:
    h = hashlib.sha256(tokens[c].encode()).hexdigest()
    out.append(
        "insert into public.prototipos (codigo, nombre, sector_id, parcela_id, lat, lon, altura_montaje_cm, umbral_desborde_cm, token_hash, activo)\n"
        f"values ({q(c)}, {q(nom)}, (select id from public.sectores where slug = {q(sec)}), (select id from public.parcelas where nombre = {q(par)}), {lat}, {lon}, {alt}, {umb}, {q(h)}, {str(act).lower()})\n"
        "  on conflict (codigo) do update set token_hash = excluded.token_hash, activo = excluded.activo, parcela_id = excluded.parcela_id, sector_id = excluded.sector_id;")

open(os.path.join(raiz, 'database', 'seed.sql'), 'w', encoding='utf8', newline='\n').write("\n".join(out) + "\n")
print('seed ok; tokens nuevos' if nuevo else 'seed ok; tokens existentes')
