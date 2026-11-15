"""Lluvia diaria GPM IMERG Late V07 (GPM_3IMERGDL) por región, vía OPeNDAP de GES DISC.

Toma los últimos 40 días disponibles (Late tiene ~14 h de retraso: busca hacia atrás desde hoy),
verifica en el .das/.dds la unidad y las dimensiones, y hace upsert en public.datos_nasa
(region_id, parcela_id NULL, producto 'IMERG', variable 'precip_diaria_mm').
Uso: python imerg_diario.py [--sin-bd]
"""
from __future__ import annotations

import re
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from datetime import date, timedelta

import numpy as np
import requests

import comun
from climatologia import MENSAJE_401, regiones, _celda

BASE = "https://gpm1.gesdisc.eosdis.nasa.gov/opendap/GPM_L3/GPM_3IMERGDL.07"
DIAS = 40


class Sin401(Exception):
    pass


def _get(url: str) -> requests.Response:
    ultimo = None
    for i in range(3):
        try:
            r = requests.get(url, timeout=60, headers={
                "Authorization": "Bearer " + (comun.env("EARTHDATA_TOKEN") or ""), **comun.UA})
            if r.status_code == 401:
                raise Sin401(MENSAJE_401)
            return r
        except requests.RequestException as e:
            ultimo = e
            time.sleep(3 * (i + 1))
    raise RuntimeError(f"GES DISC no responde: {type(ultimo).__name__}")


def nombres_mes(anio: int, mes: int) -> dict[date, str]:
    r = _get(f"{BASE}/{anio}/{mes:02d}/")
    if r.status_code != 200:
        return {}
    sal = {}
    for m in re.finditer(r"3B-DAY-L\.MS\.MRG\.3IMERG\.(\d{8})-S000000-E235959\.V07\w\.nc4", r.text):
        d = m.group(1)
        sal[date(int(d[:4]), int(d[4:6]), int(d[6:]))] = m.group(0)
    return sal


def dia(d: date, nombre: str, celdas: dict, fx: int, fy: int) -> dict[str, float | None]:
    url = f"{BASE}/{d.year}/{d.month:02d}/{nombre}"
    x0, x1 = min(c[0] for c in celdas.values()), max(c[0] for c in celdas.values())
    y0, y1 = min(c[1] for c in celdas.values()), max(c[1] for c in celdas.values())
    # dimensiones verificadas: precipitation[time][lon][lat]
    r = _get(f"{url}.ascii?precipitation[0][{x0}:{x1}][{y0}:{y1}]")
    if r.status_code != 200:
        return {s: None for s in celdas}
    ventana = {}
    # Formato real de Hyrax: «precipitation.precipitation[precipitation.time=N][precipitation.lon=-71.05], v, v, v»
    for m in re.finditer(r"lon=(-?[\d.]+)\],\s*(.+)", r.text):
        ventana[int(round((float(m.group(1)) + 179.95) / 0.1))] = [float(t) for t in m.group(2).split(",")]
    # Formato alternativo por índice: «precipitation[0][idx], v, v»
    for m in re.finditer(r"precipitation\[0\]\[(\d+)\],\s*(.+)", r.text):
        ventana.setdefault(int(m.group(1)) + x0, [float(t) for t in m.group(2).split(",")])
    sal = {}
    for s, (ix, iy) in celdas.items():
        v = ventana.get(ix, [None] * (y1 - y0 + 1))[iy - y0]
        sal[s] = v if v is not None and 0 <= v < 1000 else None  # -9999.9 = faltante
    return sal


