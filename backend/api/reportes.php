<?php
/**
 * GET /api/reportes?lang=es|en&dias=30 — reportes de agricultores visibles (no ocultos), rotulados «no verificados».
 * Solo columnas públicas: coordenada redondeada (~100 m), estado, fecha, nota, sector y fotos (ids opacos). Nunca
 * nombre, contacto ni hashes. Incluye el ranking de sectores con más reportes de agua (30 días) y su tendencia.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/models/Reportes.php';

exigirMetodo('GET');
$en = ($_GET['lang'] ?? 'es') === 'en';
$dias = max(1, min(90, (int)($_GET['dias'] ?? 30)));
try {
    $db = pdo();
    $st = $db->prepare("select r.id, r.publico_id, r.estado, r.fecha, r.nota, r.lat_pub, r.lon_pub, s.slug as sector, s.nombre as sector_nombre,
                               r.parcela_id, r.dispositivo_hash, r.ip_hash, r.creado_en,
                               coalesce((select json_agg(f.publico_id order by f.id) from public.reportes_fotos f where f.reporte_id = r.id), '[]') as fotos
                          from public.reportes_campo r left join public.sectores s on s.id = r.sector_id
                         where not r.oculto and r.fecha >= current_date - make_interval(days => :d)
                         order by r.fecha desc, r.id desc limit 500");
    $st->execute([':d' => $dias]);
    $filas = $st->fetchAll();
    // Ranking: reportes de AGUA (inundado/encharcado) por sector, últimos 30 días; tendencia = 15 días recientes vs. 15 anteriores.
    // Fuentes distintas = el menor entre dispositivos distintos e IP distintas (un id de dispositivo se puede inventar).
    $hoy = new DateTimeImmutable('today');
    $rank = [];
    foreach ($filas as $f) {
        if (!in_array($f['estado'], ['inundado', 'encharcado'], true) || !$f['sector']) {
            continue;
        }
        $k = $f['sector'];
        $rank[$k] ??= ['sector' => $k, 'nombre' => $f['sector_nombre'], 'n' => 0, 'recientes' => 0, 'anteriores' => 0, 'disp' => [], 'ips' => []];
        $rank[$k]['n']++;
        $edad = (int)$hoy->diff(new DateTimeImmutable($f['fecha']))->days;
        $edad <= 15 ? $rank[$k]['recientes']++ : $rank[$k]['anteriores']++;
        $rank[$k]['disp'][(string)$f['dispositivo_hash']] = 1;
        if ($f['ip_hash']) {
            $rank[$k]['ips'][(string)$f['ip_hash']] = 1;
        }
    }
    $ranking = array_values(array_map(function ($r) {
        $fuentes = min(count($r['disp']), max(1, count($r['ips']) ?: count($r['disp'])));
        $tend = $r['recientes'] > $r['anteriores'] ? 'sube' : ($r['recientes'] < $r['anteriores'] ? 'baja' : 'igual');
        return ['sector' => $r['sector'], 'nombre' => $r['nombre'], 'n' => $r['n'], 'fuentes' => $fuentes,
                'recientes' => $r['recientes'], 'anteriores' => $r['anteriores'], 'tendencia' => $tend];
    }, $rank));
    usort($ranking, fn($a, $b) => $b['n'] <=> $a['n'] ?: $b['recientes'] <=> $a['recientes']);
    $publicos = array_map(fn($f) => [
        'id' => $f['publico_id'], 'estado' => $f['estado'], 'fecha' => $f['fecha'], 'nota' => $f['nota'],
        'lat' => (float)$f['lat_pub'], 'lon' => (float)$f['lon_pub'], 'sector' => $f['sector'], 'sector_nombre' => $f['sector_nombre'],
        'parcela_id' => $f['parcela_id'] !== null ? (int)$f['parcela_id'] : null,
        'fotos' => json_decode((string)$f['fotos'], true) ?: [],
    ], $filas);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}
header('Cache-Control: no-store');
responderJson([
    'ok' => true, 'generado_en' => ahoraIso(), 'dias' => $dias,
    'rotulo' => $en ? 'Farmer report, not verified' : 'Reporte de agricultor, no verificado',
    'fotos_disponibles' => Reportes::fotosDisponibles(),
    'reportes' => $publicos, 'ranking' => $ranking,
]);
