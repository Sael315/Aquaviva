# AquaViva — Estado del trabajo (traspaso entre sesiones)

> Léelo primero si retomas el trabajo desde otra cuenta o sesión. Se actualiza en cada parada.

**Última actualización:** 2026-11-14 23:30 (sesión 3) · Fases 0–7 hechas (Fase 6 a falta de calibración en campo). Siguiente: medidas de AR-001, Fase 9 (entrega).

## Cómo retomar

1. Abre `C:\AquaViva` en Claude Code. Rama de trabajo: **`dev`** (`main` = producción en Vercel).
2. Lee en este orden: este archivo → `docs/PLAN.md` → `docs/PROMPT_ClaudeCode_AquaViva.md` (instrucción principal, no está en git) → `docs/RETO_FieldShift.md` → `docs/FUENTES_DATOS_AquaViva.md`.
3. Asesor: `/advisor fable`. Al inicio de cada fase pide plan y reparto; al final, revisión crítica.
4. Subagentes en `.claude/agents/` (no están en git porque `.claude/` está ignorado; si faltan, se recrean según la sección 1.1 del prompt).
5. Skills: se cargan con el gestor de skills (`~/skills-biblioteca`), justo antes de la tarea que las necesita.

## Fases

| Fase | Estado |
|---|---|
| 0 Preparación | ✅ |
| 1 Esqueleto y despliegue | ✅ PDO en Vercel conectado (PHP 8.5, `pdo_pgsql`); `api/diag` borrado |
| 2 Base de datos | ✅ esquema, RLS, RPC, seed; 13 pruebas de seguridad |
| 3 Datos NASA y NOAA | ✅ DSWx-S1, NASADEM, NDVI HLS, IMERG diario, POWER, GFS/GEFS |
| 4 Motor de rotación | ✅ estado hídrico, recomendación, 3+ estrategias; `api/recomendacion` |
| 4B Innovación | ✅ calendario 52 semanas, zonas de restricción, plan de preparación, climatología IMERG |
| 5 Interfaz | ✅ 9 vistas + pasada de diseño (DISENO.md), QA 375/768/1366 ES/EN sin errores de consola |
| 6 Hardware | ✅ cerrada: AR-001 guarda lecturas con el **puente en la nube** (Edge Function `puente-mqtt` + pg_cron cada minuto), sin laptop; `.bat` de respaldo; calibración cuando se instale en su lugar final |
| 7 IA Gemini | ✅ `GeminiService` + `api/ia`, bloque «En palabras simples» y plan personalizado, respaldo sin IA |
| 8 Extras | ⏭️ saltada por decisión del equipo |
| 9 Cierre y entrega | ✅ producción en https://aquaviva-agro-byte.vercel.app (`main` = `dev` b08ac37); faltan los pendientes del equipo |

> El detalle cronológico de cada paso está en las secciones de abajo.

## Datos clave (sin secretos)

- Repo: `Sael315/Aquaviva` (privado). Vercel: equipo AgroByte.
- Supabase oficial: proyecto **Aquaviva**, ref `itdxoedtdjvivyugozci`. Demo: `otanuqcyqmusjqaognum` (**no tocar**).
- MCP de Supabase en esta máquina: `supabase-cuenta`.
- PHP local: `C:/xampp/php/php.exe -d extension=pdo_pgsql`.
- Secretos: solo en `.env` (local) y en Vercel. Tokens de prototipos: `firmware/secrets.local.txt` (ignorado).

## Pendiente del equipo (🧑)

Al responder, marcar la casilla y anotar la decisión.

- [x] **Hora límite de entrega** (⚠️ supuesta, sin confirmar: dom 15-nov 11:59 p. m. RD; meta 6:00 p. m.) (fecha y hora local) → para fijar el tope de cada fase.
- [x] **Modelo de la sesión:** corre en Opus 5.5; el prompt (1.1) pide Sonnet 5.5 como ejecutor. ¿Cambiar con `/model sonnet` para gastar menos límite?
- [x] **Supabase oficial:** confirmar que es el proyecto «Aquaviva» (`itdxoedtdjvivyugozci`).
- [x] **Regla del arroz y DSWx** (`docs/PLAN.md` §2.6): ¿visto bueno?
- [x] **Logo AquaViva:** ¿fue generado con IA? (si sí, se declara en la entrega). ¿Hay **fotos reales de Mao** con permiso para el hero? Si no, se usa una foto libre con licencia citada.
- [x] **Lema del logo** «Recuperar • Filtrar • Reutilizar»: confirmar con el equipo que no se usa como eslogan.
- [x] **Skills a copiar al proyecto:** `frontend-design`, `supabase`, `supabase-postgres-best-practices`, `webapp-testing` (`dataviz` ya está integrada).
- [x] **Paralelizar la interfaz:** fijar el JSON de `api/recomendacion` al inicio de la Fase 4 para que la vista `parcela` se haga en paralelo (adelanta trabajo de la Fase 5).
- [ ] **Ya, en paralelo** (en `.env` y en Vercel, nunca en el chat): token de **Earthdata** (con GES DISC autorizado), clave de **Gemini**, contraseña y host del **pooler de Supabase**.

## Decisiones tomadas

- Ver `docs/PLAN.md` §2.
- **2026-11-14 (respuestas del equipo a la Fase 0):**
  - Entrega: se asume **domingo 15-nov 11:59 p. m. hora RD** (sin confirmar con el Local Lead). **Meta interna: todo desplegado y entregado el domingo a las 6:00 p. m.**
  - Supabase oficial confirmado: `itdxoedtdjvivyugozci`. El demo no se toca.
  - **Regla del arroz aprobada** (versión del equipo): en parcelas de arroz, el agua del radar durante el ciclo = lámina de riego normal, **salvo** que el sensor pase el umbral de desborde o la lluvia extrema (IMERG/GFS) confirme inundación.
  - Skills copiadas: frontend-design, supabase, supabase-postgres-best-practices, webapp-testing. `dataviz` ya viene integrada en Claude Code (no está en la biblioteca).
  - Logo AquaViva **generado con IA**: declararlo en «Sobre» y en la entrega, con etiqueta pequeña visible donde aparece en grande (landing y «Sobre»).
  - Sin fotos propias de Mao: usar Unsplash/Pexels (arrozales o bananales) con crédito al autor y marcador para reemplazarlas. **Nada de imágenes de IA en la portada.**
  - Lema «Recuperar • Filtrar • Reutilizar»: no se usa.
  - Ficha `parcela` en paralelo con subagentes desde la Fase 4, sin conflictos de archivos.
  - Ejecutor: Sonnet 5.5; asesor: Fable 5.2.
  - `.env` creado en la Fase 1 con los valores públicos ya puestos; el equipo rellena los secretos.

## Notas técnicas

