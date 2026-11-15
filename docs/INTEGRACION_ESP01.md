# AquaViva — Integración del prototipo AR-001 (ESP-01 → MQTT → puente → Supabase → app)

> Actualizado 2026-11-14 (Fase 6). Sin claves ni tokens en este archivo.

## 1. Flujo real

```
Sensor ultrasónico + DHT ─► Keyestudio EasyPlug (Arduino Uno, programa en STEAMakersBlocks)
                         ─► ESP-01 (WiFi) ─► broker público broker.hivemq.com:1883 (Cliente Id «aquaviva-01»)
                         ─► puente Node en la laptop (mqtts://broker.hivemq.com:8883)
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

## 2. Puente MQTT → Supabase (`firmware/puente_mqtt/`)

- `puente.mjs`: escucha los tres temas, junta los valores durante `VENTANA_S` = 15 s y llama a `registrar_lectura` con `p_fuente = 'mqtt'`. La clave publicable va **solo** en la cabecera `apikey` (nunca en `Authorization: Bearer`). Reintenta solo errores 5xx o de red.
- Distancia `999` o fuera de 2–400 cm: la lectura **se guarda igual** con la distancia y el nivel vacíos (temperatura y humedad sí). La app la muestra como «sin eco del sensor». Esas lecturas **no cuentan** para el nivel de agua ni para la recomendación.
- `.env` (ignorado por git; plantilla en `.env.example`): `MQTT_URL=mqtts://broker.hivemq.com:8883`, `MQTT_PREFIJO=aquaviva`, `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY`, `PROTOTIPO=AR-001`, `PROTOTIPO_TOKEN` (en `firmware/secrets.local.txt`), `VENTANA_S=15`.
- Probado: `mqtts` por el puerto 8883 funciona desde la red de la laptop (no hizo falta el 1883).

### Iniciarlo (doble clic)

1. Abre la carpeta `C:\AquaViva\firmware\puente_mqtt` en el Explorador.
2. Doble clic en **`iniciar_puente.bat`**. Se abre una ventana «AquaViva - puente MQTT (AR-001)».
3. Funciona si ves `Conectado a mqtts://broker.hivemq.com:8883…` y luego, cada 15–25 s, una línea `✓ AR-001  dist=…  temp=… °C  hum=… %`.
4. En la app, **Prototipos** muestra AR-001 «En línea» y la «Última lectura guardada» con la hora reciente.
5. Para detenerlo, cierra la ventana. Si el puente se cae, el `.bat` lo reinicia solo a los 10 s.
6. **Solo una copia a la vez**: dos puentes intentarían guardar lo mismo (la RPC rechaza la segunda con 429, pero ensucia el registro).

## 3. Función `registrar_lectura` (Supabase)

- Firma: `registrar_lectura(p_codigo text, p_token text, p_distancia_cm numeric, p_temperatura_c numeric, p_humedad_rel numeric, p_fuente text)`.
- Valida: prototipo activo, token (sha256), temperatura 0–60 °C, humedad 0–100 %, fuente `esp01 | mqtt | prueba`, y **1 lectura cada 10 s** por prototipo (error `PT429`).
- Distancia fuera de 2–400 cm → `null` (migración `database/migraciones/lectura_sin_eco.sql`). Si no hay ni distancia, ni temperatura, ni humedad, rechaza la lectura.
- `nivel_agua_cm = altura_montaje_cm − distancia_cm` solo cuando hay distancia.

## 4. Calibración pendiente (🧑 equipo)

AR-001 tiene valores de semilla (altura 200 cm, umbral 150 cm) que **no son medidas reales**. Mientras no se midan en el sitio:
- `ubicacion_verificada = false` → la app rotula la ubicación «sin verificar», el nivel de agua «calibración pendiente», y el motor **no** usa el sensor.
- Hace falta: **altura de montaje** (cm, del sensor al suelo), **umbral de desborde** (cm desde el suelo) y **coordenadas GPS**.

## 5. Límites conocidos

- **Broker público**: cualquiera puede publicar en `aquaviva/…`; el puente lo guardaría como AR-001. La RPC limita rango y frecuencia, pero no autentica al publicador MQTT. La app rotula las lecturas como «prototipo en prueba».
- **Temas sin código de prototipo**: todo lo que llega se asigna a AR-001. Para un segundo prototipo haría falta otro prefijo de tema y otro puente (o temas con código).
- **Requiere la laptop encendida** con el puente corriendo y conexión a internet; si se apaga, las lecturas en vivo siguen visibles en la app pero no se guardan.
- Sensor ultrasónico: `999` = no ve superficie entre 2 y 400 cm (apuntar a una superficie dura y plana).
