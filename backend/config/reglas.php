<?php
declare(strict_types=1);

/**
 * Pesos, umbrales y reglas de rotación del motor (docs/PROMPT 7.1 y 7.2).
 * TODO lo numérico de este archivo es «propuesta inicial, calibrar». Nada fue calibrado con
 * datos de campo. Las reglas de rotación son una tabla editable.
 */
$estimacion = 'Estimación del equipo a partir de literatura agronómica general. A validar con técnicos locales.';
$aviso = 'Propuesta inicial. Validar con técnicos del Ministerio de Agricultura, IDIAF o la asociación de productores.';

return [
    'aviso' => $aviso,
    'ciclos_estrategia' => 3, // ciclos que se simulan en cada estrategia

    // Pesos del índice hídrico (suman 1.00). Propuesta inicial, calibrar.
    'pesos' => [
        'dswx_persistencia' => 0.30,
        'sensor'            => 0.20,
        'lluvia'            => 0.15,
        'gwetroot'          => 0.15,
        'zona_baja'         => 0.10,
        'pronostico'        => 0.10,
        // Temperatura y humedad del aire del sensor (junto a NASA POWER T2M_MAX). Peso bajo: indicador indirecto.
        'aire'              => 0.05,
    ],

    // Sensor del prototipo (decisión del equipo, 2026-11-15): se usa también con «calibración provisional automática».
    'sensor_prototipo' => [
        'mediana_n' => 5,              // nivel = mediana de las últimas 5 lecturas (≤ 2 h); sin eco = nivel 0
        'ventana_subida_min' => 30,    // velocidad de subida: distancia ahora vs. hace ~30 min
        'subida_rapida_cm_h' => 10,    // ≥ 10 cm/h → subida rápida → se activa el plan de preparación
        'subida_min_lecturas' => 3,    // la subida solo se calcula con ≥ 3 lecturas con eco ahora y ≥ 3 hace ~30 min (evita picos de una lectura suelta)
        'provisional_cuenta_confianza' => false, // la calibración provisional no sube la confianza
    ],
    // Aire (sensor): subíndice de humedad 0-1 = 0.7·HR + 0.3·frescor. HR 40 % → 0, 90 % → 1; 35 °C → 0, 20 °C → 1.
    'aire' => ['hr_seca' => 40, 'hr_humeda' => 90, 't_caliente' => 35, 't_fresca' => 20, 'peso_hr' => 0.7],

    // Límite superior (exclusivo) de cada estado sobre el índice 0-100. Propuesta inicial, calibrar.
    'estados' => ['seco' => 25, 'optimo' => 55, 'humedo' => 75], // >= 75: saturado
    'cobertura_minima' => 0.5,       // por debajo: «insuficiente»
    'confianza' => [
        'alta_cobertura' => 0.8, 'media_cobertura' => 0.6,
        'frescura_dias' => 14,       // datos dinámicos de menos de 14 días para confianza alta
    ],

    // Normalización de cada indicador a un subíndice 0-1. Propuesta inicial, calibrar.
    'dswx' => [
        'pasadas' => 6, 'pct_agua_min' => 10.0, 'min_pasadas_validas' => 3,
        'recurrente_min' => 4,       // pasadas con agua (de 6) para hablar de encharcamiento recurrente
    ],
    'lluvia' => [
        'ref_7d_mm' => 100.0, 'ref_30d_mm' => 300.0, // sin «normal», 100 % del subíndice con estos mm
        'extrema_7d_mm' => 150.0,                    // lluvia 7 d que confirma exceso en ciclo de arroz
    ],
    'zona_baja' => ['percentil_ref' => 70.0, 'umbral_bajo' => 30.0],
    'pronostico' => ['ref_7d_mm' => 100.0],
    'espera' => ['mm_3d' => 50.0, 'prob_pct' => 60, 'dias_espera' => 3], // regla 7.2: esperar para sembrar

    // En zona «restringida» o «no sembrar» solo se proponen estos cultivos (7B.3): arroz o barbecho con cobertura.
    'restringida_permitidos' => ['arroz', 'barbecho'],

    // Mapa de prioridades del agricultor (las 8 del reto) -> criterio de puntaje.
    'prioridades' => ['agua', 'ingreso', 'estructura_suelo', 'forraje', 'nitrogeno', 'erosion', 'materia_organica', 'mercado'],
    // Prioridad antigua de una sola palabra -> prioridades nuevas.
    'prioridad_antigua' => [
        'suelo' => ['estructura_suelo', 'materia_organica'],
        'ingreso' => ['ingreso'],
        'agua' => ['agua'],
    ],

    // Plátano/guineo: el agua DSWx en estas parcelas es «vegetación inundada» (clase 3), señal incierta bajo dosel denso.
    // Se lee como posible riego por inundación o humedal: su subíndice se multiplica por este factor, la confianza no pasa de «media»
    // y la restricción no sube de «precaución» solo por ella. Propuesta inicial, calibrar.
    'perenne_dswx' => ['factor' => 0.5, 'confianza_max' => 'media'],

    // Pesos del puntaje de un cultivo candidato. Propuesta inicial, calibrar.
    'puntaje' => ['hidrico' => 0.40, 'rotacion' => 0.25, 'prioridades' => 0.25, 'restricciones' => 0.10],

    // Tabla editable de reglas de rotación (7.2). La evaluación está en RotacionService::recomendar
    // por 'id'; la condición escrita aquí es la que se muestra al revisor.
    'reglas_rotacion' => [
        [
            'id' => 'R1_saturado',
            'condicion' => 'Estado saturado o encharcamiento recurrente (fuera del ciclo de arroz)',
            'sugerencia' => ['arroz', 'barbecho'],
            'porque' => 'Plátano, guineo y la mayoría de las leguminosas sufren con raíces encharcadas.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R2_arroz_continuo',
            'condicion' => 'Arroz 2 o más ciclos seguidos y estado óptimo o húmedo',
            'sugerencia' => ['habichuela', 'caupi', 'gandul'],
            'porque' => 'Una leguminosa fija nitrógeno y rompe el ciclo de plagas y enfermedades del arroz.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R3_optimo_ingreso',
            'condicion' => 'Estado óptimo y prioridad ingreso',
            'sugerencia' => ['maiz', 'habichuela', 'platano*', 'guineo*'],
            'porque' => 'Buen drenaje. (*) El perenne solo si la parcela no es zona baja y no hay restricción.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R4_seco_ahorro_agua',
            'condicion' => 'Estado seco y prioridad ahorrar agua (o sin riego)',
            'sugerencia' => ['caupi', 'gandul', 'yuca', 'batata'],
            'porque' => 'El arroz necesita mucha agua; las leguminosas y raíces de bajo consumo aguantan mejor.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R5_perenne_encharcamiento',
            'condicion' => 'Plátano o guineo en zona con encharcamiento recurrente o estado húmedo/saturado',
            'sugerencia' => ['aviso'],
            'porque' => 'Riesgo para la plantación (asfixia de raíces y enfermedades de suelo): revisar drenaje y no ampliar la siembra ahí.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R6_lluvia_fuerte',
            'condicion' => 'Más de 50 mm en 3 días con probabilidad mayor de 60 %',
            'sugerencia' => ['esperar'],
            'porque' => 'Riesgo de perder la semilla o de arrastre de suelo.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
        [
            'id' => 'R7_restriccion',
            'condicion' => 'Zona de restricción por inundación «restringida» o «no sembrar»',
            'sugerencia' => ['sin_perennes'],
            'porque' => 'No se propone plátano ni guineo nuevos; con «no sembrar» se espera a que baje el agua.',
            'fuente_agronomica' => $estimacion, 'aviso' => $aviso,
        ],
    ],


    // Calendario de siembra (7B.4). Propuesta inicial, calibrar.
    'calendario' => [
        'semanas' => 52,
        'exceso_semana_mm' => 50.0,   // lluvia semanal que se toma como exceso
        'deficit_semana_mm' => 10.0,  // lluvia semanal que se toma como insuficiente
        'peso_dswx_mes' => 0.5,       // cuánto suma la frecuencia de agua del mes (fuera del ciclo de arroz) a P(exceso)
        'min_pasadas_mes' => 2,
        'factor_riego_deficit' => 0.3,
        'escala_riesgo' => 6.0,       // riesgo total * escala = fracción que se resta a 100
        'penal_cosecha_ciclonica' => 12, // cosecha en agosto-octubre
        'penal_restriccion' => ['precaucion' => 8, 'restringida' => 25, 'no_sembrar' => 60],
        'niveles' => ['bueno' => 70, 'aceptable' => 50],
        'riesgo_etapa' => ['medio' => 0.06, 'alto' => 0.15],
        'ventana_plan_semanas' => 4,
        'dias_entre_ciclos' => 14,
    ],

    // Restricción por inundación (7B.3). Puntos por señal: propuesta inicial, calibrar.
    'restriccion' => [
        'dswx_persistente' => 0.60, 'dswx_frecuente' => 0.35, 'dswx_algunas' => 0.15,
        'puntos' => ['persistente' => 4, 'frecuente' => 3, 'algunas' => 1, 'zona_baja' => 1, 'baja_y_plana' => 1, 'clima' => 1, 'sensor' => 3, 'sensor_hist' => 2],
        'niveles' => ['precaucion' => 2, 'restringida' => 4, 'no_sembrar' => 6],
        'pendiente_baja_pct' => 3.0,
        'zona_baja_escalada' => 25.0, // con arroz en el historial, solo sube más de «precaucion» si percentil < 25 y lluvia extrema, o sensor sobre el umbral
        'clima_p90_semana_mm' => 50.0, 'clima_min_semanas' => 6,
        'confianza_pasadas' => ['media' => 6, 'alta' => 12],
        'sensor_hist_frac' => 0.5,
        'gap_ciclos_arroz_dias' => 20, // supuesto: ciclos de arroz anteriores seguidos con este hueco
    ],

    // Enlaces a la documentación de cada fuente (comprobados con HTTP 200 el 2026-11-14).
    'enlaces' => [
        'dswx' => 'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1',
        'imerg' => 'https://gpm.nasa.gov/data/imerg',
        'power' => 'https://power.larc.nasa.gov/',
        'nasadem' => 'https://lpdaac.usgs.gov/products/nasadem_hgtv001/',
        'gfs' => 'https://www.ncei.noaa.gov/products/weather-climate-models/global-forecast',
    ],

    // Probabilidad de inundación por parcela / sector / región (ProbabilidadService). PROPUESTA salvo lo calibrado
    // (backend/config/probabilidad_calibracion.json, con n y eventos). Ver docs/METODO_PROBABILIDAD.md.
    'probabilidad' => [
        'ventana_epoca_dias' => 45,      // base = frecuencia del radar en ± 45 días de la fecha (cualquier año)
        'min_pasadas_epoca' => 8,        // con menos pasadas en la época se usa la frecuencia de todo el periodo
        'fuerza_zona' => 6,              // encogimiento hacia la media de la zona: equivale a 6 pasadas
        'p_zona_defecto' => 0.10,        // media de zona si no hay ninguna parcela con historial
        'gfs_lluvia_ref' => 30.0,        // mm en 7 días que no mueven la probabilidad
        'suelo_ref' => 0.55,             // humedad de la zona radicular (POWER GWETROOT) neutra
        'coef' => [                      // en log-odds
            'gefs_miembros' => 2.0,      // fracción de miembros GEFS con > 50 mm en 3 días
            'gfs_lluvia' => 0.5,         // lluvia GFS 7 d relativa a la referencia
            'lluvia_anomalia' => 0.15,   // log(lluvia IMERG 7 d / normal). Historial: 0.6 EMPEORABA la prueba (0.441 vs 0.409); 0.15 ≈ base
            'suelo' => 0.5,              // por unidad de GWETROOT. Historial: 4.0 empeoraba; el ajuste libre da −0.6 (sin señal)
            'sensor' => 2.0,             // por (nivel/umbral − 0.5)
            'reporte' => 0.4,            // por dispositivo distinto que reportó agua (≤ 7 días, ≤ 1 km)
        ],
        'topes' => [                     // [mínimo, máximo] en log-odds
            'pronostico' => [-0.5, 1.5],
            'lluvia_suelo' => [-0.3, 0.5],   // tope COMPARTIDO (correlacionados) y pequeño: el historial no muestra que mejoren
            'sensor_real' => [-0.5, 2.0],
            'sensor_provisional' => [-0.2, 0.6],
            'reportes' => [0.0, 0.7],
        ],
        'min_pasadas_media' => 12,
        'min_pasadas_alta' => 40,
        'bandas' => ['media' => 20, 'alta' => 45],
        'reportes_radio_km' => 1.0,
        'reportes_dias' => 7,
    ],
];