- Preview de `dev`: `https://aquaviva-git-dev-agro-byte.vercel.app` (protegido por *Vercel Authentication*; hay que iniciar sesión en Vercel para verlo).
- `api/diag` es **temporal**: borrarlo (y quitarlo de `AV_APIS` en `index.php`) cuando se lea su resultado en el preview.
- Local: `C:/xampp/php/php.exe -d extension=pdo_pgsql -S localhost:8765 index.php`.
- PDO con el usuario `postgres` se salta la RLS: todo endpoint público es de solo lectura y con parámetros; escrituras públicas solo por RPC.

## Base de datos (Fase 2)

- Esquema: `database/schema.sql` (migraciones `aquaviva_schema_v1` y `registrar_lectura_429` en Supabase). Seed: `database/seed.sql`, generado por un script (regiones y sectores de `frontend/assets/geo/*.geojson`, 9 parcelas de ejemplo, AR-001 activo, AR-002 y AR-003 inactivos).
- Tokens de prototipos: **sha256** con `pgcrypto.digest` (son aleatorios de 256 bits; bcrypt no aporta con esa entropía). El texto plano está solo en `firmware/secrets.local.txt` (ignorado).
- Tabla `parcelas` con `prioridades text[]` (las 8 del reto) además de `prioridad` (las 3 del prompt). `cultivos.valor_forraje` añadido (lo pide el reto). `datos_nasa.producto` admite también `NDVI` y `SMAP`.
- Pruebas: `bash database/pruebas_seguridad.sh` (luego `delete from lecturas where fuente='prueba'`).
- Aviso del Security Advisor «Public Can Execute SECURITY DEFINER Function» en `registrar_lectura`: **intencional** (el ESP-01 llama sin sesión; la función valida token, rango y frecuencia).
- Ubicación de AR-001 = la de la demo, `ubicacion_verificada = false` hasta medir en campo (altura, umbral y GPS).

## Fase 3 (en curso)

- Vercel: runtime PHP 8.5.12 con `pdo_pgsql` → **camino de datos = PDO** (decidido). `api/diag` borrado.
- `GEMINI_MODEL` provisional: `gemini-3.8-flash` (confirmar con la lista de modelos cuando la clave esté en `.env`).
- Revisión de Fable a la Fase 2, pendientes:
  1. **Parcelas de ejemplo sobre los cascos urbanos** → pedir 9 coordenadas de campos reales; si no, reubicar las de arroz donde DSWx vea agua recurrente (verificar con imagen Esri).
  2. Pooler PDO sin probar aún (local ni Vercel): ver `base_de_datos.ok` en `/api/estado`.
  3. Índices únicos parciales de `datos_nasa`/`climatologia`: escribir por SQL `on conflict (...) where ... is not null`.
  4. Fase 4: `maquinaria`/`mercado` son texto libre; `prioridad` vs `prioridades` duplicado; el sensor no pesa si `ubicacion_verificada = false`.
- Desviación del prompt: IMERG **no** se consulta en vivo desde PHP (no hay API sin login); se preprocesa con Earthdata. Respaldo: `PRECTOTCORR` de POWER, rotulado POWER.
- DSWx: las parcelas caen en las teselas T18QZG y T19QBB (104 fechas en 12 meses). Scripts: `backend/utils/preproceso/` (venv en `.venv`, ignorado).

## Avance en paralelo (2026-11-14 tarde)

- **Verificado:** PDO local OK (pooler 6543 y 5432). Gemini OK (clave «AQ.» válida; `GEMINI_MODEL=gemini-3.8-flash` existe en la cuenta). Earthdata OK en PO.DAAC y LP DAAC; **GES DISC da 401** → falta autorizar «NASA GESDISC DATA ARCHIVE».
- Vercel: `base_de_datos.ok=false` → `api/estado` ahora muestra `tipo_error` y `config` (sin valores) para diagnosticar.
- **Parcelas reubicadas** sobre campos reales: arrozales donde DSWx-S1 ve agua estacional y platanales/bananales en campos vecinos sin agua (verificado con imagen Esri). Mismos ID. Generador: `database/generar_seed.py`.
- **DSWx-S1 por parcela:** 612 filas en `datos_nasa` (34 pasadas válidas/parcela en 12 meses). Arrozales: 18–28 pasadas con ≥10 % de agua; platanales 2 y 8: 0; guineales 4 y 6: 5 y 7 (riesgo).
- **NASADEM:** elevación, percentil de altura en 3 km y pendiente por parcela (27 filas).
- **NDVI HLS v2.0** (LP DAAC): script `ndvi_hls.py`, corrida de 12 meses en curso.
- Contrato para el trabajo en paralelo: `docs/CONTRATO_MOTOR.md`. Agentes: A motor (Fase 4 + etapas), B climatología (4B, POWER ya; IMERG preparado), C interfaz base + landing (Fase 5).

## Integración (2026-11-14 noche)

- ✅ **Landing VERDA en el preview de `dev`** (commit f947a37). Capturas en `docs/capturas/`. Contrastes: oliva #657046 sobre arena da 4.12 (falla AA) → texto y botones usan `oliva-700 #4F5936` (5.80); oliva base solo en rellenos.
- ✅ **Motor (Fase 4)**: `RotacionService` + `cultivos.php`/`etapas.php`/`reglas.php`/`textos_motor.php`; `php backend/tests/motor_test.php` → 1185/1185. Todas las fuentes agronómicas = «Estimación del equipo… A validar» (no se citó nada sin abrirlo).
- ✅ **`api/recomendacion?id=N&lang=es|en`** (+ simulación por parámetros: cultivo_actual, ciclos, prioridad, prioridades, riego; no guarda). Datos: `backend/models/Repositorio.php`.
- ✅ **NDVI HLS**: 216 filas (12 meses × 9 parcelas, `ndvi_medio` y `pct_despejado`).
- Pendiente de revisión de Fable (no disponible): dudas del motor — umbral «saturado» casi inalcanzable (índice máx. 63), parcela 9 sugiere arroz tras habichuela, mucuna sin ingreso en 1 y 7, perennes en riesgo → «renovar».
- ⏳ Agente B (climatología semanal) en curso.

## Climatología e IMERG (2026-11-14 noche)

- GES DISC **autorizado**: IMERG responde 200.
- `climatologia` cargada (52 semanas × 3 regiones): **lluvia de IMERG mensual V07** (2001-2025, repartida a semanas por interpolación lineal, rotulada así) + humedad de raíz y T2M_MAX de POWER. Suma de medianas semanales ≈ 1310–1400 mm/año. Ojo: la interpolación mensual suaviza el p90 (extremos subestimados) — decirlo en la interfaz.
- Temporadas según los datos: IMERG marca pico en mayo y otro en sep–nov; ene–mar más secos.
- En curso: `imerg_diario.py` (IMERG Late diario por región → `datos_nasa`) para que la lluvia 7/30 d mostrada sea IMERG y POWER quede de respaldo (cambiar `Repositorio::entradaMotor`).

