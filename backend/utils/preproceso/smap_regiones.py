"""Humedad del suelo SMAP L3 (SPL3SMP_E v006, 9 km, NSIDC DAAC) por región.

Sin descargar los 638 MB diarios: OPeNDAP DAP4 de Earthdata (Hyrax en la nube) con subconjunto
de 2x2 celdas EASE-Grid 2.0 alrededor de las 3 regiones (~10 KB por día).
Variable: soil_moisture (algoritmo DCA) de las pasadas AM (6 h) y PM (18 h), en m3/m3.
Válido: dentro de valid_min/valid_max (0.02-0.5), != _FillValue (-9999) y
retrieval_qual_flag bit 0 = 0 (calidad recomendada) y bit 2 = 0 (éxito), según Tabla 6 de la guía v006.
Valor diario = media de las pasadas válidas. Guarda en datos_nasa (region_id, producto SMAP,
variable soil_moisture_m3m3). Compara con GWETTOP de POWER (modelado, fracción 0-1 de saturación).

Uso (desde backend/utils/preproceso): .venv/Scripts/python.exe smap_regiones.py [--dias 45] [--guardar]
"""
from __future__ import annotations

import argparse
import datetime as dt
import io
import sys

import h5py
import numpy as np
import requests

import comun

REGIONES = {"mao": (19.5569, -71.0444), "esperanza": (19.5994, -70.9723), "laguna-salada": (19.64, -71.1119)}
VENTANA = "[538:542][1165:1169]"  # filas y columnas EASE-Grid 2.0 9 km (3856 x 1624) alrededor de las 3 celdas
CMR = "https://cmr.earthdata.nasa.gov/search/granules.json"
COLECCION = "C2938664763-NSIDC_CPRD"
NOMBRES = {"AM": ("", "Soil_Moisture_Retrieval_Data_AM"), "PM": ("_pm", "Soil_Moisture_Retrieval_Data_PM")}


def granulos(dias: int) -> list[dict]:
    hoy = dt.date.today()
    r = requests.get(CMR, params={"collection_concept_id": COLECCION, "page_size": 200, "sort_key": "start_date",
                                  "temporal": f"{hoy - dt.timedelta(days=dias)}T00:00:00Z,{hoy}T23:59:59Z",
                                  "bounding_box": "-71.3,19.5,-70.9,19.7"}, headers=comun.UA, timeout=60)
    r.raise_for_status()
    sal = []
    for e in r.json()["feed"]["entry"]:
        op = next((l["href"] for l in e["links"] if l["rel"].endswith("/service#") and "opendap" in l["href"]), None)
        if op:
            sal.append({"fecha": e["time_start"][:10], "archivo": e["title"].split(".h5")[0] + ".h5", "opendap": op})
    return sal


def pedir(g: dict) -> h5py.File:
    ce = []
    for suf, grupo in NOMBRES.values():
        for v in ("latitude", "longitude", "soil_moisture", "retrieval_qual_flag", "surface_flag"):
            ce.append(f"/{grupo}/{v}{suf}{VENTANA}")
    r = requests.get(g["opendap"] + ".dap.nc4", params={"dap4.ce": ";".join(ce)},
                     headers={"Authorization": "Bearer " + comun.env("EARTHDATA_TOKEN"), **comun.UA}, timeout=120)
    r.raise_for_status()
    return h5py.File(io.BytesIO(r.content))


def celda(f: h5py.File, lat: float, lon: float, pasada: str):
    suf, grupo = NOMBRES[pasada]
    la, lo = f[grupo]["latitude" + suf][...], f[grupo]["longitude" + suf][...]
    sm, q = f[grupo]["soil_moisture" + suf][...], f[grupo]["retrieval_qual_flag" + suf][...]
    return sm, q


