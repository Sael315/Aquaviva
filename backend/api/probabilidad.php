<?php
/**
 * GET /api/probabilidad?lang=es|en — frecuencia histórica del radar y probabilidad estimada de inundación (7 días)
 * por parcela, sector y región, con su desglose. Solo lectura. Método: backend/services/ProbabilidadService.php.
 * Caché de 15 min en /tmp (por idioma). No es un pronóstico oficial.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/services/ProbabilidadService.php';
require_once AV_RAIZ . '/backend/models/Geo.php';

exigirMetodo('GET');
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
// Caché de 15 min; la clave incluye el último reporte visible (un reporte nuevo u ocultado se ve al momento)
try {
    $ultimoRep = (string)pdo()->query("select case when to_regclass('public.reportes_campo') is null then '0'
        else (select coalesce(max(id), 0) || '-' || count(*) filter (where oculto) from public.reportes_campo) end")->fetchColumn();
} catch (Throwable) {
    $ultimoRep = 'x';
}
$cache = sys_get_temp_dir() . '/av_prob_' . $idioma . '_' . intdiv(time(), 900) . '_' . preg_replace('/[^0-9-]/', '', $ultimoRep) . '.json';
if (is_file($cache)) {
    header('Content-Type: application/json; charset=utf-8');
    readfile($cache);
    exit;
}

/** Reportes recientes con agua cerca de un punto (punto 3). Vacío si la tabla aún no existe. */
function reportesCerca(PDO $db, float $lat, float $lon, float $km, int $dias): array
{
    static $hay = null, $todos = null;
    $hay ??= (bool)$db->query("select to_regclass('public.reportes_campo') is not null")->fetchColumn();
    if (!$hay) {
        return [];
    }
    $todos ??= $db->query("select id, estado, dispositivo_hash as dispositivo, ip_hash as ip, lat, lon, fecha from public.reportes_campo
                            where not oculto and fecha >= current_date - " . (int)$dias)->fetchAll();
    return array_values(array_filter($todos, function ($r) use ($lat, $lon, $km) {
        $d = sqrt((((float)$r['lat'] - $lat) * 110.574) ** 2 + (((float)$r['lon'] - $lon) * 111.32 * cos(deg2rad($lat))) ** 2);
        return $d <= $km;
    }));
}

try {
    $db = pdo();
    $P = RotacionService::config('reglas')['probabilidad'];
    $umbral = (float)RotacionService::config('reglas')['dswx']['pct_agua_min'];
    $hist = [];
    foreach ($db->query("select parcela_id, fecha_dato, variable, valor from public.datos_nasa where producto = 'DSWX_S1_HIST' and parcela_id is not null")->fetchAll() as $f) {
        $hist[(int)$f['parcela_id']][$f['fecha_dato']]['fecha'] = $f['fecha_dato'];
        $hist[(int)$f['parcela_id']][$f['fecha_dato']][$f['variable'] === 'pct_agua' ? 'pct_agua' : 'validos'] = (float)$f['valor'];
    }
    // 1) Entradas y frecuencia de la época por parcela
    $par = [];
    foreach (Repositorio::parcelas() as $fila) {
        $p = Repositorio::parcela((int)$fila['id']);
        $e = Repositorio::entradaMotor($p, $hoy);
        $h = array_values($hist[(int)$p['id']] ?? []);
        $zona = !empty($e['datos_zona']['dswx']);
        $todas = [];
        foreach (array_merge($zona ? [] : $h, $e['dswx'] ?? []) as $x) {
            $todas[$x['fecha']] = $x;
        }
        [$ke, $me] = ProbabilidadService::contar(array_values($todas), $umbral, fn($f) => ProbabilidadService::enEpoca($f, $hoy, (int)$P['ventana_epoca_dias']));
        $par[] = ['p' => $p, 'e' => $e, 'h' => $h, 'ke' => $ke, 'me' => $me, 'zona' => $zona];
    }
    // 2) Media de la zona (sector; si no, todas) para encoger la base
    $media = function (array $lista): ?float {
        $k = $m = 0;
        foreach ($lista as $x) {
            if (!$x['zona']) {
                $k += $x['ke'];
                $m += $x['me'];
            }
        }
        return $m > 0 ? $k / $m : null;
    };
    $global = $media($par);
    $out = [];
    foreach ($par as $x) {
        $mismo = array_filter($par, fn($y) => $y['p']['sector'] === $x['p']['sector'] && $y['p']['id'] !== $x['p']['id']);
        $pZona = $media($mismo) ?? $global;
        [$lat, $lon] = Geo::centro($x['p']['geojson']);
        $rep = reportesCerca($db, $lat, $lon, (float)$P['reportes_radio_km'], (int)$P['reportes_dias']);
        $prob = ProbabilidadService::parcela($x['e'], $x['h'], $pZona, $rep, $idioma);
        $out[] = ['id' => (int)$x['p']['id'], 'nombre' => $x['p']['nombre'], 'sector' => $x['p']['sector'], 'sector_nombre' => $x['p']['sector_nombre'],
                  'region' => $x['p']['region'], 'region_nombre' => $x['p']['region_nombre'], 'area_ha' => $x['p']['area_ha'], 'es_demo' => $x['p']['es_demo'],
                  'prob' => $prob];
    }
    // 3) Sectores y regiones: promedio ponderado por área de sus parcelas
    $div = function (string $campo, array $filas) use ($out): array {
        $res = [];
        foreach ($filas as $f) {
            $items = array_values(array_filter($out, fn($o) => $o[$campo] === $f['slug']));
            $res[$f['slug']] = ['slug' => $f['slug'], 'nombre' => $f['nombre']] + (ProbabilidadService::division($items) ?? ['pct' => null, 'n_parcelas' => 0]);
        }
        return $res;
    };
    $sectores = $div('sector', $db->query('select slug, nombre from public.sectores order by id')->fetchAll());
    $regiones = $div('region', $db->query('select slug, nombre from public.regiones order by id')->fetchAll());
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}

$en = $idioma === 'en';
$cal = is_file(AV_RAIZ . '/backend/config/probabilidad_calibracion.json')
    ? json_decode((string)file_get_contents(AV_RAIZ . '/backend/config/probabilidad_calibracion.json'), true) : null;
$res = [
    'ok' => true, 'generado_en' => ahoraIso(), 'hoy' => $hoy,
    'evento' => $en ? 'Surface water on the plot detectable by the radar at some point in the next 7 days.'
                    : 'Agua en superficie en la parcela, detectable por el radar, en algún momento de los próximos 7 días.',
    'aviso' => RotacionService::t('pi_aviso', [], $idioma),
    'calibracion' => $cal ? ['usar' => !empty($cal['usar']), 'n' => $cal['n'] ?? null, 'eventos' => $cal['eventos'] ?? null, 'fecha' => $cal['fecha'] ?? null] : null,
    'parcelas' => $out, 'sectores' => array_values($sectores), 'regiones' => array_values($regiones),
];
$json = json_encode(traducirEn($res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@file_put_contents($cache, $json);
header('Content-Type: application/json; charset=utf-8');
echo $json;
