<?php
/**
 * POST /api/reportar — crea un reporte de agricultor (PÚBLICO, sin login). JSON:
 *   {lat, lon, estado: inundado|encharcado|humedo|seco, fecha: AAAA-MM-DD, nota?, nombre?, contacto?, dispositivo}
 * Mismo origen + JSON (CSRF). Llama a la RPC crear_reporte por la conexión del SERVIDOR (la RPC no es ejecutable por
 * anon ni authenticated): valida, aplica los límites (dispositivo, IP con HMAC, global) y guarda.
 * Respuesta: {id (público), token (para subir hasta 4 fotos en 20 min), fotos_disponibles}.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/models/Geo.php';
require_once AV_RAIZ . '/backend/models/Reportes.php';

header('Cache-Control: no-store');
exigirMetodo('POST');
if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') || !avMismoOrigen()) {
    errorJson('Petición no permitida.', 403, ['codigo' => 'origen']);
}
$crudo = file_get_contents('php://input') ?: '';
if (strlen($crudo) > 8000) {
    errorJson('Petición demasiado grande.', 413);
}
$in = json_decode($crudo, true);
if (!is_array($in)) {
    errorJson('JSON no válido.', 400);
}
$lat = filter_var($in['lat'] ?? null, FILTER_VALIDATE_FLOAT);
$lon = filter_var($in['lon'] ?? null, FILTER_VALIDATE_FLOAT);
$estado = (string)($in['estado'] ?? '');
$fecha = (string)($in['fecha'] ?? '');
$disp = (string)($in['dispositivo'] ?? '');
$txt = fn($v, int $n) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)$v)), 0, $n);
$d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
if ($lat === false || $lon === false || !in_array($estado, Reportes::ESTADOS, true) || !$d || $d->format('Y-m-d') !== $fecha
    || !preg_match('/^[a-zA-Z0-9-]{16,64}$/', $disp)) {
    errorJson('Revisa el lugar, el estado, la fecha y el dispositivo.', 422);
}
try {
    $db = pdo();
    $punto = ['type' => 'Polygon', 'coordinates' => [[[$lon, $lat], [$lon, $lat], [$lon, $lat], [$lon, $lat]]]];
    $sector = Geo::sector($db, $punto);
    // Parcela que contiene el punto (si hay)
    $parcela = null;
    foreach ($db->query('select id, geojson from public.parcelas')->fetchAll() as $p) {
        $g = is_string($p['geojson']) ? json_decode($p['geojson'], true) : $p['geojson'];
        if (Geo::dentro((float)$lat, (float)$lon, $g)) {
            $parcela = (int)$p['id'];
            break;
        }
    }
    $token = bin2hex(random_bytes(24));
    $st = $db->prepare('select public.crear_reporte(:lat, :lon, :e, :f, :n, :dh, :ih, :s, :p, :nom, :con, :th) as id');
    $st->execute([':lat' => $lat, ':lon' => $lon, ':e' => $estado, ':f' => $fecha, ':n' => $txt($in['nota'] ?? '', 280),
                  ':dh' => Reportes::hmac('disp|' . $disp), ':ih' => Reportes::hmac('ip|' . Reportes::ipCliente()),
                  ':s' => $sector['id'] ?? null, ':p' => $parcela, ':nom' => $txt($in['nombre'] ?? '', 80), ':con' => $txt($in['contacto'] ?? '', 120),
                  ':th' => hash('sha256', $token)]);
    $id = (int)$st->fetchColumn();
    $pub = $db->query('select publico_id from public.reportes_campo where id = ' . $id)->fetchColumn();
} catch (PDOException $e) {
    $c = (string)$e->getCode();
    if ($c === 'AV429') {
        header('Retry-After: 3600');
        errorJson('Demasiados reportes desde este dispositivo o red. Inténtalo en una hora.', 429, ['codigo' => 'limite']);
    }
    if ($c === '22023') {
        errorJson('Revisa los datos del reporte.', 422);
    }
    error_log('[AquaViva] reportar ' . $c);
    errorJson('No se pudo guardar el reporte.', 500);
} catch (GestionError $e) {
    errorJson($e->getMessage(), $e->http);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}
responderJson(['ok' => true, 'id' => $pub, 'token' => $token, 'max_fotos' => 4, 'fotos_disponibles' => Reportes::fotosDisponibles(),
               'sector' => $sector['nombre'] ?? null]);
