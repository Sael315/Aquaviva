"""Climatología por semana del año para cada región de AquaViva (Fase 4B).

Salida por región y semana (1-52): lluvia_p50, lluvia_p90 (mm/semana), gwet_medio, t2m_max.

Rutas:
  - POWER (por defecto): NASA POWER diario, community=AG, PRECTOTCORR, GWETROOT, T2M_MAX, 2001-hoy.
  - IMERG (--imerg): GPM_3IMERGM V07 mensual por OPeNDAP de GES DISC, repartido a semanas por
    interpolación lineal entre meses. Si GES DISC responde 401, termina con un mensaje claro.

Escribe .cache/climatologia_<fuente>.json y .cache/climatologia.sql (no escribe en Supabase).
Uso:  python climatologia.py [--imerg] [--refrescar]
"""
from __future__ import annotations

import argparse
import re
import sys
import time
from datetime import date, datetime, timedelta, timezone

import numpy as np
import requests
from shapely.geometry import shape

import comun

INICIO = 2001
FUENTE_POWER = "NASA POWER (PRECTOTCORR, MERRA-2 corregido; GWETROOT; T2M_MAX)"
FUENTE_IMERG = "NASA GPM IMERG mensual V07 (GPM_3IMERGM), repartido a semanas por interpolación"
SEMANAS = 52  # días 365/366 del año quedan fuera: una semana 53 de 1-2 días no es comparable
MENSAJE_401 = "Falta autorizar NASA GESDISC DATA ARCHIVE en Earthdata"
GES = "https://gpm1.gesdisc.eosdis.nasa.gov/opendap/GPM_L3/GPM_3IMERGM.07"


def regiones() -> list[dict]:
    """Regiones desde Supabase (REST, clave publishable); centro = centroide del polígono."""
    r = pedir(comun.env("SUPABASE_URL") + "/rest/v1/regiones?select=id,slug,nombre,geojson&order=id",
              cabeceras={"apikey": comun.env("SUPABASE_ANON_KEY")})
    r.raise_for_status()
    sal = []
    for g in r.json():
        if not g.get("geojson"):
            continue
        c = shape(g["geojson"]).centroid
        sal.append({"slug": g["slug"], "nombre": g["nombre"], "lat": round(c.y, 4), "lon": round(c.x, 4)})
    return sal


def semana(d: date) -> int | None:
    doy = d.timetuple().tm_yday
    s = (doy - 1) // 7 + 1
    return s if s <= SEMANAS else None


def pedir(url: str, params: dict | None = None, reintentos: int = 4, cabeceras: dict | None = None) -> requests.Response:
    ultimo = None
    for i in range(reintentos):
        try:
            r = requests.get(url, params=params, headers={**comun.UA, **(cabeceras or {})}, timeout=300)
            if r.status_code < 500 and r.status_code != 429:
                return r
            ultimo = RuntimeError(f"HTTP {r.status_code}")
        except requests.RequestException as e:
            ultimo = e
        time.sleep(5 * (i + 1))
    raise RuntimeError(f"Sin respuesta tras {reintentos} intentos: {ultimo}")


# ---------------------------------------------------------------- POWER
def power_diario(lat: float, lon: float, refrescar: bool) -> dict:
    hoy = date.today().strftime("%Y%m%d")
    nombre = f"power_diario_{lat}_{lon}_{hoy}.json"
    ruta = comun.CACHE / nombre
    if ruta.exists() and not refrescar:
        import json
        return json.loads(ruta.read_text(encoding="utf8"))
    r = pedir("https://power.larc.nasa.gov/api/temporal/daily/point", {
        "parameters": "PRECTOTCORR,GWETROOT,T2M_MAX", "community": "AG", "latitude": lat, "longitude": lon,
        "start": f"{INICIO}0101", "end": hoy, "format": "JSON"})
    r.raise_for_status()
    j = r.json()
    p = j["properties"]["parameter"]
    comun.guardar_json(nombre, p)
    return p


