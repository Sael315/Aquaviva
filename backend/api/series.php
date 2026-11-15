<?php
/**
 * GET /api/series?id=<parcela> — series temporales de la parcela para la ficha:
 *  - dswx: % de la parcela con agua por pasada (NASA OPERA DSWx-S1, 30 m)
 *  - ndvi: NDVI medio mensual (NASA HLS v2.0, 30 m), con % de píxeles despejados
 *  - lluvia_imerg: lluvia diaria de la región (NASA GPM IMERG Late), si está disponible
 * Solo lectura.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';

exigirMetodo('GET');
$en = ($_GET['lang'] ?? 'es') === 'en';
$tx = fn(string $es, string $enTxt) => $en ? $enTxt : $es;
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    errorJson('Parámetro id no válido.', 400);
}

try {
    $p = Repositorio::parcela((int)$id);
    if (!$p) {
        errorJson('Parcela no encontrada.', 404);
    }
    $dswx = [];
    foreach (Repositorio::serieNasa((int)$id, 'DSWX_S1') as $fecha => $v) {
        if (isset($v['pct_agua'])) {
            $dswx[] = ['fecha' => $fecha, 'pct_agua' => $v['pct_agua'], 'pixeles_validos' => (int)($v['pixeles_validos'] ?? 0), 'granulo' => $v['granulo']];
        }
    }
    $ndvi = [];
    foreach (Repositorio::serieNasa((int)$id, 'NDVI') as $fecha => $v) {
        if (isset($v['ndvi_medio'])) {
            $ndvi[] = ['fecha' => $fecha, 'ndvi' => $v['ndvi_medio'], 'pct_despejado' => $v['pct_despejado'] ?? null, 'granulo' => $v['granulo']];
        }
    }
    $st = pdo()->prepare(
        "select d.fecha_dato, d.valor from public.datos_nasa d join public.regiones r on r.id = d.region_id
          where r.slug = :s and d.producto = 'IMERG' and d.variable = 'precip_diaria_mm'
            and d.fecha_dato >= current_date - 45 order by d.fecha_dato"
    );
    $st->execute([':s' => $p['region']]);
    $imerg = array_map(fn($f) => ['fecha' => $f['fecha_dato'], 'mm' => $f['valor'] !== null ? (float)$f['valor'] : null], $st->fetchAll());
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}

responderJson([
    'ok' => true,
    'parcela_id' => (int)$id,
    'dswx' => [
        'serie' => $dswx,
        'fuente' => ['nombre' => 'NASA/JPL OPERA DSWx-S1 (V1)', 'enlace' => 'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1', 'doi' => '10.5067/OPDSWS1-L3V1'],
        'tipo' => $tx('observado (satélite radar)', 'observed (radar satellite)'), 'resolucion' => $tx('30 m, cada 6–12 días', '30 m, every 6–12 days'),
        'limites' => [$tx('Detecta cuerpos de agua de más de ~3 ha y ~200 m de ancho: un charco pequeño puede no aparecer.', 'Detects water bodies larger than ~3 ha and ~200 m wide: a small puddle may not appear.'),
                      $tx('No es tiempo real: ve el terreno solo el día de la pasada.', 'Not real time: it sees the ground only on the day of the pass.'),
                      $tx('El arroz inundado a propósito también aparece como agua.', 'Intentionally flooded rice also appears as water.')],
        'nota' => $tx('% de los píxeles válidos de la parcela con agua abierta o vegetación inundada (clases 1 y 3 de la capa WTR).', '% of the plot’s valid pixels with open water or inundated vegetation (classes 1 and 3 of the WTR layer).'),
    ],
    'ndvi' => [
        'serie' => $ndvi,
        'fuente' => ['nombre' => 'NASA HLS v2.0 (Landsat 8/9 + Sentinel-2)', 'enlace' => 'https://lpdaac.usgs.gov/products/hlsl30v002/'],
        'tipo' => $tx('observado (satélite óptico)', 'observed (optical satellite)'), 'resolucion' => $tx('30 m, gránulo con menos nubes de cada mes', '30 m, least cloudy granule of each month'),
        'umbral_suelo_desnudo' => 0.3,
        'limites' => [$tx('Las nubes generan huecos; solo se usan píxeles despejados (máscara Fmask).', 'Clouds create gaps; only clear pixels are used (Fmask).'),
                      $tx('El NDVI indica vigor de la vegetación, no la causa del estrés.', 'NDVI shows vegetation vigor, not the cause of stress.')],
    ],
    'lluvia_imerg' => [
        'serie' => $imerg,
        'fuente' => ['nombre' => 'NASA GPM IMERG Late diario V07', 'enlace' => 'https://gpm.nasa.gov/data/imerg'],
        'tipo' => $tx('estimado (satélite)', 'estimated (satellite)'), 'resolucion' => $tx('~10 km, diario', '~10 km, daily'),
        'disponible' => count($imerg) > 0,
    ],
]);