## Hardware (cambio del equipo)

- El ESP-01 publica en `aquaviva/Humedad`, `aquaviva/Temperatura` y `aquaviva/Distancia` (broker público HiveMQ). El puente asigna todo a **AR-001** con `PROTOTIPO_TOKEN`. El ESP-01 tiene su propio regulador de 3.3 V.
- ⚠️ Riesgo: en un broker público cualquiera puede publicar en `aquaviva/…` y el puente lo guardaría como AR-001. La RPC limita rango (2–400 cm) y frecuencia (1/10 s), pero no autentica al publicador MQTT. Mitigación propuesta: prefijo menos adivinable si STEAMakers lo permite; en la app, rotular las lecturas «prototipo en prueba».

## Ficha de parcela (2026-11-14 noche)

- ✅ `?route=parcela&id=N` (commit 1e2b3be): recomendación en 5 s, ¿por qué? con fuentes, 3+ estrategias (tarjetas, tabla, gráfico), pronóstico NOAA, humedad POWER, «¿y si…?», WhatsApp, glosario. Capturas `docs/capturas/parcela_*.png`.
- ✅ Calendario (7B.4) y restricciones (7B.3) dentro de `api/recomendacion` (`calendario`, `restriccion`); coherencia: restringida → solo arroz/barbecho. Tests: motor 1189/1189, calendario 6079/6079.
- ⏳ En la ficha faltan (hoy «Próximamente»): serie del radar DSWx, NDVI, mini calendario (los datos ya están en la API), plan de preparación (7B.1) e IA (Fase 7).
- ⏳ IMERG diario: autorizado por el equipo; reintento automático en segundo plano mientras GES DISC (gpm1) da ConnectTimeout.
- ⚠️ En Vercel la BD aún no conecta → la ficha mostrará «Información insuficiente» en el preview hasta corregir la variable (ver `tipo_error` en `/api/estado`).
- Siguiente: series DSWx/NDVI + mini calendario en la ficha; dashboard; mapa (capas estado hídrico, cultivos, limitaciones); fuentes.

## Vistas completas (2026-11-14, última tanda)

- ✅ BD conecta en Vercel (contraseña corregida por el equipo). La ficha mostraba «Información insuficiente» porque la API devolvía 503 sin BD.
- ✅ **IMERG Late diario** en `datos_nasa` (40 días × 3 regiones; script `imerg_diario.py`, parser OPeNDAP corregido). **La lluvia mostrada ahora es IMERG**; POWER solo si IMERG falta (>5 días).
- ✅ Ficha completa (radar DSWx con banda de riego, NDVI, IMERG 30 d, calendario 52 semanas con «Comparar con mi plan», restricción, plan de preparación). Falta solo el bloque IA (Fase 7).
- ✅ Panel (`dashboard`), Fuentes (`fuentes`) y Mapa (`mapa`, 3 capas + radar). APIs: `series`, `parcelas`, `mapa` (resúmenes en caché 3 h en `recomendaciones`). `maxDuration` 60 s.
- ✅ Fechas de siembra del arroz alineadas con las campañas que observa el radar (dic–jun y sep–nov). P9 pasó a arroz.
- Tests: motor 1185/1185, calendario 6092/6092 (incluye barrido de fugas de español en EN), plan 51/51.
- Textos por vista: `frontend/assets/i18n/<vista>.<lang>.json` (se fusionan solos).
- GitHub muy lento hoy: subir capturas en lotes pequeños (`git -c http.version=HTTP/1.1 push`).
- Pendiente: ruta `calendario` (vista completa), `rotacion`, `prototipos` (temas `aquaviva/Humedad|Temperatura|Distancia`), `sobre`; Fase 6 hardware; Fase 7 Gemini; textos EN de `api/series` (límites aún en ES).

## Pendientes de la Fase 9 (entrega)

- [ ] **Nombres del equipo** en «Sobre»: editar el arreglo `$integrantes` en `paginas_externas/sobre.php` (nombre, apellido y rol de cada integrante; añadir o quitar filas). Mientras esté vacío se ve un marcador con trazo discontinuo.
- [ ] Foto propia de Mao para el hero (hoy Unsplash, rotulada «imagen ilustrativa, no es de Mao»).
- [ ] Volver a correr el preproceso (IMERG diario, DSWx, NDVI, SMAP) antes de que los jueces revisen, para que los datos no envejezcan.
- [ ] Repo público (o confirmar que no hace falta), merge `dev` → `main`, producción verificada en incógnito.

## Corrección de diseño terminada (2026-11-14, sesión 3)

- La sesión anterior se cortó con `mapa.php` reescrito pero sin `mapa.js` ni textos: el mapa no cargaba. Corregido: pestañas Parcela/Leyenda/Lista (con flechas), panel plegable, pantalla completa (API real o simulada en iOS), hoja inferior en móvil (min/med/full, siempre visible), franja de escenario simulado, zoom abajo a la derecha, hoja por encima de Leaflet (`isolation`).
- Panel: faltaban `fraseVentana`/`avisoCalidad` en `dashboard.js` (errores de consola). Parcelas antes que Regiones, encabezado más bajo, doble check quitado.
- Subagentes (frontend-builder ×3): ficha, calendario + Gantt + prototipos, landing + fuentes + sobre, según DISENO.md (pill-toggle, una idea por bloque, «Ver más», aviso único, ≥14 px).
- Revisión del asesor (UX / «Presentación») aplicada: botón «¿Cómo leer esto?» solo icono en teléfonos (y oculto con la hoja del mapa abierta); pie con todas las páginas (Rotación = «Cómo decide», Prototipos = «Sensores» no estaban en la barra); prototipos ya no dice «Conectado» si el sensor no envía datos; texto del mapa «abre la pestaña Lista»; aviso de parcela mixta sin contradecir la confianza del motor.
- API en inglés: `traducirEn()` (backend/utils/http.php + backend/config/traducciones_en.php) cubre nombres de parcelas, límites del pronóstico GFS/POWER, climatología, reglas, avisos, prototipos, mercado y errores. Barrido de 26 respuestas con `lang=en`: solo quedan nombres propios (sectores) y `nombre_es` (campo en español a propósito).
- QA: `docs/qa/` (capturas.py, mapa_int.py, barrido_en.py, proporcion.py). Capturas en `docs/capturas/` (`<vista>_<ancho>.png`, `_en`, `antes_*`, `int_mapa_*`). 60-30-10 (azul/arena/acento, 1366 px): landing 58/32/10, panel 54/37/9, ficha 69/24/6, calendario 67/23/10, rotación 70/24/6, prototipos 76/18/6, fuentes 65/28/6, sobre 65/28/7; mapa 36/48/16 (domina el mapa base).
- Pendiente de pulido (no bloquea): en la ficha la línea de aviso única ocupa ~3 líneas en parcelas con varios avisos; el bloque superior de la ficha no muestra un dato NASA; en móvil los grupos Satélite/Escala del mapa quedan fuera de pantalla con scroll horizontal sin indicio.

