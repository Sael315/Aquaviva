// AquaViva — Puente MQTT → Supabase
// Escucha los temas del prototipo en HiveMQ y guarda cada lectura en Supabase
// llamando a la función RPC registrar_lectura.
//
// Temas que publica el ESP-01 (programa de STEAMakersBlocks):
//   aquaviva/Distancia    → "85.2"   (cm)
//   aquaviva/Temperatura  → "29.1"   (°C)
//   aquaviva/Humedad      → "71"     (%)
//
// Los temas no llevan el código del prototipo, así que todas las lecturas
// se asignan al prototipo de PROTOTIPO en .env (por defecto AR-001).
//
// Uso:  npm install   y luego   npm start   (Node 20 o superior)

import mqtt from "mqtt";

const env = process.env;
const req = ["MQTT_URL", "SUPABASE_URL", "SUPABASE_PUBLISHABLE_KEY", "PROTOTIPO", "PROTOTIPO_TOKEN"];
for (const k of req) if (!env[k]) { console.error(`Falta ${k} en .env`); process.exit(1); }

const PREFIJO = (env.MQTT_PREFIJO || "aquaviva").replace(/\/$/, "");
const CODIGO = env.PROTOTIPO;
const TOKEN = env.PROTOTIPO_TOKEN;
const VENTANA_MS = Number(env.VENTANA_S || 15) * 1000;

// Tema exacto → campo interno
const TEMAS = {
  [`${PREFIJO}/Distancia`]: "distancia",
  [`${PREFIJO}/Temperatura`]: "temperatura",
  [`${PREFIJO}/Humedad`]: "humedad",
};

// Rangos válidos (los mismos que valida la RPC)
const RANGO = { distancia: [2, 400], temperatura: [0, 60], humedad: [0, 100] };

let pendiente = null; // { distancia, temperatura, humedad, timer }

function num(v) {
  const n = Number(String(v).trim().replace(",", "."));
  return Number.isFinite(n) ? n : null;
}
function enRango(campo, v) {
  if (v === null) return null;
  const [min, max] = RANGO[campo];
  return v >= min && v <= max ? v : null;
}
const hora = () => new Date().toLocaleTimeString("es-DO");

async function enviar(d) {
  // Distancia 999 (sin eco) o fuera de 2–400 cm: se guarda igual con la distancia vacía (la RPC la deja en null).
  if (d.distancia === null && d.temperatura === null && d.humedad === null) { console.warn(`${hora()} ✗ ventana sin datos válidos, no se guarda`); return; }

  const cuerpo = {
    p_codigo: CODIGO,
    p_token: TOKEN,
    p_distancia_cm: d.distancia,
    p_temperatura_c: d.temperatura,
    p_humedad_rel: d.humedad,
    p_fuente: "mqtt",
  };

  for (let intento = 1; intento <= 3; intento++) {
    try {
      const r = await fetch(`${env.SUPABASE_URL}/rest/v1/rpc/registrar_lectura`, {
        method: "POST",
        // Claves sb_: solo en la cabecera apikey, nunca en Authorization: Bearer
        headers: { apikey: env.SUPABASE_PUBLISHABLE_KEY, "Content-Type": "application/json" },
        body: JSON.stringify(cuerpo),
      });
      if (r.ok) {
        console.log(`${hora()} ✓ ${CODIGO}  dist=${d.distancia ?? "sin eco"}${d.distancia === null ? "" : " cm"}  temp=${d.temperatura ?? "—"} °C  hum=${d.humedad ?? "—"} %`);
        return;
      }
      const txt = await r.text();
      console.error(`${hora()} ✗ Supabase ${r.status} ${txt}`);
      if (r.status < 500) return; // error de datos, token o frecuencia: no reintentar
    } catch (e) {
      console.error(`${hora()} ✗ red (${e.message}), intento ${intento}/3`);
    }
    await new Promise(res => setTimeout(res, 2000 * intento));
  }
}

function acumular(campo, valor) {
  if (!pendiente) {
    pendiente = { distancia: null, temperatura: null, humedad: null };
    pendiente.timer = setTimeout(() => { const d = pendiente; pendiente = null; enviar(d); }, VENTANA_MS);
  }
  pendiente[campo] = enRango(campo, num(valor));
}

const cliente = mqtt.connect(env.MQTT_URL, {
  clientId: `aquaviva-puente-${Math.random().toString(16).slice(2, 8)}`,
  reconnectPeriod: 5000,
});

cliente.on("connect", () => {
  console.log(`${hora()} Conectado a ${env.MQTT_URL}. Escuchando ${Object.keys(TEMAS).join(", ")} → ${CODIGO}`);
  cliente.subscribe(Object.keys(TEMAS));
});
cliente.on("reconnect", () => console.log(`${hora()} Reconectando al broker…`));
cliente.on("error", e => console.error(`${hora()} Error MQTT: ${e.message}`));

cliente.on("message", (tema, msg) => {
  const campo = TEMAS[tema];
  if (campo) acumular(campo, msg.toString());
});
