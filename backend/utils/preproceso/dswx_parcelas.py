"""OPERA DSWx-S1 (NASA/JPL) por parcela.

Para cada parcela y cada fecha de adquisición disponible (últimos N días):
  pct_agua      = % de píxeles válidos con agua (agua abierta + vegetación inundada)
  validos       = píxeles con clasificación válida (las pasadas enmascaradas no cuentan)
Se guarda en datos_nasa (producto DSWX_S1) con la fecha del dato y el gránulo de origen.
La persistencia (en cuántas de las últimas 6 pasadas hubo agua) la calcula el motor en PHP.

Uso (desde C:\\AquaViva):
  backend/utils/preproceso/.venv/Scripts/python.exe backend/utils/preproceso/dswx_parcelas.py --inspeccionar
  backend/utils/preproceso/.venv/Scripts/python.exe backend/utils/preproceso/dswx_parcelas.py --dias 365 [--guardar]
"""
from __future__ import annotations

import argparse
import datetime as dt
import sys

import numpy as np
import rasterio
import requests
from shapely.geometry import shape
from shapely.ops import unary_union

import comun

CMR = "https://cmr.earthdata.nasa.gov/search/granules.json"

# Clases de la capa WTR. Se confirman con --inspeccionar (metadatos del propio GeoTIFF) y
# con la especificación del producto (OPERA DSWx-S1 Product Specification, JPL D-108278).
CLASES_AGUA: set[int] = {1, 3}       # 1 agua abierta, 3 vegetación inundada (Product Spec D-108761, tabla 4-1)
CLASES_NO_AGUA: set[int] = {0}       # 0 sin agua. 250 HAND, 251 layover/sombra y 255 sin dato no cuentan
# Todo lo demás (máscaras, sin dato, relleno) no cuenta como píxel válido.


def buscar_granulos(bbox: tuple[float, float, float, float], dias: int) -> list[dict]:
    inicio = (dt.date.today() - dt.timedelta(days=dias)).isoformat()
    params = {
        "short_name": "OPERA_L3_DSWX-S1_V1",
        "bounding_box": ",".join(f"{x:.4f}" for x in bbox),
        "temporal": f"{inicio}T00:00:00Z,",
        "sort_key": "-start_date",
        "page_size": 2000,
    }
    r = requests.get(CMR, params=params, headers=comun.UA, timeout=60)
    r.raise_for_status()
    salida = []
    for e in r.json()["feed"]["entry"]:
        wtr = [l["href"] for l in e.get("links", []) if l["href"].endswith("_B01_WTR.tif") and l["href"].startswith("https")]
        if wtr:
            salida.append({"id": e["title"], "fecha": e["time_start"][:10], "tesela": e["title"].split("_")[3], "wtr": wtr[0]})
    return salida


def inspeccionar(granulo: dict) -> None:
    with comun.entorno_gdal(), rasterio.open(comun.url_firmada(granulo["wtr"])) as src:
        print("gránulo:", granulo["id"])
        print("crs:", src.crs, "res:", src.res, "dtype:", src.dtypes[0], "nodata:", src.nodata)
        print("tags:", src.tags())
        print("tags banda:", src.tags(1))
        try:
            cm = src.colormap(1)
            print("colormap (valores con color):", sorted(k for k, v in cm.items() if v != (0, 0, 0, 0))[:40])
        except ValueError:
            print("sin colormap")
        muestra = src.read(1, window=rasterio.windows.Window(0, 0, 1024, 1024))
        vals, cuentas = np.unique(muestra, return_counts=True)
        print("valores en una muestra:", dict(zip(vals.tolist(), cuentas.tolist())))


