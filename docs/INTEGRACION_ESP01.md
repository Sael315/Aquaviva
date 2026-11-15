# AquaViva — Integración del prototipo AR-001 (ESP-01 → MQTT → puente → Supabase → app)

> Actualizado 2026-11-15: el puente principal es la **Edge Function `puente-mqtt`** en Supabase (sin laptop). Sin claves ni tokens en este archivo.

## 1. Flujo real

```
Sensor ultrasónico + DHT ─► Keyestudio EasyPlug (Arduino Uno, programa en STEAMakersBlocks)
                         ─► ESP-01 (WiFi) ─► broker público broker.hivemq.com:1883 (Cliente Id «aquaviva-01»)
                         ─► PRINCIPAL: pg_cron (cada minuto) → Edge Function puente-mqtt (wss://broker.hivemq.com:8884)
                             RESPALDO: puente Node en la laptop (iniciar_puente.bat, mqtts:8883)
                         ─► Supabase RPC registrar_lectura (token de AR-001, 1 lectura cada 10 s)
                         ─► tabla lecturas ─► app (vista Prototipos, panel, mapa, motor)
```

- **Programa del Arduino:** STEAMakersBlocks, subido por COM3 con el ArduinoBlocks Connector. No se modifica desde aquí.
- **Temas** (cada ~4,5 s, con mayúscula y sin código de prototipo):

| Tema | Ejemplo | Unidad |
|---|---|---|
| `aquaviva/Humedad` | `79.00` | % |
| `aquaviva/Temperatura` | `32.00` | °C |
| `aquaviva/Distancia` | `999.00` | cm (`999` = sin eco) |

- **Visor de prueba:** `firmware/puente_mqtt/visor_en_vivo.html` (muestra los mensajes en vivo, no guarda nada).
- La app (vista **Prototipos**) también se suscribe en vivo por WebSocket al broker, además de mostrar lo guardado.

## 2. Puente principal en la nube (Edge Function `puente-mqtt`)

- Código: `supabase/functions/puente-mqtt/index.ts` (Deno, `npm:mqtt`). SQL: `database/migraciones/puente_nube.sql`.
- **pg_cron** la llama **cada minuto** con `pg_net` y la cabecera `x-puente-secreto`. La función:
  1. valida el secreto con la RPC `puente_verificar` (solo `service_role`; compara dentro de la base) → 401 si no coincide;
  2. si hubo una lectura en los últimos 30 s (el `.bat` de respaldo está corriendo), **no hace nada** (sin duplicados);
  3. se conecta por `wss://broker.hivemq.com:8884/mqtt`, espera hasta **15 s** a Distancia, Temperatura y Humedad (o guarda las que lleguen), llama a `registrar_lectura` con `p_fuente = 'mqtt'` y se desconecta.
- **Secretos en Supabase Vault** (cifrados en la base, nunca en el código ni en git): `puente_cron_secret` (generado dentro de la base) y `ar001_token` (cargado con un script local que lo lee de `firmware/secrets.local.txt` sin imprimirlo).
- Resultado: **1 lectura por minuto** con solo el sensor encendido. La app marca «En línea» si hubo lectura en los últimos 5 min.
- **Rotar el token** (sin redesplegar): actualizar el prototipo (`token_hash`) y luego `select vault.update_secret((select id from vault.secrets where name='ar001_token'), '<nuevo>')` con un script local que no lo imprima. Rotar el secreto del cron: `vault.update_secret` del `puente_cron_secret` con `encode(gen_random_bytes(32),'hex')` (el cron lo lee en cada ejecución).
- Endpoint: rechaza todo lo que no sea POST con un secreto de 64 hex antes de tocar la base; la respuesta nunca incluye el token.
- Diagnóstico (SQL): `select * from cron.job_run_details order by start_time desc limit 10;` y `select id, status_code, content from net._http_response order by id desc limit 10;`. Pausar: `select cron.unschedule('puente-mqtt');`.

## 2b. Puente de respaldo en la laptop (`firmware/puente_mqtt/`)

- `puente.mjs`: escucha los tres temas, junta los valores durante `VENTANA_S` = 15 s y llama a `registrar_lectura` con `p_fuente = 'mqtt'`. La clave publicable va **solo** en la cabecera `apikey` (nunca en `Authorization: Bearer`). Reintenta solo errores 5xx o de red.
- Distancia `999` o fuera de 2–400 cm: la lectura **se guarda igual** con la distancia y el nivel vacíos (temperatura y humedad sí). La app la muestra como «sin eco del sensor». Esas lecturas **no cuentan** para el nivel de agua ni para la recomendación.
- `.env` (ignorado por git; plantilla en `.env.example`): `MQTT_URL=mqtts://broker.hivemq.com:8883`, `MQTT_PREFIJO=aquaviva`, `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY`, `PROTOTIPO=AR-001`, `PROTOTIPO_TOKEN` (en `firmware/secrets.local.txt`), `VENTANA_S=15`.
- Probado: `mqtts` por el puerto 8883 funciona desde la red de la laptop (no hizo falta el 1883).

