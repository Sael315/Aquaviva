# Reto oficial: Field Shift — Adapting Farms with NASA Data

> **Fuente oficial (léela directamente):** https://www.spaceappschallenge.org/2026/challenges/adapting-farms-with-nasa-data/
> **Recursos del reto:** https://www.spaceappschallenge.org/2026/challenges/adapting-farms-with-nasa-data/?tab=resources
> Dificultad: Intermedio / Avanzado · Temas: Arts & Multimedia, Earth Science, Software
>
> Este archivo es un **resumen fiel en español** del reto, organizado como lista de requisitos para AquaViva. Si hay dudas, manda el texto oficial del enlace.

---

## 1. El problema

Los agricultores enfrentan temperaturas cambiantes, lluvias menos predecibles, escasez de agua, clima extremo y pérdida de salud del suelo (erosión, agotamiento de nutrientes). Por eso es difícil elegir rotaciones de cultivo que protejan el campo, ahorren agua y den resiliencia a largo plazo. Un cultivo que mejora el suelo en un lugar puede, en otro, gastar demasiada agua, traer enfermedades, no tener mercado o no encajar en la temporada.

## 2. Lo que pide el reto

Una **herramienta de apoyo a la decisión** (app, modelo, mapa interactivo u otra) que combine **observaciones de la NASA** con **información local del suelo, características de los cultivos y prioridades del agricultor**, para ayudarle a **explorar estrategias de rotación** que mejoren la salud del suelo y adapten la finca a las condiciones cambiantes.

**Resultado esperado:** una herramienta de **apoyo**, que identifica patrones y posibilidades pero **no reemplaza el criterio del agricultor ni a los expertos agrícolas locales**.

## 3. Requisitos clave para AquaViva (checklist)

### 3.1 Comparar estrategias (el núcleo)
- [ ] Comparar **al menos 3 estrategias de rotación, incluida la rotación actual** del agricultor.
- [ ] Para **cada estrategia**, explicar:
  1. **Por qué se sugiere**
  2. **Qué evidencia la respalda** (con los datos NASA y locales concretos)
  3. **Qué beneficios** puede dar
  4. **Qué información falta** (vacíos de datos)
  5. **Qué riesgos** necesitan revisión local de agricultores o expertos
- [ ] Criterios de comparación: ciclo de nutrientes, riesgo de erosión, aporte de materia orgánica, ruptura de ciclos de plagas, uso de agua, valor como forraje, mercado.
- [ ] Explicar brevemente cómo aportan a la salud del suelo los cultivos **fijadores de nitrógeno**, los **cultivos de cobertura**, los de **raíz profunda** y los **tolerantes a la sequía**.

### 3.2 Lo que la herramienta puede señalar
- [ ] Épocas en que los campos suelen quedar **descubiertos (suelo desnudo)**.
- [ ] Temporadas en que el cultivo actual parece **más vulnerable**.
- [ ] Oportunidades de rotación que **interrumpan plagas, reduzcan la demanda de agua, mejoren la infiltración o den ingreso extra**.

### 3.3 Prioridades y restricciones del agricultor
- [ ] Que el agricultor pueda **ingresar sus prioridades**: ahorro de agua, ingreso extra, mejorar la estructura del suelo, forraje, fijación de nitrógeno, reducir erosión, materia orgánica, mercado.
- [ ] Y sus **restricciones**: agua disponible, **equipo/maquinaria**, preferencias de mercado.
- [ ] Mostrar qué estrategia se alinea mejor con esas prioridades.

### 3.4 Datos y ciencia
- [ ] Relacionar temperatura, humedad del suelo, lluvia, evaporación y estrés de la vegetación con la vulnerabilidad del cultivo y la salud del suelo.
- [ ] **Explicar términos científicos** en lenguaje sencillo: evapotranspiración, anomalía de humedad del suelo, índices de vegetación (NDVI), riesgo de helada, balance hídrico.
- [ ] Aclarar **en qué se diferencian las observaciones satelitales de las mediciones en tierra** y por qué combinarlas mejora la precisión (aquí entra el sensor de AquaViva).
- [ ] Si se combinan datos de distinta resolución, **armonizarlos** a una cuadrícula común (agregar, remuestrear) y explicarlo.

