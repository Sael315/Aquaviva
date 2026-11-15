<?php
/**
 * GET /api/parcelas?lang=es|en — resumen de todas las parcelas (panel): estado hídrico, recomendación,
 * restricción, prototipos y frescura de cada fuente. Resúmenes en caché 1 h (tabla recomendaciones).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';

exigirMetodo('GET');
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');

try {
    $parcelas = Repositorio::resumenes($idioma, $hoy, avEscenario());
    foreach ($parcelas as &$x) {
        unset($x['geojson']);
    }
    unset($x);
    $db = pdo();
    $prototipos = $db->query(
        "select p.id, p.codigo, p.nombre, p.activo, p.ultima_conexion, p.ubicacion_verificada, p.calibracion_tipo, p.altura_montaje_cm, p.parcela_id, s.slug as sector,
                v.nivel_agua_cm, p.umbral_desborde_cm, v.ts, v.fuente
           from public.prototipos p left join public.sectores s on s.id = p.sector_id
           left join public.v_ultima_lectura v on v.prototipo_id = p.id order by p.codigo"
    )->fetchAll();
    $minSin = (int)env('MINUTOS_SIN_CONEXION', '5');
    foreach ($prototipos as &$pr) {
        $pr['activo'] = (bool)$pr['activo'];
        $pr['ubicacion_verificada'] = (bool)$pr['ubicacion_verificada'];
        $pr['estado_sensor'] = $pr['activo'] ? SensorEstado::deProto($db, $pr) : null;
        $pr['serie_24h'] = $pr['activo'] ? SensorEstado::serie24h($db, $pr) : [];
        // Nivel = el que usa el motor (calibración real o provisional automática; sin eco = 0)
        $pr['nivel_agua_cm'] = $pr['estado_sensor']['nivel_usado_cm'] ?? null;
        $pr['calibracion'] = $pr['estado_sensor']['calibracion']['modo'] ?? null;
        unset($pr['id']);
        $pr['en_linea'] = $pr['ultima_conexion'] !== null && strtotime((string)$pr['ultima_conexion']) > time() - $minSin * 60;
    }
    unset($pr);
    $frescura = $db->query(
        "select producto, max(fecha_dato) as ultimo_dato, max(obtenido_en) as obtenido_en, count(*) as filas
           from public.datos_nasa group by producto order by producto"
    )->fetchAll();
    $pron = $db->query("select modelo, max(obtenido_en) as obtenido_en, max(fecha_objetivo) as hasta from public.pronostico group by modelo")->fetchAll();
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}

$regiones = [];
foreach ($parcelas as $p) {
    $r = &$regiones[$p['region']];
    $r['slug'] = $p['region'];
    $r['nombre'] = $p['region_nombre'];
    $r['parcelas'] = ($r['parcelas'] ?? 0) + 1;
    $r['por_estado'][$p['estado']] = ($r['por_estado'][$p['estado']] ?? 0) + 1;
    unset($r);
}

responderJson([
    'ok' => true, 'generado_en' => ahoraIso(), 'escenario' => ['clave' => avEscenario(), 'simulado' => avEscenario() !== 'actual'], 'idioma' => $idioma,
    'regiones' => array_values($regiones),
    'parcelas' => $parcelas,
    'prototipos' => $prototipos,
    'frescura' => ['nasa' => $frescura, 'pronostico' => $pron],
    'aviso' => 'Parcelas de ejemplo ubicadas sobre campos reales; datos locales (cultivo, fechas, prioridades) ilustrativos.',
]);
