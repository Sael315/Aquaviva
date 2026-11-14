<?php
/**
 * GET api/estado — salud del sistema. Solo dice si cada variable está definida (sí/no),
 * nunca su valor, y si la base de datos responde a `select 1`.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/config/database.php';

exigirMetodo('GET');

$vars = [
    'SUPABASE_URL', 'SUPABASE_ANON_KEY', 'SUPABASE_SERVICE_KEY',
    'SUPABASE_DB_HOST', 'SUPABASE_DB_PORT', 'SUPABASE_DB_NAME', 'SUPABASE_DB_USER', 'SUPABASE_DB_PASSWORD',
    'GEMINI_API_KEY', 'GEMINI_MODEL', 'EARTHDATA_TOKEN',
    'MODO_DATOS', 'MINUTOS_SIN_CONEXION', 'NASA_CACHE_HORAS', 'GFS_CACHE_HORAS',
];
$definidas = [];
foreach ($vars as $v) {
    $val = env($v);
    $definidas[$v] = $val !== null && !str_contains($val, 'REGION');
}

$db = ['ok' => false, 'detalle' => null];
try {
    $t0 = microtime(true);
    $ok = (int)pdo()->query('select 1')->fetchColumn() === 1;
    $db = ['ok' => $ok, 'ms' => (int)round((microtime(true) - $t0) * 1000)];
} catch (Throwable $ex) {
    $db['detalle'] = $ex instanceof BaseDatosError ? $ex->getMessage() : 'Error de conexión.';
    $db['tipo_error'] = $ex instanceof BaseDatosError ? $ex->tipo : 'otro';
}
// Forma de la configuración, sin valores: ayuda a detectar errores de copia en Vercel.
$host = (string)env('SUPABASE_DB_HOST', '');
$usuario = (string)env('SUPABASE_DB_USER', '');
$clave = (string)env('SUPABASE_DB_PASSWORD', '');
$db['config'] = [
    'host_es_pooler' => str_ends_with($host, '.pooler.supabase.com'),
    'puerto' => env('SUPABASE_DB_PORT', '6543'),
    'usuario_formato_pooler' => (bool)preg_match('/^postgres\.[a-z0-9]{20}$/', $usuario),
    'clave_con_espacios_o_comillas_en_extremos' => (bool)preg_match('/^\s|\s$|^["\']|["\']$/', $clave),
];

responderJson([
    'ok' => true,
    'app' => 'AquaViva',
    'version' => AV_VERSION,
    'php' => PHP_VERSION,
    'extensiones' => ['pdo_pgsql' => extension_loaded('pdo_pgsql'), 'curl' => extension_loaded('curl')],
    'variables' => $definidas,
    'base_de_datos' => $db,
    'hora' => ahoraIso(),
]);
