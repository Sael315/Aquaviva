"""NDVI por parcela con NASA HLS v2.0 (Harmonized Landsat Sentinel-2, 30 m, LP DAAC).

Para cada mes de los últimos 12: el gránulo con menos nubes que cubra las parcelas;
NDVI medio por parcela usando solo píxeles despejados (máscara Fmask: sin nube, sombra,
adyacente a nube, nieve ni agua). Guarda en datos_nasa (producto NDVI, variable ndvi_medio y
pct_despejado). Con la serie se marcan meses de suelo desnudo (NDVI < 0.3) y caídas de vigor.

Uso (desde backend/utils/preproceso): .venv/Scripts/python.exe ndvi_hls.py [--meses 12] [--guardar]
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
# Bandas: L30 → rojo B04, NIR B05; S30 → rojo B04, NIR estrecho B8A (guía de usuario HLS v2.0).
BANDAS = {"HLSL30": ("B04", "B05"), "HLSS30": ("B04", "B8A")}
# Fmask (bits): 1 nube, 2 adyacente a nube, 3 sombra, 4 nieve/hielo, 5 agua.
BIT_AGUA = 1 << 5
BITS_MALOS = (1 << 1) | (1 << 2) | (1 << 3) | (1 << 4) | (1 << 5)


def buscar(bbox, inicio: str, fin: str) -> list[dict]:
    salida = []
    for corto in BANDAS:
        r = requests.get(CMR, params={"short_name": corto, "version": "2.0", "bounding_box": ",".join(map(str, bbox)),
                                      "temporal": f"{inicio}T00:00:00Z,{fin}T23:59:59Z", "page_size": 500,
                                      "cloud_cover": "0,60"}, headers=comun.UA, timeout=60)
        r.raise_for_status()
        for e in r.json()["feed"]["entry"]:
            links = {l["href"].rsplit(".", 2)[-2]: l["href"] for l in e.get("links", [])
                     if l["href"].startswith("https") and l["href"].endswith(".tif")}
            rojo, nir = BANDAS[corto]
            if all(k in links for k in (rojo, nir, "Fmask")):
                salida.append({"id": e["title"], "fecha": e["time_start"][:10], "nubes": float(e.get("cloud_cover", 100)),
                               "rojo": links[rojo], "nir": links[nir], "fmask": links["Fmask"], "tesela": e["title"].split(".")[2]})
    return salida


def main(meses: int, guardar: bool, sin_bd: bool = False) -> None:
    pars = comun.parcelas()
    bbox = unary_union([shape(p["geojson"]) for p in pars]).bounds
    hoy = dt.date.today()
    filas, resumen, prueba = [], {}, {}
    with comun.entorno_gdal():
        for m in range(meses, 0, -1):
            k = hoy.year * 12 + hoy.month - 1 - (m - 1)
            ini = dt.date(k // 12, k % 12 + 1, 1)
            fin = (ini + dt.timedelta(days=32)).replace(day=1) - dt.timedelta(days=1)
            grans = sorted(buscar(bbox, ini.isoformat(), fin.isoformat()), key=lambda g: g["nubes"])
            hechas: set[int] = set()
            for g in grans[:6]:  # los menos nublados del mes; para cuando todas las parcelas tengan dato
                try:
                    with rasterio.open(comun.url_firmada(g["rojo"])) as r_, rasterio.open(comun.url_firmada(g["nir"])) as n_, \
                         rasterio.open(comun.url_firmada(g["fmask"])) as f_:
                        for p in pars:
                            if p["id"] in hechas:
                                continue
                            rojo = comun.valores_en_parcela(r_, p["geojson"])
                            nir = comun.valores_en_parcela(n_, p["geojson"])
                            fm = comun.valores_en_parcela(f_, p["geojson"])
                            if rojo is None or nir is None or fm is None or rojo.size == 0:
                                continue
                            esc = r_.scales[0] or 0.0001
                            valido = (rojo != r_.nodata) & (nir != n_.nodata)
                            ok = ((fm.astype(np.int32) & BITS_MALOS) == 0) & valido
                            if sin_bd:  # prueba: no excluir el bit de agua (bit 5); sí nube, adyacente, sombra y nieve
                                ok_sin = ((fm.astype(np.int32) & (BITS_MALOS & ~BIT_AGUA)) == 0) & valido
                                if ok_sin.mean() < 0.5:
                                    continue
                                calc = lambda m: float(np.nanmean(((nir[m] * esc) - (rojo[m] * esc)) / np.maximum((nir[m] * esc) + (rojo[m] * esc), 1e-6)))
                                prueba.setdefault(p["id"], []).append({
                                    "mes": f"{ini:%Y-%m}", "fecha": g["fecha"], "ndvi_con_mascara_agua": round(calc(ok), 3) if ok.mean() >= 0.5 else None,
                                    "ndvi_sin_mascara_agua": round(calc(ok_sin), 3),
                                    "pct_bit_agua": round(float(((fm & BIT_AGUA) > 0)[valido].mean()) * 100, 1)})
                                hechas.add(p["id"])
                                continue
                            if ok.mean() < 0.5:
                                continue
                            R = rojo[ok] * esc
                            N = nir[ok] * esc
                            ndvi = float(np.nanmean((N - R) / np.maximum(N + R, 1e-6)))
                            hechas.add(p["id"])
                            resumen.setdefault(p["id"], []).append((g["fecha"], round(ndvi, 3)))
                            base = {"parcela_id": p["id"], "producto": "NDVI", "fecha_dato": g["fecha"], "granulo_origen": g["id"]}
                            filas.append({**base, "variable": "ndvi_medio", "valor": round(ndvi, 3)})
                            filas.append({**base, "variable": "pct_despejado", "valor": round(float(ok.mean()) * 100, 1)})
                except (rasterio.errors.RasterioIOError, RuntimeError) as ex:
                    print("  !", g["id"], type(ex).__name__, file=sys.stderr)
                if len(hechas) == len(pars):
                    break
            print(f"{ini:%Y-%m}: {len(grans)} gránulos, {len(hechas)}/{len(pars)} parcelas con dato")
    if sin_bd:
        comun.guardar_json("ndvi_sin_bd.json", {str(k): v for k, v in prueba.items()})
        print("modo prueba --sin-bd: no se guarda nada en Supabase")
        for pid in sorted(prueba):
            print("parcela", pid)
            for r in prueba[pid]:
                print(f"  {r['mes']} {r['fecha']}  con máscara agua {r['ndvi_con_mascara_agua']}  sin {r['ndvi_sin_mascara_agua']}  bit agua {r['pct_bit_agua']}%")
        return
    for pid in sorted(resumen):
        print(pid, resumen[pid])
    comun.guardar_json("ndvi_parcelas.json", {str(k): v for k, v in resumen.items()})
    if guardar and filas:
        print("filas guardadas:", comun.guardar_datos_nasa(filas))


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--meses", type=int, default=12)
    ap.add_argument("--guardar", action="store_true")
    ap.add_argument("--sin-bd", action="store_true", help="prueba: NDVI sin excluir el bit de agua; no guarda en BD")
    a = ap.parse_args()
    main(a.meses, a.guardar and not a.sin_bd, a.sin_bd)
