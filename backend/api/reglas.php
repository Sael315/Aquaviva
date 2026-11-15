<?php
/**
 * GET /api/reglas?lang=es|en — reglas del motor leídas de los archivos de configuración (fuente única):
 * pesos del índice, umbrales, reglas de rotación, tabla de cultivos y etapas. Solo lectura.
 */
declare(strict_types=1);

exigirMetodo('GET');
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$reglas = require AV_RAIZ . '/backend/config/reglas.php';
require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
// Cultivos de base + los agregados por el equipo (con «sin fuente» / «valor por defecto» marcados)
$cultivos = RotacionService::config('cultivos');
$etapas = RotacionService::config('etapas');
$en = $idioma === 'en';

responderJson([
    'ok' => true,
    'idioma' => $idioma,
    'pesos' => $reglas['pesos'] ?? [],
    'umbrales_estado' => $reglas['estados'] ?? [],
    'cobertura_minima' => $reglas['cobertura_minima'] ?? null,
    'confianza' => $reglas['confianza'] ?? [],
    'espera' => $reglas['espera'] ?? [],
    'restringida_permitidos' => $reglas['restringida_permitidos'] ?? [],
    'prioridades' => $reglas['prioridades'] ?? [],
    'puntaje_candidato' => $reglas['puntaje'] ?? [],
    'reglas_rotacion' => $reglas['reglas_rotacion'] ?? [],
    'calendario' => $reglas['calendario'] ?? [],
    'restriccion' => $reglas['restriccion'] ?? [],
    'cultivos' => $cultivos,
    'etapas' => $etapas['cultivos'] ?? $etapas,
    'aviso' => $en
        ? 'Initial proposal. To be validated with technicians from the Ministry of Agriculture, IDIAF or the producers association.'
        : 'Propuesta inicial. Validar con técnicos del Ministerio de Agricultura, IDIAF o la asociación de productores.',
    'que_no_reemplaza' => $en
        ? ['A soil laboratory analysis (nutrients, pH, organic matter, texture).', 'The visit and judgement of an agronomist or extension technician.',
           'Official warnings from INDOMET, COE or Civil Defense.', 'Field measurement of the water level where there is no prototype.']
        : ['Un análisis de suelo de laboratorio (nutrientes, pH, materia orgánica, textura).', 'La visita y el criterio de un agrónomo o técnico.',
           'Los avisos oficiales de INDOMET, COE o Defensa Civil.', 'La medición en el campo del nivel de agua en lugares sin prototipo.'],
]);
