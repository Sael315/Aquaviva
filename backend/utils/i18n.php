<?php
/**
 * AquaViva — idiomas ES / EN.
 *   av_lang()      → 'es' | 'en' (?lang= → cookie av_lang → 'es')
 *   t('clave', ['x'=>1])  → texto traducido; {x} se sustituye por el valor ESCAPADO.
 *                           El resultado es seguro para imprimir directamente (no uses e()).
 *   i18n_js()      → <script> que expone window.AV_I18N / window.t() a Alpine.
 * Diccionarios: frontend/assets/i18n/es.json y en.json (claves planas «seccion.clave»).
 */
declare(strict_types=1);

const AV_IDIOMAS = ['es', 'en'];

function av_lang(): string
{
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }
    $pedido = $_GET['lang'] ?? null;
    if (is_string($pedido) && in_array($pedido, AV_IDIOMAS, true)) {
        $lang = $pedido;
        if (!headers_sent()) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie('av_lang', $lang, [
                'expires' => time() + 365 * 86400, 'path' => '/',
                'secure' => $https, 'httponly' => false, 'samesite' => 'Lax',
            ]);
        }
        return $lang;
    }
    $c = $_COOKIE['av_lang'] ?? null;
    $lang = (is_string($c) && in_array($c, AV_IDIOMAS, true)) ? $c : 'es';
    return $lang;
}

/** @return array<string,string> */
function av_diccionario(?string $lang = null): array
{
    static $cache = [];
    $lang = $lang ?? av_lang();
    if (!isset($cache[$lang])) {
        $raiz = defined('AV_RAIZ') ? AV_RAIZ : dirname(__DIR__, 2);
        $json = @file_get_contents($raiz . '/frontend/assets/i18n/' . $lang . '.json');
        $d = $json !== false ? json_decode($json, true) : null;
        $cache[$lang] = is_array($d) ? $d : [];
        // Diccionarios por vista (frontend/assets/i18n/<vista>.<lang>.json): evitan que varias vistas pisen el mismo archivo.
        foreach (glob($raiz . '/frontend/assets/i18n/*.' . $lang . '.json') ?: [] as $extra) {
            $x = json_decode((string)@file_get_contents($extra), true);
            if (is_array($x)) {
                $cache[$lang] += $x;
            }
        }
    }
    return $cache[$lang];
}

function t(string $clave, array $vars = []): string
{
    $d = av_diccionario();
    $txt = $d[$clave] ?? (av_lang() !== 'es' ? (av_diccionario('es')[$clave] ?? $clave) : $clave);
    foreach ($vars as $k => $v) {
        $txt = str_replace('{' . $k . '}', htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $txt);
    }
    return $txt;
}

/** URL de la página actual con otro idioma (conserva ?route= y demás parámetros). */
function av_url_idioma(string $lang): string
{
    $q = $_GET;
    $q['lang'] = $lang;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return $path . '?' . http_build_query($q);
}

/** Expone el diccionario activo a Alpine: window.t('clave', {x: 1}). */
function i18n_js(): string
{
    $json = json_encode(av_diccionario(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    return '<script>window.AV_LANG=' . json_encode(av_lang()) . ';window.AV_I18N=' . $json . ';'
        . 'window.t=function(k,v){var s=(window.AV_I18N&&window.AV_I18N[k])||k;'
        . 'if(v){for(var n in v){s=s.split("{"+n+"}").join(v[n]);}}return s;};</script>';
}
