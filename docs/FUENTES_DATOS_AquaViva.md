# AquaViva — Documentación de fuentes de datos

> **Proyecto:** AquaViva · **Equipo:** AgroByteRD (INPONOR, Mao, Valverde, RD) · NASA Space Apps Challenge 2026
> **Uso de este documento:** es la base de la página **Fuentes / Data sources** de la app, de `docs/REFERENCIAS.md` y del campo *NASA data* y *References* de la entrega. Debe existir también en inglés.
> **Área de estudio:** provincia Valverde. Caja aproximada: latitud 19.35 a 19.80 N, longitud −71.40 a −70.90 O. Punto de referencia: Mao (19.55 N, −71.08 O).
> **Fecha de corte:** 14 de noviembre de 2026. Las URL y versiones se deben verificar al implementar.

---

## 1. Resumen

| # | Fuente | Organismo | Tipo | Qué aporta a la decisión de rotación |
|---|---|---|---|---|
| 1 | **OPERA DSWx-S1** | NASA / JPL | Observación satelital (radar) | Dónde hubo agua y con qué frecuencia: encharcamiento recurrente por parcela |
| 2 | **GPM IMERG** (Late Run, diario) | NASA / GSFC | Estimación satelital | Lluvia acumulada de 1, 3, 7 y 30 días |
| 3 | **NASA POWER** | NASA / LaRC | Modelo (reanálisis) | Humedad del suelo en superficie, raíz y perfil |
| 4 | **NASADEM** | NASA / JPL (LP DAAC) | Modelo digital de elevación | Zonas bajas donde se acumula el agua |
| 5 | SMAP | NASA / JPL (NSIDC) | Observación satelital (radiómetro) | Humedad superficial del suelo, ~9 km |
| 5b | **NDVI: MODIS / HLS (Landsat + Sentinel-2)** | NASA / USGS | Observación satelital (óptica) | Vigor del cultivo, épocas de suelo desnudo, estrés |
| 5c | FAO GAEZ | FAO / IIASA | Modelo | Idoneidad de cada cultivo en la zona |
| 6 | **GFS / GEFS** | **NOAA / NCEP** (no NASA) | Pronóstico numérico | Lluvia esperada y su probabilidad: ventana de siembra |
| 7 | Prototipo AR-00x | AgroByteRD | Observación local | Nivel de agua, temperatura y humedad del aire en el punto |
| 8 | Datos del agricultor | Agricultor / técnico | Información local | Cultivo actual y anterior, prioridad, tipo de suelo |
| 9 | Gemini | Google | IA generativa | Redacción de la explicación (no es una fuente de datos) |

**Regla de la interfaz:** todo valor mostrado lleva **fuente + fecha del dato + tipo** (observado, estimado, pronosticado, calculado, simulado) y un enlace a la ficha de la fuente.

---

## 2. Fuentes de la NASA

### 2.1 OPERA DSWx-S1 — Agua superficial detectada por radar

| Campo | Detalle |
|---|---|
| Nombre completo | OPERA Level-3 Dynamic Surface Water Extent from Sentinel-1, Version 1 |
| Nombre corto | `OPERA_L3_DSWX-S1_V1` |
| DOI | `10.5067/OPDSWS1-L3V1` |
| Productor / archivo | NASA JPL, proyecto OPERA / PO.DAAC |
| Sensor | Radar de apertura sintética (SAR) en banda C de Sentinel-1 (ESA, Copernicus) |
| Resolución | 30 m, sobre la cuadrícula MGRS |
| Frecuencia | Cada 6 a 12 días |
| Cobertura temporal | Desde diciembre de 2023 hasta el presente (producción continua desde septiembre de 2024) |
| Formato | Cloud Optimized GeoTIFF (COG) |
| Capas útiles | `WTR` (clasificación: sin agua, agua abierta, vegetación inundada, máscaras, sin dato) y `BWTR` (agua binaria) |
| Acceso | Búsqueda en CMR (sin login): `https://cmr.earthdata.nasa.gov/search/granules.json?short_name=OPERA_L3_DSWX-S1_V1&bounding_box=-71.40,19.35,-70.90,19.80&sort_key=-start_date`. Descarga: requiere **Earthdata Login** (token). También en AWS Open Data y en Google Earth Engine (`OPERA/DSWX/L3_V1/S1`) |
| Ficha | `https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1` · `https://www.jpl.nasa.gov/go/opera/products/dswx-product-suite/` |

**Qué mide:** si un píxel de 30 m tenía agua en la fecha de la pasada del satélite. Como es radar, **funciona con nubes y de noche**, algo clave en la temporada de lluvias del Cibao.

