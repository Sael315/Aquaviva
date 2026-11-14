<?php
declare(strict_types=1);

/**
 * Etapas por cultivo (insumo de 7B.4, calendario de siembra, y de las estrategias).
 *
 * Cada etapa: clave, dias_inicio, dias_fin, sensibilidad_exceso, sensibilidad_deficit (0-1).
 * Las duraciones salen de fracciones del ciclo_dias de cultivos.php, de modo que la última
 * etapa termina EXACTAMENTE en ciclo_dias y no hay huecos.
 * Perennes (plátano, guineo): se usa un ciclo productivo representativo (aprox. un año por
 * cosecha), NO la vida de la plantación.
 *
 * VALIDEZ: fracciones y sensibilidades son valores iniciales del equipo, sin cita verificada.
 */
$cultivos = require __DIR__ . '/cultivos.php';
$fuente = 'Estimación del equipo a partir de literatura agronómica general. A validar con técnicos locales.';

// [clave, fracción acumulada del ciclo donde termina, sens. exceso, sens. déficit]
$plantillas = [
    'arroz'      => [['establecimiento', .17, .3, .6], ['crecimiento', .50, .2, .6], ['floracion_llenado', .83, .3, .9], ['cosecha', 1, .6, .2]],
    'platano'    => [['establecimiento', .20, .8, .5], ['crecimiento', .55, .7, .6], ['floracion_llenado', .85, .8, .8], ['cosecha', 1, .6, .3]],
    'guineo'     => [['establecimiento', .20, .8, .5], ['crecimiento', .55, .7, .6], ['floracion_llenado', .85, .8, .8], ['cosecha', 1, .6, .3]],
    'habichuela' => [['establecimiento', .20, .9, .5], ['crecimiento', .45, .7, .5], ['floracion_llenado', .75, .8, .9], ['cosecha', 1, .7, .2]],
    'caupi'      => [['establecimiento', .20, .8, .4], ['crecimiento', .45, .6, .4], ['floracion_llenado', .75, .7, .7], ['cosecha', 1, .6, .2]],
    'gandul'     => [['establecimiento', .15, .8, .4], ['crecimiento', .45, .6, .3], ['floracion_llenado', .75, .7, .6], ['cosecha', 1, .5, .2]],
    'maiz'       => [['establecimiento', .15, .8, .6], ['crecimiento', .45, .6, .6], ['floracion_llenado', .75, .7, .9], ['cosecha', 1, .6, .2]],
    'yuca'       => [['establecimiento', .15, .9, .6], ['crecimiento', .60, .7, .3], ['floracion_llenado', .85, .6, .3], ['cosecha', 1, .5, .2]],
    'batata'     => [['establecimiento', .15, .8, .6], ['crecimiento', .50, .7, .4], ['floracion_llenado', .85, .8, .5], ['cosecha', 1, .7, .2]],
    'mucuna'     => [['establecimiento', .15, .7, .5], ['crecimiento', .50, .5, .3], ['floracion_llenado', .85, .5, .3], ['cosecha', 1, .3, .1]],
    'barbecho'   => [['establecimiento', .20, .5, .5], ['crecimiento', .60, .3, .2], ['floracion_llenado', .85, .3, .2], ['cosecha', 1, .2, .1]],
];

$salida = [
    'nombres' => [
        'establecimiento'   => ['es' => 'Establecimiento', 'en' => 'Establishment'],
        'crecimiento'       => ['es' => 'Crecimiento', 'en' => 'Growth'],
        'floracion_llenado' => ['es' => 'Floración / llenado', 'en' => 'Flowering / filling'],
        'cosecha'           => ['es' => 'Cosecha', 'en' => 'Harvest'],
    ],
    'cultivos' => [],
];
foreach ($plantillas as $slug => $filas) {
    $ciclo = (int) $cultivos[$slug]['ciclo_dias'];
    $inicio = 1;
    $etapas = [];
    $n = count($filas);
    foreach ($filas as $i => $fila) {
        [$clave, $frac, $ex, $de] = $fila;
        $fin = ($i === $n - 1) ? $ciclo : max($inicio, (int) round($ciclo * $frac));
        $etapas[] = [
            'clave' => $clave, 'dias_inicio' => $inicio, 'dias_fin' => $fin,
            'sensibilidad_exceso' => $ex, 'sensibilidad_deficit' => $de, 'fuente' => $fuente,
        ];
        $inicio = $fin + 1;
    }
    $salida['cultivos'][$slug] = [
        'ciclo_dias' => $ciclo,
        'ciclo_representativo' => (bool) $cultivos[$slug]['perenne'],
        'etapas' => $etapas,
    ];
}
return $salida;
