<?php
/**
 * GET /api/calendario?id=N&cultivos=a,b&lang=es|en&escenario=actual|lluvias|crecida
 * Calendario de siembra de 52 semanas (7B.4) con la climatología semanal de la región alineada
 * a las mismas columnas. Solo lectura.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/services/CalendarioService.php';

exigirMetodo('GET');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    errorJson('Parámetro id no válido.', 400);
}
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$escenario = avEscenario();
if (!in_array($escenario, ['actual', 'lluvias', 'crecida'], true)) {
    $escenario = 'actual';
}
// Configuración fusionada: cultivos de base + los agregados por el equipo (tabla cultivos)
$cultivosCfg = RotacionService::config('cultivos');
$etapas = RotacionService::config('etapas');
$elegibles = array_values(array_filter(array_keys($cultivosCfg), fn($c) => $c !== 'barbecho'));

try {
    $p = Repositorio::parcela((int)$id);
    if (!$p) {
        errorJson('Parcela no encontrada.', 404);
    }
    $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
    $entrada = Repositorio::entradaMotor($p, $hoy);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}
if ($escenario !== 'actual' && method_exists('RotacionService', 'aplicarEscenario')) {
    $entrada = RotacionService::aplicarEscenario($entrada, $escenario, $idioma);
}
if (empty($entrada['climatologia'])) {
    errorJson('Información insuficiente: no hay climatología para la región.', 503);
}

$pedidos = isset($_GET['cultivos']) && is_string($_GET['cultivos'])
    ? array_values(array_intersect(explode(',', $_GET['cultivos']), $elegibles))
    : array_values(array_unique(array_filter([$p['cultivo_actual'], 'arroz', 'habichuela', 'maiz', 'gandul', 'caupi'],
        fn($c) => in_array($c, $elegibles, true))));
$pedidos = array_slice($pedidos ?: ['arroz'], 0, 6);

$tablaEtapas = $etapas['cultivos'] ?? $etapas;
$etapasSel = array_merge($etapas, ['cultivos' => array_intersect_key($tablaEtapas, array_flip($pedidos))]);
$cal = CalendarioService::calcular($entrada['climatologia'], $etapasSel, $entrada, $hoy, $entrada['pronostico16d'] ?? null, $idioma);
$cal['cultivos'] = array_intersect_key($cal['cultivos'] ?? [], array_flip($pedidos));

// Climatología alineada con las 52 semanas de siembra del calendario.
$semanas = [];
foreach ($entrada['climatologia']['semanas'] as $s) {
    $semanas[(int)$s['semana']] = $s;
}
$alineada = [];
$primera = $cal['cultivos'] ? reset($cal['cultivos']) : null;
foreach (($primera['filas'] ?? []) as $f) {
    $w = min(52, (int)(new DateTimeImmutable($f['semana_siembra']))->format('W'));
    $alineada[] = ['semana_siembra' => $f['semana_siembra'], 'semana_del_anio' => $w,
                   'lluvia_p50' => $semanas[$w]['lluvia_p50'] ?? null, 'lluvia_p90' => $semanas[$w]['lluvia_p90'] ?? null];
}

$nombreCultivo = fn(string $c) => $idioma === 'en'
    ? ($cultivosCfg[$c]['nombre_en'] ?? $cultivosCfg[$c]['nombre'] ?? $c)
    : ($cultivosCfg[$c]['nombre'] ?? $c);

responderJson([
    'ok' => true,
    'parcela' => ['id' => (int)$p['id'], 'nombre' => $p['nombre'], 'region' => $p['region'], 'cultivo_actual' => $p['cultivo_actual'],
                  'fecha_siembra' => $p['fecha_siembra'], 'es_demo' => $p['es_demo']],
    'escenario' => ['clave' => $escenario, 'simulado' => $escenario !== 'actual'],
    'cultivos_elegibles' => array_map(fn($c) => ['slug' => $c, 'nombre' => $nombreCultivo($c)], $elegibles),
    'climatologia' => ['fuente' => $entrada['climatologia']['fuente'], 'periodo' => $entrada['climatologia']['periodo'], 'semanas' => $alineada],
    'calendario' => $cal,
]);
