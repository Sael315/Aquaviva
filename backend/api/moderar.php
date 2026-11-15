<?php
/**
 * Moderación de reportes (app de un solo usuario, sin login). Escrituras por RPC desde el servidor con límite por IP.
 *   GET  /api/moderar           → lista de reportes de 60 días (incluye nombre/contacto: solo en esta página)
 *   POST /api/moderar {id, oculto: true|false, motivo} → oculta o vuelve a mostrar (nunca borra)
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';

header('Cache-Control: no-store');
try {
    if (metodo() === 'GET') {
        require_once AV_RAIZ . '/backend/config/database.php';
        responderJson(['ok' => true, 'permitido' => true, 'reportes' => rpcServidor('moderacion_lista', ['p_dias' => 60], ['p_dias' => 'integer']) ?: []]);
    }
    exigirEscritura();
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in) || !preg_match('/^[0-9a-f-]{36}$/', (string)($in['id'] ?? ''))) {
        errorJson('Reporte no válido.', 422);
    }
    rpcServidor('moderar_reporte', ['p_publico' => $in['id'], 'p_oculto' => ($in['oculto'] ?? true) !== false,
        'p_motivo' => mb_substr(trim((string)($in['motivo'] ?? '')), 0, 200)], ['p_publico' => 'uuid', 'p_motivo' => 'text']);
    responderJson(['ok' => true]);
} catch (GestionError $e) {
    errorJson($e->getMessage(), $e->http, ['codigo' => $e->sqlstate]);
}
