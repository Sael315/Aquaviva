<?php
/**
 * GET /api/ia?id=<parcela>&lang=es|en[&escenario=] — análisis redactado por Gemini (o plantilla sin IA).
 * Se pide aparte de api/recomendacion para que la ficha cargue rápido. Solo datos guardados:
 * con escenario simulado devuelve la plantilla (no se gasta cuota ni se guarda en caché).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/services/GeminiService.php';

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

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$entrada = Repositorio::entradaMotor($p, $hoy);
$escenario = avEscenario();
if ($escenario !== 'actual' && method_exists('RotacionService', 'aplicarEscenario')) {
    $entrada = RotacionService::aplicarEscenario($entrada, $escenario, $idioma);
}
$a = RotacionService::analizar($entrada, $idioma);
$a['parcela'] = ($a['parcela'] ?? []) + ['nombre' => $p['nombre'], 'cultivo_actual' => $p['cultivo_actual'], 'region_nombre' => $p['region_nombre'], 'es_demo' => $p['es_demo']];

$r = GeminiService::analizar((int)$id, $a, $idioma, $escenario === 'actual');
$etiqueta = $r['fuente'] === 'ia'
    ? ($idioma === 'en' ? 'Analysis written with AI (Gemini) from the data shown. Review it with a technician.'
                        : 'Análisis redactado con IA (Gemini) a partir de los datos mostrados. Revísalo con un técnico.')
    : ($idioma === 'en' ? 'Template text without AI, from the rule engine.' : 'Texto de plantilla sin IA, a partir del motor de reglas.');

responderJson(['ok' => true, 'escenario' => $escenario, 'etiqueta' => $etiqueta] + $r);
