<?php
declare(strict_types=1);

/**
 * Plantilla del plan de preparación ante exceso de agua (7B.1). El motor de reglas elige qué acciones
 * entran (según estado hídrico, cultivo, etapa, pronóstico y restricción); Gemini (Fase 7) las ordena,
 * personaliza y explica. Todo son medidas generales a validar con el técnico.
 *
 * Regla de redacción: NINGUNA acción manda a entrar al agua, a canales, ríos o terrenos inundados.
 * Placeholders: {estado}, {etapa}, {cultivo}, {fecha}.
 */
return [
    'niveles' => [
        'normal'     => ['icono' => 'circle-check',  'es' => 'Normal: sin señales de exceso de agua', 'en' => 'Normal: no signs of excess water'],
        'atencion'   => ['icono' => 'triangle-alert', 'es' => 'Atención: vigile el agua en la parcela', 'en' => 'Watch: keep an eye on the water on the plot'],
        'prepararse' => ['icono' => 'siren',          'es' => 'Prepararse: hay riesgo de exceso de agua', 'en' => 'Get ready: there is a risk of excess water'],
    ],
    'reglas_fijas' => [
        'es' => [
            'Nunca entre al agua, a canales, ríos ni a terrenos inundados para salvar cultivos, equipo o animales.',
            'Esto no es un aviso oficial. Siga siempre los avisos de INDOMET y del COE.',
            'Si hay peligro para personas, llame de inmediato al COE o a Defensa Civil.',
        ],
        'en' => [
            'Never go into the water, canals, rivers or flooded land to save crops, equipment or animals.',
            'This is not an official warning. Always follow the INDOMET and COE alerts.',
            'If people are in danger, call the COE or Civil Defense right away.',
        ],
    ],
    'aviso' => ['es' => 'Medidas generales a validar con el técnico.', 'en' => 'General measures to validate with the technician.'],
    'motivos' => [
        'es' => [
            'estado' => 'El estado hídrico de la parcela es {estado}.',
            'recurrente' => 'El radar detectó agua recurrente fuera del ciclo de arroz.',
            'restriccion' => 'La parcela está en zona de {nivel} por inundación y hay agua reciente.',
            'pronostico' => 'Se pronostica lluvia fuerte en los próximos días.',
            'sensor' => 'El sensor de la parcela marca agua por encima del umbral de desborde.',
            'subida' => 'El nivel de agua del sensor sube rápido ({v} cm por hora).',
        ],
        'en' => [
            'estado' => 'The water state of the plot is {estado}.',
            'recurrente' => 'The radar detected recurrent water outside the rice cycle.',
            'restriccion' => 'The plot is in a {nivel} flood zone and there is recent water.',
            'pronostico' => 'Heavy rain is forecast for the coming days.',
            'sensor' => 'The plot sensor shows water above the overflow threshold.',
            'subida' => 'The sensor water level is rising fast ({v} cm per hour).',
        ],
    ],
    'resiembra' => [
        'es' => ['con_fecha' => ' Fecha sugerida por el calendario: hacia el {fecha}.', 'sin_fecha' => ' Tome la fecha del calendario de siembra cuando baje el agua.'],
        'en' => ['con_fecha' => ' Date suggested by the calendar: around {fecha}.', 'sin_fecha' => ' Take the date from the planting calendar once the water goes down.'],
    ],
    // Acciones. 'fase': antes|durante|despues. La condición para incluirlas se evalúa en RotacionService::planPreparacion por 'id'.
    'acciones' => [
        ['id' => 'a_drenajes', 'fase' => 'antes', 'prioridad' => 1,
         'es' => ['Limpiar los drenajes y canales de la finca, desde la orilla y con el terreno seco.', 'Con el estado {estado}, un drenaje limpio ayuda a que el agua salga más rápido.'],
         'en' => ['Clear the farm drains and canals, from the bank and while the ground is dry.', 'With a {estado} water state, a clean drain helps water leave faster.']],
        ['id' => 'a_cosecha', 'fase' => 'antes', 'prioridad' => 1,
         'es' => ['Adelantar la cosecha si el cultivo ya está maduro.', 'El cultivo está en la etapa de {etapa} y el agua puede perder la cosecha.'],
         'en' => ['Bring the harvest forward if the crop is already mature.', 'The crop is in the {etapa} stage and water can ruin the harvest.']],
        ['id' => 'a_posponer', 'fase' => 'antes', 'prioridad' => 1,
         'es' => ['Posponer la siembra hasta que pase la lluvia fuerte y baje el agua.', 'La semilla se pierde o el suelo se arrastra si llueve fuerte justo después de sembrar.'],
         'en' => ['Postpone planting until the heavy rain passes and the water goes down.', 'Seed is lost or soil washed away if heavy rain falls right after planting.']],
        ['id' => 'a_perenne_drenaje', 'fase' => 'antes', 'prioridad' => 1,
         'es' => ['Revisar el drenaje de la plantación de {cultivo} y los camellones; no ampliar la siembra en las partes bajas.', 'Las raíces de {cultivo} sufren si el agua se queda encharcada.'],
         'en' => ['Check the drainage of the {cultivo} plantation and the raised beds; do not expand planting in the low parts.', '{cultivo} roots suffer if water stays pooled.']],
        ['id' => 'a_zona_baja', 'fase' => 'antes', 'prioridad' => 2,
         'es' => ['Identificar las partes más bajas del lote, porque ahí el agua llega primero y tarda más en salir.', 'La parcela está en zona baja.'],
         'en' => ['Identify the lowest parts of the plot, because water arrives first there and takes longer to leave.', 'The plot is in a low-lying area.']],
        ['id' => 'a_insumos', 'fase' => 'antes', 'prioridad' => 2,
         'es' => ['Mover semillas, fertilizantes y agroquímicos a una zona alta y cubierta.', 'Así no se pierden y no contaminan el agua.'],
         'en' => ['Move seeds, fertilizers and agrochemicals to a high, covered place.', 'This keeps them from being lost and from polluting the water.']],
        ['id' => 'a_fotos', 'fase' => 'antes', 'prioridad' => 2,
         'es' => ['Tomar fotos del estado actual del cultivo y del terreno.', 'Sirven como respaldo para el seguro o el crédito agrícola.'],
         'en' => ['Take photos of the current state of the crop and the land.', 'They serve as proof for crop insurance or agricultural credit.']],
        ['id' => 'a_animales_equipo', 'fase' => 'antes', 'prioridad' => 3,
         'es' => ['Mover animales y equipo a un lugar alto antes de que suba el agua.', 'Evita perderlos y evita tener que ir por ellos cuando ya haya agua.'],
         'en' => ['Move animals and equipment to high ground before the water rises.', 'It avoids losing them and avoids having to go for them once water is there.']],
        ['id' => 'd_no_entrar', 'fase' => 'durante', 'prioridad' => 1,
         'es' => ['No entrar en canales, ríos ni terrenos inundados, ni para cruzarlos.', 'La corriente y la profundidad no se ven y ponen en riesgo la vida.'],
         'en' => ['Do not enter canals, rivers or flooded land, not even to cross them.', 'Current and depth cannot be seen and put lives at risk.']],
        ['id' => 'd_avisos', 'fase' => 'durante', 'prioridad' => 1,
         'es' => ['Seguir los avisos de INDOMET y del COE.', 'Son las fuentes oficiales; esta herramienta solo apoya.'],
         'en' => ['Follow the INDOMET and COE alerts.', 'They are the official sources; this tool only supports.']],
        ['id' => 'd_peligro', 'fase' => 'durante', 'prioridad' => 1,
         'es' => ['Si hay peligro para personas, llamar al COE o a Defensa Civil.', 'Las personas van primero; los cultivos se pueden replantar.'],
         'en' => ['If people are in danger, call the COE or Civil Defense.', 'People come first; crops can be replanted.']],
        ['id' => 'd_sensor', 'fase' => 'durante', 'prioridad' => 2,
         'es' => ['Registrar el nivel del sensor desde la app, sin ir al lugar.', 'Permite seguir el agua a distancia y sin riesgo.'],
         'en' => ['Record the sensor level from the app, without going to the site.', 'It lets you follow the water from a distance and without risk.']],
        ['id' => 'p_esperar', 'fase' => 'despues', 'prioridad' => 1,
         'es' => ['Esperar a que baje el agua; no volver a entrar al lote hasta que las autoridades o el técnico confirmen que es seguro.', 'El terreno puede tener huecos, corrientes o animales que no se ven.'],
         'en' => ['Wait for the water to go down; do not go back into the plot until the authorities or the technician confirm it is safe.', 'The ground may have holes, currents or animals that cannot be seen.']],
        ['id' => 'p_compactacion', 'fase' => 'despues', 'prioridad' => 2,
         'es' => ['Revisar si el suelo quedó compactado o con sedimentos antes de volver a sembrar.', 'El agua puede dejar el suelo apelmazado o cubierto de lodo.'],
         'en' => ['Check whether the soil is compacted or covered with sediment before planting again.', 'Water can leave soil packed or covered with mud.']],
        ['id' => 'p_danos', 'fase' => 'despues', 'prioridad' => 2,
         'es' => ['Evaluar los daños y compararlos con las fotos de antes.', 'Ayuda al reclamo del seguro o del crédito y a decidir si se resiembra.'],
         'en' => ['Assess the damage and compare it with the earlier photos.', 'It helps the insurance or credit claim and the decision to replant.']],
        ['id' => 'p_resiembra', 'fase' => 'despues', 'prioridad' => 1,
         'es' => ['Sugerir una resiembra con {cultivo}, un cultivo de ciclo corto o tolerante al agua.', 'Recupera la campaña con poco riesgo.'],
         'en' => ['Suggest replanting with {cultivo}, a short-cycle or water-tolerant crop.', 'It recovers the season at low risk.']],
        ['id' => 'p_perenne_revisar', 'fase' => 'despues', 'prioridad' => 1,
         'es' => ['Revisar las raíces y señales de enfermedad en la plantación de {cultivo}; decidir con técnicos si hace falta drenaje adicional o renovar.', 'El agua acumulada asfixia las raíces y favorece enfermedades del suelo.'],
         'en' => ['Check the roots and disease signs in the {cultivo} plantation; decide with technicians whether extra drainage or renewal is needed.', 'Pooled water suffocates roots and favors soil diseases.']],
    ],
];
