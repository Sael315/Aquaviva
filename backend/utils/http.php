<?php
/**
 * Utilidades HTTP comunes para los endpoints de backend/api.
 */
declare(strict_types=1);

function cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Device-Token, Authorization, apikey');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function responderJson(array $datos, int $codigo = 200): void
{
    $datos = traducirEn($datos);
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function errorJson(string $mensaje, int $codigo = 400, array $extra = []): void
{
    responderJson(['ok' => false, 'error' => $mensaje] + $extra, $codigo);
}

function metodo(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function exigirMetodo(string ...$permitidos): void
{
    if (!in_array(metodo(), $permitidos, true)) {
        header('Allow: ' . implode(', ', $permitidos));
        errorJson('Método no permitido. Usa ' . implode(' o ', $permitidos) . '.', 405);
    }
}

/**
 * Lee el cuerpo de la petición (JSON o form-urlencoded). No mezcla $_GET:
 * los parámetros de la URL no deben poder inyectar campos en una escritura.
 */
function leerCuerpo(): array
{
    $crudo = file_get_contents('php://input') ?: '';
    if ($crudo !== '') {
        $json = json_decode($crudo, true);
        if (is_array($json)) {
            return $json;
        }
        $form = [];
        parse_str($crudo, $form);
        if ($form) {
            return $form;
        }
    }
    return $_POST ?: [];
}

function cabecera(string $nombre): ?string
{
    $clave = 'HTTP_' . strtoupper(str_replace('-', '_', $nombre));
    $v = $_SERVER[$clave] ?? null;
    if ($v === null && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $val) {
            if (strcasecmp($k, $nombre) === 0) {
                $v = $val;
                break;
            }
        }
    }
    return $v === null || $v === '' ? null : (string)$v;
}

function ahoraIso(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

/** Escenario de demostración pedido en la URL: actual (por defecto) | lluvias | crecida. */
function avEscenario(): string
{
    $e = $_GET['escenario'] ?? 'actual';
    return is_string($e) && in_array($e, ['actual', 'lluvias', 'crecida'], true) ? $e : 'actual';
}

/**
 * Con lang=en, traduce recursivamente las cadenas fijas conocidas que algunos servicios devuelven solo en
 * español (ver backend/config/traducciones_en.php). Con lang=es devuelve los datos tal cual.
 */
function traducirEn(array $datos): array
{
    if (($_GET['lang'] ?? 'es') !== 'en') {
        return $datos;
    }
    static $dic = null;
    $dic ??= require __DIR__ . '/../config/traducciones_en.php';
    array_walk_recursive($datos, function (&$v) use ($dic) {
        if (!is_string($v)) {
            return;
        }
        if (isset($dic['exactas'][$v])) {
            $v = $dic['exactas'][$v];
            return;
        }
        if (preg_match('/^Parcela de ejemplo (\d+) · (.+)$/u', $v, $m)) {
            $v = 'Example plot ' . $m[1] . ' · ' . ($dic['parcelas'][$m[2]] ?? $m[2]);
            return;
        }
        if (preg_match('/^Parcela de ejemplo (\d+)$/u', $v, $m)) {
            $v = 'Example plot ' . $m[1];
        }
        if (str_contains($v, 'preferred market (')) {
            $v = preg_replace_callback('/preferred market \((.+)\)\.$/u', fn($m) => 'preferred market (' . ($dic['mercados'][$m[1]] ?? $m[1]) . ').', $v);
        }
    });
    return $datos;
}
