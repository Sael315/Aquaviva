<?php
declare(strict_types=1);

/**
 * Textos visibles del motor de rotación, en ES y EN. Placeholders: {nombre}.
 * Regla: en ningún texto se nombra a IMERG; el nombre de la fuente de lluvia sale de lluvia.fuente.
 * Estos textos describen reglas «propuesta inicial» a validar con técnicos locales.
 */
return [
'es' => [
    // Estados y confianza
    'estado_seco' => 'Seco', 'estado_optimo' => 'Óptimo', 'estado_humedo' => 'Húmedo',
    'estado_saturado' => 'Saturado / encharcamiento recurrente', 'estado_insuficiente' => 'Información insuficiente',
    'conf_alta' => 'Alta', 'conf_media' => 'Media', 'conf_baja' => 'Baja',

    // Fuentes y tipos
    'fuente_dswx' => 'NASA OPERA DSWx-S1', 'fuente_sensor' => 'Sensor AquaViva (prototipo)',
    'fuente_imerg' => 'NASA GPM IMERG', 'fuente_power' => 'NASA POWER', 'fuente_nasadem' => 'NASA NASADEM',
    'fuente_gfs' => 'NOAA GFS/GEFS (vía Open-Meteo)', 'fuente_tabla_cultivos' => 'Tabla de características de cultivos del equipo',
    'fuente_motor' => 'Motor de reglas AquaViva (propuesta inicial)',
    'tipo_satelite' => 'observado (satélite)', 'tipo_reanalisis' => 'reanálisis (modelo)',
    'tipo_prototipo' => 'medición en tierra (prototipo)', 'tipo_pronostico' => 'pronóstico (modelo)',
    'tipo_dem' => 'observado (satélite, dato estático)', 'tipo_estimacion' => 'estimación del equipo',

    // Valores de indicadores
    'valor_n_de' => '{n} de {m}', 'valor_cm' => '{v} cm de {u} cm',
    'valor_lluvia' => '{l7} mm en 7 días · {l30} mm en 30 días', 'valor_gwet' => '{v} (0 = seco, 1 = saturado)',
    'valor_percentil' => 'percentil {v} de la zona', 'valor_pron' => '{l7} mm en 7 días (prob. máx. {p} %)',

    // Notas de indicadores
    'nota_arroz_ciclo' => 'Agua detectada durante el ciclo de arroz: se interpreta como lámina de riego.',
    'nota_arroz_excepcion' => 'Hay arroz en ciclo, pero el sensor o la lluvia extrema indican exceso: el agua detectada sí cuenta.',
    'nota_sensor_no_verificado' => 'La ubicación del sensor aún no está verificada: se muestra, pero no entra al índice.',
    'nota_sensor_supera' => 'El nivel del sensor alcanzó el umbral de desborde.',
    'nota_lluvia_sin_normal' => 'Sin valor normal disponible: se compara con una referencia inicial del equipo.',
    'nota_pron_espera' => 'Lluvia fuerte pronosticada: ver la ventana de siembra.',
    'nota_zona_baja' => 'Zona baja: el agua tiende a acumularse.',

    // Razones
    'razon_dswx' => 'Hubo agua en {n} de las últimas {m} pasadas del radar',
    'razon_dswx_riego' => 'El radar vio agua en {n} de las últimas {m} pasadas, pero dentro del ciclo de arroz se interpreta como lámina de riego',
    'razon_sensor_supera' => 'El sensor local marca {v} cm, sobre el umbral de {u} cm',
    'razon_gwet' => 'Humedad del suelo de raíz: {v} en una escala de 0 (seco) a 1 (saturado)',
    'razon_lluvia' => 'Lluvia acumulada: {l7} mm en 7 días y {l30} mm en 30 días',
    'razon_zona_baja' => 'La parcela está en zona baja (percentil {v} de altura en 3 km): el agua tiende a acumularse',
    'razon_zona_alta' => 'La parcela no está en zona baja (percentil {v} de altura en 3 km)',
    'razon_pron' => 'Pronóstico de {l7} mm de lluvia en 7 días',
    'razon_estado' => 'Estado hídrico de la parcela: {estado} (índice {indice} de 100)',
    'razon_arroz_continuo' => 'El arroz lleva {n} ciclos seguidos: una leguminosa o una cobertura rompe el ciclo de plagas y enfermedades del arroz y aporta nitrógeno',
    'razon_encaje_hidrico' => '{cultivo} encaja con el estado hídrico: tolera el encharcamiento {e}/5 y necesita agua {a}/5',
    'razon_prioridades' => 'Responde a las prioridades elegidas: {lista}',
    'razon_perenne_mantener' => 'La plantación de {cultivo} ya está establecida y el estado hídrico no la pone en riesgo: mantenerla evita el costo de renovar',
    'razon_perenne_riesgo' => 'El agua acumulada pone en riesgo la plantación de {cultivo} (asfixia de raíces y enfermedades de suelo)',
    'razon_restriccion' => 'La parcela está en una zona de restricción por inundación ({nivel})',
    'razon_sin_riego' => 'La parcela no tiene riego: se penalizan los cultivos que necesitan mucha agua',
    'razon_insuficiente' => 'Faltan datos para estimar el agua con seguridad: la recomendación es una orientación general',
    'razon_esperar_lluvia' => 'Se pronostican {mm} mm en 3 días con probabilidad de {p} %: conviene esperar',

    // Prioridades
    'prio_agua' => 'ahorro de agua', 'prio_ingreso' => 'ingreso extra', 'prio_estructura_suelo' => 'estructura del suelo',
    'prio_forraje' => 'forraje', 'prio_nitrogeno' => 'fijación de nitrógeno', 'prio_erosion' => 'reducir la erosión',
    'prio_materia_organica' => 'materia orgánica', 'prio_mercado' => 'mercado',

    // Ventana
    'ventana_sembrar_ya' => 'Se puede sembrar ya: no hay lluvia fuerte pronosticada ni restricción. Confirmar la fecha con el técnico.',
    'ventana_esperar_lluvia' => 'Esperar unos {dias} días: se pronostican {mm} mm en 3 días con probabilidad de {p} %; hay riesgo de perder la semilla o de arrastre de suelo.',
    'ventana_esperar_agua' => 'Esperar a que baje el agua antes de sembrar {cultivo}: el estado hídrico es saturado y este cultivo tolera poco el encharcamiento.',
    'ventana_no_sembrar' => 'No sembrar por ahora: la parcela está en zona de restricción «no sembrar»; esperar a que baje el agua.',
    'ventana_ocupada' => 'La parcela tiene {cultivo} en ciclo. Faltan unos {dias} días según un ciclo representativo de {ciclo} días (a validar con la variedad real); revisar el agua al cosechar.',
    'ventana_perenne' => 'La plantación sigue en producción: no hay siembra pendiente. Esta ventana solo aplica si se decide renovar.',

    // Avisos
    'aviso_perenne_riesgo' => 'Riesgo para la plantación de {cultivo}: hay agua acumulada o recurrente. Revisar el drenaje y no ampliar la siembra en esta parcela.',
    'aviso_perenne_zona_baja' => 'La plantación de {cultivo} está en zona baja: aunque hoy no se vea agua, conviene tener drenaje o camellones por si se acumula.',
    'aviso_arroz_continuo' => 'El arroz se ha repetido {n} ciclos: seguir con arroz sin rotar aumenta el riesgo de plagas y de agotamiento del suelo.',
    'aviso_restriccion_precaucion' => 'La parcela está en una zona de precaución por inundación: vigilar el pronóstico antes de sembrar.',
    'aviso_restriccion' => 'No se proponen plátano ni guineo nuevos en esta zona de restricción por inundación.',
    'aviso_insuficiente' => 'Información insuficiente para estimar el estado hídrico: tomar esta recomendación solo como orientación.',
    'aviso_ciclos' => 'Los ciclos en días son representativos (a validar con la variedad real y los técnicos locales).',

    // Vacíos de datos
    'vacio_suelo' => 'Sin análisis de suelo',
    'vacio_precio' => 'Sin precio local de mercado',
    'vacio_ndvi' => 'NDVI aún no disponible: el suelo desnudo entre ciclos es una estimación por el tipo de cultivo',
    'vacio_sensor' => 'Sin sensor de nivel de agua verificado en esta parcela',
    'vacio_lluvia_reanalisis' => 'La lluvia viene de {fuente} (reanálisis), no de un producto de satélite de lluvia',
    'vacio_dswx_pocas' => 'Pocas pasadas del radar con datos válidos (se necesitan al menos {min})',
    'vacio_sin_pron' => 'Sin pronóstico de lluvia disponible',
    'vacio_sin_dswx' => 'Sin observaciones del radar de agua (DSWx-S1) para esta parcela',
    'vacio_sin_nasadem' => 'Sin dato de altura del terreno (NASADEM)',
    'vacio_riego_arroz' => 'El agua del radar durante el ciclo de arroz se tomó como riego, no se distingue de una inundación leve',

    // Riesgos a revisar localmente
    'riesgo_arroz_continuo' => 'Arroz repetido: acumulación de plagas y enfermedades y suelo sin cobertura entre ciclos; revisar con el técnico.',
    'riesgo_encharcamiento' => '{cultivo} tolera poco el encharcamiento: verificar con el técnico la variedad y el drenaje, sobre todo en suelos pesados.',
    'riesgo_agua' => '{cultivo} necesita mucha agua: confirmar la disponibilidad de agua o riego antes de sembrar.',
    'riesgo_sequia' => '{cultivo} necesita más agua de la que sugiere el estado seco: confirmar la humedad real del suelo.',
    'riesgo_maquinaria' => 'Revisar si la maquinaria disponible ({maq}) sirve para {cultivo}.',
    'riesgo_mercado' => 'Confirmar comprador y precio de {cultivo} para el mercado preferido ({mercado}).',
    'riesgo_renovar' => 'Renovar implica eliminar la plantación actual: costo, tiempo sin cosecha del cultivo nuevo y pérdida de ingreso; decidir con técnicos.',
    'riesgo_perenne_zona_baja' => 'En zona baja el drenaje o los camellones requieren trabajo y verificación en el terreno.',
    'riesgo_cobertura_sin_ingreso' => 'La cobertura o el barbecho no dan ingreso directo: confirmar su uso (abono verde, forraje) con el técnico.',
    'riesgo_ciclo' => 'El calendario real depende de la variedad y de la temporada: validar con técnicos locales.',
    'riesgo_leguminosa_plaga' => 'Las leguminosas tienen plagas y enfermedades propias: revisar variedad y manejo con el técnico.',
    'riesgo_sin_riego' => 'Sin riego, el resultado depende de la lluvia: revisar el calendario con el técnico.',

    // Nombres de estrategias
    'est_continuo' => '{cultivo} continuo',
    'est_perenne_actual' => 'Mantener {cultivo} como está',
    'est_sugerida' => 'Rotación sugerida: {secuencia}',
    'est_alt_agua' => 'Alternativa para ahorrar agua: {secuencia}',
    'est_alt_suelo' => 'Alternativa para recuperar el suelo: {secuencia}',
    'est_alt_otra' => 'Otra alternativa: {secuencia}',
    'est_mantener_drenaje' => 'Mantener {cultivo} con drenaje o camellones',
    'est_mantener_cobertura' => 'Mantener {cultivo} con cobertura del suelo',
    'est_renovar' => 'Renovar la plantación hacia {secuencia}',

    // Por qué se sugiere cada estrategia
    'por_que_actual' => 'Es lo que la parcela hace hoy ({secuencia}); sirve de punto de comparación.',
    'por_que_actual_perenne' => 'Es la plantación actual de {cultivo}; sirve de punto de comparación y no exige renovar.',
    'por_que_sugerida' => 'Es la que mejor combina el estado hídrico ({estado}), el historial de la parcela y tus prioridades.',
    'por_que_alt_agua' => 'Es la que menos agua necesita entre las opciones que el estado hídrico permite.',
    'por_que_alt_suelo' => 'Es la que más aporta materia orgánica, cobertura y nitrógeno al suelo entre las opciones posibles.',
    'por_que_alt_otra' => 'Es otra opción razonable para comparar, según el puntaje del motor.',
    'por_que_mantener_drenaje' => 'Mantiene la plantación pero reduce el riesgo del agua acumulada con drenaje o camellones (el estado hídrico es {estado}).',
    'por_que_mantener_cobertura' => 'Mantiene la plantación y añade cobertura para proteger el suelo y aportar materia orgánica; el estado hídrico es {estado}.',
    'por_que_renovar' => 'Quitar la plantación de {cultivo} y pasar a otro cultivo implica renovar toda la plantación; solo tendría sentido si el agua acumulada la pone en riesgo de forma persistente.',

    // Evidencia
    'evid_cultivo' => '{cultivo}: necesita agua {a}/5 y tolera el encharcamiento {e}/5 (escala del equipo, a validar)',
    'evid_secuencia_desnudo' => 'Suelo desnudo estimado entre ciclos tras {cultivo} (cobertura {c}/5)',

    // Varios
    'sin_cultivo' => 'sin cultivo',
    'suelo_desnudo' => 'suelo desnudo',
    'y' => ' y ',
],

'en' => [
    'estado_seco' => 'Dry', 'estado_optimo' => 'Optimal', 'estado_humedo' => 'Wet',
    'estado_saturado' => 'Saturated / recurrent waterlogging', 'estado_insuficiente' => 'Insufficient information',
    'conf_alta' => 'High', 'conf_media' => 'Medium', 'conf_baja' => 'Low',

    'fuente_dswx' => 'NASA OPERA DSWx-S1', 'fuente_sensor' => 'AquaViva sensor (prototype)',
    'fuente_imerg' => 'NASA GPM IMERG', 'fuente_power' => 'NASA POWER', 'fuente_nasadem' => 'NASA NASADEM',
    'fuente_gfs' => 'NOAA GFS/GEFS (via Open-Meteo)', 'fuente_tabla_cultivos' => 'Team crop characteristics table',
    'fuente_motor' => 'AquaViva rule engine (initial proposal)',
    'tipo_satelite' => 'observed (satellite)', 'tipo_reanalisis' => 'reanalysis (model)',
    'tipo_prototipo' => 'ground measurement (prototype)', 'tipo_pronostico' => 'forecast (model)',
    'tipo_dem' => 'observed (satellite, static data)', 'tipo_estimacion' => 'team estimate',

    'valor_n_de' => '{n} of {m}', 'valor_cm' => '{v} cm of {u} cm',
    'valor_lluvia' => '{l7} mm in 7 days · {l30} mm in 30 days', 'valor_gwet' => '{v} (0 = dry, 1 = saturated)',
    'valor_percentil' => 'percentile {v} of the area', 'valor_pron' => '{l7} mm in 7 days (max. prob. {p} %)',

    'nota_arroz_ciclo' => 'Water detected during the rice cycle: interpreted as irrigation water.',
    'nota_arroz_excepcion' => 'Rice is in its cycle, but the sensor or extreme rainfall point to excess: the detected water does count.',
    'nota_sensor_no_verificado' => 'The sensor location is not verified yet: it is shown but not used in the index.',
    'nota_sensor_supera' => 'The sensor level reached the overflow threshold.',
    'nota_lluvia_sin_normal' => 'No normal value available: compared with an initial team reference.',
    'nota_pron_espera' => 'Heavy rain forecast: see the planting window.',
    'nota_zona_baja' => 'Low-lying area: water tends to accumulate.',

    'razon_dswx' => 'Water was detected in {n} of the last {m} radar passes',
    'razon_dswx_riego' => 'The radar saw water in {n} of the last {m} passes, but inside the rice cycle this is interpreted as irrigation water',
    'razon_sensor_supera' => 'The local sensor reads {v} cm, above the {u} cm threshold',
    'razon_gwet' => 'Root-zone soil moisture: {v} on a scale from 0 (dry) to 1 (saturated)',
    'razon_lluvia' => 'Accumulated rainfall: {l7} mm in 7 days and {l30} mm in 30 days',
    'razon_zona_baja' => 'The plot is in a low-lying area (elevation percentile {v} within 3 km): water tends to accumulate',
    'razon_zona_alta' => 'The plot is not in a low-lying area (elevation percentile {v} within 3 km)',
    'razon_pron' => 'Forecast of {l7} mm of rain in 7 days',
    'razon_estado' => 'Water state of the plot: {estado} (index {indice} out of 100)',
    'razon_arroz_continuo' => 'Rice has been grown {n} cycles in a row: a legume or cover crop breaks the rice pest and disease cycle and adds nitrogen',
    'razon_encaje_hidrico' => '{cultivo} fits the water state: waterlogging tolerance {e}/5, water need {a}/5',
    'razon_prioridades' => 'Matches the chosen priorities: {lista}',
    'razon_perenne_mantener' => 'The {cultivo} plantation is already established and the water state does not put it at risk: keeping it avoids the cost of renewing',
    'razon_perenne_riesgo' => 'Accumulated water puts the {cultivo} plantation at risk (root suffocation and soil diseases)',
    'razon_restriccion' => 'The plot is in a flood restriction zone ({nivel})',
    'razon_sin_riego' => 'The plot has no irrigation: crops that need a lot of water are penalized',
    'razon_insuficiente' => 'Data are missing to estimate the water state reliably: the recommendation is general guidance only',
    'razon_esperar_lluvia' => '{mm} mm are forecast in 3 days with a {p} % probability: it is better to wait',

    'prio_agua' => 'saving water', 'prio_ingreso' => 'extra income', 'prio_estructura_suelo' => 'soil structure',
    'prio_forraje' => 'fodder', 'prio_nitrogeno' => 'nitrogen fixation', 'prio_erosion' => 'reducing erosion',
    'prio_materia_organica' => 'organic matter', 'prio_mercado' => 'market',

    'ventana_sembrar_ya' => 'It can be planted now: no heavy rain is forecast and there is no restriction. Confirm the date with the technician.',
    'ventana_esperar_lluvia' => 'Wait about {dias} days: {mm} mm are forecast in 3 days with a {p} % probability; there is a risk of losing seed or soil being washed away.',
    'ventana_esperar_agua' => 'Wait for the water to go down before planting {cultivo}: the water state is saturated and this crop tolerates waterlogging poorly.',
    'ventana_no_sembrar' => 'Do not plant for now: the plot is in a "do not plant" restriction zone; wait for the water to go down.',
    'ventana_ocupada' => 'The plot has {cultivo} in its cycle. About {dias} days remain based on a representative {ciclo}-day cycle (to be validated with the real variety); check the water at harvest.',
    'ventana_perenne' => 'The plantation is still producing: no planting is pending. This window only applies if renewal is chosen.',

    'aviso_perenne_riesgo' => 'Risk to the {cultivo} plantation: there is accumulated or recurrent water. Check the drainage and do not expand planting on this plot.',
    'aviso_perenne_zona_baja' => 'The {cultivo} plantation is in a low-lying area: even if no water shows today, drainage or raised beds are advisable in case water accumulates.',
    'aviso_arroz_continuo' => 'Rice has been repeated for {n} cycles: continuing with rice without rotating raises pest risk and soil depletion.',
    'aviso_restriccion_precaucion' => 'The plot is in a flood caution zone: watch the forecast before planting.',
    'aviso_restriccion' => 'No new plantain or banana is proposed in this flood restriction zone.',
    'aviso_insuficiente' => 'Insufficient information to estimate the water state: take this recommendation as guidance only.',
    'aviso_ciclos' => 'Cycle lengths in days are representative (to be validated with the real variety and local technicians).',

    'vacio_suelo' => 'No soil analysis',
    'vacio_precio' => 'No local market price',
    'vacio_ndvi' => 'NDVI not yet available: bare soil between cycles is estimated from the crop type',
    'vacio_sensor' => 'No verified water level sensor on this plot',
    'vacio_lluvia_reanalisis' => 'Rainfall comes from {fuente} (reanalysis), not from a satellite rainfall product',
    'vacio_dswx_pocas' => 'Few radar passes with valid data (at least {min} are needed)',
    'vacio_sin_pron' => 'No rainfall forecast available',
    'vacio_sin_dswx' => 'No water radar observations (DSWx-S1) for this plot',
    'vacio_sin_nasadem' => 'No terrain elevation data (NASADEM)',
    'vacio_riego_arroz' => 'Radar water during the rice cycle was taken as irrigation; it cannot be told apart from mild flooding',

    'riesgo_arroz_continuo' => 'Repeated rice: build-up of pests and diseases and bare soil between cycles; check with the technician.',
    'riesgo_encharcamiento' => '{cultivo} tolerates waterlogging poorly: check the variety and drainage with the technician, especially on heavy soils.',
    'riesgo_agua' => '{cultivo} needs a lot of water: confirm water or irrigation availability before planting.',
    'riesgo_sequia' => '{cultivo} needs more water than the dry state suggests: confirm the real soil moisture.',
    'riesgo_maquinaria' => 'Check whether the available machinery ({maq}) suits {cultivo}.',
    'riesgo_mercado' => 'Confirm a buyer and price for {cultivo} in the preferred market ({mercado}).',
    'riesgo_renovar' => 'Renewing means removing the current plantation: cost, time without a harvest from the new crop and lost income; decide with technicians.',
    'riesgo_perenne_zona_baja' => 'In a low-lying area, drainage or raised beds require work and field verification.',
    'riesgo_cobertura_sin_ingreso' => 'Cover crop or fallow gives no direct income: confirm its use (green manure, fodder) with the technician.',
    'riesgo_ciclo' => 'The real calendar depends on the variety and the season: validate with local technicians.',
    'riesgo_leguminosa_plaga' => 'Legumes have their own pests and diseases: check variety and management with the technician.',
    'riesgo_sin_riego' => 'Without irrigation the result depends on rainfall: review the calendar with the technician.',

    'est_continuo' => 'Continuous {cultivo}',
    'est_perenne_actual' => 'Keep {cultivo} as is',
    'est_sugerida' => 'Suggested rotation: {secuencia}',
    'est_alt_agua' => 'Water-saving alternative: {secuencia}',
    'est_alt_suelo' => 'Soil-recovery alternative: {secuencia}',
    'est_alt_otra' => 'Another alternative: {secuencia}',
    'est_mantener_drenaje' => 'Keep {cultivo} with drainage or raised beds',
    'est_mantener_cobertura' => 'Keep {cultivo} with ground cover',
    'est_renovar' => 'Renew the plantation towards {secuencia}',

    'por_que_actual' => 'This is what the plot does today ({secuencia}); it is the point of comparison.',
    'por_que_actual_perenne' => 'This is the current {cultivo} plantation; it is the point of comparison and does not require renewal.',
    'por_que_sugerida' => 'It best combines the water state ({estado}), the plot history and your priorities.',
    'por_que_alt_agua' => 'It needs the least water among the options the water state allows.',
    'por_que_alt_suelo' => 'It adds the most organic matter, ground cover and nitrogen to the soil among the possible options.',
    'por_que_alt_otra' => 'It is another reasonable option to compare, according to the engine score.',
    'por_que_mantener_drenaje' => 'It keeps the plantation but reduces the risk from accumulated water with drainage or raised beds (the water state is {estado}).',
    'por_que_mantener_cobertura' => 'It keeps the plantation and adds ground cover to protect the soil and add organic matter; the water state is {estado}.',
    'por_que_renovar' => 'Removing the {cultivo} plantation and moving to another crop means renewing the whole plantation; it only makes sense if accumulated water puts it at persistent risk.',

    'evid_cultivo' => '{cultivo}: water need {a}/5 and waterlogging tolerance {e}/5 (team scale, to be validated)',
    'evid_secuencia_desnudo' => 'Estimated bare soil between cycles after {cultivo} (ground cover {c}/5)',

    'sin_cultivo' => 'no crop',
    'suelo_desnudo' => 'bare soil',
    'y' => ' and ',
],
];