def calcular_power(reg: dict, refrescar: bool) -> dict:
    p = power_diario(reg["lat"], reg["lon"], refrescar)
    ll, gw, tx = p["PRECTOTCORR"], p["GWETROOT"], p["T2M_MAX"]
    # (año, semana) -> lista de lluvias diarias válidas; se exige semana completa (7 días válidos)
    acum: dict[tuple[int, int], list[float]] = {}
    gws: dict[int, list[float]] = {}
    txs: dict[int, list[float]] = {}
    ultima = None
    for k, v in ll.items():
        d = datetime.strptime(k, "%Y%m%d").date()
        s = semana(d)
        if s is None:
            continue
        if v is not None and v > -990:
            acum.setdefault((d.year, s), []).append(v)
            ultima = max(ultima, d) if ultima else d
        g = gw.get(k)
        if g is not None and g > -990:
            gws.setdefault(s, []).append(g)
        t = tx.get(k)
        if t is not None and t > -990:
            txs.setdefault(s, []).append(t)
    por_sem: dict[int, list[float]] = {}
    for (a, s), vals in acum.items():
        if len(vals) == 7:
            por_sem.setdefault(s, []).append(sum(vals))
    filas = []
    for s in range(1, SEMANAS + 1):
        sumas = por_sem.get(s)
        filas.append({
            "semana": s,
            "lluvia_p50": round(float(np.percentile(sumas, 50)), 2) if sumas else None,
            "lluvia_p90": round(float(np.percentile(sumas, 90)), 2) if sumas else None,
            "gwet_medio": round(float(np.mean(gws[s])), 3) if s in gws else None,
            "t2m_max": round(float(np.mean(txs[s])), 2) if s in txs else None,
            "n_anios": len(sumas) if sumas else 0,
        })
    anios = sorted({a for a, _ in acum})
    periodo = f"{anios[0]}-{anios[-1]} (semanas completas; último dato {ultima.isoformat()})"
    return {"fuente": FUENTE_POWER, "periodo": periodo, "filas": filas}


# ---------------------------------------------------------------- IMERG
class Sin401(Exception):
    pass


def _ges(url: str, params=None) -> requests.Response:
    r = requests.get(url, params=params, timeout=120,
                     headers={"Authorization": "Bearer " + (comun.env("EARTHDATA_TOKEN") or ""), **comun.UA})
    if r.status_code == 401:
        raise Sin401(MENSAJE_401)
    return r


def _celda(lat: float, lon: float) -> tuple[int, int]:
    # celdas de 0.1°, centros lon -179.95..179.95, lat -89.95..89.95; dimensiones [time][lon][lat]
    return int(np.floor((lon + 180) / 0.1)), int(np.floor((lat + 90) / 0.1))


def _mes(anio: int, mes: int, celdas: dict[str, tuple[int, int]], archivos: dict[str, str]) -> dict[str, float | None]:
    """mm/h de cada región en un mes (una sola petición con ventana que cubre todas las celdas)."""
    nombre = archivos.get(f"{anio}{mes:02d}")
    if not nombre:
        return {s: None for s in celdas}
    x0, x1 = min(c[0] for c in celdas.values()), max(c[0] for c in celdas.values())
    y0, y1 = min(c[1] for c in celdas.values()), max(c[1] for c in celdas.values())
    url = f"{GES}/{anio}/{nombre}.ascii?precipitation[0][{x0}:{x1}][{y0}:{y1}]"
    for i in range(3):
        try:
            r = _ges(url)
            if r.status_code == 200:
                break
        except requests.RequestException:
            pass
        time.sleep(3 * (i + 1))
    else:
        return {s: None for s in celdas}
    ventana: dict[int, list[float]] = {}
    for m in re.finditer(r"precipitation\[0\]\[(\d+)\],\s*(.+)", r.text):
        ventana[int(m.group(1)) + x0] = [float(t) for t in m.group(2).split(",")]
    sal = {}
    for s, (ix, iy) in celdas.items():
        v = ventana.get(ix, [None] * (y1 - y0 + 1))[iy - y0]
        sal[s] = v if v is not None and 0 <= v < 100 else None  # -9999.9 = faltante
    return sal


