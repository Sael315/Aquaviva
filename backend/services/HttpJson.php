<?php
/**
 * Cliente HTTP GET que devuelve JSON. Timeout duro de 8 s. Sin secretos en las URLs.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';

final class HttpJsonError extends RuntimeException
{
}

final class HttpJson
{
    public static function get(string $url, int $timeout = 8): array
    {
        $ch = curl_init($url);
        $opciones = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => AV_USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ];
        // Windows/XAMPP a veces no trae el paquete de certificados: se puede indicar en .env.
        $ca = env('CURL_CA_BUNDLE');
        if ($ca && is_file($ca)) {
            $opciones[CURLOPT_CAINFO] = $ca;
        }
        curl_setopt_array($ch, $opciones);
        $cuerpo = curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $host = (string)parse_url($url, PHP_URL_HOST);
        if ($cuerpo === false) {
            throw new HttpJsonError("Sin respuesta de $host: $error");
        }
        if ($codigo < 200 || $codigo >= 300) {
            throw new HttpJsonError("$host respondió HTTP $codigo");
        }
        $json = json_decode((string)$cuerpo, true);
        if (!is_array($json)) {
            throw new HttpJsonError("$host devolvió algo que no es JSON");
        }
        return $json;
    }
}
