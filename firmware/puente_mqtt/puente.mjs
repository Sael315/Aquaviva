// AquaViva — Puente MQTT → Supabase
// Escucha los temas del prototipo en HiveMQ y guarda cada lectura en Supabase
// llamando a la función RPC registrar_lectura.
//
// Temas que acepta (elige uno de los dos formatos en STEAMakersBlocks):
//   A) Un solo mensaje:  agrobyterd/aquaviva/AR-001/lectura      → "85.2,29.1,71"  (distancia,temperatura,humedad)
//   B) Tres mensajes:    agrobyterd/aquaviva/AR-001/distancia    → "85.2"
//                        agrobyterd/aquaviva/AR-001/temperatura  → "29.1"
//                        agrobyterd/aquaviva/AR-001/humedad      → "71"
//
// Uso:  npm install   y luego   npm start   (Node 20 o superior)

import mqtt from "mqtt";

const env = process.env;
const req = ["MQTT_URL", "MQTT_PREFIJO", "SUPABASE_URL", "SUPABASE_PUBLISHABLE_KEY", "TOKENS"];
for (const k of req) if (!env[k]) { console.error(`Falta ${k} en .env`); process.exit(1); }

const PREFIJO = env.MQTT_PREFIJO.replace(/\/$/, "");
const VENTANA_MS = Number(env.VENTANA_S || 15) * 1000;
const TOKENS = Object.fromEntries(
  env.TOKENS.split(",").map(p => p.trim().split("=")).filter(([c, t]) => c && t)
);

// Rangos válidos (los mismos que valida la RPC)
const RANGO = { distancia: [2, 400], temperatura: [0, 60], humedad: [0, 100] };

const pendientes = new Map(); // codigo -> { distancia, temperatura, humedad, timer }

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

async function enviar(codigo, d) {
  const token = TOKENS[codigo];
  if (!token) { console.warn(`${hora()} ✗ ${codigo}: no hay token en .env, se ignora`); return; }
  if (d.distancia === null) { console.warn(`${hora()} ✗ ${codigo}: sin distancia válida, no se guarda`); return; }

  const cuerpo = {
    p_codigo: codigo,
    p_token: token,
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
        console.log(`${hora()} ✓ ${codigo}  dist=${d.distancia} cm  temp=${d.temperatura ?? "—"} °C  hum=${d.humedad ?? "—"} %`);
        return;
      }
      const txt = await r.text();
      console.error(`${hora()} ✗ ${codigo}: Supabase ${r.status} ${txt}`);
      if (r.status < 500) return; // error de datos o de token: no reintentar
    } catch (e) {
      console.error(`${hora()} ✗ ${codigo}: red (${e.message}), intento ${intento}/3`);
    }
    await new Promise(res => setTimeout(res, 2000 * intento));
  }
}

function acumular(codigo, campo, valor) {
  let p = pendientes.get(codigo);
  if (!p) {
    p = { distancia: null, temperatura: null, humedad: null };
    p.timer = setTimeout(() => { pendientes.delete(codigo); enviar(codigo, p); }, VENTANA_MS);
    pendientes.set(codigo, p);
  }
  p[campo] = enRango(campo, num(valor));
}

const cliente = mqtt.connect(env.MQTT_URL, {
  clientId: `aquaviva-puente-${Math.random().toString(16).slice(2, 8)}`,
  reconnectPeriod: 5000,
});

cliente.on("connect", () => {
  console.log(`${hora()} Conectado a ${env.MQTT_URL}. Escuchando ${PREFIJO}/+/#`);
  cliente.subscribe(`${PREFIJO}/+/#`);
});
cliente.on("reconnect", () => console.log(`${hora()} Reconectando al broker…`));
cliente.on("error", e => console.error(`${hora()} Error MQTT: ${e.message}`));

cliente.on("message", (tema, msg) => {
  const partes = tema.slice(PREFIJO.length + 1).split("/"); // [codigo, campo]
  const [codigo, campo] = partes;
  const texto = msg.toString();
  if (!/^AR-\d{3}$/.test(codigo || "")) return;

  if (campo === "lectura") {
    const [dist, temp, hum] = texto.split(/[;,]/);
    const p = { distancia: enRango("distancia", num(dist)), temperatura: enRango("temperatura", num(temp)), humedad: enRango("humedad", num(hum)) };
    enviar(codigo, p);
  } else if (campo in RANGO) {
    acumular(codigo, campo, texto);
  }
});
