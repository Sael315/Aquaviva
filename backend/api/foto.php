<?php
/**
 * GET /api/foto?id=<uuid>&t=mini|full — proxy de las fotos de reportes (bucket PRIVADO). Recibe un id opaco, nunca una
 * ruta, y solo sirve fotos de reportes NO ocultos: ocultar un reporte retira también sus fotos (404).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/models/Reportes.php';

exigirMetodo('GET');
$id = (string)($_GET['id'] ?? '');
$mini = ($_GET['t'] ?? 'mini') !== 'full';
$no = function (): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'No encontrada';
    exit;
};
if (!preg_match('/^[0-9a-f-]{36}$/', $id)) {
    $no();
}
try {
    $st = pdo()->prepare('select f.ruta, f.ruta_mini from public.reportes_fotos f join public.reportes_campo r on r.id = f.reporte_id
                           where f.publico_id = :id and not r.oculto');
    $st->execute([':id' => $id]);
    $f = $st->fetch();
    if (!$f) {
        $no();
    }
    $bytes = Reportes::bajar($mini ? $f['ruta_mini'] : $f['ruta']);
} catch (Throwable $e) {
    $no();
}
if ($bytes === null) {
    $no();
}
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'');
// Sin caché de la CDN (Vercel): al ocultar un reporte, su foto deja de servirse al momento. Solo el navegador la guarda 1 min.
header('Cache-Control: private, max-age=60');
header('Vercel-CDN-Cache-Control: no-store');
header('CDN-Cache-Control: no-store');
echo $bytes;
