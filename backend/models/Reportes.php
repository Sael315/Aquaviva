<?php
/**
 * Reportes de agricultores: utilidades del servidor (IP con HMAC, imágenes sin EXIF, Storage privado).
 * - La IP nunca se guarda en crudo: HMAC-SHA256 con un secreto del servidor (y se borra a las 48 h).
 * - El id de dispositivo lo inventa el navegador: también se guarda con HMAC y, para contar «agricultores distintos»,
 *   se usa el menor entre dispositivos distintos e IP distintas.
 * - Fotos: se validan tamaño y dimensiones ANTES de decodificar y se recodifican a JPEG con GD (eso quita el EXIF,
 *   incluido el GPS oculto). Si GD no está, la foto se rechaza (nunca se guarda sin limpiar).
 * - Storage: bucket privado «reportes»; se sube y se lee solo desde aquí con la clave de servicio (nunca sale al navegador).
 */
declare(strict_types=1);

final class Reportes
{
    public const MAX_BYTES = 5242880;
    public const MAX_LADO = 8000;
    public const MAX_PIXELES = 40000000;
    public const ESTADOS = ['inundado', 'encharcado', 'humedo', 'seco'];

    private static function secreto(): string
    {
        $s = (string)(env('SUPABASE_SERVICE_KEY') ?: env('SUPABASE_DB_PASSWORD') ?: '');
        if ($s === '') {
            throw new GestionError('Servicio de reportes no configurado.', 503);
        }
        return $s;
    }

    public static function hmac(string $valor): string
    {
        return hash_hmac('sha256', 'aquaviva|' . $valor, self::secreto());
    }

    /** IP del cliente. En Vercel, x-real-ip / x-forwarded-for los pone (y sobrescribe) la plataforma. */
    public static function ipCliente(): string
    {
        $ip = (string)($_SERVER['HTTP_X_REAL_IP'] ?? '');
        if ($ip === '' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $ip !== '' ? $ip : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public static function fotosDisponibles(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagejpeg') && (string)env('SUPABASE_SERVICE_KEY') !== '';
    }

    /**
     * Valida y recodifica una imagen subida. @return array{full:string, mini:string, ancho:int, alto:int}
     */
    public static function procesarImagen(string $tmp, int $tam): array
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new GestionError('Las fotos no están disponibles en este servidor.', 503);
        }
        if ($tam <= 0 || $tam > self::MAX_BYTES || !is_file($tmp) || filesize($tmp) > self::MAX_BYTES) {
            throw new GestionError('La foto supera 5 MB.', 413);
        }
        $info = @getimagesize($tmp);                       // solo lee la cabecera: no decodifica
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new GestionError('Solo se aceptan imágenes JPEG, PNG o WebP.', 415);
        }
        [$w, $h] = $info;
        if ($w < 32 || $h < 32 || $w > self::MAX_LADO || $h > self::MAX_LADO || $w * $h > self::MAX_PIXELES) {
            throw new GestionError('Dimensiones de imagen no válidas.', 422);
        }
        $img = @imagecreatefromstring((string)file_get_contents($tmp));
        if (!$img) {
            throw new GestionError('La imagen está dañada.', 422);
        }
        $full = self::jpeg($img, 1600, 80);
        $mini = self::jpeg($img, 360, 70);
        $ancho = imagesx($img);
        $alto = imagesy($img);
        return ['full' => $full, 'mini' => $mini, 'ancho' => $ancho, 'alto' => $alto];
    }

    /** Redimensiona (sin agrandar) y codifica a JPEG nuevo: el EXIF original no se copia. */
    private static function jpeg($img, int $max, int $calidad): string
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $k = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $k));
        $nh = max(1, (int)round($h * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // fondo blanco para PNG con transparencia
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, $calidad);
        return (string)ob_get_clean();
    }

    /** Petición a Storage con la clave de servicio (solo servidor). @return array{0:int,1:string} */
    private static function storage(string $metodo, string $ruta, ?string $cuerpo = null): array
    {
        $base = rtrim((string)env('SUPABASE_URL'), '/');
        $clave = (string)env('SUPABASE_SERVICE_KEY');
        if ($base === '' || $clave === '') {
            throw new GestionError('Almacenamiento de fotos no configurado.', 503);
        }
        if (!preg_match('#^[0-9a-f-]{36}/[0-9a-f]{32}(_m)?\.jpg$#', $ruta)) {
            throw new GestionError('Ruta no válida.', 400);
        }
        $ch = curl_init($base . '/storage/v1/object/reportes/' . $ruta);
        $cab = ['Authorization: Bearer ' . $clave, 'apikey: ' . $clave];
        $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_CUSTOMREQUEST => $metodo,
               CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP];
        if ($cuerpo !== null) {
            $cab[] = 'Content-Type: image/jpeg';
            $cab[] = 'x-upsert: false';
            $cab[] = 'cache-control: max-age=3600';
            $op[CURLOPT_POSTFIELDS] = $cuerpo;
        }
        $op[CURLOPT_HTTPHEADER] = $cab;
        $ca = env('CURL_CA_BUNDLE');
        if ($ca && is_file($ca)) {
            $op[CURLOPT_CAINFO] = $ca;
        }
        curl_setopt_array($ch, $op);
        $r = curl_exec($ch);
        $c = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$c, $r === false ? '' : (string)$r];
    }

    public static function subir(string $ruta, string $bytes): void
    {
        [$c] = self::storage('POST', $ruta, $bytes);
        if ($c < 200 || $c >= 300) {
            error_log('[AquaViva] storage subir HTTP ' . $c);
            throw new GestionError('No se pudo guardar la foto.', 502);
        }
    }

    public static function bajar(string $ruta): ?string
    {
        [$c, $b] = self::storage('GET', $ruta);
        return $c === 200 ? $b : null;
    }

    public static function borrar(string $ruta): void
    {
        try {
            self::storage('DELETE', $ruta);
        } catch (Throwable) {
            // limpieza de pruebas: no es crítica
        }
    }
}
