<?php
/**
 * Moderación de reportes (SOLO equipo: sesión + es_equipo() en la base, por RPC con el JWT del usuario).
 *   GET  /api/moderar           → lista de reportes de 60 días (incluye nombre/contacto: solo el equipo los ve)
 *   POST /api/moderar {id, oculto: true|false, motivo} → oculta o vuelve a mostrar (nunca borra)
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';

header('Cache-Control: private, no-store');
try {
    if (metodo() === 'GET') {
        $s = sesionActual();
        if ($s === null) {
            responderJson(['ok' => true, 'permitido' => false, 'reportes' => []]);   // sin datos; 200 para no ensuciar la consola
        }
        $lista = rpcEquipo('moderacion_lista', ['p_dias' => 60], $s['token']);
        responderJson(['ok' => true, 'permitido' => true, 'reportes' => $lista ?: []]);
    }
    $s = exigirEquipo();
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in) || !preg_match('/^[0-9a-f-]{36}$/', (string)($in['id'] ?? ''))) {
        errorJson('Reporte no válido.', 422);
    }
    rpcEquipo('moderar_reporte', ['p_publico' => $in['id'], 'p_oculto' => ($in['oculto'] ?? true) !== false,
        'p_motivo' => mb_substr(trim((string)($in['motivo'] ?? '')), 0, 200)], $s['token']);
    responderJson(['ok' => true]);
} catch (GestionError $e) {
    errorJson($e->getMessage(), $e->http, ['codigo' => $e->sqlstate]);
}
