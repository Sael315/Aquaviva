"""Mapa de frecuencia de agua (OPERA DSWx-S1) sobre Valverde, tesela T18QZG.

Sirve para ubicar parcelas de ejemplo sobre campos reales (arrozales = agua estacional)
y para la capa de zonas de restricción. Guarda .cache/frecuencia.npz y un PNG de control.

Uso: .venv/Scripts/python.exe dswx_frecuencia.py [--n 40]
"""
from __future__ import annotations

import argparse

import numpy as np
import rasterio
from pyproj import Transformer
from rasterio.windows import from_bounds

import comun
from dswx_parcelas import CLASES_AGUA, CLASES_NO_AGUA, buscar_granulos

BBOX = (-71.20, 19.48, -70.90, 19.70)  # lon_min, lat_min, lon_max, lat_max


def main(n: int, tesela: str = "T18QZG") -> None:
    granulos = [g for g in buscar_granulos(BBOX, 365) if g["tesela"] == tesela]
    # Una pasada por fecha, repartidas en el año.
    por_fecha = {}
    for g in granulos:
        por_fecha.setdefault(g["fecha"], g)
    fechas = sorted(por_fecha)
    paso = max(1, len(fechas) // n)
    elegidas = [por_fecha[f] for f in fechas[::paso]][:n]
    print(f"{len(fechas)} fechas; uso {len(elegidas)}")

    agua = validos = None
    meta = None
    with comun.entorno_gdal():
        for i, g in enumerate(elegidas, 1):
            try:
                with rasterio.open(comun.url_firmada(g["wtr"])) as src:
                    tr = Transformer.from_crs("EPSG:4326", src.crs, always_xy=True)
                    x0, y0 = tr.transform(BBOX[0], BBOX[1])
                    x1, y1 = tr.transform(BBOX[2], BBOX[3])
                    w = from_bounds(min(x0, x1), min(y0, y1), max(x0, x1), max(y0, y1), src.transform).round_offsets().round_lengths()
                    d = src.read(1, window=w)
                    if agua is None:
                        agua = np.zeros(d.shape, np.uint16)
                        validos = np.zeros(d.shape, np.uint16)
                        meta = {"crs": src.crs.to_string(), "transform": list(src.window_transform(w))[:6]}
                    if d.shape != agua.shape:
                        continue
                    agua += np.isin(d, list(CLASES_AGUA))
                    validos += np.isin(d, list(CLASES_AGUA | CLASES_NO_AGUA))
            except Exception as ex:  # noqa: BLE001
                print("  !", g["id"], type(ex).__name__)
            print(f"  {i}/{len(elegidas)} {g['fecha']}")
    freq = np.where(validos > 0, agua / np.maximum(validos, 1), np.nan).astype(np.float32)
    np.savez_compressed(comun.CACHE / f"frecuencia_{tesela}.npz", freq=freq, validos=validos, crs=meta["crs"],
                        transform=np.array(meta["transform"]), fechas=np.array([g["fecha"] for g in elegidas]))
    # PNG de control: azul = agua casi siempre, verde = estacional, blanco = nunca.
    from PIL import Image
    rgb = np.full(freq.shape + (3,), 255, np.uint8)
    est = (freq >= 0.15) & (freq < 0.7)
    rgb[est] = (60, 170, 60)
    rgb[freq >= 0.7] = (20, 60, 200)
    rgb[np.isnan(freq)] = (200, 200, 200)
    Image.fromarray(rgb).save(comun.CACHE / f"frecuencia_{tesela}.png")
    print("listo:", tesela, freq.shape)


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--n", type=int, default=40)
    ap.add_argument("--tesela", default="T18QZG")
    a = ap.parse_args()
    main(a.n, a.tesela)