## Ficha, Fase 7 y Fase 6 (2026-11-14, sesión 3, tarde-noche)

- Ficha: dato NASA junto a la recomendación («Agua detectada por radar en N de M pasadas · NASA OPERA DSWx-S1, fecha», con enlace; si falta, lluvia IMERG). Aviso en una línea con «Ver más». Mapa móvil: botón «Capas» que despliega los grupos ajustados en filas.
- Preview de `dev` **público** (Vercel Authentication desactivada por el equipo; verificado con curl: 200 sin login).
- **Fase 7:** clave «AQ.» válida. `backend/services/GeminiService.php` + `api/ia` (salida estructurada §8, caché en `analisis_ia` por parcela/idioma/hash de datos, sin la fecha para que no caduque a diario). Cadena de modelos: `GEMINI_MODEL` (o `gemini-3.8-flash`, hoy 503 por demanda) → `gemini-3.5-flash` (cuota gratuita agotada hoy por la precarga: 429) → `gemini-3.5-flash-lite`. Presupuesto total 45 s (< maxDuration 60). Reglas fijas tras la respuesta: nivel de atención del motor, «No entrar en canales, ríos ni terrenos inundados» siempre primero en «Durante», filtro de frases peligrosas, aviso «no es oficial». Escenarios simulados y «¿Y si…?» → plantilla sin IA. Etiquetas visibles «Generado con IA (Gemini)» / «Plantilla sin IA».
- ⚠️ `GEMINI_MODEL` está vacío en el `.env` local (el código usa `gemini-3.8-flash` por defecto). En Vercel sí está definido.
- **Fase 6:** ver `docs/INTEGRACION_ESP01.md`. Puente revisado (firma de la RPC, `mqtt` permitido, ventana 15 s ≥ 10 s, clave solo en `apikey`). Node v25.6.1. `.env` del puente creado (ignorado). `mqtts:8883` funciona. Migración `lectura_sin_eco`: distancia 999/fuera de rango → vacía; esas lecturas no cuentan para el nivel ni el motor (`Repositorio::sensor` usa la última con nivel). Prueba de 2 min: 6 lecturas `mqtt`, sin duplicados ni 4xx, todas «sin eco» (el sensor sigue publicando 999). `iniciar_puente.bat` con reinicio a los 10 s; mi copia detenida.
- 🧑 Pendiente: altura de montaje, umbral de desborde y GPS de AR-001 (hoy semilla 200/150 cm, `ubicacion_verificada=false`); revisar por qué el ultrasónico da 999.

## Cierre de la Fase 7 (2026-11-14, sesión 3, noche)

- El cambio interrumpido (`gemini-3.5-flash-lite` como 3.er modelo) sí estaba guardado y subido (eb5cd88); `git status` limpio.
- **Fallo encontrado y corregido:** `flash-lite` respondía **400** porque no acepta `thinkingBudget: 0`; ahora esa opción solo se envía a modelos no `-lite`.
- Cadena final: `GEMINI_MODEL` (o `gemini-3.8-flash`) → `gemini-3.5-flash` → `gemini-3.5-flash-lite` → plantilla sin IA. Presupuesto 45 s.
- **Pruebas en el preview:** 18 análisis (9 parcelas × ES/EN) con IA y en caché (~1,5 s); las 4 parcelas con plan (1, 3, 6, 7) traen «Durante» encabezado por «No entrar en canales, ríos ni terrenos inundados». Parcela 7 EN: primer intento con 503 en los tres modelos → **plantilla sin romperse** (3,4 s); reintento → `flash-lite` OK y en caché. Escenario simulado → plantilla con su etiqueta.
- **Fallo de IA probado en local** (clave inválida → 400, mismo camino que 429/503): ficha sin errores de consola, etiquetas «Template without AI» en el bloque y en el plan (`docs/capturas/ia_plantilla_en_*.png`). No pude reproducir un 429 en vivo: a esta hora `gemini-3.5-flash` vuelve a responder (la cuota se recuperó).
- QA: 9 vistas × 3 anchos × ES/EN sin errores de consola ni desborde; interacciones del mapa OK; ficha, prototipos y mapa en el preview OK; tests del motor 4/4 OK; barrido EN de la API: solo nombres propios.

## Fase 9 (2026-11-15)

- Fase 6 cerrada: el ultrasónico funciona (999 = en reposo apuntando lejos); el puente ya guarda distancias reales. Calibración pendiente hasta la instalación final. Fase 8 saltada.
- Checklist §15 (técnico): sin secretos en el historial ni archivos `.env`/secrets en git; sin logos de la NASA (favicon = gota propia); `php -l` limpio; las 10 rutas del preview abren sin login (200); pruebas de seguridad de Supabase 11/11 (la «RPC válida» dio 429 porque el puente del equipo había guardado hacía < 10 s, comportamiento correcto); 0 filas de prueba.
- DOIs comprobados en NASA CMR y puestos en `docs/ENTREGA_SpaceApps.md` (inglés, con guion de video de 30 s).
- **No pasar a producción (`main`) hasta que el equipo lo confirme.**

## Puente en la nube (2026-11-15, antes de seguir la Fase 9)

- **Puente principal = Edge Function `puente-mqtt`** (Supabase, Deno, `npm:mqtt` por `wss://broker.hivemq.com:8884`), `verify_jwt=false` con autenticación propia. **pg_cron** (`puente-mqtt`, `* * * * *`) la llama con `pg_net` y la cabecera `x-puente-secreto`. Código: `supabase/functions/puente-mqtt/index.ts`; SQL: `database/migraciones/puente_nube.sql`.
- **Secretos en Supabase Vault** (decisión del equipo, porque no hay CLI ni token de acceso y la herramienta MCP de secretos mostraría el valor): `puente_cron_secret` generado en la base; `ar001_token` cargado con un script local sin imprimirlo (su sha256 coincide con `token_hash`). RPC `puente_verificar` solo para `service_role`.
- Sin duplicados con el `.bat`: si hay una lectura de los últimos 30 s, la función se salta su turno; además la RPC mantiene 1 lectura cada 10 s.
- **Prueba:** detuve el `.bat` (23:52) y en 5+ minutos la nube guardó 1 lectura por minuto (23:54, 23:55, 23:56, 23:57, 23:59; distancias reales 82–95 cm). Un turno (23:58) no recibió mensajes en 15 s → ahora los 15 s cuentan desde que conecta (v2, límite total 25 s). AR-001 «En línea» en el preview sin la laptop. 401 sin secreto o con secreto falso; 405 con GET.
- Aviso del Security Advisor: `pg_net` instalado en `public` (el equipo rechazó moverlo a `extensions`); `registrar_lectura` ejecutable por anon (intencional, ya documentado).
- El `.bat` sigue como respaldo (`docs/INTEGRACION_ESP01.md`).

