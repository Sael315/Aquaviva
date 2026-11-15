"""Prueba (no escribe en BD): NDVI por píxel HLS con TODAS las fechas despejadas de 12 meses en parcelas dadas.
Salida: .cache/ndvi_pixeles.json (por fecha: p10, mediana, p90, fracción<0.35, % despejado) y .cache/ndvi_pixeles.npz."""
import datetime as dt, json, sys
import numpy as np, rasterio
from pyproj import Transformer
from rasterio.features import geometry_mask
from rasterio.windows import Window, from_bounds
from shapely.geometry import shape, mapping
from shapely.ops import transform as shp_t, unary_union
import comun, ndvi_hls

IDS = [int(x) for x in (sys.argv[1] if len(sys.argv) > 1 else "1,3,5,7,9").split(",")]
pars = [p for p in comun.parcelas() if p["id"] in IDS]
bbox = unary_union([shape(p["geojson"]) for p in pars]).bounds
hoy = dt.date.today()
grans = ndvi_hls.buscar(bbox, (hoy - dt.timedelta(days=365)).isoformat(), hoy.isoformat())
print(len(grans), "gránulos"); filas = []; stacks = {}
def leer(src, p):
    geom = shp_t(Transformer.from_crs("EPSG:4326", src.crs, always_xy=True).transform, shape(p["geojson"]))
    x0, y0, x1, y1 = geom.bounds; b = src.bounds
    if x1 < b.left or x0 > b.right or y1 < b.bottom or y0 > b.top: return None
    w = from_bounds(x0, y0, x1, y1, src.transform).round_offsets().round_lengths().intersection(Window(0, 0, src.width, src.height))
    d = src.read(1, window=w); t = src.window_transform(w)
    m = geometry_mask([mapping(geom)], out_shape=d.shape, transform=t, invert=True, all_touched=True)
    rr, cc = np.nonzero(m); xs, ys = rasterio.transform.xy(t, rr, cc)
    return d[m], np.array(xs), np.array(ys)
with comun.entorno_gdal():
    for g in sorted(grans, key=lambda g: g["fecha"]):
        try:
            with rasterio.open(comun.url_firmada(g["rojo"])) as r_, rasterio.open(comun.url_firmada(g["nir"])) as n_, rasterio.open(comun.url_firmada(g["fmask"])) as f_:
                for p in pars:
                    a = leer(r_, p)
                    if a is None: continue
                    rojo, xs, ys = a; nir = leer(n_, p)[0]; fm = leer(f_, p)[0]
                    esc = r_.scales[0] or 1e-4
                    ok = ((fm.astype(np.int32) & ndvi_hls.BITS_MALOS) == 0) & (rojo != r_.nodata) & (nir != n_.nodata)
                    if ok.mean() < 0.5: continue
                    R, N = rojo * esc, nir * esc
                    nd = np.where(ok, (N - R) / np.maximum(N + R, 1e-6), np.nan)
                    v = nd[ok]
                    filas.append({"parcela": p["id"], "tesela": g["tesela"], "fecha": g["fecha"], "n": int(ok.sum()), "despejado": round(float(ok.mean()) * 100),
                                  "p10": round(float(np.percentile(v, 10)), 3), "med": round(float(np.median(v)), 3), "p90": round(float(np.percentile(v, 90)), 3),
                                  "frac_lt035": round(float((v < 0.35).mean()), 3)})
                    k = f"{p['id']}_{g['tesela']}"; s = stacks.setdefault(k, {"x": xs, "y": ys, "f": [], "v": []})
                    if len(nd) == len(s["x"]): s["f"].append(g["fecha"]); s["v"].append(nd)
        except Exception as ex: print("!", g["id"], type(ex).__name__, ex, file=sys.stderr)
json.dump(filas, open(comun.CACHE / "ndvi_pixeles.json", "w"), indent=0)
np.savez(comun.CACHE / "ndvi_pixeles.npz", **{f"{k}_{n}": (np.array(s[n]) if n != "v" else np.array(s["v"])) for k, s in stacks.items() for n in ("x", "y", "f", "v")})
print("fin", len(filas))
