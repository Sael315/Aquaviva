"""Capa de mapa: frecuencia de agua detectada por OPERA DSWx-S1 (12 meses), reproyectada a EPSG:4326
y exportada como PNG transparente + JSON con límites para L.imageOverlay de Leaflet.

Entrada: .cache/frecuencia_T18QZG.npz y .cache/frecuencia_T19QBB.npz (de dswx_frecuencia.py).
Salida: frontend/assets/geo/dswx_frecuencia.png y dswx_frecuencia.json
Uso (desde backend/utils/preproceso): .venv/Scripts/python.exe dswx_capa_mapa.py
"""
from __future__ import annotations

import json

import numpy as np
from affine import Affine
from PIL import Image
from rasterio.crs import CRS
from rasterio.warp import Resampling, reproject

import comun

BOUNDS = (-71.20, 19.48, -70.90, 19.70)  # lon_min, lat_min, lon_max, lat_max
RES = 0.0003  # ~30 m
SALIDA = comun.RAIZ / "frontend" / "assets" / "geo"


def main() -> None:
    w = int(round((BOUNDS[2] - BOUNDS[0]) / RES))
    h = int(round((BOUNDS[3] - BOUNDS[1]) / RES))
    destino = Affine(RES, 0, BOUNDS[0], 0, -RES, BOUNDS[3])
    freq = np.full((h, w), np.nan, np.float32)
    fechas, n = set(), 0
    for t in ("T19QBB", "T18QZG"):  # T18QZG rellena lo que T19QBB no cubre
        z = np.load(comun.CACHE / f"frecuencia_{t}.npz")
        out = np.full((h, w), np.nan, np.float32)
        reproject(z["freq"], out, src_transform=Affine(*z["transform"]), src_crs=CRS.from_string(str(z["crs"])),
                  dst_transform=destino, dst_crs="EPSG:4326", resampling=Resampling.nearest, src_nodata=np.nan, dst_nodata=np.nan)
        freq = np.where(np.isnan(freq), out, freq)
        fechas.update(str(f) for f in z["fechas"])
        n = max(n, len(z["fechas"]))
    # Colores: transparente si nunca hubo agua; azul-700 con alfa creciente según frecuencia.
    rgba = np.zeros((h, w, 4), np.uint8)
    m = ~np.isnan(freq) & (freq >= 0.05)
    rgba[m, 0], rgba[m, 1], rgba[m, 2] = 2, 75, 117          # #024B75
    alto = m & (freq >= 0.7)
    rgba[alto, 0], rgba[alto, 1], rgba[alto, 2] = 17, 51, 72  # #113348 agua casi permanente
    rgba[m, 3] = (90 + 165 * np.clip(freq[m], 0, 1)).astype(np.uint8)
    Image.fromarray(rgba, "RGBA").save(SALIDA / "dswx_frecuencia.png", optimize=True)
    fs = sorted(fechas)
    meta = {
        "bounds": [[BOUNDS[1], BOUNDS[0]], [BOUNDS[3], BOUNDS[2]]],
        "desde": fs[0], "hasta": fs[-1], "n_pasadas": n,
        "fuente": "NASA/JPL OPERA DSWx-S1 (V1), DOI 10.5067/OPDSWS1-L3V1",
        "enlace": "https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1",
        "leyenda": [{"desde": 0.05, "hasta": 0.7, "texto_es": "Agua estacional (5–70 % de las pasadas)", "texto_en": "Seasonal water (5–70% of passes)"},
                    {"desde": 0.7, "hasta": 1.0, "texto_es": "Agua casi permanente (≥70 %)", "texto_en": "Near-permanent water (≥70%)"}],
        "nota_es": "Frecuencia de agua (agua abierta + vegetación inundada) en las pasadas del radar Sentinel-1 procesadas por OPERA. Incluye arrozales inundados a propósito. Detecta cuerpos de agua de más de ~3 ha.",
        "nota_en": "Water frequency (open water + inundated vegetation) across Sentinel-1 radar passes processed by OPERA. Includes intentionally flooded rice paddies. Detects water bodies larger than ~3 ha.",
    }
    (SALIDA / "dswx_frecuencia.json").write_text(json.dumps(meta, ensure_ascii=False, indent=1), encoding="utf8")
    print("ok", w, h, meta["desde"], meta["hasta"], n)


if __name__ == "__main__":
    main()