def verificar(nombre: str, d: date) -> float:
    """Comprueba dimensiones y unidad; devuelve el factor a mm/día."""
    url = f"{BASE}/{d.year}/{d.month:02d}/{nombre}"
    dds = _get(url + ".dds").text
    if not re.search(r"precipitation\[time = 1\]\[lon = 3600\]\[lat = 1800\]", dds):
        raise RuntimeError("Dimensiones de precipitation distintas a [time][lon=3600][lat=1800]")
    das = _get(url + ".das").text
    i = das.find("precipitation {")
    unidad = re.search(r'String [Uu]nits "([^"]+)"', das[i:i + 600])
    u = unidad.group(1) if unidad else ""
    print(f"Archivo ejemplo: {nombre}  unidad .das: {u!r}")
    if u in ("mm/day", "mm/d", "mm"):
        return 1.0
    if u in ("mm/hr", "mm/h"):
        return 24.0
    raise RuntimeError(f"Unidad no reconocida: {u!r}")


def guardar(filas: list[tuple]) -> int:
    import psycopg
    conn = psycopg.connect(
        host=comun.env("SUPABASE_DB_HOST"), port=int(comun.env("SUPABASE_DB_PORT", "6543")),
        dbname=comun.env("SUPABASE_DB_NAME", "postgres"), user=comun.env("SUPABASE_DB_USER"),
        password=comun.env("SUPABASE_DB_PASSWORD"), sslmode="require", prepare_threshold=None)
    sql = """insert into public.datos_nasa (region_id, parcela_id, producto, variable, valor, fecha_dato, granulo_origen)
             values ((select id from public.regiones where slug = %s), null, 'IMERG', 'precip_diaria_mm', %s, %s, %s)
             on conflict (region_id, producto, variable, fecha_dato) where region_id is not null
             do update set valor = excluded.valor, granulo_origen = excluded.granulo_origen, obtenido_en = now()
             where public.datos_nasa.valor is distinct from excluded.valor"""
    with conn, conn.cursor() as cur:
        cur.executemany(sql, filas)
    conn.close()
    return len(filas)


def main() -> int:
    regs = regiones()
    celdas = {r["slug"]: _celda(r["lat"], r["lon"]) for r in regs}
    try:
        hoy = date.today()
        disp: dict[date, str] = {}
        ini = hoy - timedelta(days=DIAS + 5)
        meses = sorted({(ini + timedelta(days=i)).replace(day=1) for i in range((hoy - ini).days + 1)})
        for m in meses:
            disp.update(nombres_mes(m.year, m.month))
        if not disp:
            print("Información insuficiente: GES DISC no listó archivos diarios recientes.")
            return 1
        ultimo = max(disp)
        dias = [d for d in sorted(disp) if ultimo - timedelta(days=DIAS - 1) <= d <= ultimo]
        factor = verificar(disp[ultimo], ultimo)
        with ThreadPoolExecutor(8) as ex:
            res = list(ex.map(lambda d: dia(d, disp[d], celdas, 0, 0), dias))
    except Sin401:
        print(MENSAJE_401)
        return 2
    except RuntimeError as e:
        print("Error:", e)
        return 1
    filas = []
    serie: dict[str, dict[date, float]] = {r["slug"]: {} for r in regs}
    for d, v in zip(dias, res):
        for s, x in v.items():
            if x is not None:
                mm = round(x * factor, 2)
                serie[s][d] = mm
                filas.append((s, mm, d, disp[d]))
    if "--sin-bd" not in sys.argv and filas:
        try:
            print(f"datos_nasa: {guardar(filas)} filas upsert")
        except Exception as e:  # sin romper: se informa y se sigue
            print("No se pudo escribir en la base de datos:", type(e).__name__, str(e)[:120])
    print(f"Días disponibles: {dias[0]} a {ultimo} ({len(dias)}). Fuente: NASA GPM IMERG Late V07 (GPM_3IMERGDL)")
    for s, d_ in serie.items():
        if not d_:
            print(f"{s}: Información insuficiente")
            continue
        f = lambda n: round(sum(v for k, v in d_.items() if k > ultimo - timedelta(days=n)), 1)
        print(f"{s}: último día {max(d_)} ({d_[max(d_)]} mm) | 1d {f(1)} | 3d {f(3)} | 7d {f(7)} | 30d {f(30)} mm")
    return 0


if __name__ == "__main__":
    sys.exit(main())
