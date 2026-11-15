<?php
/**
 * GET /api/parcelas?lang=es|en — resumen de todas las parcelas (panel): estado hídrico, recomendación,
 * restricción, prototipos y frescura de cada fuente. Resúmenes en caché 1 h (tabla recomendaciones).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';
require_once AV_RAIZ . '/backend/services/GfsService.php';

exigirMetodo('GET');

/**
 * Desglose de cada fuente para el Panel: valores actuales que aporta a la app, fecha del dato, cuándo se obtuvo,
 * resolución, frecuencia, enlace y frescura (al día / retraso normal / desactualizado). El historial del radar
 * (DSWX_S1_HIST) se une a la fila del radar.
 */
function fuentesDetalle(PDO $db, array $fr, array $pron, bool $en = false): array
{
    $hoy = new DateTimeImmutable('today');
    $edad = fn($f) => $f ? (int)$hoy->diff(new DateTimeImmutable(substr((string)$f, 0, 10)))->days : null;
    $fresco = function (?int $d, int $ok, int $normal): string {
        return $d === null ? 'desactualizado' : ($d <= $ok ? 'al_dia' : ($d <= $normal ? 'retraso' : 'desactualizado'));
    };
    $by = [];
    foreach ($fr as $f) {
        $by[$f['producto']] = $f;
    }
    $regiones = $db->query('select id, slug, nombre from public.regiones order by id')->fetchAll();
    $val = function (string $prod, string $var, string $campo = 'region_id') use ($db): array {
        $st = $db->prepare("select distinct on ($campo) $campo as k, fecha_dato, valor from public.datos_nasa
                             where producto = :p and variable = :v and $campo is not null order by $campo, fecha_dato desc");
        $st->execute([':p' => $prod, ':v' => $var]);
        return $st->fetchAll();
    };
    $nomReg = array_column($regiones, 'nombre', 'id');
    $nomPar = $db->query('select id, nombre from public.parcelas')->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    // IMERG: lluvia 7 y 30 días por región
    $imerg = [];
    foreach ($regiones as $r) {
        $l = Repositorio::lluviaImerg($r['slug'], $hoy->format('Y-m-d'));
        if ($l) {
            $imerg[] = ['donde' => $r['nombre'], 'valor' => $l['lluvia_7d'] . ' mm (7 d) · ' . ($l['lluvia_30d'] ?? '—') . ' mm (30 d)'];
        }
    }
    $d = $edad($by['IMERG']['ultimo_dato'] ?? null);
    $out[] = ['clave' => 'IMERG', 'nombre' => 'NASA GPM IMERG Late', 'valores' => $imerg, 'ultimo_dato' => $by['IMERG']['ultimo_dato'] ?? null,
              'obtenido_en' => $by['IMERG']['obtenido_en'] ?? null, 'resolucion' => '0.1° (~10 km)', 'frecuencia' => 'diaria (≈ 12-24 h de retraso)',
              'enlace' => 'https://gpm.nasa.gov/data/imerg', 'frescura' => $fresco($d, 2, 5), 'edad_dias' => $d];
    // SMAP + POWER: humedad del suelo por región
    $suelo = [];
    foreach ($val('SMAP', 'soil_moisture_m3m3') as $x) {
        $suelo[] = ['donde' => ($nomReg[$x['k']] ?? '') . ' · SMAP', 'valor' => round((float)$x['valor'], 3) . ' m³/m³ (' . $x['fecha_dato'] . ')'];
    }
    foreach ($val('POWER', 'GWETROOT') as $x) {
        $suelo[] = ['donde' => ($nomReg[$x['k']] ?? '') . ' · POWER', 'valor' => round(100 * (float)$x['valor']) . ' % zona radicular (' . $x['fecha_dato'] . ')'];
    }
    $ult = max((string)($by['SMAP']['ultimo_dato'] ?? ''), (string)($by['POWER']['ultimo_dato'] ?? '')) ?: null;
    $d = $edad($ult);
    $out[] = ['clave' => 'SUELO', 'nombre' => 'NASA SMAP / NASA POWER', 'valores' => $suelo, 'ultimo_dato' => $ult,
              'obtenido_en' => max((string)($by['SMAP']['obtenido_en'] ?? ''), (string)($by['POWER']['obtenido_en'] ?? '')) ?: null,
              'resolucion' => 'SMAP 9 km · POWER 0.5°', 'frecuencia' => 'diaria (SMAP 2-3 d de retraso)',
              'enlace' => 'https://power.larc.nasa.gov/', 'frescura' => $fresco($d, 3, 7), 'edad_dias' => $d];
    // DSWx-S1: % de agua en la última pasada por parcela + historial para la climatología
    $dsw = [];
    foreach ($val('DSWX_S1', 'pct_agua', 'parcela_id') as $x) {
        $dsw[] = ['donde' => $nomPar[$x['k']] ?? ('#' . $x['k']), 'valor' => round((float)$x['valor'], 1) . ' % de agua (' . $x['fecha_dato'] . ')'];
    }
    $h = $by['DSWX_S1_HIST'] ?? null;
    $d = $edad($by['DSWX_S1']['ultimo_dato'] ?? null);
    $out[] = ['clave' => 'DSWX_S1', 'nombre' => 'NASA/JPL OPERA DSWx-S1 (radar)', 'valores' => $dsw, 'ultimo_dato' => $by['DSWX_S1']['ultimo_dato'] ?? null,
              'obtenido_en' => $by['DSWX_S1']['obtenido_en'] ?? null, 'resolucion' => '30 m', 'frecuencia' => 'cada ~6-12 días (pasadas de Sentinel-1)',
              'historial' => $h ? ['desde' => (string)$db->query("select min(fecha_dato) from public.datos_nasa where producto in ('DSWX_S1','DSWX_S1_HIST')")->fetchColumn(),
                                    'pasadas' => (int)$db->query("select count(distinct fecha_dato) from public.datos_nasa where producto in ('DSWX_S1','DSWX_S1_HIST')")->fetchColumn()] : null,
              'enlace' => 'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1', 'frescura' => $fresco($d, 12, 24), 'edad_dias' => $d];
    // NDVI por parcela
    $ndvi = [];
    foreach ($val('NDVI', 'ndvi_medio', 'parcela_id') as $x) {
        $ndvi[] = ['donde' => $nomPar[$x['k']] ?? ('#' . $x['k']), 'valor' => 'NDVI ' . round((float)$x['valor'], 2) . ' (' . $x['fecha_dato'] . ')'];
    }
    $d = $edad($by['NDVI']['ultimo_dato'] ?? null);
    $out[] = ['clave' => 'NDVI', 'nombre' => 'NASA HLS NDVI', 'valores' => $ndvi, 'ultimo_dato' => $by['NDVI']['ultimo_dato'] ?? null,
              'obtenido_en' => $by['NDVI']['obtenido_en'] ?? null, 'resolucion' => '30 m', 'frecuencia' => 'mensual (mediana sin nubes)',
              'enlace' => 'https://lpdaac.usgs.gov/products/hlsl30v002/', 'frescura' => $fresco($d, 35, 60), 'edad_dias' => $d];
    // NASADEM (estático)
    $out[] = ['clave' => 'NASADEM', 'nombre' => 'NASADEM (relieve)', 'valores' => [], 'ultimo_dato' => $by['NASADEM']['ultimo_dato'] ?? null,
              'obtenido_en' => $by['NASADEM']['obtenido_en'] ?? null, 'resolucion' => '30 m', 'frecuencia' => 'estático (misión SRTM, 2000)',
              'enlace' => 'https://lpdaac.usgs.gov/products/nasadem_hgtv001/', 'frescura' => 'estatico', 'edad_dias' => null];
    // GFS / GEFS (NOAA)
    $gfs = [];
    $reg = resolverRegion('mao');
    if ($reg) {
        try {
            $g = GfsService::consultar($reg);
            $r7 = $g['resumen_7d'] ?? [];
            $mx = max(array_map(fn($w) => (float)($w['miembros_gt50mm_pct'] ?? 0), $g['regla_ventana_siembra']['ventanas'] ?? [['miembros_gt50mm_pct' => 0]]));
            $gfs[] = ['donde' => 'Mao', 'valor' => ($r7['lluvia_total_mm'] ?? '—') . ' mm en 7 d · prob. máx. de lluvia ' . ($r7['prob_maxima_pct'] ?? '—') . ' % · GEFS > 50 mm/3 d: ' . round($mx) . ' % de miembros'];
        } catch (Throwable) {
            $gfs = [];
        }
    }
    $ob = $pron ? max(array_column($pron, 'obtenido_en')) : null;
    $dh = $ob ? (time() - strtotime((string)$ob)) / 3600 : null;
    $out[] = ['clave' => 'GFS', 'nombre' => 'NOAA GFS / GEFS (Open-Meteo)', 'valores' => $gfs, 'ultimo_dato' => $pron ? max(array_column($pron, 'hasta')) : null,
              'obtenido_en' => $ob, 'resolucion' => 'GFS 0.25° · GEFS 0.5°', 'frecuencia' => 'cada 6 h (caché de la app)',
              'enlace' => 'https://open-meteo.com/en/docs/gfs-api', 'frescura' => $dh === null ? 'desactualizado' : ($dh <= 12 ? 'al_dia' : ($dh <= 36 ? 'retraso' : 'desactualizado')),
              'edad_dias' => $dh === null ? null : round($dh / 24, 1)];
    if ($en) {   // textos de las filas en inglés
        $mapa = [' de agua (' => ' water (', ' % zona radicular (' => ' % root zone (', ' mm en 7 d' => ' mm in 7 d', 'prob. máx. de lluvia' => 'max. rain prob.',
                 '% de miembros' => '% of members', 'diaria (≈ 12-24 h de retraso)' => 'daily (≈ 12-24 h delay)', 'diaria (SMAP 2-3 d de retraso)' => 'daily (SMAP 2-3 d delay)',
                 'cada ~6-12 días (pasadas de Sentinel-1)' => 'every ~6-12 days (Sentinel-1 passes)', 'mensual (mediana sin nubes)' => 'monthly (cloud-free median)',
                 'estático (misión SRTM, 2000)' => 'static (SRTM mission, 2000)', 'cada 6 h (caché de la app)' => 'every 6 h (app cache)', '(relieve)' => '(terrain)',
                 'Parcela de ejemplo' => 'Example plot'];
        $out = json_decode(strtr(json_encode($out, JSON_UNESCAPED_UNICODE), $mapa), true);
    }
    return $out;
}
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
    $detalle = fuentesDetalle($db, $frescura, $pron, $idioma === 'en');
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
    'frescura' => ['nasa' => $frescura, 'pronostico' => $pron, 'detalle' => $detalle],
    'aviso' => 'Parcelas de ejemplo ubicadas sobre campos reales; datos locales (cultivo, fechas, prioridades) ilustrativos.',
]);