def calcular_imerg(regs: list[dict]) -> dict[str, dict]:
    from concurrent.futures import ThreadPoolExecutor
    hoy = date.today()
    archivos: dict[str, str] = {}
    das = None
    for a in range(INICIO, hoy.year + 1):
        lis = _ges(f"{GES}/{a}/")
        if lis.status_code == 404:
            continue  # año aún sin directorio mensual V07
        if lis.status_code != 200:
            raise RuntimeError(f"GES DISC respondió {lis.status_code} al listar {a}")
        for m in re.finditer(r"3B-MO\.MS\.MRG\.3IMERG\.(\d{6})01-S000000-E235959\.\d{2}\.V07\w\.HDF5", lis.text):
            archivos.setdefault(m.group(1), m.group(0))
    primero = archivos[min(archivos)]
    das = _ges(f"{GES}/{min(archivos)[:4]}/{primero}.das")
    if das.status_code != 200 or 'String Units "mm/hr"' not in das.text[das.text.find("precipitation {"):][:400]:
        raise RuntimeError("Unidades de precipitation no confirmadas como mm/hr en el .das; abortado")
    celdas = {r["slug"]: _celda(r["lat"], r["lon"]) for r in regs}
    claves = [(a, m) for a in range(INICIO, hoy.year + 1) for m in range(1, 13) if f"{a}{m:02d}" in archivos]
    with ThreadPoolExecutor(8) as ex:
        res = list(ex.map(lambda k: _mes(k[0], k[1], celdas, archivos), claves))
    salida = {}
    for r in regs:
        s = r["slug"]
        meses = {k: v[s] * 24 * ((date(k[0] + (k[1] == 12), k[1] % 12 + 1, 1) - date(k[0], k[1], 1)).days)
                 for k, v in zip(claves, res) if v[s] is not None}  # mm/h -> mm/mes
        centros, tasas = [], []
        for (a, mes), v in sorted(meses.items()):
            ini, fin = date(a, mes, 1), date(a + (mes == 12), mes % 12 + 1, 1)
            centros.append(((ini + (fin - ini) / 2) - date(1970, 1, 1)).days)
            tasas.append(v / (fin - ini).days)
        por_sem: dict[int, list[float]] = {}
        for a in sorted({k[0] for k in meses}):
            for sm in range(1, SEMANAS + 1):
                d0 = date(a, 1, 1) + timedelta(days=(sm - 1) * 7)
                dias = [(d0 + timedelta(days=i) - date(1970, 1, 1)).days for i in range(7)]
                if dias[0] < centros[0] or dias[-1] > centros[-1]:
                    continue
                por_sem.setdefault(sm, []).append(float(np.sum(np.interp(dias, centros, tasas))))
        filas = [{"semana": sm,
                  "lluvia_p50": round(float(np.percentile(por_sem[sm], 50)), 2) if sm in por_sem else None,
                  "lluvia_p90": round(float(np.percentile(por_sem[sm], 90)), 2) if sm in por_sem else None,
                  "gwet_medio": None, "t2m_max": None, "n_anios": len(por_sem.get(sm, []))}
                 for sm in range(1, SEMANAS + 1)]
        anios = sorted({k[0] for k in meses})
        salida[s] = {"fuente": FUENTE_IMERG, "periodo": f"{anios[0]}-{anios[-1]} ({len(meses)} meses, celda 0.1°)",
                     "filas": filas, "mensual_mm": {f"{a}-{m:02d}": round(v, 1) for (a, m), v in sorted(meses.items())}}
    return salida

# ---------------------------------------------------------------- salida
def q(v) -> str:
    return "NULL" if v is None else repr(v) if not isinstance(v, str) else "'" + v.replace("'", "''") + "'"