def procesar(dias: int, guardar: bool, producto: str = "DSWX_S1", antes: str | None = None) -> None:
    if not CLASES_AGUA or not CLASES_NO_AGUA:
        sys.exit("Primero confirma las clases WTR con --inspeccionar y rellena CLASES_AGUA / CLASES_NO_AGUA.")
    pars = comun.parcelas()
    union = unary_union([shape(p["geojson"]) for p in pars])
    granulos = buscar_granulos(union.bounds, dias)
    if antes:  # historial: solo las pasadas anteriores al periodo que ya usa el motor
        granulos = [g for g in granulos if g["fecha"] < antes]
    print(f"{len(pars)} parcelas · {len(granulos)} gránulos en {dias} días")

    resultados: dict[tuple[int, str], dict] = {}
    with comun.entorno_gdal():
        for i, g in enumerate(granulos, 1):
            try:
                with rasterio.open(comun.url_firmada(g["wtr"])) as src:
                    for p in pars:
                        clave = (p["id"], g["fecha"])
                        v = comun.valores_en_parcela(src, p["geojson"])
                        if v is None or v.size == 0:
                            continue
                        agua = int(np.isin(v, list(CLASES_AGUA)).sum())
                        validos = agua + int(np.isin(v, list(CLASES_NO_AGUA)).sum())
                        previo = resultados.get(clave)
                        # Un valor por fecha de adquisición: si dos teselas cubren la parcela, gana la de más píxeles válidos.
                        if validos == 0 or (previo and previo["validos"] >= validos):
                            continue
                        resultados[clave] = {"parcela_id": p["id"], "fecha": g["fecha"], "validos": validos,
                                             "total": int(v.size), "pct_agua": round(100 * agua / validos, 1),
                                             "granulo": g["id"]}
            except (rasterio.errors.RasterioIOError, RuntimeError) as ex:
                print(f"  ! {g['id']}: {ex}", file=sys.stderr)
            if i % 10 == 0:
                print(f"  {i}/{len(granulos)}")

    filas_json = sorted(resultados.values(), key=lambda r: (r["parcela_id"], r["fecha"]))
    print("guardado en", comun.guardar_json("dswx_parcelas.json", filas_json))
    for pid in sorted({r["parcela_id"] for r in filas_json}):
        serie = [r for r in filas_json if r["parcela_id"] == pid]
        con_agua = sum(1 for r in serie if r["pct_agua"] >= 10)
        print(f"  parcela {pid}: {len(serie)} pasadas válidas, {con_agua} con ≥10 % de agua")

    if guardar:
        filas = []
        for r in filas_json:
            filas.append({"parcela_id": r["parcela_id"], "producto": producto, "variable": "pct_agua",
                          "valor": r["pct_agua"], "fecha_dato": r["fecha"], "granulo_origen": r["granulo"]})
            filas.append({"parcela_id": r["parcela_id"], "producto": producto, "variable": "pixeles_validos",
                          "valor": r["validos"], "fecha_dato": r["fecha"], "granulo_origen": r["granulo"]})
        print("filas guardadas:", comun.guardar_datos_nasa(filas))


def clases(dias: int, ids: list[int]) -> None:
    """Prueba: reparto de clases WTR (0 sin agua, 1 agua abierta, 3 vegetación inundada, otras) por pasada. No guarda nada."""
    pars = [p for p in comun.parcelas() if p["id"] in ids]
    granulos = buscar_granulos(unary_union([shape(p["geojson"]) for p in pars]).bounds, dias)
    salida = []
    with comun.entorno_gdal():
        for g in granulos:
            try:
                with rasterio.open(comun.url_firmada(g["wtr"])) as src:
                    for p in pars:
                        v = comun.valores_en_parcela(src, p["geojson"])
                        if v is None or v.size == 0:
                            continue
                        u, c = np.unique(v, return_counts=True)
                        salida.append({"parcela_id": p["id"], "fecha": g["fecha"], "n": int(v.size),
                                       "clases": {int(a): int(b) for a, b in zip(u, c)}, "granulo": g["id"]})
            except (rasterio.errors.RasterioIOError, RuntimeError) as ex:
                print(f"  ! {g['id']}: {ex}", file=sys.stderr)
    comun.guardar_json("dswx_clases.json", salida)
    for pid in ids:
        fila = [r for r in salida if r["parcela_id"] == pid]
        val = [r for r in fila if r["clases"].get(0, 0) + r["clases"].get(1, 0) + r["clases"].get(3, 0) > 0]
        t = {k: sum(r["clases"].get(k, 0) for r in fila) for k in (0, 1, 3)}
        print(f"parcela {pid}: {len(fila)} pasadas, {len(val)} con píxeles válidos; píxeles totales clase0={t[0]} clase1={t[1]} clase3={t[3]}")
        for r in sorted(fila, key=lambda r: r["fecha"]):
            print("  ", r["fecha"], r["clases"])


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--inspeccionar", action="store_true")
    ap.add_argument("--dias", type=int, default=365)
    ap.add_argument("--guardar", action="store_true")
    ap.add_argument("--producto", default="DSWX_S1", choices=["DSWX_S1", "DSWX_S1_HIST"],
                    help="DSWX_S1_HIST = historial aparte (no lo lee el motor)")
    ap.add_argument("--antes", help="solo pasadas anteriores a esta fecha (AAAA-MM-DD), para el historial")
    ap.add_argument("--clases", help="prueba: reparto de clases WTR por pasada para las parcelas indicadas (ej. 1,5); no guarda")
    a = ap.parse_args()
    if a.clases:
        clases(a.dias, [int(x) for x in a.clases.split(",")])
    elif a.inspeccionar:
        pars = comun.parcelas()
        b = unary_union([shape(p["geojson"]) for p in pars]).bounds
        inspeccionar(buscar_granulos(b, 30)[0])
    else:
        procesar(a.dias, a.guardar, a.producto, a.antes)
