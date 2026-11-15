<?php
/**
 * POST /api/reportar_foto — sube UNA foto de un reporte (multipart: reporte, token, foto). Público, mismo origen.
 * El token es de un solo reporte, caduca en 20 min y permite hasta 4 fotos (RPC registrar_foto).
 * La imagen se valida (tamaño y dimensiones antes de decodificar) y se recodifica a JPEG con GD: sale SIN EXIF.
 * Se guarda en el bucket privado «reportes» (clave de servicio, solo servidor). Una foto por petición (límite de Vercel).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/models/Reportes.php';

header('Cache-Control: no-store');
exigirMetodo('POST');
if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data') || !avMismoOrigen()) {
    errorJson('Petición no permitida.', 403, ['codigo' => 'origen']);
}
$rep = (string)($_POST['reporte'] ?? '');
$token = (string)($_POST['token'] ?? '');
$f = $_FILES['foto'] ?? null;
if (!preg_match('/^[0-9a-f-]{36}$/', $rep) || !preg_match('/^[0-9a-f]{48}$/', $token) || !is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
    errorJson(($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE ? 'La foto supera el tamaño permitido.' : 'Faltan datos de la foto.',
        ($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 413 : 422);
}
$ruta = $mini = null;
try {
    $img = Reportes::procesarImagen((string)$f['tmp_name'], (int)$f['size']);
    $nombre = bin2hex(random_bytes(16));
    $ruta = $rep . '/' . $nombre . '.jpg';
    $mini = $rep . '/' . $nombre . '_m.jpg';
    // Comprobar el token ANTES de subir (sin consumirlo): evita subir objetos huérfanos
    $db = pdo();
    $ok = $db->prepare('select 1 from public.reportes_campo where publico_id = :r and not oculto and subida_token_hash = :t and subida_expira > now() and n_fotos < 4');
    $ok->execute([':r' => $rep, ':t' => hash('sha256', $token)]);
    if (!$ok->fetchColumn()) {
        throw new GestionError('Subida no autorizada o caducada.', 403);
    }
    Reportes::subir($ruta, $img['full']);
    Reportes::subir($mini, $img['mini']);
    $st = $db->prepare('select public.registrar_foto(:r, :t, :ru, :mi, :b, :w, :h)');
    $st->execute([':r' => $rep, ':t' => hash('sha256', $token), ':ru' => $ruta, ':mi' => $mini, ':b' => strlen($img['full']), ':w' => $img['ancho'], ':h' => $img['alto']]);
    $id = $st->fetchColumn();
} catch (GestionError $e) {
    if ($ruta && $e->http >= 500) {
        Reportes::borrar($ruta);
        Reportes::borrar((string)$mini);
    }
    errorJson($e->getMessage(), $e->http);
} catch (PDOException $e) {
    if ($ruta) {
        Reportes::borrar($ruta);
        Reportes::borrar((string)$mini);
    }
    errorJson((string)$e->getCode() === '42501' ? 'Subida no autorizada o caducada.' : 'No se pudo guardar la foto.', (string)$e->getCode() === '42501' ? 403 : 422);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}
responderJson(['ok' => true, 'foto' => $id]);
