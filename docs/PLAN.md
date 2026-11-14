# AquaViva — Plan general y decisiones (Fase 0)

> Revisado por el asesor (Fable 5.2) el 2026-11-14. Instrucción principal: `docs/PROMPT_ClaudeCode_AquaViva.md` (no está en git, es interno).

## 1. Hallazgos de la Fase 0

### 1.1 Prueba de las fuentes de datos (2026-11-14, solo lectura)

| Fuente | Resultado | Consecuencia |
|---|---|---|
| **OPERA DSWx-S1** (CMR, caja de Valverde) | ✅ **703 gránulos**. El más reciente es del 2026-11-09. Hay 3 teselas MGRS (T18QZG, T19QCB, T19QBB). Las capas WTR y BWTR están en PO.DAAC protegido | El elemento creativo es viable. La descarga necesita `EARTHDATA_TOKEN` |
| **NASA POWER** (`GWETTOP/ROOT/PROF`, `PRECTOTCORR`, `T2M_MAX`) | ✅ Datos hasta el 2026-11-11. Los 2 últimos días vienen como `-999` | Tratar `-999` como faltante y mostrar la fecha real del dato |
| **Open-Meteo GFS** (`precipitation_sum`, `precipitation_probability_max`) | ✅ 16 días | La ventana de siembra es viable |
| **Open-Meteo Ensemble** (`gfs025`, por miembro) | ✅ 30 miembros | Probabilidad propia de >50 mm en 3 días |
| **GPM IMERG vía PMM API** (`opensearch?q=precip_7d`) | ❌ La llamada de datos devuelve la página HTML del visor, no JSON | No sirve como API sin login |
| **GPM IMERG vía POWER** (`IMERG_PRECTOT`) | ❌ El parámetro existe, pero todo 2001–2026 viene `-999` en este punto | No sirve |
| **GPM IMERG vía GES DISC** | ⏳ Sin probar: necesita `EARTHDATA_TOKEN` | **Única vía real de IMERG.** Respaldo honesto si falla: `PRECTOTCORR` de POWER (MERRA-2 corregido), rotulado como POWER, **nunca como IMERG** |
| **vercel-php** | ✅ La versión `0.9.0` existe en npm | `vercel.json` del prompt válido |
| **Python** (`rasterio`, `shapely`) | ✅ Se instalan en Python 3.13 (dry-run) | Preproceso DSWx/NASADEM viable en esta laptop |
| **MODIS ORNL (NDVI)** | ❌ Timeout de 60 s, dos intentos | **Riesgo.** Respaldo: HLS o MOD13Q1 vía AppEEARS o CMR con Earthdata, preprocesado. Se reintenta en la Fase 3 |

### 1.2 Supabase

- MCP `supabase-cuenta` ya conectado. Ve dos proyectos: **Aquaviva** (`itdxoedtdjvivyugozci`, vacío, el oficial) y Aquavivademo (`otanuqcyqmusjqaognum`, demo, no se toca).
- El paso `claude mcp add` del prompt probablemente sobra.

### 1.3 Reutilización de `C:\demoapp`

| Archivo | Decisión |
|---|---|
| `api/index.php`, `.htaccess`, `.vercelignore`, `backend/utils/http.php`, `backend/config/env.php` | **Reutilizar tal cual** |
| `index.php` (gestor) | **Adaptar**: patrón `api/` (regex + archivo) → pasar a **lista blanca explícita**; `asset&f=` se queda igual (es sólido) |
| `SupabaseClient.php` | **Adaptar**: con claves `sb_` mandar **solo** `apikey` (hoy manda también `Bearer`, línea 64 → error) |
| `NasaService.php` | **Adaptar**: generalizar la caché en archivo a un helper común (POWER, IMERG, GFS); quitar GLDAS (retirado); no anular los acumulados por un día faltante |
| `Repositorio.php`, `database.php` | **Adaptar**: PDO al pooler 6543 con `EMULATE_PREPARES` como principal, REST como respaldo |
| `mapa.js`, `app.js`, `header.php`, `footer.php` | **Adaptar**: capa de parcelas, selector de capas, vista en URL (zoom y centro), nueva marca |
| `RiesgoService.php`, `DemoSimulator.php`, `schema.sql` | **Descartar** como lógica. Del schema se reusan los patrones de RLS, grants por columna y la RPC |
| `leerCuerpo()` | Ojo: mezcla `$_GET` con el cuerpo. No usarlo en escrituras sensibles |

