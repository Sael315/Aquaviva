<?php
/**
 * GET /api/nasa?region=<slug>  — NASA POWER regional (solo lectura, público).
 */
declare(strict_types=1);

require_once __DIR__ . '/../utils/http.php';
require_once __DIR__ . '/../services/NasaService.php';

exigirMetodo('GET');

$slug = $_GET['region'] ?? 'mao';
if (!is_string($slug) || ($region = resolverRegion($slug)) === null) {
    errorJson('Región no válida.', 400, ['regiones_validas' => array_keys(AV_REGIONES_RESPALDO)]);
}

responderJson(['ok' => true, 'generado_en' => ahoraIso()] + NasaService::consultar($region));
