<?php
/**
 * POST /api/probar?lang=es|en — «Probar mi parcela» (público, sin login): calcula con datos reales una parcela que el
 * visitante dibujó, SIN guardar nada (ni en la base ni en caché; sin Gemini). La parcela vive solo en su navegador.
 * Cuerpo JSON: {nombre, geojson | punto{lat,lon,radio}, cultivo_actual, previos[], fecha_siembra, tiene_riego,
 *               meses_inundacion[], prioridad, maquinaria, mercado}. No acepta sensor ni escenario.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/services/ParcelaNueva.php';

header('Cache-Control: no-store');
exigirMetodo('POST');
if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') || !avMismoOrigen()) {
    errorJson('Petición no permitida.', 403, ['codigo' => 'origen']);
}
$crudo = file_get_contents('php://input') ?: '';
if (strlen($crudo) > 20000) {
    errorJson('Petición demasiado grande.', 413);
}
$in = json_decode($crudo, true);
if (!is_array($in)) {
    errorJson('JSON no válido.', 400);
}
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
try {
    $v = ParcelaNueva::validar($in, pdo());
    $salida = ParcelaNueva::analizar(ParcelaNueva::fila($v, 0), $idioma);
} catch (GestionError $e) {
    errorJson($e->getMessage(), $e->http, ['campo' => $e->sqlstate]);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}
$salida['prueba'] = true;
responderJson(['ok' => true, 'generado_en' => ahoraIso(), 'simulacion' => false] + $salida);
