"""Calibración de la probabilidad de inundación con el historial REAL del radar (honesta y reproducible).

Datos: pares (parcela, pasada DSWx-S1) desde ago. 2024 (DSWX_S1_HIST + DSWX_S1), SIN parcelas de arroz (su agua es riego).
Evento: la pasada ve agua (≥ pct_agua_min = 10 % de píxeles). Predictores en la fecha de la pasada (NASA POWER diario,
punto de Mao; rotulado POWER porque el IMERG diario guardado solo cubre 40 días):
  x1 = log((lluvia 7 días + 5) / (normal de la semana + 5))   (normal = p50 de la climatología IMERG de la región)
  x2 = GWETROOT − 0.55
Modelo: logit p = logit(base de la parcela, con encogimiento) + b1·x1 + b2·x2. Se ajusta b1, b2 con los datos ANTERIORES
al 2025-11-16 y se evalúa en el año siguiente (no visto): log-loss del modelo frente a «solo la base».
Solo se usa (usar = true) si hay ≥ 20 eventos y el modelo mejora a la base en la prueba. GEFS, sensor y reportes NO se
pueden calibrar con este historial: quedan como propuesta.
Salida: backend/config/probabilidad_calibracion.json. Uso: python calibrar_probabilidad.py
"""
from __future__ import annotations

import json
import math
from datetime import date, timedelta
from pathlib import Path

import numpy as np
import requests

import comun

CORTE = "2025-11-16"
UMBRAL = 10.0
LAT, LON = 19.555, -71.08
SALIDA = Path(__file__).resolve().parents[2] / "config" / "probabilidad_calibracion.json"


def conexion():
    import psycopg
    return psycopg.connect(host=comun.env("SUPABASE_DB_HOST"), port=int(comun.env("SUPABASE_DB_PORT", "6543")),
                           dbname=comun.env("SUPABASE_DB_NAME", "postgres"), user=comun.env("SUPABASE_DB_USER"),
                           password=comun.env("SUPABASE_DB_PASSWORD"), sslmode="require", prepare_threshold=None)


def power_diario(desde: date, hasta: date) -> dict[str, dict]:
    url = ("https://power.larc.nasa.gov/api/temporal/daily/point?parameters=PRECTOTCORR,GWETROOT&community=AG"
           f"&longitude={LON}&latitude={LAT}&start={desde:%Y%m%d}&end={hasta:%Y%m%d}&format=JSON")
    j = requests.get(url, timeout=120, headers=comun.UA).json()["properties"]["parameter"]
    out = {}
    for k, v in j["PRECTOTCORR"].items():
        d = f"{k[:4]}-{k[4:6]}-{k[6:]}"
        g = j["GWETROOT"].get(k)
        out[d] = {"p": None if v < -900 else v, "g": None if g is None or g < -900 else g}
    return out