def main(dias: int, guardar: bool) -> None:
    grs = granulos(dias)
    print(f"{len(grs)} gránulos SPL3SMP_E v006 en {dias} días")
    series = {s: {} for s in REGIONES}
    detalle, celdas = {}, {}
    for g in grs:
        try:
            f = pedir(g)
        except requests.RequestException as ex:
            print("  !", g["fecha"], type(ex).__name__, file=sys.stderr)
            continue
        # latitude/longitude vienen como -9999 en las celdas sin pasada ese día: la celda de cada región se fija
        # con el primer día en que las coordenadas de las 4x4 celdas son válidas y se reutiliza (la rejilla EASE es fija).
        if not celdas:
            for suf, ga in NOMBRES.values():
                la, lo = f[ga]["latitude" + suf][...], f[ga]["longitude" + suf][...]
                if (la > -9000).all():
                    for slug, (lat, lon) in REGIONES.items():
                        d = (la - lat) ** 2 + ((lo - lon) * np.cos(np.radians(lat))) ** 2
                        celdas[slug] = tuple(int(x) for x in np.unravel_index(np.argmin(d), d.shape)) + (float(la.flat[np.argmin(d)]), float(lo.flat[np.argmin(d)]))
                    break
            if not celdas:
                f.close()
                continue
        for slug, (lat, lon) in REGIONES.items():
            i, j, clat, clon = celdas[slug]
            vals = []
            for p in ("AM", "PM"):
                sm, q = celda(f, lat, lon, p)
                v, qq = float(sm[i, j]), int(q[i, j])
                if v != -9999.0 and 0.02 <= v <= 0.5 and (qq & 1) == 0 and (qq & 4) == 0:
                    vals.append(v)
            detalle[slug] = (round(clat, 4), round(clon, 4), i + 538, j + 1165)
            if vals:
                series[slug][g["fecha"]] = (round(float(np.mean(vals)), 4), len(vals), g["archivo"])
        f.close()
    print("celdas EASE (lat, lon, fila, col):", detalle)
    # POWER GWETTOP ya guardado
    import psycopg
    conn = psycopg.connect(host=comun.env("SUPABASE_DB_HOST"), port=int(comun.env("SUPABASE_DB_PORT", "6543")),
                           dbname=comun.env("SUPABASE_DB_NAME", "postgres"), user=comun.env("SUPABASE_DB_USER"),
                           password=comun.env("SUPABASE_DB_PASSWORD"), sslmode="require", prepare_threshold=None)
    with conn, conn.cursor() as cur:
        cur.execute("select id, slug from public.regiones")
        ids = {s: i for i, s in cur.fetchall()}
        cur.execute("select region_id, fecha_dato, valor from public.datos_nasa where producto='POWER' and variable='GWETTOP'")
        gw = {}
        for rid, fch, val in cur.fetchall():
            gw.setdefault(rid, {})[fch.isoformat()] = float(val)
        filas = [{"region_id": ids[s], "producto": "SMAP", "variable": "soil_moisture_m3m3", "valor": v[0],
                  "fecha_dato": fch, "granulo_origen": v[2]} for s, ser in series.items() for fch, v in ser.items()]
        if guardar and filas:
            cur.executemany("""insert into public.datos_nasa (region_id, producto, variable, valor, fecha_dato, granulo_origen)
                values (%(region_id)s, %(producto)s, %(variable)s, %(valor)s, %(fecha_dato)s, %(granulo_origen)s)
                on conflict (region_id, producto, variable, fecha_dato) where region_id is not null
                do update set valor = excluded.valor, granulo_origen = excluded.granulo_origen, obtenido_en = now()
             where public.datos_nasa.valor is distinct from excluded.valor""", filas)
            print("filas SMAP guardadas:", len(filas))
    comun.guardar_json("smap_regiones.json", {s: {k: v[0] for k, v in ser.items()} for s, ser in series.items()})
    for s, ser in series.items():
        print(f"\n{s}: {len(ser)} días con dato SMAP válido  (SMAP m3/m3 | POWER GWETTOP fracción 0-1, modelado)")
        for fch, v in sorted(ser.items()):
            print(f"  {fch}  {v[0]:.3f} ({v[1]} pasada/s)   {gw.get(ids[s], {}).get(fch, float('nan')):.2f}")
        xs = [(v[0], gw[ids[s]][k]) for k, v in ser.items() if k in gw.get(ids[s], {})]
        if len(xs) > 3:
            print(f"  correlación SMAP-GWETTOP (n={len(xs)}): {np.corrcoef(np.array(xs).T)[0, 1]:.2f}")


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--dias", type=int, default=45)
    ap.add_argument("--guardar", action="store_true")
    a = ap.parse_args()
    main(a.dias, a.guardar)