**Cómo lo usa AquaViva:** por cada parcela, el % del área con agua (agua abierta + vegetación inundada) en cada pasada y la **persistencia** (en cuántas de las últimas 6 pasadas hubo agua). Es el insumo con más peso (0.30) del índice de agua.

**Qué NO mide o límites:**
- Detecta cuerpos de agua de **más de ~3 hectáreas y ~200 m de ancho**. Un encharcamiento pequeño dentro de una parcela puede **no aparecer**.
- No es tiempo real: ve el terreno solo el día de la pasada.
- El arroz inundado de forma intencional también aparece como «agua» o «vegetación inundada»: AquaViva lo interpreta junto con el cultivo declarado por el agricultor.
- La vegetación densa (bananales) puede ocultar el agua debajo.
- No mide la profundidad del agua.

**Cita sugerida:** OPERA Project, JPL. *OPERA Dynamic Surface Water Extent from Sentinel-1 (Version 1)*. PO.DAAC, CA, USA. DOI: 10.5067/OPDSWS1-L3V1. Consultado el [fecha]. Contiene datos modificados de Copernicus Sentinel.

---

### 2.2 GPM IMERG — Lluvia estimada por satélite

| Campo | Detalle |
|---|---|
| Nombre completo | GPM IMERG Late Precipitation L3 1 day 0.1° × 0.1° V07 |
| Nombre corto | `GPM_3IMERGDL` (versión 07) |
| Productor / archivo | NASA GSFC, misión GPM / GES DISC |
| Resolución | 0.1° (~10 km), diaria (derivado de los datos cada 30 min) |
| Retraso | Late Run: ~14 horas. (Early Run: ~4 h; Final Run: ~3.5 meses, calibrado con pluviómetros) |
| Variable | Precipitación (mm/día) |
| Acceso | GES DISC (OPeNDAP, subconjuntos): `https://disc.gsfc.nasa.gov/datasets/GPM_3IMERGDL_07/summary` — requiere **Earthdata Login**. Alternativa sencilla para acumulados de 1, 3 y 7 días: PMM Publisher API `https://gpm.nasa.gov/precip-apps/doc` (`precip_1d`, `precip_3d`, `precip_7d`). También en AWS Open Data |
| Ficha | `https://gpm.nasa.gov/data/imerg` |

**Qué mide:** una **estimación** de la lluvia caída, combinando varios satélites de microondas e infrarrojos.

**Cómo lo usa AquaViva:** lluvia de 1, 3, 7 y 30 días, comparada con lo normal para la época. Peso 0.15 en el índice de agua. Gráfico de 30 días en la ficha de la parcela.

**Climatología para el calendario de siembra:** con **IMERG mensual** (`GPM_3IMERGM` V07, desde junio de 2000) y el diario, se calcula por semana del año la lluvia típica (mediana) y la extrema (percentil 90) en Valverde. Es la base del calendario inteligente de siembra y de las zonas de restricción. Límite: describe lo que **suele** pasar, no predice un año concreto.

**Límites:**
- Es una estimación, no un pluviómetro. En lluvias convectivas pequeñas puede subestimar o sobrestimar.
- Una celda de 10 km cubre muchas parcelas.
- El Late Run no está calibrado con pluviómetros (el Final Run sí, pero tarda meses).

**Cita sugerida:** Huffman, G.J., et al. *GPM IMERG Late Precipitation L3 1 day 0.1 degree x 0.1 degree V07*. Greenbelt, MD, Goddard Earth Sciences Data and Information Services Center (GES DISC). Consultado el [fecha]. (Verificar el DOI en la ficha de GES DISC.)

---

### 2.3 NASA POWER — Humedad del suelo

| Campo | Detalle |
|---|---|
| Nombre | NASA Prediction Of Worldwide Energy Resources (POWER), comunidad agrícola (`AG`) |
| Productor | NASA Langley Research Center |
| Base | Reanálisis MERRA-2 de NASA GMAO (variables de suelo) |
| Resolución | 0.5° × 0.625° (~55 km) |
| Retraso | Unos días |
| Variables | `GWETTOP` (humedad del suelo superficial, 0–5 cm), `GWETROOT` (zona de raíces), `GWETPROF` (perfil completo), `PRECTOTCORR` (lluvia corregida, solo de respaldo) |
| Escala | 0 (seco) a 1 (saturado), adimensional |
| Acceso | API sin clave: `https://power.larc.nasa.gov/api/temporal/daily/point?parameters=GWETTOP,GWETROOT,GWETPROF,PRECTOTCORR&community=AG&latitude=19.55&longitude=-71.08&start=AAAAMMDD&end=AAAAMMDD&format=JSON` |
| Ficha | `https://power.larc.nasa.gov/` |