## Revisión del asesor al puente en la nube y cierre de la Fase 9 técnica (2026-11-15 00:10)

- Corregido: el sensor sin calibrar ya **no entra al motor** (solo ubicación verificada y lectura < 2 h) ni cambia el hash de la IA cada minuto; panel y mapa dicen «calibración pendiente». Índice de la parcela 1 sin cambios (45.4).
- Edge Function **v3**: rechaza secretos que no sean 64 hex antes de tocar la base. v2/v3 guardaron 1 lectura por minuto sin errores (incluidas lecturas 999 sin distancia).
- Caída de NASA/GFS/Gemini probada en local sin salida a internet: sin errores JS; la caché duradera está en la base (`datos_nasa`, `pronostico`) y se muestra el último dato con su fecha; la IA pasa a «Plantilla sin IA».
- La fecha 2026-04-12 en las razones de restricción es correcta: es la última pasada del radar **fuera** del ciclo de arroz (el texto lo dice).
- Contraste de lo nuevo: sello IA 10.3:1, «Plantilla sin IA» 11.7:1, botón Capas 8.9:1, enlace del dato NASA 10.3:1.
- `docs/ENTREGA_SpaceApps.md`: resumen de 141 palabras (≤ 150); DOIs verificados en NASA CMR; sin referencias a la laptop.

## 🧑 Pendiente del equipo antes de entregar

- [ ] Nombres, apellidos y roles en `paginas_externas/sobre.php` (`$integrantes`) y en `ENTREGA_SpaceApps.md`.
- [ ] Foto propia de Mao para el hero (hoy Unsplash, rotulada) — opcional.
- [ ] **Repo público** (hoy privado) o confirmar que la entrega no lo exige.
- [ ] **Video demo de 30 s** (guion en `ENTREGA_SpaceApps.md`) y su enlace.
- [ ] Confirmar la **hora límite** (supuesta: dom 15-nov 11:59 p. m. RD).
- [ ] Dejar el **sensor encendido y con WiFi** durante la evaluación (la laptop ya no hace falta).
- [ ] Medidas de AR-001 (altura, umbral, GPS) cuando se instale.
- [ ] Revisar que el proyecto gratuito de Supabase no se pause por inactividad.
- [ ] Opcional: tarea diaria que borre `cron.job_run_details` viejos (crece ~1.440 filas/día); mover `pg_net` al esquema `extensions` (rechazado por ahora).
- [ ] Confirmar la frase de uso de IA en `ENTREGA_SpaceApps.md` («[TEAM] confirm how the team reviewed and tested it»).
- [ ] Decidir de dónde salen las imágenes del video (sin metraje propio de Mao: stock con crédito; IA solo con marca de agua).
- [ ] Antes de hacer público el repo: revisar `git ls-files docs/` (en git están `PLAN.md`, `ESTADO.md`, `DISENO.md`, `CONTRATO_MOTOR.md`, `docs/qa/` y las capturas; el prompt, `RESUMEN_AquaRescue_Contexto.md` y `Arquitectura_FincaViva.docx` no están en git).
- [x] Paso a producción hecho y verificado (2026-11-15).
- [ ] Secretos de GitHub Actions para el job NASA diario: GitHub → repo Aquaviva → Settings → Secrets and variables → Actions → New repository secret: `EARTHDATA_TOKEN`, `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_DB_HOST`, `SUPABASE_DB_PORT`, `SUPABASE_DB_NAME`, `SUPABASE_DB_USER`, `SUPABASE_DB_PASSWORD` (los mismos valores del `.env`). Luego Actions → «Datos NASA diarios» → Run workflow.
- [ ] Ejecutar `database/migraciones/mantenimiento_cron.sql` en el SQL Editor de Supabase.

## Firma de la checklist §15 (2026-11-15 00:40)

- Datos NASA al día (producto → último dato): DSWX_S1 2026-11-09, IMERG 2026-11-13, NDVI 2026-11-03, POWER 2026-11-11, SMAP 2026-11-13, NASADEM 2000-02-11 (estático).
- QA `docs/qa/fase9_ui.py`: recorrido «¿Cómo leer esto?» en las 9 vistas a 375 y 1366 px, ES y EN; capa de cultivos con filtro (arroz); barrido del texto renderizado con «Ver más» abierto → sin español en EN ni claves i18n sueltas; consola limpia. Corregido: el recorrido no resaltaba elementos `position: fixed` (hoja del mapa) y en móvil apuntaba al grupo de capas plegado.
- Ficha: el recordatorio «apoya, no reemplaza el criterio del agricultor» vuelve a la línea visible.
- `api/parcelas` y `api/mapa` ya no devuelven el nivel del sensor sin calibrar.
- IA en el preview: 18/18 con IA (3.5-flash y flash-lite) y 18/18 desde caché en la segunda pasada. La caché se renueva cuando cambia el pronóstico (~1 vez por hora por parcela visitada); si se agota la cuota, sale la plantilla.
- Nota técnica: `database/schema.sql` no refleja las migraciones de hoy (`lectura_sin_eco`, `puente_nube`); están en `database/migraciones/`.

## Automatización y producción (2026-11-15 madrugada)

- **Datos NASA diarios:** `backend/utils/preproceso/actualizar_nasa.py` (IMERG, SMAP, DSWx-S1, NDVI; 3 intentos con esperas de 2 y 5 min; escribe solo si el valor es nuevo o cambió: `where valor is distinct from`) + `.github/workflows/nasa-diario.yml` (10:30 UTC = 6:30 a. m. RD, y botón «Run workflow»). Va en GitHub Actions porque el preproceso necesita Python con rasterio/h5py. Prueba local: 4/4 OK, 0 filas escritas (no había datos nuevos). 🧑 **Faltan los secretos en GitHub** (ver pendientes) para la primera corrida en la nube.
- **Mantenimiento del cron:** SQL en `database/migraciones/mantenimiento_cron.sql` (borra registros de más de 7 días). Mi migración fue rechazada por el control de permisos → 🧑 ejecutarlo en el SQL Editor.
- **Pausa del plan gratuito:** la doc oficial solo dice «actividad de base de datos de usuarios» y «llamadas a la API» (no menciona pg_cron ni Edge Functions). El puente hace 2 llamadas REST por minuto, pero salen de la propia infraestructura de Supabase: no está confirmado que cuenten. Lo que sí cuenta según la doc: el job diario de GitHub Actions (consulta la API REST y escribe en la base desde fuera) y las visitas a la app (Vercel consulta la base). Con el job diario activo queda cubierto.
- **Calibración:** `database/calibrar_prototipo.php` (simulación por defecto, `--aplicar` para guardar). Mientras tanto: «calibración pendiente».
- **Producción:** `main` avanzado a `dev` (fast-forward). Verificado en https://aquaviva-agro-byte.vercel.app: 15/15 variables de Production (incluida `GEMINI_MODEL`), BD conectada, 10 rutas sin login (200), IA desde caché, AR-001 «En línea», fechas NASA actuales, y `fase9_ui.py` OK (recorridos, capa de cultivos, textos ES/EN, consola limpia).

