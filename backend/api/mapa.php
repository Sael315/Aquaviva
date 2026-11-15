<?php
/**
 * GET /api/mapa?lang=es|en — GeoJSON para el mapa: regiones, sectores (polígonos aproximados),
 * parcelas con estado hídrico, cultivo, recomendación y restricción, y prototipos.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';

exigirMetodo('GET');
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');

$fc = fn(array $f) => ['type' => 'FeatureCollection', 'features' => $f];
$geo = fn($g) => is_string($g) ? json_decode($g, true) : $g;
try {
    $db = pdo();
    $regiones = array_map(fn($r) => ['type' => 'Feature', 'geometry' => $geo($r['geojson']),
        'properties' => ['slug' => $r['slug'], 'nombre' => $r['nombre'], 'aproximado' => (bool)$r['aproximado']]],
        $db->query('select slug, nombre, geojson, aproximado from public.regiones order by id')->fetchAll());
    $sectores = array_map(fn($r) => ['type' => 'Feature', 'geometry' => $geo($r['geojson']),
        'properties' => ['slug' => $r['slug'], 'nombre' => $r['nombre'], 'region' => $r['region'], 'aproximado' => (bool)$r['aproximado']]],
        $db->query('select s.slug, s.nombre, s.geojson, s.aproximado, r.slug as region from public.sectores s join public.regiones r on r.id = s.region_id order by s.id')->fetchAll());
    $parcelas = [];
    foreach (Repositorio::resumenes($idioma, $hoy, avEscenario()) as $p) {
        $g = $p['geojson'];
        unset($p['geojson']);
        $parcelas[] = ['type' => 'Feature', 'geometry' => $g, 'properties' => $p];
    }
    $prototipos = array_map(fn($r) => (fn($e) => ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float)$r['lon'], (float)$r['lat']]],
        'properties' => ['codigo' => $r['codigo'], 'nombre' => $r['nombre'], 'activo' => (bool)$r['activo'], 'ultima_conexion' => $r['ultima_conexion'],
            'parcela_id' => $r['parcela_id'] !== null ? (int)$r['parcela_id'] : null,
            'ubicacion_verificada' => (bool)$r['ubicacion_verificada'], 'calibracion_tipo' => $r['calibracion_tipo'],
            // Nivel que usa el motor (calibración real o provisional automática; sin eco = 0)
            'nivel_agua_cm' => $e['nivel_usado_cm'] ?? null,
            'en_linea' => $e !== null && $e['estado'] !== 'sin_conexion',
            'umbral_desborde_cm' => (float)$r['umbral_desborde_cm']]])($r['activo'] ? SensorEstado::deProto($db, $r) : null),
        $db->query('select p.id, p.codigo, p.nombre, p.parcela_id, p.activo, p.ultima_conexion, p.ubicacion_verificada, p.calibracion_tipo, p.altura_montaje_cm, p.lat, p.lon, p.umbral_desborde_cm, v.nivel_agua_cm
                      from public.prototipos p left join public.v_ultima_lectura v on v.prototipo_id = p.id where p.lat is not null order by p.codigo')->fetchAll());
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}

responderJson([
    'ok' => true, 'generado_en' => ahoraIso(), 'escenario' => ['clave' => avEscenario(), 'simulado' => avEscenario() !== 'actual'],
    'regiones' => $fc($regiones), 'sectores' => $fc($sectores), 'parcelas' => $fc($parcelas), 'prototipos' => $fc($prototipos),
    'avisos' => ['Polígonos de regiones y sectores aproximados (dibujados a mano): reemplazar por límites oficiales de la ONE.',
                 'Parcelas de ejemplo sobre campos reales; zonas de restricción estimadas con datos satelitales. Verifique en el terreno.'],
]);
