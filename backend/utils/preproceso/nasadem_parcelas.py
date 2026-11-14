"""NASADEM (NASA JPL / LP DAAC, 30 m) por parcela.

Por parcela: elevación media (m), pendiente media (%) y percentil de altura dentro de su
entorno de 3 km (zona baja = percentil bajo = acumula agua). Guarda en datos_nasa
(producto NASADEM, fecha_dato = 2000-02-11, fecha de la misión SRTM).

Uso (desde C:\\AquaViva): backend/utils/preproceso/.venv/Scripts/python.exe backend/utils/preproceso/nasadem_parcelas.py [--guardar]
"""
from __future__ import annotations

import argparse
import zipfile

import numpy as np
import rasterio
import requests
from rasterio.merge import merge
from shapely.geometry import shape

import comun

TESELAS = ["n19w072", "n19w071"]  # las parcelas quedan a ambos lados de −71°
URL = "https://data.lpdaac.earthdatacloud.nasa.gov/lp-prod-protected/NASADEM_HGT.001/NASADEM_HGT_{t}/NASADEM_HGT_{t}.zip"
FECHA = "2000-02-11"


def descargar(t: str) -> str:
    destino = comun.CACHE / f"NASADEM_HGT_{t}.zip"
    if not destino.exists():
        s = requests.Session()
        s.headers.update({"Authorization": "Bearer " + comun.env("EARTHDATA_TOKEN"), **comun.UA})
        r = s.get(URL.format(t=t), timeout=300, allow_redirects=True)
        r.raise_for_status()
        destino.write_bytes(r.content)
    with zipfile.ZipFile(destino) as z:
        hgt = [n for n in z.namelist() if n.endswith(".hgt")][0]
    return f"/vsizip/{destino.as_posix()}/{hgt}"


def main(guardar: bool) -> None:
    fuentes = [rasterio.open(descargar(t)) for t in TESELAS]
    mosaico, transf = merge(fuentes)
    dem = mosaico[0].astype(np.float32)
    dem[dem < -100] = np.nan
    perfil = fuentes[0].profile
    perfil.update(driver="GTiff", height=dem.shape[0], width=dem.shape[1], transform=transf, dtype="float32", nodata=np.nan, count=1)

    # Pendiente (%) con la resolución en metros a esta latitud.
    lat0 = 19.6
    dx = abs(transf.a) * 111320 * np.cos(np.radians(lat0))
    dy = abs(transf.e) * 110574
    gy, gx = np.gradient(dem, dy, dx)
    pend = np.hypot(gx, gy) * 100

    filas, resumen = [], []
    with rasterio.MemoryFile() as mf:
        with mf.open(**perfil) as ds:
            ds.write(dem, 1)
        with mf.open() as ds:
            for p in comun.parcelas():
                v = comun.valores_en_parcela(ds, p["geojson"])
                v = v[~np.isnan(v)] if v is not None else np.array([])
                if v.size == 0:
                    continue
                c = shape(p["geojson"]).centroid
                fila, col = ds.index(c.x, c.y)
                r = int(3000 / dy)  # entorno de 3 km
                entorno = dem[max(0, fila - r):fila + r, max(0, col - r):col + r]
                entorno = entorno[~np.isnan(entorno)]
                media = float(np.mean(v))
                pctl = float((entorno < media).mean() * 100)
                pp = pend[max(0, fila - 3):fila + 4, max(0, col - 3):col + 4]
                pend_media = float(np.nanmean(pp))
                resumen.append({"parcela_id": p["id"], "elev_media_m": round(media, 1), "percentil_entorno_3km": round(pctl, 1),
                                "pendiente_pct": round(pend_media, 2)})
                for var, val in (("elevacion_media_m", round(media, 1)), ("percentil_altura_3km", round(pctl, 1)),
                                 ("pendiente_media_pct", round(pend_media, 2))):
                    filas.append({"parcela_id": p["id"], "producto": "NASADEM", "variable": var, "valor": val,
                                  "fecha_dato": FECHA, "granulo_origen": "NASADEM_HGT_" + "+".join(TESELAS)})
    for r in resumen:
        print(r)
    comun.guardar_json("nasadem_parcelas.json", resumen)
    if guardar:
        print("filas guardadas:", comun.guardar_datos_nasa(filas))


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--guardar", action="store_true")
    main(ap.parse_args().guardar)
