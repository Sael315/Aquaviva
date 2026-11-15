<?php
/**
 * GET /api/recomendacion?id=<parcela>&lang=es|en — estado hídrico, recomendación y estrategias (contrato §4).
 * Solo lectura. Los datos locales de la parcela pueden sobrescribirse en la consulta (simulación,
 * no se guarda): cultivo_actual, ciclos, prioridad, prioridades, riego.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';

exigirMetodo('GET');

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    errorJson('Parámetro id no válido.', 400);
}
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';

try {
    $p = Repositorio::parcela((int)$id);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}
if (!$p) {
    errorJson('Parcela no encontrada.', 404);
}

// Simulación «¿y si…?» (no se guarda): solo campos y valores de la lista blanca.
$cultivos = array_keys(RotacionService::config('cultivos'));
if (isset($_GET['cultivo_actual']) && in_array($_GET['cultivo_actual'], $cultivos, true)) {
    $p['cultivo_actual'] = $_GET['cultivo_actual'];
}
if (isset($_GET['ciclos']) && ($c = filter_var($_GET['ciclos'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 20]])) !== false) {
    $p['ciclos_mismo_cultivo'] = $c;
}
if (isset($_GET['prioridad']) && in_array($_GET['prioridad'], ['ingreso', 'suelo', 'agua'], true)) {
    $p['prioridad'] = $_GET['prioridad'];
}
$validas = ['agua', 'ingreso', 'estructura_suelo', 'forraje', 'nitrogeno', 'erosion', 'materia_organica', 'mercado'];
if (isset($_GET['prioridades']) && is_string($_GET['prioridades'])) {
    $p['prioridades'] = array_values(array_intersect(explode(',', $_GET['prioridades']), $validas));
}
if (isset($_GET['riego'])) {
    $p['tiene_riego'] = $_GET['riego'] === '1';
}
$simulado = count(array_intersect(array_keys($_GET), ['cultivo_actual', 'ciclos', 'prioridad', 'prioridades', 'riego'])) > 0;

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$entrada = Repositorio::entradaMotor($p, $hoy);
$escenario = avEscenario();
if ($escenario !== 'actual' && method_exists('RotacionService', 'aplicarEscenario')) {
    $entrada = RotacionService::aplicarEscenario($entrada, $escenario, $idioma);
}
$salida = RotacionService::analizar($entrada, $idioma);
$salida['escenario'] ??= ['clave' => $escenario, 'simulado' => $escenario !== 'actual'];

// Datos locales actuales (para rellenar el formulario «¿Y si…?») y la región (pronóstico y POWER).
$salida['parcela'] = ($salida['parcela'] ?? []) + [
    'region_slug' => $p['region'], 'region_nombre' => $p['region_nombre'], 'sector_nombre' => $p['sector_nombre'],
    'cultivo_actual' => $p['cultivo_actual'], 'ciclos_mismo_cultivo' => $p['ciclos_mismo_cultivo'],
    'prioridad' => $p['prioridad'], 'prioridades' => $p['prioridades'], 'tiene_riego' => $p['tiene_riego'],
    'fecha_siembra' => $p['fecha_siembra'], 'rotacion_actual' => $p['rotacion_actual'], 'geojson' => $p['geojson'],
    'maquinaria' => $p['maquinaria'], 'mercado_preferido' => $p['mercado_preferido'], 'meses_inundacion' => $p['meses_inundacion'] ?? [],
    'es_demo' => $p['es_demo'], 'area_ha' => $p['area_ha'],
];
// Parcela nueva sin datos propios: qué se tomó de la zona (se completa con la actualización diaria de datos NASA)
$salida['datos_zona'] = $entrada['datos_zona'] ?? null;

// Transparencia del sensor: estado, últimas 24 h y cuánto aporta al índice (si entró en el cálculo).
try {
    $sen = SensorEstado::deParcela((int)$id);
} catch (Throwable $ex) {
    $sen = null;
    error_log('[AquaViva] estado del sensor: ' . get_class($ex));
}
if ($sen !== null) {
    // Peso total de los indicadores (sin tope) para repartir el índice: aporte = 100 · peso · subíndice / Σpesos
    $porClave = [];
    $sumaPesos = 0.0;
    foreach ($salida['estado_hidrico']['indicadores'] ?? [] as $x) {
        $porClave[$x['clave'] ?? ''] = $x;
        $sumaPesos += (float)($x['peso'] ?? 0);
    }
    $ind = $porClave['sensor_nivel'] ?? null;
    $aire = $porClave['aire'] ?? null;
    $usado = $ind !== null && (float)$ind['peso'] > 0 && $sumaPesos > 0 && empty($ind['simulado']);
    $ap = fn($i) => $i ? round(100 * (float)$i['peso'] * (float)$i['subindice'] / $sumaPesos, 1) : 0.0;
    $sen['en_calculo'] = $usado;
    $sen['peso_efectivo_pct'] = $usado ? round(100 * ((float)$ind['peso'] + (float)($aire['peso'] ?? 0)) / $sumaPesos, 1) : 0.0;
    $sen['aporte_nivel'] = $usado ? $ap($ind) : 0.0;
    $sen['aporte_aire'] = $usado ? $ap($aire) : 0.0;
    $sen['aporte_puntos'] = round($sen['aporte_nivel'] + $sen['aporte_aire'], 1);
    $sen['valor_en_calculo'] = $usado ? $ind['valor'] : null;
    $sen['aire_en_calculo'] = $aire['valor'] ?? null;
    // Índice sin el sensor (mismos datos, sin nivel ni aire), para comparar
    if ($usado && !$simulado) {
        $sinSensor = $entrada;
        $sinSensor['sensor'] = null;
        $sen['indice_sin_sensor'] = RotacionService::analizar($sinSensor, $idioma)['estado_hidrico']['indice'] ?? null;
    }
    $salida['sensor'] = $sen;
}

responderJson(['ok' => true, 'generado_en' => ahoraIso(), 'simulacion' => $simulado] + $salida);
