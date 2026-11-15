// AquaViva — Edge Function «puente-mqtt»: puente MQTT → Supabase en la nube (sin laptop).
// pg_cron la llama cada minuto con la cabecera x-puente-secreto (secreto en Vault).
// 1. Comprueba el secreto con la RPC puente_verificar (solo service_role) y obtiene el token de AR-001 (Vault).
// 2. Si ya hubo una lectura en los últimos 30 s (p. ej. el .bat de respaldo está corriendo), no hace nada.
// 3. Se conecta a broker.hivemq.com por wss (8884), espera hasta 15 s a Distancia, Temperatura y Humedad,
//    llama a registrar_lectura (p_fuente = 'mqtt_nube') y se desconecta.
// Reglas (en la RPC): 999 o fuera de 2–400 cm → distancia vacía; 1 lectura cada 10 s; token sha256.
import mqtt from "npm:mqtt@5.10.1";

const URL_SB = Deno.env.get("SUPABASE_URL")!;
const SERVICIO = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!;
const ANON = Deno.env.get("SUPABASE_ANON_KEY")!;
const BROKER = "wss://broker.hivemq.com:8884/mqtt";
const PREFIJO = "aquaviva";
const CODIGO = "AR-001";
const ESPERA_MS = 15_000;
const LIMITE_MS = 25_000;

const TEMAS: Record<string, "distancia" | "temperatura" | "humedad"> = {
  [`${PREFIJO}/Distancia`]: "distancia",
  [`${PREFIJO}/Temperatura`]: "temperatura",
  [`${PREFIJO}/Humedad`]: "humedad",
};
const RANGO = { temperatura: [0, 60], humedad: [0, 100] } as const;

const json = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado, headers: { "Content-Type": "application/json" } });

function num(v: string): number | null {
  const n = Number(String(v).trim().replace(",", "."));
  return Number.isFinite(n) ? n : null;
}

async function rpc(nombre: string, cuerpo: unknown, clave: string) {
  const r = await fetch(`${URL_SB}/rest/v1/rpc/${nombre}`, {
    method: "POST",
    headers: { apikey: clave, Authorization: `Bearer ${clave}`, "Content-Type": "application/json" },
    body: JSON.stringify(cuerpo),
  });
  const txt = await r.text();
  let datos: unknown = txt;
  try { datos = JSON.parse(txt); } catch { /* texto */ }
  return { estado: r.status, datos };
}

/** Escucha los tres temas hasta tenerlos todos o hasta ESPERA_MS. */
function leerSensor(): Promise<{ distancia: number | null; temperatura: number | null; humedad: number | null; mensajes: number }> {
  return new Promise((resolver, rechazar) => {
    const d = { distancia: null as number | null, temperatura: null as number | null, humedad: null as number | null, mensajes: 0 };
    const vistos = new Set<string>();
    const cliente = mqtt.connect(BROKER, {
      clientId: `aquaviva-nube-${crypto.randomUUID().slice(0, 8)}`,
      connectTimeout: 8_000,
      reconnectPeriod: 0,
      clean: true,
    });
    let terminado = false;
    let reloj: number | undefined;
    const fin = (err?: Error) => {
      if (terminado) return;
      terminado = true;
      clearTimeout(reloj);
      clearTimeout(limite);
      cliente.end(true);
      err ? rechazar(err) : resolver(d);
    };
    // Límite total (conexión + espera); los 15 s de espera cuentan desde que hay conexión.
    const limite = setTimeout(() => fin(d.mensajes ? undefined : new Error("sin conexión al broker en 25 s")), LIMITE_MS);
    cliente.on("connect", () => {
      cliente.subscribe(Object.keys(TEMAS));
      reloj = setTimeout(() => fin(), ESPERA_MS);
    });
    cliente.on("error", (e: Error) => fin(e));
    cliente.on("message", (tema: string, msg: Uint8Array) => {
      const campo = TEMAS[tema];
      if (!campo) return;
      d.mensajes++;
      let v = num(new TextDecoder().decode(msg));
      if (campo !== "distancia" && v !== null) {
        const [min, max] = RANGO[campo];
        if (v < min || v > max) v = null;
      }
      d[campo] = v; // la distancia va tal cual: la RPC deja en vacío 999 o fuera de 2–400 cm
      vistos.add(campo);
      if (vistos.size === 3) fin();
    });
  });
}

Deno.serve(async (req) => {
  if (req.method !== "POST") return json({ ok: false, error: "método" }, 405);

  // 1. Autorización: solo pg_cron conoce el secreto (comparación dentro de la base)
  const secreto = req.headers.get("x-puente-secreto") ?? "";
  // Rechazo barato antes de tocar la base: el secreto son 64 caracteres hex
  if (!/^[0-9a-f]{64}$/.test(secreto)) return json({ ok: false, error: "no autorizado" }, 401);
  const v = await rpc("puente_verificar", { p_secreto: secreto, p_codigo: CODIGO }, SERVICIO);
  const ver = v.datos as { ok?: boolean; token?: string; reciente?: boolean };
  if (v.estado !== 200 || !ver?.ok) return json({ ok: false, error: "no autorizado" }, 401);
  if (!ver.token) return json({ ok: false, error: "falta el token del prototipo en Vault" }, 500);

  // 2. Respaldo local activo: no duplicar
  if (ver.reciente) return json({ ok: true, omitido: "hubo una lectura en los últimos 30 s" });

  // 3. Leer el broker
  let d;
  try {
    d = await leerSensor();
  } catch (e) {
    return json({ ok: false, error: `broker: ${(e as Error).message}` }, 502);
  }
  if (d.mensajes === 0 || (d.distancia === null && d.temperatura === null && d.humedad === null)) {
    return json({ ok: true, omitido: "sin mensajes del sensor en 15 s" });
  }

  // 4. Guardar
  const r = await rpc("registrar_lectura", {
    p_codigo: CODIGO,
    p_token: ver.token,
    p_distancia_cm: d.distancia,
    p_temperatura_c: d.temperatura,
    p_humedad_rel: d.humedad,
    p_fuente: "mqtt_nube",
  }, ANON);
  if (r.estado === 200) {
    return json({ ok: true, guardado: { distancia: d.distancia, temperatura: d.temperatura, humedad: d.humedad }, rpc: r.datos });
  }
  // 429 = otra lectura en los últimos 10 s (p. ej. el .bat): no es un fallo
  return json({ ok: r.estado === 429, estado_rpc: r.estado, detalle: r.datos }, r.estado === 429 ? 200 : 502);
});