def escribir_sql(resultados: dict[str, dict], nombre: str) -> str:
    out = ["-- Generado por climatologia.py. Revisar antes de cargar.", "begin;"]
    for slug, res in resultados.items():
        for f in res["filas"]:
            out.append(
                "insert into public.climatologia (region_id, semana_del_anio, lluvia_p50, lluvia_p90, "
                "prob_agua_dswx, gwet_medio, t2m_max, fuente, periodo) values "
                f"((select id from public.regiones where slug={q(slug)}), {f['semana']}, {q(f['lluvia_p50'])}, "
                f"{q(f['lluvia_p90'])}, NULL, {q(f['gwet_medio'])}, {q(f['t2m_max'])}, {q(res['fuente'])}, {q(res['periodo'])}) "
                "on conflict (region_id, semana_del_anio) where region_id is not null do update set "
                "lluvia_p50=excluded.lluvia_p50, lluvia_p90=excluded.lluvia_p90, prob_agua_dswx=excluded.prob_agua_dswx, "
                "gwet_medio=excluded.gwet_medio, t2m_max=excluded.t2m_max, fuente=excluded.fuente, periodo=excluded.periodo;")
    out.append("commit;")
    ruta = comun.CACHE / nombre
    ruta.write_text("\n".join(out) + "\n", encoding="utf8")
    return str(ruta)


def resumen(res: dict) -> None:
    filas = res["filas"]
    print(f"\nMAO  fuente={res['fuente']}  periodo={res['periodo']}")
    print("sem   p50    p90   gwet   t2m")
    for f in filas:
        n = lambda x, w, d: f"{x:{w}.{d}f}" if x is not None else " " * (w - 2) + "--"
        print(f"{f['semana']:>3} {n(f['lluvia_p50'],6,1)} {n(f['lluvia_p90'],6,1)} {n(f['gwet_medio'],6,3)} {n(f['t2m_max'],6,1)}")
    # meses aproximados (semana s -> mes del día central)
    mes_ll: dict[int, list[float]] = {}
    for f in filas:
        if f["lluvia_p50"] is None:
            continue
        m = (date(2001, 1, 1) + timedelta(days=(f["semana"] - 1) * 7 + 3)).month
        mes_ll.setdefault(m, []).append(f["lluvia_p50"])
    tot = {m: sum(v) / len(v) * 4.345 for m, v in mes_ll.items()}  # mediana semanal media x semanas/mes
    orden = sorted(tot, key=tot.get)
    print("Lluvia mensual aprox. (mediana semanal x 4.345, mm):",
          ", ".join(f"{m}:{tot[m]:.0f}" for m in sorted(tot)))
    print("Meses más secos:", orden[:3], " Meses más lluviosos:", orden[-3:][::-1])


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--imerg", action="store_true", help="usa GPM_3IMERGM V07 de GES DISC en vez de POWER")
    ap.add_argument("--refrescar", action="store_true", help="ignora la caché de POWER")
    a = ap.parse_args()
    regs = regiones()
    print("Regiones:", [(r["slug"], r["lat"], r["lon"]) for r in regs])
    resultados = {}
    try:
        if a.imerg:
            resultados = calcular_imerg(regs)
        else:
            for r in regs:
                resultados[r["slug"]] = calcular_power(r, a.refrescar)
    except Sin401:
        print(MENSAJE_401)
        return 2
    etiqueta = "imerg" if a.imerg else "power"
    comun.guardar_json(f"climatologia_{etiqueta}.json", {
        "generado": datetime.now(timezone.utc).isoformat(timespec="seconds"),
        "regiones": {s: {**v, "centro": next((x["lat"], x["lon"]) for x in regs if x["slug"] == s)}
                     for s, v in resultados.items()}})
    print("SQL:", escribir_sql(resultados, "climatologia.sql" if not a.imerg else "climatologia_imerg.sql"))
    if "mao" in resultados:
        resumen(resultados["mao"])
    return 0


if __name__ == "__main__":
    sys.exit(main())
