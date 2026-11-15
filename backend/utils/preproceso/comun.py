"""Utilidades comunes del preproceso de AquaViva (DSWx-S1, NASADEM, HLS).

- Lee .env de la raíz del proyecto (sin imprimir valores).
- Lee las parcelas públicas de Supabase (REST, clave publishable).
- Estadística por parcela sobre un COG remoto autenticado con el token de Earthdata.
- Escribe en la tabla datos_nasa con psycopg (upsert con el índice único parcial).
"""
from __future__ import annotations

import json
import os
from pathlib import Path

import numpy as np
import rasterio
import requests
from pyproj import Transformer
from rasterio.features import geometry_mask
from rasterio.windows import from_bounds
from shapely.geometry import mapping, shape
from shapely.ops import transform as shp_transform

RAIZ = Path(__file__).resolve().parents[3]
CACHE = Path(__file__).resolve().parent / ".cache"
CACHE.mkdir(exist_ok=True)
UA = {"User-Agent": "AquaViva-preproceso/0.1 (NASA Space Apps 2026)"}


def env(clave: str, defecto: str | None = None) -> str | None:
    if clave in os.environ and os.environ[clave]:
        return os.environ[clave]
    ruta = RAIZ / ".env"
    if ruta.exists():
        for linea in ruta.read_text(encoding="utf8").splitlines():
            if linea.startswith(clave + "="):
                v = linea.split("=", 1)[1].strip().strip('"').strip("'")
                return v or defecto
    return defecto


def parcelas() -> list[dict]:
    url = env("SUPABASE_URL") + "/rest/v1/parcelas?select=id,nombre,sector_id,cultivo_actual,geojson&order=id"
    r = requests.get(url, headers={"apikey": env("SUPABASE_ANON_KEY"), **UA}, timeout=30)
    r.raise_for_status()
    pars = r.json()
    # Relleno de parcelas nuevas: AV_SOLO_PARCELAS=3,10 limita el proceso a esas parcelas
    solo = os.environ.get("AV_SOLO_PARCELAS", "").strip()
    if solo:
        ids = {int(x) for x in solo.split(",") if x.strip().isdigit()}
        pars = [p for p in pars if p["id"] in ids]
    return pars


def entorno_gdal() -> rasterio.Env:
    token = env("EARTHDATA_TOKEN")
    if not token:
        raise SystemExit("Falta EARTHDATA_TOKEN en .env")
    return rasterio.Env(
        GDAL_HTTP_AUTH="BEARER",
        GDAL_HTTP_BEARER=token,
        GDAL_DISABLE_READDIR_ON_OPEN="EMPTY_DIR",
        CPL_VSIL_CURL_ALLOWED_EXTENSIONS=".tif",
        GDAL_HTTP_COOKIEFILE=str(CACHE / "cookies.txt"),
        GDAL_HTTP_COOKIEJAR=str(CACHE / "cookies.txt"),
        GDAL_HTTP_MAX_RETRY="3",
        GDAL_HTTP_RETRY_DELAY="2",
    )


_sesion: requests.Session | None = None


def url_firmada(url: str) -> str:
    """Sigue las redirecciones de Earthdata con el token y devuelve la URL final (S3 firmada),
    que GDAL puede leer por rangos sin cabeceras. Válida ~1 h."""
    global _sesion
    if _sesion is None:
        _sesion = requests.Session()
        _sesion.headers.update({"Authorization": "Bearer " + env("EARTHDATA_TOKEN"), **UA})
    actual = url
    for _ in range(6):
        r = _sesion.get(actual, allow_redirects=False, stream=True, timeout=60)
        r.close()
        if r.status_code in (301, 302, 303, 307, 308):
            actual = r.headers["Location"]
            if "amazonaws.com" in actual:
                return actual
            continue
        if r.status_code in (200, 206):
            return actual
        raise RuntimeError(f"Earthdata respondió {r.status_code} para {url.rsplit('/', 1)[-1]}")
    raise RuntimeError("Demasiadas redirecciones")


def valores_en_parcela(src: rasterio.io.DatasetReader, geojson: dict) -> np.ndarray | None:
    """Píxeles del ráster dentro del polígono (reproyectado a la CRS del ráster).
    Devuelve None si la parcela no cae dentro del ráster."""
    geom = shape(geojson)
    if src.crs.to_epsg() != 4326:
        tr = Transformer.from_crs("EPSG:4326", src.crs, always_xy=True).transform
        geom = shp_transform(tr, geom)
    b = src.bounds
    minx, miny, maxx, maxy = geom.bounds
    if maxx < b.left or minx > b.right or maxy < b.bottom or miny > b.top:
        return None
    ventana = from_bounds(minx, miny, maxx, maxy, src.transform).round_offsets().round_lengths()
    ventana = ventana.intersection(rasterio.windows.Window(0, 0, src.width, src.height))
    datos = src.read(1, window=ventana)
    if datos.size == 0:
        return None
    t = src.window_transform(ventana)
    dentro = geometry_mask([mapping(geom)], out_shape=datos.shape, transform=t, invert=True, all_touched=True)
    return datos[dentro]


def guardar_datos_nasa(filas: list[dict]) -> int:
    """Upsert en datos_nasa (ámbito parcela). Requiere SUPABASE_DB_* en .env."""
    import psycopg

    conn = psycopg.connect(
        host=env("SUPABASE_DB_HOST"), port=int(env("SUPABASE_DB_PORT", "6543")),
        dbname=env("SUPABASE_DB_NAME", "postgres"), user=env("SUPABASE_DB_USER"),
        password=env("SUPABASE_DB_PASSWORD"), sslmode="require", prepare_threshold=None,
    )
    sql = """insert into public.datos_nasa (parcela_id, producto, variable, valor, fecha_dato, granulo_origen)
             values (%(parcela_id)s, %(producto)s, %(variable)s, %(valor)s, %(fecha_dato)s, %(granulo_origen)s)
             on conflict (parcela_id, producto, variable, fecha_dato) where parcela_id is not null
             do update set valor = excluded.valor, granulo_origen = excluded.granulo_origen, obtenido_en = now()
             where public.datos_nasa.valor is distinct from excluded.valor"""
    with conn, conn.cursor() as cur:
        cur.executemany(sql, filas)
    conn.close()
    return len(filas)


def guardar_json(nombre: str, datos) -> Path:
    ruta = CACHE / nombre
    ruta.write_text(json.dumps(datos, ensure_ascii=False, indent=1), encoding="utf8")
    return ruta