**Qué mide:** la fracción de humedad del suelo **modelada** (no medida en el campo).

**Cómo lo usa AquaViva:** `GWETROOT` con peso 0.15 (lo que importa para el cultivo es la raíz). `GWETPROF` frente a su rango anual como **indicador indirecto** del nivel freático, etiquetado «estimado».

**Límites:**
- **Toda Valverde cae en una o dos celdas.** Es contexto regional, no un dato de la parcela. Por eso la consulta es por región.
- No es un nivel freático real. El servicio de agua subterránea GLDAS (Hydrology Data Rods) que se pensó al principio está retirado.
- No reemplaza un análisis de suelo de laboratorio (textura, materia orgánica, nutrientes, pH).

**Cita sugerida:** «These data were obtained from the NASA Langley Research Center (LaRC) POWER Project funded through the NASA Earth Science/Applied Science Program.» Consultado el [fecha].

---

### 2.4 NASADEM — Elevación y zonas bajas

| Campo | Detalle |
|---|---|
| Nombre | NASADEM Merged DEM Global 1 arc second V001 |
| Nombre corto | `NASADEM_HGT` |
| DOI | `10.5067/MEaSUREs/NASADEM/NASADEM_HGT.001` |
| Productor / archivo | NASA JPL / LP DAAC |
| Base | Datos de la misión SRTM (2000), reprocesados |
| Resolución | 1 segundo de arco (~30 m) |
| Acceso | LP DAAC (requiere **Earthdata Login**), AWS, Google Earth Engine (`NASA/NASADEM_HGT/001`) |
| Ficha | `https://lpdaac.usgs.gov/products/nasadem_hgtv001/` |

**Qué mide:** la altura del terreno.

**Cómo lo usa AquaViva:** elevación media de cada parcela y su **percentil dentro del sector** (zona baja = acumula agua). Peso 0.10 en el índice de agua. Capa «zonas bajas» en el mapa. Ayuda a compensar el límite de tamaño de DSWx-S1.

**Límites:**
- Es del año 2000: no ve canales, terraplenes ni nivelaciones posteriores.
- En zonas con mucha vegetación, mide parte de la copa, no el suelo.
- Error vertical de algunos metros: sirve para comparar zonas, no para diseñar un drenaje.

**Cita sugerida:** NASA JPL (2020). *NASADEM Merged DEM Global 1 arc second V001*. NASA EOSDIS Land Processes DAAC. DOI: 10.5067/MEaSUREs/NASADEM/NASADEM_HGT.001. Consultado el [fecha].

---

### 2.5 SMAP — Humedad del suelo observada (sugerida por el reto)

| Campo | Detalle |
|---|---|
| Producto sugerido | SMAP L3 Enhanced Radiometer Global Daily 9 km Soil Moisture (`SPL3SMP_E`) |
| Archivo | NSIDC DAAC (requiere Earthdata Login) |
| Resolución | 9 km, revisita de 2–3 días |
| Uso | Humedad del suelo superficial **observada** (en lugar de modelada), para comparar con POWER y calcular la **anomalía de humedad del suelo** |
| Límites | Solo los primeros ~5 cm; con vegetación densa pierde precisión |

Prioridad media: si no da tiempo en el hackathon, la página de fuentes la muestra como «próxima versión».

### 2.6 NDVI — Vigor de la vegetación y suelo desnudo (sugerido por el reto)

| Campo | Detalle |
|---|---|
| Opción simple | **MODIS MOD13Q1** (Terra, NDVI de 16 días, 250 m) vía el servicio web público de subconjuntos MODIS/VIIRS de **ORNL DAAC** (serie de tiempo por punto) |
| Opción mejor | **NASA HLS** (Harmonized Landsat Sentinel-2, `HLSL30` / `HLSS30`, 30 m, cada 2–3 días combinando los dos), en LP DAAC; requiere Earthdata Login y preproceso |
| Uso en AquaViva | Serie de NDVI por parcela: **meses de suelo desnudo**, caídas de vigor (estrés del cultivo actual) y transiciones de temporada |
| Límites | Las nubes generan huecos (en temporada de lluvias, muchos); 250 m de MODIS mezcla varias parcelas; el NDVI indica vigor, no causa del estrés |
| Fichas | `https://modis.ornl.gov/` · `https://lpdaac.usgs.gov/products/hlsl30v002/` (verificar la versión vigente) |