## Transparencia del sensor (2026-11-15)

- `backend/models/SensorEstado.php`: 4 estados (usado · calibración pendiente · sin eco · sin conexión), hora y fuente de la última lectura y serie de 24 h (bloques de 15 min). En `api/recomendacion` (`sensor`, con peso efectivo y puntos aportados), `api/parcelas` y `api/prototipos` (`estado_sensor`, `serie_24h`).
- Motor alineado: usa el sensor solo si está calibrado y su **última** lectura tiene nivel y < 2 h (sin eco → no se usa).
- Fuente nueva `mqtt_nube` (Edge Function v4) para distinguir el puente en la nube del `.bat` (`mqtt`).
- UI: indicador en la ficha (debajo del índice, con gráfica de 24 h), línea del sensor en «¿Por qué?», panel (compacto) y Prototipos (con gráfica). La ficha de una parcela con sensor se actualiza sola cada 30 s; el panel recalcula sin caché las parcelas con sensor calibrado; la IA ya no se regenera por el valor del sensor.
- Prueba: `backend/tests/sensor_indice_test.php` (5/5). Prueba de punta a punta documentada en `docs/INTEGRACION_ESP01.md` §4c (requiere calibrar AR-001; ≤ 110 s en la ficha).

## Sensor en el cálculo con calibración provisional (2026-11-15, decisión del equipo)

- AR-001 entra en el índice **sin esperar medidas**: altura = distancia máxima válida de 24 h, umbral = la mitad, recalculadas solas (rótulo «Calibración provisional automática»). Nivel = mediana de las últimas 5 lecturas (sin eco = 0). Velocidad de subida ≥ 10 cm/h → plan «prepararse». Aire (temperatura y humedad) como indicador de 5 % junto a POWER T2M_MAX. La provisional no sube la confianza ni las zonas de restricción.
- Lógica en `backend/models/SensorEstado.php` y `RotacionService`; parámetros en `reglas.php` (`sensor_prototipo`, `aire`, `pesos.aire`). Caché de IA con huella gruesa (no se regenera por el sensor; comprobado: 2 llamadas a 1 min → caché). Panel sin caché para parcelas con sensor.
- Prueba: `sensor_indice_test.php` 15/15. Parcela 1 hoy: **sin sensor 45.4 · con sensor 37.3** (nivel 0: las lecturas recientes son sin eco); calibración provisional altura 108 cm, umbral 54 cm.
- ⚠️ El sensor dejó de publicar en el broker a la 1:22 (verificado escuchando `aquaviva/#`): la app lo muestra «Sin conexión». El puente en la nube sigue corriendo.
- Pasar a calibración real: `database/calibrar_prototipo.php` (sin tocar código), ver `INTEGRACION_ESP01.md` §4b.
- En `dev`; producción pendiente de confirmación.

## Prueba con lecturas guardadas (2026-11-15) — PARADA hasta mañana

El equipo desconectó el sensor hasta mañana. **No se pasó nada a producción** (`main` sigue en 5810b34; `dev` lleva la calibración provisional y la transparencia del sensor).

- `backend/tests/sensor_replay.php` (solo lectura): reproduce el motor sobre las 116 lecturas guardadas de AR-001 (14/11 23:16 → 15/11 01:22) con las mismas reglas que en vivo (calibración provisional de las 24 h previas, mediana de 5, subida, aire) y los datos satelitales actuales de la parcela 1.
- Resultado: índice entre **37.3 y 53.7** (sin sensor 45.4). La calibración provisional se fue ajustando sola (altura 89 → 96 → 108 cm). Ningún instante sobre el umbral (nivel máx. 46 cm < 54).
- **Hallazgo y corrección:** la velocidad de subida era muy ruidosa (29 de 110 instantes «subida rápida»; un pico de 182 cm/h salió de una sola lectura de 10 cm entre lecturas sin eco). Se añadió `sensor_prototipo.subida_min_lecturas = 3` en `reglas.php` (≥ 3 lecturas con eco ahora y hace ~30 min) → 18 de 110, todas ligadas a movimientos reales del sensor en los datos guardados.
- **Pendiente para mañana (propuesta, no hecho):** el plan sigue alternando «atención» ↔ «prepararse» minuto a minuto cuando el sensor se mueve. Propuesta: mantener «prepararse» al menos 30 min tras activarse (histéresis) y exigir la subida en 2 lecturas seguidas. Decidirlo con la prueba en vivo.
- Pruebas: motor, calendario, plan, escenarios y `sensor_indice_test.php` (15/15) en OK.

### Mañana

1. Encender el sensor y verificar en Prototipos que AR-001 pasa a «Sensor AR-001 usado en el cálculo».
2. Prueba en vivo (§4c de `INTEGRACION_ESP01.md`) y decidir la histéresis del plan.
3. Fusión sensor + satélite.
4. Confirmar el paso a producción de `dev`.

## Panel del sensor en el mapa (2026-11-15)

- Al tocar la gota de un prototipo en el Mapa, el panel lateral (hoja inferior en móvil) muestra el desglose: encabezado «Sensor AR-001» con En línea / Sin conexión y la hora de la última lectura; distancia, nivel, temperatura y humedad (se actualizan solos por MQTT con la etiqueta «en vivo»; mqtt.js se carga solo al abrir el panel y se desconecta al cerrarlo); uso en el cálculo (sí/no y por qué, peso y puntos, índice sin el sensor); calibración (provisional automática / maqueta de prueba / real, con altura y umbral); gráfica de 24 h con las lecturas sin eco; parcela vinculada (estado, cultivo sugerido, botón a la ficha); enlace «Ver en Prototipos». Sin lecturas en 2 h: «Sensor sin conexión desde [hora]. La parcela usa solo datos satelitales.» Prototipos inactivos (AR-002/003): mensaje propio.
- Datos: `api/recomendacion` de la parcela vinculada (bloque `sensor`); `api/mapa` añade `parcela_id` y `en_linea` (la gota y su etiqueta ya no dicen «con conexión» si el sensor lleva > 5 min sin lecturas).
- **Satélite + sensor (confianza cruzada): aún no implementada**, se añade al panel con la fusión de mañana.
- QA: `docs/qa/mapa_sensor.py` (ES/EN, 1366 y 375 px, sin errores de consola, sin desborde) y `mapa_int.py` sin errores. Capturas `docs/capturas/mapa_sensor_*`.

## Gestión desde la app: parcelas, cultivos y calibración (2026-11-15) — en `dev`, NO en producción

