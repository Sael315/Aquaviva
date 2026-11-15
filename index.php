<?php
/**
 * AquaViva — GESTOR DE RUTAS (no es una página).
 *
 * Lee ?route= (o la ruta limpia de la URL) y despacha:
 *   vistas (lista blanca)      → frontend/views/<ruta>.php, paginas_externas/, login…
 *   api/<nombre> (lista blanca) → backend/api/<nombre>.php
 *   asset&f=…                   → frontend/assets/ o public/ (lista blanca de tipos)
 *   cualquier otra              → landing.php
 *
 * Local:  C:/xampp/php/php.exe -d extension=pdo_pgsql -S localhost:8000 index.php
 * Vercel: vercel.json → api/index.php → este archivo
 */
declare(strict_types=1);

define('AV_RAIZ', __DIR__);

require_once AV_RAIZ . '/backend/config/env.php';
require_once AV_RAIZ . '/backend/config/constants.php';
require_once AV_RAIZ . '/backend/utils/http.php';

/* ---------- Base de la URL (raíz, subcarpeta de Apache o Vercel) ---------- */
if (!defined('AV_BASE')) {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $mismo = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__);
    $base = (PHP_SAPI !== 'cli-server' && $mismo) ? rtrim(str_replace('\\', '/', dirname($script)), '/') : '';
    define('AV_BASE', env('APP_BASE') ?? ($base === '.' ? '' : $base));
}

function url(string $ruta = '', array $q = []): string
{
    return AV_BASE . '/' . ltrim($ruta, '/') . ($q ? '?' . http_build_query($q) : '');
}

function asset(string $f): string
{
    $ruta = AV_RAIZ . '/' . (str_starts_with($f, 'public/') ? $f : 'frontend/assets/' . $f);
    $v = is_file($ruta) ? substr(md5((string)filemtime($ruta)), 0, 8) : AV_VERSION;
    return url('asset', ['f' => $f, 'v' => $v]);
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Resolver la ruta ---------- */
$route = $_GET['route'] ?? null;
if (!is_string($route) || $route === '') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (AV_BASE !== '' && str_starts_with($path, AV_BASE)) {
        $path = substr($path, strlen(AV_BASE));
    }
    $route = trim(rawurldecode($path), '/');
    if ($route === 'index.php') {
        $route = '';
    }
}
$route = trim((string)$route, '/');

/* ---------- API (lista blanca explícita) ---------- */
const AV_APIS = [
    'estado', 'nasa', 'pronostico', 'recomendacion', 'series', 'parcelas', 'mapa', 'calendario', 'reglas', 'prototipos', 'ia',
    'probar', 'gestion', 'probabilidad', 'reportar', 'reportar_foto', 'reportes', 'foto', 'moderar',   // probar: público, sin guardar · gestion: solo el equipo (sesión + RPC)
    // Se añaden por fase: parcelas, alertas, asociaciones, sensor, nasa, pronostico,
    // recomendacion, estrategias, calendario, restricciones, cultivos, fuentes
];
if (preg_match('#^api/([a-z0-9_-]+)$#', $route, $m)) {
    cors();
    $archivo = AV_RAIZ . '/backend/api/' . $m[1] . '.php';
    if (!in_array($m[1], AV_APIS, true) || !is_file($archivo)) {
        errorJson('Endpoint no encontrado.', 404);
    }
    try {
        require $archivo;
    } catch (Throwable $ex) {
        error_log('[AquaViva] ' . $ex);
        errorJson('Error interno del servidor.', 500, ['codigo' => 'interno']);
    }
    exit;
}

/* ---------- Archivos estáticos (necesario en Vercel) ---------- */
if ($route === 'asset') {
    $f = (string)($_GET['f'] ?? '');
    $tipos = [
        'css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'json' => 'application/json',
        'geojson' => 'application/geo+json; charset=utf-8', 'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg',
    ];
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $esPublic = str_starts_with($f, 'public/');
    $baseDir = realpath(AV_RAIZ . ($esPublic ? '/public' : '/frontend/assets'));
    $real = realpath(AV_RAIZ . '/' . ($esPublic ? $f : 'frontend/assets/' . $f));
    if ($f === '' || str_contains($f, '..') || !preg_match('#^[A-Za-z0-9_\-/.]+$#', $f) || !isset($tipos[$ext])
        || $real === false || $baseDir === false || !str_starts_with($real, $baseDir . DIRECTORY_SEPARATOR) || !is_file($real)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'No encontrado';
        exit;
    }
    header('Content-Type: ' . $tipos[$ext]);
    header('Cache-Control: public, max-age=' . (isset($_GET['v']) ? '604800' : '300'));
    header('X-Content-Type-Options: nosniff');
    readfile($real);
    exit;
}

/* ---------- Vistas (lista blanca) ---------- */
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$vistas = [
    'dashboard'  => 'frontend/views/dashboard.php',
    'mapa'       => 'frontend/views/mapa.php',
    'parcela'    => 'frontend/views/parcela.php',   // &id=
    'rotacion'   => 'frontend/views/rotacion.php',
    'calendario' => 'frontend/views/calendario.php',
    'alerta'     => 'frontend/views/alerta.php',
    'asociacion' => 'frontend/views/asociacion.php',
    'prototipos' => 'frontend/views/prototipos.php',
    'moderacion' => 'frontend/views/moderacion.php',   // solo equipo; sin sesión, mensaje neutro
    'fuentes'    => 'frontend/views/fuentes.php',
    'sobre'      => 'paginas_externas/sobre.php',
    'contacto'   => 'paginas_externas/contacto.php',
    'login'      => 'login.php',
    'registro'   => 'registro.php',
    'recuperar'  => 'recuperar.php',
];

if (isset($vistas[$route])) {
    $pagina = $route;
    $archivo = AV_RAIZ . '/' . $vistas[$route];
    require is_file($archivo) ? $archivo : AV_RAIZ . '/frontend/views/construccion.php';
    exit;
}
$pagina = 'landing';
require AV_RAIZ . '/landing.php';