### 2.7 Opcionales sugeridos por el reto

| Dataset | Qué aporta | Por qué es opcional |
|---|---|---|
| **ECOSTRESS** | Temperatura de superficie y evapotranspiración (~70 m) | Pasadas irregulares; requiere preproceso |
| **GRACE / GRACE-FO** | Tendencia del agua almacenada (incluida la subterránea) | Resolución de cientos de km: solo contexto regional |
| **NLDAS / GLDAS** | Series continuas de humedad del suelo y ET | NLDAS solo cubre Norteamérica continental; GLDAS sí cubre RD |

### 2.8 FAO GAEZ (no NASA, sugerido por el reto)

Capas globales de idoneidad agroclimática por cultivo (FAO e IIASA). AquaViva las usa para comprobar que los cultivos de cada estrategia son viables en Valverde. Ficha: `https://gaez.fao.org/`.

---

## 3. Pronóstico (NOAA, no NASA)

### 3.1 GFS y GEFS — Lluvia pronosticada y probabilidad de lluvia

> ⚠️ **El GFS no es un producto de la NASA.** Es el modelo global de pronóstico del **NOAA / National Centers for Environmental Prediction (NCEP)** de EE. UU. En la app y en la entrega se rotula siempre como **NOAA**.

| Campo | Detalle |
|---|---|
| Nombre | Global Forecast System (GFS) y Global Ensemble Forecast System (GEFS) |
| Organismo | NOAA / NCEP |
| Resolución | GFS ~13 km (en Open-Meteo); en los archivos GRIB originales, 0.25° (~25 km) |
| Corridas | 4 al día (00, 06, 12, 18 UTC) |
| Horizonte | Hasta 16 días |
| **Probabilidad de lluvia** | Open-Meteo la calcula con las 30 corridas del conjunto GEFS: el % de corridas que pronostican lluvia en cada intervalo de 3 horas |
| Acceso recomendado | **Open-Meteo** (sin clave, gratis para uso no comercial): `https://api.open-meteo.com/v1/gfs?latitude=19.55&longitude=-71.08&hourly=precipitation,precipitation_probability&daily=precipitation_sum,precipitation_probability_max&timezone=America/Santo_Domingo&forecast_days=16` (confirma los nombres de variables en la documentación). Conjunto completo: API Ensemble de Open-Meteo |
| Acceso original | NOAA NOMADS (`https://nomads.ncep.noaa.gov/`), formato GRIB2. AWS y Azure (programa NODD de NOAA) |
| Fichas | `https://open-meteo.com/en/docs/gfs-api` · `https://www.ncei.noaa.gov/products/weather-climate-models/global-forecast` |
| Licencia | Datos de NOAA: dominio público. Open-Meteo: CC BY 4.0, **requiere atribución** («Weather data by Open-Meteo.com») |

**Cómo lo usa AquaViva:** lluvia y probabilidad de los próximos 7 días (peso 0.10 en el índice de agua) y regla de **ventana de siembra** (esperar si se pronostican más de 50 mm en 3 días con probabilidad mayor de 60 %).

**Límites:**
- La precisión baja mucho después de 5–7 días.
- Celdas de ~13–25 km: no distingue parcelas.
- No es un aviso oficial. Para alertas, la referencia en RD es el **INDOMET** y el **COE**.

> **¿Hay un pronóstico de la NASA?** Sí: el sistema **GEOS-FP** de NASA GMAO. Es más difícil de consultar para un punto y no aporta la probabilidad de lluvia. Si el equipo necesita que el pronóstico sea de la NASA, se puede añadir como segunda opinión. Lo recomendable es usar el GFS rotulado como NOAA.

**Sobre «NAO»:** si con «NAO» se quiso decir **NOAA**, es esta fuente. Si se refería a la **Oscilación del Atlántico Norte (NAO)**, es un índice climático mensual que no da probabilidad de lluvia diaria y no se recomienda para este uso.

---

## 4. Datos locales

### 4.1 Prototipo AquaViva (AR-00x)

| Sensor | Variable | Tipo | Notas |
|---|---|---|---|
| HC-SR04 (ultrasonido) | Distancia a la superficie (cm) → `nivel_agua_cm = altura_montaje_cm − distancia_cm` | Observado | Requiere la altura de montaje medida en el sitio. Error típico de ±1–3 cm; le afectan la temperatura y las superficies inclinadas |
| DHT11 | Temperatura (°C) y humedad relativa del aire (%) | Observado | Precisión baja (±2 °C, ±5 %). Peso bajo en el modelo |
| ESP-01 | Envío por WiFi (MQTT o HTTPS) | — | Ver `INTEGRACION_ESP01.md` |