Solo hace falta si la nube falla o se quiere más de 1 lectura por minuto (guarda cada ~15–25 s). Si corre a la vez que la Edge Function, la función se salta su turno (no hay duplicados).

### Iniciarlo (doble clic)

1. Abre la carpeta `C:\AquaViva\firmware\puente_mqtt` en el Explorador.
2. Doble clic en **`iniciar_puente.bat`**. Se abre una ventana «AquaViva - puente MQTT (AR-001)».
3. Funciona si ves `Conectado a mqtts://broker.hivemq.com:8883…` y luego, cada 15–25 s, una línea `✓ AR-001  dist=…  temp=… °C  hum=… %`.
4. En la app, **Prototipos** muestra AR-001 «En línea» y la «Última lectura guardada» con la hora reciente.
5. Para detenerlo, cierra la ventana. Si el puente se cae, el `.bat` lo reinicia solo a los 10 s.
6. Puede correr a la vez que la Edge Function: la función se salta su turno si hubo una lectura en los últimos 30 s y la RPC acepta 1 lectura cada 10 s, así que no hay duplicados. Lo que sí debe evitarse es abrir **dos** `.bat` a la vez.

## 3. Función `registrar_lectura` (Supabase)

- Firma: `registrar_lectura(p_codigo text, p_token text, p_distancia_cm numeric, p_temperatura_c numeric, p_humedad_rel numeric, p_fuente text)`.
- Valida: prototipo activo, token (sha256), temperatura 0–60 °C, humedad 0–100 %, fuente `esp01 | mqtt | prueba`, y **1 lectura cada 10 s** por prototipo (error `PT429`).
- Distancia fuera de 2–400 cm → `null` (migración `database/migraciones/lectura_sin_eco.sql`). Si no hay ni distancia, ni temperatura, ni humedad, rechaza la lectura.
- `nivel_agua_cm = altura_montaje_cm − distancia_cm` solo cuando hay distancia.

## 4. Calibración pendiente (🧑 equipo)

AR-001 tiene valores de semilla (altura 200 cm, umbral 150 cm) que **no son medidas reales**. Mientras no se midan en el sitio:
- `ubicacion_verificada = false` → la app rotula la ubicación «sin verificar», el nivel de agua «calibración pendiente», y el motor **no** usa el sensor.
- Hace falta: **altura de montaje** (cm, del sensor al suelo), **umbral de desborde** (cm desde el suelo) y **coordenadas GPS**.

### Cómo cargar la calibración (cuando se mida en el sitio)

Desde `C:\AquaViva`, primero en simulación (no guarda nada):

```
C:/xampp/php/php.exe -d extension=pdo_pgsql database/calibrar_prototipo.php AR-001 --altura=<cm> --umbral=<cm> --lat=<grados> --lon=<grados>
```

Si lo que muestra es correcto, repetir con `--aplicar`. Valida rangos (altura 10–400 cm, umbral > 0 y < altura, GPS dentro de RD), marca `ubicacion_verificada = true` y recalcula `nivel_agua_cm` de las lecturas con distancia. Desde ese momento la app muestra el nivel de agua y el motor lo usa (lecturas de menos de 2 h).

## 4b. Cómo usa el motor el sensor (calibración provisional automática)

**Decisión del equipo (2026-11-15):** el sensor se usa **ya**, sin esperar las medidas del sitio.

- **Calibración provisional automática** (mientras `ubicacion_verificada = false`): altura = **distancia máxima válida de las últimas 24 h**; umbral de inundación = **la mitad**. Se recalcula sola con cada lectura. Se rotula «Calibración provisional automática» en la ficha, el panel y Prototipos.
- **Nivel de agua** = altura − distancia; **sin eco (999) = nivel 0**. El motor usa la **mediana de las últimas 5 lecturas** (≤ 2 h) para que una lectura sin eco suelta no haga saltar el índice.
- **En el índice:** nivel del sensor (peso 20 %) y **aire** (temperatura y humedad del sensor junto a NASA POWER T2M_MAX, peso 5 %: aire húmedo y fresco = el suelo se seca más despacio). Afecta el estado, la recomendación, el nivel de atención y el plan de preparación.
- **Velocidad de subida** (distancia ahora vs. hace ~30 min, solo lecturas con eco): **≥ 10 cm/h** → plan de preparación activado («prepararse») con su motivo. Nivel sobre el umbral → también.
- La calibración provisional **no sube la confianza** del índice y **no cambia las zonas de restricción** (son de largo plazo; solo la calibración real puede subirlas).
- Parámetros editables sin tocar el motor: `backend/config/reglas.php` → `pesos.sensor`, `pesos.aire`, `sensor_prototipo` (mediana, ventana, umbral de subida) y `aire`.