def main() -> None:
    with conexion() as c, c.cursor() as cur:
        cur.execute("""select p.id, coalesce(p.cultivo_actual,''), p.rotacion_actual::text, r.slug
                         from public.parcelas p join public.sectores s on s.id = p.sector_id join public.regiones r on r.id = s.region_id""")
        pars = {i: {"cult": cu, "rot": json.loads(ro or "[]"), "region": rg} for i, cu, ro, rg in cur.fetchall()}
        cur.execute("""select parcela_id, fecha_dato, max(valor) filter (where variable = 'pct_agua'), max(valor) filter (where variable = 'pixeles_validos')
                         from public.datos_nasa where producto in ('DSWX_S1','DSWX_S1_HIST') and parcela_id is not null
                        group by 1, 2 order by 2""")
        pasadas = [(pid, f.isoformat(), a, v) for pid, f, a, v in cur.fetchall() if a is not None and (v or 0) > 0]
        cur.execute("""select r.slug, c.semana_del_anio, c.lluvia_p50 from public.climatologia c join public.regiones r on r.id = c.region_id""")
        clima = {(s, int(w)): float(p) for s, w, p in cur.fetchall() if p is not None}

    arroz = {i for i, p in pars.items() if p["cult"] == "arroz" or "arroz" in p["rot"]}
    pasadas = [x for x in pasadas if x[0] not in arroz and x[0] in pars]
    fechas = sorted({x[1] for x in pasadas})
    pw = power_diario(date.fromisoformat(fechas[0]) - timedelta(days=8), date.fromisoformat(fechas[-1]))

    filas = []
    for pid, f, agua, _ in pasadas:
        d = date.fromisoformat(f)
        lluvia = [pw.get((d - timedelta(days=i)).isoformat(), {}).get("p") for i in range(1, 8)]
        g = pw.get(f, {}).get("g")
        normal = clima.get((pars[pid]["region"], d.isocalendar()[1]))
        if None in lluvia or g is None or normal is None:
            continue
        filas.append({"pid": pid, "f": f, "y": 1 if agua >= UMBRAL else 0,
                      "x1": math.log((sum(lluvia) + 5) / (normal + 5)), "x2": g - 0.55})
    ent = [r for r in filas if r["f"] < CORTE]
    pru = [r for r in filas if r["f"] >= CORTE]

    def base_por_parcela(datos):
        b = {}
        for pid in {r["pid"] for r in datos}:
            ys = [r["y"] for r in datos if r["pid"] == pid]
            b[pid] = (sum(ys) + 6 * 0.3) / (len(ys) + 6)   # mismo encogimiento que la app (fuerza 6)
        return b

    base = base_por_parcela(ent)
    logit = lambda p: math.log(min(.999, max(.001, p)) / (1 - min(.999, max(.001, p))))

    def matriz(datos):
        o = np.array([logit(base.get(r["pid"], 0.3)) for r in datos])
        X = np.array([[r["x1"], r["x2"]] for r in datos])
        y = np.array([r["y"] for r in datos], dtype=float)
        return o, X, y

    o, X, y = matriz(ent)
    b = np.zeros(2)
    for _ in range(50):   # Newton con offset (regresión logística)
        p = 1 / (1 + np.exp(-(o + X @ b)))
        W = p * (1 - p)
        H = X.T @ (X * W[:, None]) + 1e-3 * np.eye(2)
        b = b + np.linalg.solve(H, X.T @ (y - p))

    def logloss(datos, coef):
        o2, X2, y2 = matriz(datos)
        p2 = np.clip(1 / (1 + np.exp(-(o2 + X2 @ coef))), 1e-4, 1 - 1e-4)
        return float(-np.mean(y2 * np.log(p2) + (1 - y2) * np.log(1 - p2)))

    ll_base, ll_mod = logloss(pru, np.zeros(2)), logloss(pru, b)
    # Pesos PROPUESTOS en reglas.php (sin calibrar), medidos con la misma prueba: si empeoran a la base, hay que bajarlos
    import sys as _s
    prop = [float(x) for x in (_s.argv[1:3] if len(_s.argv) >= 3 else (0.6, 4.0))]
    ll_prop = logloss(pru, np.array(prop))
    eventos = int(sum(r["y"] for r in ent))
    usar = eventos >= 20 and ll_mod < ll_base
    res = {
        "fecha": date.today().isoformat(),
        "usar": bool(usar),
        "metodo": "logística con offset por parcela (base encogida), POWER diario en la fecha de la pasada; prueba en el año siguiente",
        "periodo_ajuste": [fechas[0], CORTE], "periodo_prueba": [CORTE, fechas[-1]],
        "n": len(ent), "eventos": eventos, "n_prueba": len(pru), "eventos_prueba": int(sum(r["y"] for r in pru)),
        "parcelas_excluidas_arroz": sorted(arroz),
        "coeficientes": {"lluvia_anomalia": round(float(b[0]), 3), "suelo": round(float(b[1]), 3)},
        "logloss_prueba": {"solo_base": round(ll_base, 4), "modelo": round(ll_mod, 4), "propuesta": round(ll_prop, 4),
                           "propuesta_coef": {"lluvia_anomalia": prop[0], "suelo": prop[1]}},
        "no_calibrado": ["gefs_miembros", "gfs_lluvia", "sensor", "reporte"],
        "nota": "Pasadas de una misma parcela están correlacionadas en el tiempo: n efectivo menor. La lluvia es NASA POWER (no IMERG) en la calibración.",
    }
    SALIDA.write_text(json.dumps(res, ensure_ascii=False, indent=1) + "\n", encoding="utf8")
    print(json.dumps(res, ensure_ascii=False, indent=1))


if __name__ == "__main__":
    main()