Mejora recomendada: un **pluviómetro local** de bajo costo, porque IMERG cubre ~10 km y POWER ~55 km.

### 4.2 Agricultor o técnico

Cultivo actual, cultivo anterior, ciclos seguidos del mismo cultivo, fecha de siembra, prioridad (ingreso, recuperar suelo o ahorrar agua) y, si se conoce, tipo de suelo o un análisis de laboratorio. **Las parcelas semilla son ejemplos** y se rotulan como tales.

### 4.3 Geografía

| Dato | Fuente | Estado |
|---|---|---|
| Límites de regiones y sectores | Dibujados a mano (aproximados) | **Reemplazar** por los límites oficiales de la **Oficina Nacional de Estadística (ONE)** |
| Ríos y canales | Dibujados a mano | Reemplazar por OpenStreetMap o cartografía oficial |
| Mapa base | Esri World Gray Canvas / World Imagery; OpenStreetMap | Atribución obligatoria en el mapa |

---

## 5. Inteligencia artificial

| Uso | Herramienta | Cómo se declara |
|---|---|---|
| Redacción del análisis y de «prepararse» | API de Gemini (Google), modelo Flash estable vigente | Etiqueta visible «Análisis redactado con IA (Gemini)…» en cada bloque |
| Desarrollo del código | Claude Code (Anthropic) | Sección «Use of AI» de la entrega |
| Imágenes o video generados con IA (si los hay) | La herramienta usada | **Marca de agua visible** «Generado con IA» + declaración en la entrega |

La IA no es una fuente de datos: solo redacta a partir de los datos de las secciones 2 a 4.

---

## 6. Qué NO reemplaza AquaViva (texto para la app y la entrega)

- Un **análisis de suelo de laboratorio** (nutrientes, pH, materia orgánica, textura).
- La visita y el criterio de un **agrónomo** o técnico.
- Los **avisos oficiales** de INDOMET, COE o Defensa Civil.
- La medición en el campo del nivel de agua en lugares sin prototipo.

AquaViva es **una herramienta de apoyo a la decisión**: reúne datos de satélite, del sensor y del agricultor para sugerir qué sembrar y cuándo, y explica por qué y con qué confianza.

---

## 7. Cuentas y claves necesarias

| Servicio | Para qué | ¿Clave? | Dónde va |
|---|---|---|---|
| NASA Earthdata Login | DSWx-S1, NASADEM, IMERG (GES DISC), SMAP | Sí, token gratis | `EARTHDATA_TOKEN` en `.env` / Vercel |
| NASA POWER | Humedad del suelo | No | — |
| PMM Publisher API (GPM) | Acumulados IMERG | No (verificar) | — |
| Open-Meteo | GFS / GEFS | No | — (atribución obligatoria) |
| Google AI Studio | Gemini | Sí | `GEMINI_API_KEY` |
| Supabase | Base de datos | Sí | Variables `SUPABASE_*` |

---

## 8. Versión en inglés (para la página de entrega)

**NASA data used:** OPERA DSWx-S1 (DOI 10.5067/OPDSWS1-L3V1), GPM IMERG Late Daily V07 (GPM_3IMERGDL), NASA POWER (GWETTOP, GWETROOT, GWETPROF, T2M), NASADEM (DOI 10.5067/MEaSUREs/NASADEM/NASADEM_HGT.001), MODIS MOD13Q1 or HLS NDVI, SMAP SPL3SMP_E (if completed). FAO GAEZ for crop suitability.

**Other data and resources:** NOAA NCEP GFS/GEFS forecasts via Open-Meteo (CC BY 4.0), on-site ultrasonic and DHT11 sensors (AgroByteRD prototype), farmer-provided crop history, Esri and OpenStreetMap basemaps, Google Gemini API (text generation, labeled in the app), Leaflet, Chart.js, Tailwind CSS, Alpine.js, Supabase, Vercel.

**Limitations:** DSWx-S1 detects water bodies larger than about 3 ha and 200 m wide and revisits every 6 to 12 days. POWER soil moisture is a ~55 km model product. IMERG is a satellite estimate. GFS skill drops after 5 to 7 days. Rotation rules are an initial proposal pending validation by local agronomists. AquaViva supports decisions; it does not replace soil laboratory analysis, agronomist advice, or official warnings.
