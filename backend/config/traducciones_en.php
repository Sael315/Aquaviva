<?php
/**
 * Traducciones ES → EN de textos fijos que algunos servicios y datos devuelven solo en español
 * (límites de POWER/GFS, climatología, reglas de rotación y nombres de las parcelas de ejemplo).
 * Las aplica traducirEn() en las APIs cuando lang=en. Coincidencia exacta de la cadena completa,
 * salvo los nombres de parcela, que se traducen por prefijo «Parcela de ejemplo N · …».
 */
declare(strict_types=1);

return [
    'exactas' => [
        // GFS / NOAA
        'pronosticado (modelo)' => 'forecast (model)',
        '~13-25 km, hasta 16 días' => '~13-25 km, up to 16 days',
        'La precisión baja mucho después de 5–7 días.' => 'Accuracy drops sharply after 5–7 days.',
        'Celdas de ~13–25 km: no distingue parcelas.' => '~13–25 km cells: it cannot tell plots apart.',
        'No es un aviso oficial: para alertas, INDOMET y COE.' => 'Not an official warning: for alerts, follow INDOMET and COE.',
        'Open-Meteo no informa la hora de la corrida del GFS; se muestra la hora de consulta (obtenido_en).' => 'Open-Meteo does not report the GFS run time; the query time (obtenido_en) is shown.',
        // POWER
        'estimado (modelo)' => 'estimated (model)',
        '~55 km, regional' => '~55 km, regional',
        'Dato regional (celda de ~55 km, toda Valverde cae en una o dos celdas), no de la parcela.' => 'Regional value (~55 km cell; all of Valverde falls in one or two cells), not plot-level.',
        'Humedad del suelo MODELADA, no medida en campo; no es nivel freático ni reemplaza un análisis de suelo.' => 'MODELED soil moisture, not measured in the field; it is not the water table and does not replace a soil analysis.',
        'Los últimos días suelen venir sin dato (-999 en POWER); se tratan como faltantes y se muestra la fecha real del último valor.' => 'The last days usually come without data (-999 in POWER); they are treated as missing and the real date of the last value is shown.',
        'La lluvia de POWER/MERRA-2 es una estimación de modelo; no es NASA IMERG.' => 'POWER/MERRA-2 rainfall is a model estimate; it is not NASA IMERG.',
        // Climatología
        'Lluvia: NASA GPM IMERG mensual V07 (GPM_3IMERGM, 2001-2025), repartida a semanas por interpolación lineal; humedad de raíz y temperatura: NASA POWER (GWETROOT, T2M_MAX)'
            => 'Rainfall: NASA GPM IMERG monthly V07 (GPM_3IMERGM, 2001-2025), spread to weeks by linear interpolation; root-zone moisture and temperature: NASA POWER (GWETROOT, T2M_MAX)',
        'Lluvia 2001-2025 (297 meses, celda 0.1°); POWER 2001-2026' => 'Rainfall 2001-2025 (297 months, 0.1° cell); POWER 2001-2026',
        // Avisos de api/parcelas y api/mapa
        'Parcelas de ejemplo ubicadas sobre campos reales; datos locales (cultivo, fechas, prioridades) ilustrativos.'
            => 'Example plots placed on real fields; local data (crop, dates, priorities) are illustrative.',
        'Polígonos de regiones y sectores aproximados (dibujados a mano): reemplazar por límites oficiales de la ONE.'
            => 'Region and sector outlines are approximate (hand-drawn): to be replaced by official ONE boundaries.',
        'Parcelas de ejemplo sobre campos reales; zonas de restricción estimadas con datos satelitales. Verifique en el terreno.'
            => 'Example plots on real fields; restriction zones estimated from satellite data. Check on the ground.',
        // Prototipos
        'Puente río Mao' => 'Mao River bridge',
        'Canal río Amina' => 'Amina River canal',
        'Canal de riego Jaibón' => 'Jaibón irrigation canal',
        // Errores
        'Información insuficiente: la base de datos no está disponible.' => 'Insufficient information: the database is not available.',
        'Parcela no encontrada.' => 'Plot not found.',
        'Parámetro id no válido.' => 'Invalid id parameter.',
        'Región no válida.' => 'Invalid region.',
        // api/pronostico y api/nasa (POWER)
        'Esperar la siembra si se pronostican más de 50 mm en 3 días y más del 60 % de los miembros del conjunto GEFS lo prevén.' => 'Wait to plant if more than 50 mm in 3 days is forecast and more than 60 % of the GEFS ensemble members expect it.',
        'NOAA / NCEP (no es un producto de la NASA)' => 'NOAA / NCEP (not a NASA product)',
        'NOAA GFS/GEFS vía Open-Meteo' => 'NOAA GFS/GEFS via Open-Meteo',
        'Umbrales propuestos; calibrar con el equipo y el técnico.' => 'Proposed thresholds; to be calibrated with the team and the technician.',
        'Anomalía de humedad de raíz (media 7 días menos media del mes de referencia)' => 'Root-zone moisture anomaly (7-day mean minus the reference month mean)',
        'Evaporación del suelo (evapotranspiración, componente suelo)' => 'Soil evaporation (evapotranspiration, soil component)',
        'Flujo de energía de evapotranspiración (POWER lo da en MJ/m²/día, no en mm)' => 'Evapotranspiration energy flux (POWER gives it in MJ/m²/day, not mm)',
        'Humedad de raíz, media de 7 días' => 'Root-zone moisture, 7-day mean',
        'Humedad del suelo, perfil completo' => 'Soil moisture, full profile',
        'Humedad del suelo, zona de raíces' => 'Soil moisture, root zone',
        'Humedad del suelo superficial (0-5 cm)' => 'Surface soil moisture (0-5 cm)',
        'Lluvia acumulada 30 días (POWER/MERRA-2, no IMERG)' => '30-day accumulated rainfall (POWER/MERRA-2, not IMERG)',
        'Lluvia acumulada 7 días (POWER/MERRA-2, no IMERG)' => '7-day accumulated rainfall (POWER/MERRA-2, not IMERG)',
        'Lluvia corregida (POWER/MERRA-2)' => 'Corrected rainfall (POWER/MERRA-2)',
        'MJ/m²/día' => 'MJ/m²/day',
        'NASA POWER (comunidad AG), reanálisis MERRA-2/GEOS de NASA GMAO' => 'NASA POWER (AG community), NASA GMAO MERRA-2/GEOS reanalysis',
        'Radiación solar en superficie (cielo real)' => 'Surface solar radiation (all-sky)',
        'Referencia de un solo año (el último disponible), no una climatología de 30 años.' => 'Single-year reference (the latest available), not a 30-year climatology.',
        'Temperatura máxima a 2 m' => 'Maximum temperature at 2 m',
        'Temperatura del aire a 2 m (media)' => 'Air temperature at 2 m (mean)',
        'fracción 0-1' => 'fraction 0-1',
        'mm/día' => 'mm/day',
        // Reglas de rotación
        'Estado saturado o encharcamiento recurrente (fuera del ciclo de arroz)' => 'Saturated state or recurrent waterlogging (outside the rice cycle)',
        'Arroz 2 o más ciclos seguidos y estado óptimo o húmedo' => 'Rice for 2 or more cycles in a row and optimal or wet state',
        'Estado óptimo y prioridad ingreso' => 'Optimal state and income priority',
        'Estado seco y prioridad ahorrar agua (o sin riego)' => 'Dry state and water-saving priority (or no irrigation)',
        'Plátano o guineo en zona con encharcamiento recurrente o estado húmedo/saturado' => 'Plantain or banana in an area with recurrent waterlogging or a wet/saturated state',
        'Más de 50 mm en 3 días con probabilidad mayor de 60 %' => 'More than 50 mm in 3 days with a probability above 60 %',
        'Zona de restricción por inundación «restringida» o «no sembrar»' => 'Flood restriction zone «restricted» or «do not plant»',
        'Plátano, guineo y la mayoría de las leguminosas sufren con raíces encharcadas.' => 'Plantain, banana and most legumes suffer with waterlogged roots.',
        'Una leguminosa fija nitrógeno y rompe el ciclo de plagas y enfermedades del arroz.' => 'A legume fixes nitrogen and breaks the pest and disease cycle of rice.',
        'Buen drenaje. (*) El perenne solo si la parcela no es zona baja y no hay restricción.' => 'Good drainage. (*) The perennial only if the plot is not a low-lying area and there is no restriction.',
        'El arroz necesita mucha agua; las leguminosas y raíces de bajo consumo aguantan mejor.' => 'Rice needs a lot of water; legumes and low-water root crops cope better.',
        'Riesgo para la plantación (asfixia de raíces y enfermedades de suelo): revisar drenaje y no ampliar la siembra ahí.' => 'Risk for the plantation (root asphyxia and soil diseases): check drainage and do not expand planting there.',
        'Riesgo de perder la semilla o de arrastre de suelo.' => 'Risk of losing the seed or of soil wash-off.',
        'No se propone plátano ni guineo nuevos; con «no sembrar» se espera a que baje el agua.' => 'No new plantain or banana is proposed; with «do not plant», wait for the water to go down.',
        'Estimación del equipo a partir de literatura agronómica general. A validar con técnicos locales.' => 'Team estimate based on general agronomic literature. To be validated with local technicians.',
        'Propuesta inicial. Validar con técnicos del Ministerio de Agricultura, IDIAF o la asociación de productores.' => 'Initial proposal. Validate with technicians from the Ministry of Agriculture, IDIAF or the producers association.',
    ],
    // Mercado preferido (texto libre de la parcela), entre paréntesis dentro de frases ya traducidas.
    'mercados' => [
        'molinos de Mao' => 'Mao rice mills',
        'molinos de Esperanza' => 'Esperanza rice mills',
        'molinos de la zona' => 'local rice mills',
        'mercado local y exportación' => 'local market and export',
        'exportación (orgánico)' => 'export (organic)',
        'exportación' => 'export',
        'mercado local' => 'local market',
    ],
    // Nombres de las parcelas de ejemplo (sin el prefijo «Parcela de ejemplo N · »).
    'parcelas' => [
        'Platanal al este de Mao' => 'Plantain field east of Mao',
        'Campos de maíz al este de Mao' => 'Corn fields east of Mao',
        'Bananal de Amina' => 'Banana plantation in Amina',
        'Guineal de Amina' => 'Banana field in Amina',
        'Arrozal de Esperanza (parcela mixta)' => 'Rice field in Esperanza (mixed plot)',
        'Bananal de Esperanza' => 'Banana plantation in Esperanza',
        'Platanal de Laguna Salada' => 'Plantain field in Laguna Salada',
        'Platanal de Jaibón' => 'Plantain field in Jaibón',
        'Arrozal de Boca de Mao (parcela mixta)' => 'Rice field in Boca de Mao (mixed plot)',
    ],
];