### 3.5 IA, modelos e incertidumbre
- [ ] Explicar **cómo el modelo trata la incertidumbre** y **dónde hace falta validación local**.
- [ ] La IA puede señalar transiciones de temporada, períodos de suelo desnudo o momentos de estrés del cultivo.
- [ ] Las comparaciones deben ser **claras y explicables**.

### 3.6 Mapas y visualización
- [ ] Mapas interactivos con **tendencias en el tiempo** (humedad del suelo de largo plazo, olas de calor, cambios de agua).
- [ ] **Vulnerabilidades por parcela:** zonas de riesgo de erosión, puntos de estrés hídrico, zonas de encharcamiento (en Mao, no de helada).
- [ ] Opcionales: línea de tiempo, capas superpuestas para comparar datos, **deslizadores de escenario** (por ejemplo, «¿y si llueve un 30 % más?»).

### 3.7 Diseño centrado en el agricultor
- [ ] Fácil de interpretar para personas con **poca experiencia técnica o con mapas**.
- [ ] **Recordatorios visibles** de que la herramienta apoya y no reemplaza el criterio local, señalando dónde es más importante el juicio humano.

## 4. Datos que el reto sugiere

**NASA:**

| Dataset | Para qué lo sugiere el reto | Uso en AquaViva |
|---|---|---|
| **SMAP** | Humedad del suelo superficial cada 2–3 días: estrés por sequía, infiltración | **Núcleo** (humedad observada) |
| **GPM / IMERG** | Lluvia, tormentas extremas, riesgo de erosión, tendencias | **Núcleo** |
| **Landsat** (30 m) y **MODIS/VIIRS** (250–1000 m) | NDVI, vigor, estrés, **suelo desnudo**, cambios de temporada | **Núcleo** (NDVI por parcela, suelo desnudo); HLS = Landsat + Sentinel-2 |
| **NASA POWER** | Temperatura, humedad, radiación, uso de agua del cultivo, idoneidad climática | **Núcleo** |
| **SRTM** (o NASADEM, su versión reprocesada) | Pendiente, escorrentía, erosión, flujo de agua | **Núcleo** (NASADEM) |
| **ECOSTRESS** | Temperatura de superficie y **evapotranspiración** a alta resolución | Opcional (estrés hídrico/calor) |
| **GRACE / GRACE-FO** | Tendencias de agua almacenada a largo plazo | Opcional (contexto regional) |
| **NLDAS/GLDAS** | Series continuas de humedad del suelo, ET | Opcional |
| GEDI | Biomasa y estructura de la vegetación | No prioritario |

**No listado por el reto, pero válido:** OPERA DSWx-S1 (agua detectada por radar). Es el elemento creativo de AquaViva: se presenta como un extra y se explica por qué se eligió.

**Otras agencias (permitidos):** Copernicus Sentinel-2 (ESA, 10–20 m, NDVI) y ERA5 (ECMWF, reanálisis climático).

**Datos de EE. UU. que NO sirven para RD** (USDA Web Soil Survey, SSURGO, CDL, PRISM, NAIP, NLCD, CoCoRaHS, NWIS, NASS, OpenET, LANDFIRE): **no usarlos**. Sus equivalentes locales son los datos del agricultor, el **FAO GAEZ** (idoneidad de cultivos, cobertura global, sí sirve) y, si se consigue, información de suelos del Ministerio de Agricultura o del IDIAF.

## 5. Avisos del propio reto

- La NASA no respalda a entidades que no sean del Gobierno de EE. UU. ni se responsabiliza de sitios externos. Cada fuente externa tiene sus propias condiciones de uso.
- El reto menciona «SI» (*super intelligence*) donde normalmente se diría IA. En AquaViva, la IA (Gemini) **explica**; el motor de reglas **decide**.