**Acceso.** Ver sigue siendo público y sin login. «Probar mi parcela» es público: calcula con datos reales (api/probar, sin guardar nada, sin Gemini) y la parcela vive solo en el navegador (localStorage), rotulada «Parcela de prueba, solo en este dispositivo». Guardar parcelas y cultivos y calibrar el sensor exige **sesión del equipo** (Supabase Auth, `login.php`; `registro.php` = registro cerrado).

**Seguridad (decisiones).**
- La conexión PDO del servidor es privilegiada (rol `postgres`, salta la RLS): por eso **ninguna escritura de usuario pasa por PDO**. `api/gestion` (PHP) llama a `/rest/v1/rpc/<fn>` con la clave pública y el **JWT del usuario**; la base verifica la firma y cada RPC comprueba `es_equipo()` primero.
- «Con sesión» no basta: hace falta estar en `public.equipo` (sin grants). Las RPC son `security definer`, `search_path = ''`, EXECUTE revocado a `public`/`anon`. Las tablas siguen sin INSERT/UPDATE/DELETE para `anon`/`authenticated`.
- Cookies HttpOnly + SameSite=Lax (+ Secure en HTTPS); escrituras solo POST + JSON + mismo origen (CSRF); páginas con sesión `Cache-Control: private, no-store`.
- Migración **solo aditiva** (`database/migraciones/gestion_equipo.sql`, aplicada): `equipo`, `es_equipo()`, columnas nuevas en parcelas/cultivos/prototipos, `calibraciones` (historial, sin acceso directo), RPC `guardar_parcela`, `borrar_parcela`, `guardar_cultivo`, `borrar_cultivo`, `calibrar_prototipo`.
- Pruebas: `backend/tests/seguridad_gestion_test.php` **31/31** (en una transacción que se deshace: visitante, sesión fuera del equipo y equipo; 0 filas de prueba) y `backend/tests/gestion_http_test.py` **18/18** (visitante → 401 en las 5 acciones; JWT inventado → 401; sin Origin o sin JSON → 403; probar no guarda).

**1. Parcelas** (botón «Agregar parcela» en el mapa y en el Panel). Dibujo en el mapa o GPS + radio; área calculada (misma fórmula en el navegador y el servidor); región y sector por ubicación (`backend/models/Geo.php`, sin PostGIS). Formulario completo (cultivo actual desde la tabla fusionada, fecha, 3 ciclos previos, riego, meses de inundación, prioridad, maquinaria, dónde vende). Al guardar calcula al momento (`ParcelaNueva`, un solo camino para guardada y de prueba).
- **Cálculo rápido:** lo regional (IMERG, SMAP, POWER, GFS, climatología) es inmediato; lo de la parcela (DSWx-S1 por pasada, NASADEM) se toma de **las 3 parcelas vecinas con datos (≤ 10 km)** mientras tanto, rotulado «calculando… datos de la zona». No es una rejilla: es el promedio de vecinas (decisión por tiempo; la rejilla por píxel queda como mejora).
- **Se completa después:** `actualizar_nasa.py` ahora detecta parcelas sin datos propios y les corre DSWx 365 d, NASADEM y NDVI 12 m (`AV_SOLO_PARCELAS`). No se probó en local (falta `rasterio`); corre en GitHub Actions cuando estén los secretos.
- Editar y borrar solo las del equipo; las de ejemplo no se editan y siguen rotuladas «Ejemplo».

**2. Cultivos** (sección «Cultivos» en Rotación). Los de base siguen en `backend/config/cultivos.php` (con su fuente; reservados); los del equipo van a la tabla `cultivos` y `RotacionService` los fusiona al cargar (si la base falla, solo los de base). Etapas contiguas validadas en la base. «sin fuente» por dato; los valores no pedidos usan un valor por defecto rotulado. Prueba `cultivo_nuevo_test.php` **8/8**: un cultivo nuevo entra en el motor, las estrategias y el calendario sin tocar código.

**3. Calibración** (Prototipos y desglose del mapa). Tipos: provisional automática / **maqueta de prueba** / real. **Maqueta = las medidas puestas, pero como la provisional: no sube la confianza ni las zonas de restricción** (solo «real» lo hace). «Usar la lectura actual como altura» toma en la base la mediana de las lecturas guardadas con eco de los últimos 10 min (≥ 3), nunca el valor MQTT del navegador (el broker es público). Recalcula el nivel guardado, invalida la caché y devuelve **antes y después** (índice, estado, recomendación, plan). Historial con fecha (sin el autor). Sensor 17/17 (incluye maqueta).
- Con el sensor apagado solo se pudo probar el camino de error de «usar la lectura actual» (P0002, mensaje claro).

**QA de interfaz** (ES/EN, 375 y 1366, sin errores de consola, sin desborde): `docs/qa/gestion_ui.py`, `docs/qa/cultivos_ui.py`, `mapa_sensor.py`, `mapa_int.py`. El equipo se simuló en la interfaz (sin sesión real): guardar responde «sesión caducada» como debe. **El guardado real con login no se probó: falta una cuenta del equipo (TU TURNO).**

⚠️ **Antes de pasar a producción:** `main` comparte la base. Si el equipo crea parcelas con un cultivo nuevo antes de fusionar, el código viejo de `main` no conoce ese cultivo (podría fallar la ficha de esa parcela). Crear parcelas y cultivos reales solo después de pasar `dev` a `main`.

**Revisión final (asesor) y verificación en el preview de `dev`:** `gestion_http_test.py` contra Vercel **19/19**; login con datos falsos → 401 «Correo o contraseña incorrectos»; las 5 RPC llamadas por REST solo con la clave pública → 42501 (firmas correctas, visitante fuera); producción (misma base) sigue en 200 y AR-001 sigue en provisional con la parcela 1. Arreglos: `curl_close()` quitado (PHP 8.5 de Vercel lo avisaba y rompía la respuesta), confianza «baja» con datos de la zona, al cambiar el polígono se borran sus datos NASA, sin selector de escenario en la parcela de prueba.
**Pendiente / no hecho:** NDVI de una parcela nueva hasta el relleno diario; «Meses en que se inunda» se guarda pero el motor aún no lo usa; no probados: relleno diario, guardado real con login, «usar la lectura actual» con sensor encendido.

### 🧑 TU TURNO (gestión)
1. Supabase → Authentication → **Sign In / Providers → desactivar «Allow new users to sign up»** (hoy está activado; `GET /auth/v1/settings` da `disable_signup: false`). Aunque quede abierto, nadie fuera de `equipo` puede escribir.
2. Authentication → Users → **Add user** (correo y contraseña, «Auto confirm») para cada miembro. Luego, en el SQL Editor:
   `insert into public.equipo (user_id, nombre) select id, 'Nombre' from auth.users where email = '<correo>';`
3. Entrar en `?route=login` y probar: guardar una parcela, un cultivo y una calibración de maqueta (y borrarlos si eran de prueba).