| Estado | Cuándo |
|---|---|
| ✅ Sensor AR-001 usado en el cálculo | lecturas de < 2 h y calibración (provisional o real). Muestra nivel usado, peso, puntos que aporta (nivel + aire) e índice sin el sensor |
| ✏️ Calibración pendiente | no hay ninguna distancia válida en 24 h para la calibración provisional |
| 📡 Sin conexión | más de 5 min sin lecturas (si la última tiene < 2 h, aún cuenta y se avisa) |

Siempre con la hora de la última lectura y su fuente (`mqtt_nube` = puente en la nube; `mqtt` = laptop), las 5 lecturas usadas y la gráfica de 24 h (nivel con la calibración vigente; triángulos = sin eco).

### Pasar de la calibración provisional a la real (sin tocar código)

```
C:/xampp/php/php.exe -d extension=pdo_pgsql database/calibrar_prototipo.php AR-001 --altura=<cm> --umbral=<cm> --lat=<grados> --lon=<grados>
```

Primero en simulación; luego con `--aplicar`. Marca `ubicacion_verificada = true`: desde ese momento el motor usa la altura y el umbral medidos (rótulo «Calibración medida en el sitio») y el sensor también puede subir las zonas de restricción. Para volver a la provisional: `update prototipos set ubicacion_verificada = false where codigo = 'AR-001';` en el SQL Editor.

## 4c. Prueba de punta a punta (para el video)

**Requisito:** sensor encendido. Funciona con la calibración provisional automática (no hace falta medir). Ojo: el objeto no debe quedar más lejos que la distancia máxima de 24 h, o pasará a ser la nueva «altura».

1. Abre la ficha de la parcela 1: `https://aquaviva-agro-byte.vercel.app/?route=parcela&id=1`. Anota el **índice** (bloque «¿Por qué?») y comprueba que el indicador dice **«Usado en el cálculo»** con la hora de la última lectura y «puente en la nube».
2. Graba la pantalla. Pon un objeto plano (una tabla o una caja) **debajo del sensor**, a una distancia menor que la habitual (por ejemplo, a 30 cm del sensor), y déjalo quieto.
3. **En menos de 2 minutos** (el puente lee el broker cada minuto y la ficha se actualiza sola cada 30 s):
   - la línea del sensor en «¿Por qué?» muestra el nuevo **nivel** (nivel = altura − distancia; mediana de las últimas 5 lecturas, así que el cambio completo se ve tras ~3 lecturas), con la hora nueva;
   - el **índice de la parcela sube** y el indicador muestra cuántos puntos aporta el sensor;
   - si el nivel pasa el umbral de desborde, aparece la bandera «Sensor sobre el umbral»;
   - la gráfica de 24 h muestra el salto.
4. Quita el objeto: en el siguiente minuto la distancia vuelve y el índice baja.
5. En Prototipos se ve lo mismo en la tarjeta de AR-001 (estado, última lectura y gráfica).

Tiempos: cron cada minuto + hasta 20 s de lectura del broker (dato guardado en ≤ 80 s) + recarga de la ficha cada 30 s → **≤ 110 s** para la primera lectura; con la mediana de 5, el nivel completo se ve en ~3 minutos. El panel también recalcula al momento las parcelas con sensor calibrado (sin caché), pero se renueva cada 60 s (peor caso ≈ 140 s); para el video, usa la ficha.

**Comprobado en código** (`php backend/tests/sensor_indice_test.php`, 15/15, datos reales de la parcela 1 y sensores de prueba en memoria, sin escribir en la base): sin sensor 45.4 · nivel 0 → 37.3 · nivel 60 (sobre el umbral 54) → 61.1, «Sensor sobre el umbral» y plan «prepararse»; subida de 15 cm/h → plan «prepararse»; la calibración provisional no sube la confianza.

## 5. Límites conocidos

- **Broker público**: cualquiera puede publicar en `aquaviva/…`; el puente lo guardaría como AR-001. La RPC limita rango y frecuencia, pero no autentica al publicador MQTT. La app rotula las lecturas como «prototipo en prueba».
- **Temas sin código de prototipo**: todo lo que llega se asigna a AR-001. Para un segundo prototipo haría falta otro prefijo de tema y otro puente (o temas con código).
- **Ya no requiere la laptop**: la Edge Function guarda 1 lectura por minuto. Con el `.bat` de respaldo se guardan más (~3–4 por minuto).
- **Si el broker público cae**, ni la nube ni el `.bat` reciben datos: no se guarda nada y la app pasa a «Sin conexión» a los 5 min (sin datos inventados).
- Sensor ultrasónico: `999` = no ve superficie entre 2 y 400 cm (apuntar a una superficie dura y plana).