### 1.4 Entorno local

- PHP 8.2.12 (XAMPP) tiene `pdo_pgsql` pero desactivado. Usar `C:/xampp/php/php.exe -d extension=pdo_pgsql ...` (no se edita `php.ini`).
- git, gh (sesión de Sael315), node y python disponibles. Repo `Sael315/Aquaviva` privado; rama `dev` creada desde `main`.

## 2. Decisiones del asesor

1. `docs/`, `firmware/` y `database/` **se quedan en el repo**, fuera de `includeFiles` (no se despliegan).
2. **SMAP** = «próxima versión», dicho con honestidad en Fuentes, salvo que sobre tiempo.
3. **Climatología IMERG semanal de 20 años**: intento con GES DISC (mensual `GPM_3IMERGM`). Respaldo: mensual interpolado a semanas, **rotulado así**.
4. Fase 5 empieza por la vista **`parcela`** (la más importante para el juez).
5. Si falta tiempo, se recortan primero la **Fase 8** y luego la **Fase 6** (el sensor puede mostrarse con el visor en vivo aunque no se guarde).
6. **Arroz y DSWx (validez):** el arroz inundado a propósito aparece como «agua» en el radar. Si se leyera como encharcamiento, «saturado → arroz» sería circular y chocaría con «arroz 2+ ciclos → leguminosa». Regla propuesta: **DSWx se interpreta con el calendario del cultivo declarado** (no se descarta, sigue pesando 0.30):
   - **Dentro del ciclo de arroz** (desde `fecha_siembra` hasta la cosecha estimada): el agua detectada es evidencia de «lámina de agua presente» (esperado, confirma el manejo), **no** de encharcamiento problemático.
   - **Fuera del ciclo** (barbecho, tras la cosecha, o cualquier otro cultivo): el agua detectada **sí** cuenta como encharcamiento y entra en la persistencia.
   - La interfaz lo dice: «Agua detectada durante el ciclo de arroz: se interpreta como lámina de riego.»
   *(Pendiente de tu visto bueno.)*
7. Huecos frente al reto que se añaden en la Fase 4/5: puntaje **«valor como forraje»**; ampliar prioridades del agricultor de 3 a las del reto; explicar la **armonización de resoluciones** en Fuentes; **«riesgo de helada»** en el glosario aclarando que no aplica en Mao.

## 3. Orden y tiempo por fase (propuesta; ajustar a la hora de entrega)

| Fase | Tope | Subagentes |
|---|---|---|
| 1 Esqueleto y despliegue | 1.5 h | scaffolder (carpetas, i18n vacío) + principal (router, PDO, vercel.json) |
| 2 Base de datos | 1.5 h | db-engineer; qa-tester (pruebas de seguridad) |
| 3 Datos NASA y GFS | 2.5 h | nasa-data (servicios + preproceso DSWx/NASADEM) |
| 4 Motor de rotación ⛔ no recortable | 2.5 h | principal + asesor (reglas) |
| 4B Calendario y zonas ⛔ no recortable | 2.5 h | nasa-data (climatología) + principal (algoritmo) |
| 5 Interfaz | 4 h | frontend-builder (parcela primero) + qa-tester |
| 6 Hardware | 1 h | firmware-bridge |
| 7 Gemini | 1 h | principal |
| 8 Extras *(recortable)* | — | — |
| 9 Cierre y entrega | 1 h | principal + asesor |

## 4. Riesgos

| Riesgo | Mitigación |
|---|---|
| `vercel-php` sin `pdo_pgsql` | Ruta temporal de prueba en la Fase 1; respaldo REST |
| `vercel-php@0.9.0` no existe o cambió | Comprobar en el primer preview; usar la versión vigente |
| MODIS ORNL caído | HLS/AppEEARS con Earthdata, preprocesado |
| Descarga DSWx pesada (COG 30 m, 3 teselas) | Leer solo la ventana de las parcelas (lectura por rangos de COG con `rasterio`), últimas ~12 pasadas |
| Límite de uso de Claude | `docs/ESTADO.md` siempre al día para retomar desde otra cuenta |
| Logo generado con IA | Declararlo en la entrega si es el caso |