## Tanda 2026-11-15 (tarde): guardado real, app pública, probabilidad, reportes y Gota — en `dev`, NO en producción

**0. Cuenta del equipo y guardado real.** Verificado: 1 miembro en `public.equipo` (confirmado y activo) y `disable_signup: true`. Con la sesión abierta por el dueño en el panel del navegador se probó de verdad: parcela creada, editada y borrada; cultivo guardado y borrado; AR-001 calibrado como maqueta (antes/después) y devuelto a provisional; borrar una parcela de ejemplo → 403. **Fallo encontrado y corregido:** `guardar_cultivo` daba 500 porque PostgREST (safeupdate) exige `WHERE` en `DELETE` (caché). La prueba de maqueta había dejado AR-001 con altura/umbral guardados en 100/40: restaurado a 200/150 y su nivel guardado recalculado. Quedan 2 filas reales en el historial de calibraciones (la prueba).

**1. App 100 % pública.** Ningún botón ni enlace para visitantes pide login; «Acceso del equipo» solo como enlace pequeño en el pie (con sesión: «Salir» y «Moderación de reportes» en el pie, no en la barra). `docs/qa/publico.py`: 18 vistas sin login en incógnito en local y en el preview; en producción también abren todas (solo falta el enlace del pie hasta fusionar, esperado).

**2. Probabilidad de inundación** (`ProbabilidadService`, `api/probabilidad`, capa «Inundación» del mapa, método en Fuentes):
- Frecuencia histórica **medida**: radar OPERA DSWx-S1 desde el **25-ago-2024** (primer gránulo de la zona en CMR; no hay desde dic. 2023). Historial en un producto aparte `DSWX_S1_HIST` que el motor y producción no leen (migración `dswx_historial.sql`): 104 pasadas por parcela.
- Probabilidad a 7 días: base estacional (± 45 días) encogida hacia la zona + ajustes con tope (NOAA GFS/GEFS, IMERG + suelo con tope compartido, sensor < 2 h con tope bajo si no es real, reportes solo suben). 1-95 %, redondeo a 5, desglose y confianza; arroz en ciclo → nota de riego; perennes → nota de follaje. Sector/región: promedio por área; sin parcelas → «sin datos».
- **Calibración honesta** (`calibrar_probabilidad.py`, `probabilidad_calibracion.json`): 420 pares (143 eventos) ajustados hasta nov. 2025 y probados en el año siguiente (204). La lluvia y el suelo **no mejoran** a la base (log-loss 0,4127 vs 0,4091); mis pesos iniciales empeoraban (0,4411) → bajados a 0,15 / 0,5 (0,4138). GEFS, sensor y reportes: propuesta sin calibrar (rotulado).
- Pruebas `probabilidad_test.php` 19/19; QA `probabilidad_ui.py` (ES/EN, 375/1366); en Vercel 200 y ~0,35 s con caché.

**3. Reportes de agricultores** (público, sin login; migración `reportes_campo.sql`):
- Tablas sin grants; RPC `crear_reporte`/`registrar_foto` solo las llama PHP (anon/authenticated sin EXECUTE); límites atómicos: 3/h por dispositivo, 6/h por IP (HMAC del servidor, borrado a las 48 h), 200/h global → 429.
- Fotos: comprimidas en el navegador y **recodificadas con GD en el servidor (sin EXIF/GPS)**, bucket privado `reportes`, servidas por proxy `api/foto` (id opaco; reporte oculto → 404; sin caché de CDN). Nombre y contacto en tabla privada; coordenada pública redondeada ~100 m.
- Mapa: botón «Reportar» (también en Panel y ficha), capas «Reportes» y «Calor de reportes», ranking «Zonas con más reportes de inundación (últimos 30 días)» con tendencia y fuentes distintas (mín. dispositivo/IP); al tocar una zona, sus reportes y fotos. Moderación (`?route=moderacion`, solo equipo; sin sesión, mensaje neutro).
- Entran en la probabilidad con peso limitado y en el cruce con el radar («N agricultores reportaron agua aquí esta semana; el radar no la detectó…»).
- Pruebas `reportes_seguridad_test.php` **25/25 en local y en el preview de Vercel** (bug de caché de CDN de las fotos encontrado y corregido allí); QA `reportes_ui.py`. 0 filas y 0 objetos de prueba al terminar.

**4. Gota.** «Análisis de Gota» con la gota del logo; transparencia siempre visible en el análisis y el plan; «Generado con IA» / «Plantilla sin IA» («Gota no está disponible ahora: plantilla automática»); prompt «Te llamas Gota…» con las mismas reglas; caché de IA con versión del prompt (`gota-1`): se regenera parcela a parcela (lanzada en el preview, 1 cada 45 s). Panel y mapa no tienen bloque de IA; no hay PDF. Sobre y ENTREGA actualizados.

⚠️ Antes de producción: confirmar el paso de `dev` a `main` (comparten la base; las migraciones nuevas son aditivas y producción sigue en 200).

## App de un solo usuario y Panel ampliado (2026-11-15, noche) — en producción

- **Sin login** (`sin_login.sql`): cualquiera agrega, edita, borra, calibra y modera. Las escrituras siguen por RPC con validación, pero las RPC no son ejecutables por la clave pública (EXECUTE revocado a anon/authenticated): solo PHP las llama. Límite: 30 escrituras/minuto por IP (429). Borrar = **papelera 30 días** (con datos NASA y zona de la parcela); **«Restaurar datos de demo»** en el Panel (instantánea de las 9 parcelas, sus 2115 datos NASA y la calibración de AR-001); historial de calibración. Quitados `login.php`, `registro.php` y «Acceso del equipo»; la tabla `equipo` y Supabase Auth quedan sin uso. «Agregar parcela» guarda directo. Prueba `sin_login_test.py` 14/14.
- **Panel — prototipos**: AR-001 desplegable (▸/▾) con datos EN VIVO por MQTT (punto verde y hora), última lectura guardada con fecha exacta y si se usó en el cálculo, calibración, parcela, gráfica de 24 h y botones. Sin datos en vivo: «Sin datos en vivo desde…». **AR-002 y AR-003 quitados** (0 lecturas). AR-001 ya no sale como «calibración pendiente»: si en 24 h solo hay lecturas sin eco, la provisional usa la distancia máxima de 30 días.
- **Panel — fuentes**: cada fuente se despliega con los valores que aporta (IMERG 7/30 d, SMAP/POWER, DSWx-S1 por parcela, NDVI por parcela, GFS/GEFS), fecha del dato, obtención, resolución, frecuencia, enlace y frescura (al día / retraso normal / desactualizado / estático). El historial `DSWX_S1_HIST` va dentro de la fila del radar como «OPERA DSWx-S1 (historial para la climatología)».
- QA final `docs/qa/qa_final.py`: 40 vistas (ES/EN, 375 y 1366) sin errores de consola, sin login, sin desborde ni claves sin traducir.
