"""Actualización diaria de los datos NASA de AquaViva (lo ejecuta GitHub Actions; también sirve a mano).

Corre, en orden y con reintentos (3 intentos, espera 2 y 5 min) si un servidor de la NASA falla:
  1. imerg_diario.py              → IMERG Late diario por región (últimos 40 días)
  2. smap_regiones.py --dias 20   → SMAP L3 por región
  3. dswx_parcelas.py --dias 45   → OPERA DSWx-S1 por parcela (pasadas nuevas)
  4. ndvi_hls.py --meses 2        → HLS NDVI mensual por parcela
  5. relleno de parcelas NUEVAS (creadas desde la app, sin datos propios): DSWx-S1 de 365 días, NASADEM y NDVI de
     12 meses, solo para esas parcelas (AV_SOLO_PARCELAS). Mientras tanto la app usa los datos de la zona.
Solo se escribe si hay datos nuevos o cambiados (upsert con «where valor is distinct from»).
Al final informa, por producto, el último dato y cuántas filas se escribieron en esta corrida.
No imprime secretos. Lee EARTHDATA_TOKEN, SUPABASE_URL, SUPABASE_ANON_KEY y SUPABASE_DB_* del entorno o de .env.

Uso: python actualizar_nasa.py [--solo imerg,smap,dswx,ndvi] [--sin-reintentos]
Código de salida: 0 si todas las fuentes terminaron; 1 si alguna falló tras los reintentos.
"""
from __future__ import annotations

import argparse
import os
import subprocess
import sys
import time
from datetime import datetime, timezone
from pathlib import Path

import comun

AQUI = Path(__file__).resolve().parent
TAREAS = {
    "imerg": (["imerg_diario.py"], "IMERG"),
    "smap": (["smap_regiones.py", "--dias", "20", "--guardar"], "SMAP"),
    "dswx": (["dswx_parcelas.py", "--dias", "45", "--guardar"], "DSWX_S1"),
    "ndvi": (["ndvi_hls.py", "--meses", "2", "--guardar"], "NDVI"),
}
ESPERAS = [120, 300]  # segundos entre intentos


def conexion():
    import psycopg
    return psycopg.connect(
        host=comun.env("SUPABASE_DB_HOST"), port=int(comun.env("SUPABASE_DB_PORT", "6543")),
        dbname=comun.env("SUPABASE_DB_NAME", "postgres"), user=comun.env("SUPABASE_DB_USER"),
        password=comun.env("SUPABASE_DB_PASSWORD"), sslmode="require", prepare_threshold=None)


def estado(desde: datetime | None = None) -> dict[str, tuple]:
    """producto → (último fecha_dato, filas totales, filas escritas desde «desde»)."""
    with conexion() as c, c.cursor() as cur:
        cur.execute("""select producto, max(fecha_dato), count(*),
                              count(*) filter (where obtenido_en >= %s)
                         from public.datos_nasa group by producto""",
                    (desde or datetime(1970, 1, 1, tzinfo=timezone.utc),))
        return {p: (f, n, e) for p, f, n, e in cur.fetchall()}


def parcelas_nuevas() -> list[int]:
    """Parcelas sin filas de DSWx-S1 o de NASADEM (creadas desde la app desde la última corrida)."""
    with conexion() as c, c.cursor() as cur:
        cur.execute("""select p.id from public.parcelas p
                        where not exists (select 1 from public.datos_nasa d where d.parcela_id = p.id and d.producto = 'DSWX_S1')
                           or not exists (select 1 from public.datos_nasa d where d.parcela_id = p.id and d.producto = 'NASADEM')
                        order by p.id""")
        return [r[0] for r in cur.fetchall()]


RELLENO = [("relleno_dswx", ["dswx_parcelas.py", "--dias", "365", "--guardar"]),
           ("relleno_nasadem", ["nasadem_parcelas.py", "--guardar"]),
           ("relleno_ndvi", ["ndvi_hls.py", "--meses", "12", "--guardar"])]


def correr(nombre: str, args: list[str], reintentos: bool, extra: dict | None = None) -> bool:
    entorno = {**os.environ, "PYTHONUTF8": "1", "PYTHONIOENCODING": "utf-8", **(extra or {})}
    intentos = 1 + (len(ESPERAS) if reintentos else 0)
    for i in range(intentos):
        print(f"\n=== {nombre}: intento {i + 1}/{intentos} ({' '.join(args)})", flush=True)
        try:
            r = subprocess.run([sys.executable, *args], cwd=AQUI, env=entorno, timeout=40 * 60,
                               capture_output=True, text=True, encoding="utf-8", errors="replace")
            salida = (r.stdout or "")[-3000:] + (("\n[stderr]\n" + r.stderr[-2000:]) if r.returncode and r.stderr else "")
            print(salida, flush=True)
            if r.returncode == 0:
                return True
            print(f"--- {nombre}: terminó con código {r.returncode}", flush=True)
        except subprocess.TimeoutExpired:
            print(f"--- {nombre}: superó 40 min", flush=True)
        if i < intentos - 1:
            print(f"--- {nombre}: reintento en {ESPERAS[i]} s (servidor NASA caído o lento)", flush=True)
            time.sleep(ESPERAS[i])
    return False


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--solo", help="lista separada por comas: " + ",".join(TAREAS))
    ap.add_argument("--sin-reintentos", action="store_true")
    a = ap.parse_args()
    elegidas = [t for t in (a.solo.split(",") if a.solo else TAREAS) if t in TAREAS]

    inicio = datetime.now(timezone.utc)
    antes = estado()
    resultados = {t: correr(t, TAREAS[t][0], not a.sin_reintentos) for t in elegidas}
    nuevas = parcelas_nuevas() if not a.solo else []
    if nuevas:
        print(f"\n=== parcelas nuevas sin datos propios: {nuevas}", flush=True)
        for nombre, args in RELLENO:
            resultados[nombre] = correr(nombre, args, not a.sin_reintentos, {"AV_SOLO_PARCELAS": ",".join(map(str, nuevas))})
    despues = estado(inicio)

    filas = ["| Fuente | Último dato antes | Último dato ahora | Filas escritas | Resultado |", "|---|---|---|---|---|"]
    for t in elegidas:
        prod = TAREAS[t][1]
        f0 = antes.get(prod, (None, 0, 0))[0]
        f1, _, esc = despues.get(prod, (None, 0, 0))
        filas.append(f"| {prod} | {f0} | {f1} | {esc} | {'OK' if resultados[t] else 'FALLÓ tras reintentos'} |")
    for t in [r for r in resultados if r.startswith("relleno_")]:
        filas.append(f"| {t} ({len(nuevas)} parcelas nuevas) | | | | {'OK' if resultados[t] else 'FALLÓ tras reintentos'} |")
    tabla = "\n".join(filas)
    print("\n" + tabla)
    resumen = os.environ.get("GITHUB_STEP_SUMMARY")
    if resumen:
        with open(resumen, "a", encoding="utf8") as f:
            f.write(f"## Actualización NASA {inicio:%Y-%m-%d %H:%M} UTC\n\n{tabla}\n")
    return 0 if all(resultados.values()) else 1


if __name__ == "__main__":
    sys.exit(main())
