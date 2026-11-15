<?php
/**
 * Seguridad y privacidad de los reportes de agricultores (servidor local o preview: argumento 1 = base URL).
 * Crea reportes y fotos de PRUEBA reales y al final los BORRA (filas y objetos del bucket): 0 restos.
 *   - anon por REST: crear_reporte / registrar_foto / moderar_reporte → 42501; insertar en la tabla → denegado.
 *   - subir directo a Storage con la clave pública → denegado; la URL pública del bucket no sirve la foto.
 *   - api/reportar crea; api/reportar_foto acepta un JPEG CON GPS en EXIF y lo guarda SIN EXIF.
 *   - token: sin token o caducado → 403; tipo no imagen → 415.
 *   - límite: el 4.º reporte del mismo dispositivo en 1 h → 429.
 *   - la API pública no expone nombre, contacto, hashes ni la coordenada exacta.
 *   - un visitante no puede moderar (401); un reporte oculto desaparece de la API y su foto da 404.
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql -d extension=gd backend/tests/reportes_seguridad_test.php [base]
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';
require AV_RAIZ . '/backend/utils/http.php';
require AV_RAIZ . '/backend/utils/sesion.php';
require AV_RAIZ . '/backend/models/Reportes.php';

$B = rtrim($argv[1] ?? 'http://localhost:8765', '/');
$ok = $mal = 0;
function caso(string $n, bool $c, string $x = ''): void
{
    global $ok, $mal;
    $c ? $ok++ : $mal++;
    echo ($c ? 'OK    ' : 'FALLA ') . $n . ($x !== '' ? " — $x" : '') . "\n";
}
function http(string $metodo, string $url, $cuerpo = null, array $cab = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => $cab,
        CURLOPT_POSTFIELDS => $cuerpo]);
    $r = curl_exec($ch);
    return [(int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string)$r];
}
$U = rtrim((string)env('SUPABASE_URL'), '/');
$K = (string)env('SUPABASE_ANON_KEY');
$anon = ['apikey: ' . $K, 'Authorization: Bearer ' . $K, 'Content-Type: application/json'];
$origen = ['Origin: ' . $B, 'Content-Type: application/json'];
$db = pdo();
$ids = [];

// --- La base: nada directo con la clave pública ---
foreach (['crear_reporte' => '{"p_lat":19.55,"p_lon":-71.05,"p_estado":"seco","p_fecha":"2026-11-15","p_nota":"","p_dispositivo_hash":"x","p_ip_hash":"x","p_sector_id":null,"p_parcela_id":null,"p_nombre":"","p_contacto":"","p_token_hash":"x"}',
          'registrar_foto' => '{"p_reporte_publico":"00000000-0000-0000-0000-000000000000","p_token_hash":"x","p_ruta":"x","p_ruta_mini":"x","p_bytes":1,"p_ancho":1,"p_alto":1}',
          'moderar_reporte' => '{"p_publico":"00000000-0000-0000-0000-000000000000","p_oculto":true,"p_motivo":"x"}'] as $fn => $cuerpo) {
    [$c, $r] = http('POST', "$U/rest/v1/rpc/$fn", $cuerpo, $anon);
    caso("anon por REST no ejecuta $fn", (json_decode($r, true)['code'] ?? '') === '42501', "HTTP $c");
}
[$c] = http('POST', "$U/rest/v1/reportes_campo", '{"lat":19.55,"lon":-71.05,"lat_pub":19.55,"lon_pub":-71.05,"estado":"seco","fecha":"2026-11-15"}', $anon);
caso('anon no inserta directo en reportes_campo', $c >= 400, "HTTP $c");
[$c] = http('GET', "$U/rest/v1/reportes_contacto?select=*", null, $anon);
caso('anon no lee nombres ni contactos', $c >= 400, "HTTP $c");
[$c] = http('POST', "$U/storage/v1/object/reportes/prueba/x.jpg", 'abc', ['apikey: ' . $K, 'Authorization: Bearer ' . $K, 'Content-Type: image/jpeg']);
caso('anon no sube directo al bucket', $c >= 400, "HTTP $c");

// --- Crear un reporte por la API pública ---
$disp = 'prueba-' . bin2hex(random_bytes(8));
$rep = fn(array $x = []) => http('POST', "$B/api/reportar", json_encode(array_merge(['lat' => 19.5561, 'lon' => -71.0582, 'estado' => 'inundado',
    'fecha' => date('Y-m-d'), 'nota' => '<script>alert(1)</script> prueba QA', 'nombre' => 'Nombre Privado', 'contacto' => '809-000-0000',
    'dispositivo' => $disp], $x)), $origen);
[$c, $r] = $rep();
$j = json_decode($r, true) ?: [];
caso('api/reportar crea el reporte (público, sin login)', $c === 200 && !empty($j['id']) && !empty($j['token']), "HTTP $c");
$pub = $j['id'] ?? '';
$token = $j['token'] ?? '';
$ids[] = $pub;
[$c] = http('POST', "$B/api/reportar", json_encode(['lat' => 19.55]), ['Content-Type: application/json']);
caso('api/reportar sin Origin → 403', $c === 403, "HTTP $c");

// --- Foto con GPS en EXIF → se guarda sin EXIF ---
$img = imagecreatetruecolor(800, 600);
imagefill($img, 0, 0, imagecolorallocate($img, 80, 140, 200));
ob_start();
imagejpeg($img, null, 90);
$jpg = (string)ob_get_clean();
$exif = "Exif\0\0" . "II*\0" . pack('V', 8) . str_repeat("\0", 6) . 'GPSLatitude 19.5561 GPSLongitude -71.0582 SECRETO-GPS';
$jpgGps = substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2);
$tmp = tempnam(sys_get_temp_dir(), 'av');
file_put_contents($tmp, $jpgGps);
caso('(control) la foto de prueba SÍ lleva EXIF con GPS', str_contains($jpgGps, 'SECRETO-GPS') && str_contains($jpgGps, 'Exif'));
$subir = fn(string $archivo, string $tipo, string $tok) => http('POST', "$B/api/reportar_foto",
    ['reporte' => $pub, 'token' => $tok, 'foto' => new CURLFile($archivo, $tipo, 'foto.jpg')], ['Origin: ' . $B]);
[$c, $r] = $subir($tmp, 'image/jpeg', $token);
$fj = json_decode($r, true) ?: [];
caso('api/reportar_foto acepta la foto', $c === 200 && !empty($fj['foto']), "HTTP $c " . ($fj['error'] ?? ''));
$fid = $fj['foto'] ?? '';
[$c, $bytesFull] = http('GET', "$B/api/foto?id=$fid&t=full");
caso('la foto guardada NO tiene EXIF ni el GPS oculto', $c === 200 && !str_contains($bytesFull, 'Exif') && !str_contains($bytesFull, 'SECRETO-GPS')
    && substr($bytesFull, 0, 2) === "\xFF\xD8", "HTTP $c · " . strlen($bytesFull) . ' bytes');
[$c, $bytesMini] = http('GET', "$B/api/foto?id=$fid&t=mini");
caso('miniatura servida por el proxy', $c === 200 && strlen($bytesMini) < strlen($bytesFull), strlen($bytesMini) . ' bytes');
$qr = $db->prepare('select ruta from public.reportes_fotos where publico_id::text = :f'); $qr->execute([':f' => (string)$fid]); $ruta = (string)$qr->fetchColumn();
[$c] = http('GET', "$U/storage/v1/object/public/reportes/$ruta");
caso('la URL pública del bucket NO sirve la foto (bucket privado)', $c >= 400, "HTTP $c");
[$c] = $subir($tmp, 'image/jpeg', str_repeat('a', 48));
caso('subir con un token falso → 403', $c === 403, "HTTP $c");
$txt = tempnam(sys_get_temp_dir(), 'av');
file_put_contents($txt, str_repeat('<?php echo 1; ?>', 50));
[$c] = $subir($txt, 'image/jpeg', $token);
caso('un archivo que no es imagen → 415', $c === 415, "HTTP $c");

// --- Lo público no expone datos privados ---
[$c, $r] = http('GET', "$B/api/reportes?lang=es");
$lista = json_decode($r, true) ?: [];
$mio = array_values(array_filter($lista['reportes'] ?? [], fn($x) => ($x['id'] ?? '') === $pub))[0] ?? null;
caso('el reporte aparece al momento en la API pública', $mio !== null);
caso('la API pública no expone nombre, contacto ni hashes', !str_contains($r, 'Nombre Privado') && !str_contains($r, '809-000-0000') && !str_contains($r, 'hash'));
caso('la coordenada pública está redondeada (~100 m)', $mio && abs($mio['lat'] - round(19.5561, 3)) < 1e-9 && abs($mio['lon'] - round(-71.0582, 3)) < 1e-9,
    $mio ? "{$mio['lat']}, {$mio['lon']}" : '');
caso('la nota llega como texto (se pinta con x-text/esc)', $mio && str_contains((string)$mio['nota'], '<script>'));

// --- Límite: 3 por dispositivo por hora ---
foreach ([2, 3] as $n) {
    [$c, $r] = $rep(['estado' => 'encharcado']);
    $ids[] = json_decode($r, true)['id'] ?? '';
}
[$c] = $rep(['estado' => 'humedo']);
caso('el 4.º reporte del mismo dispositivo en 1 h → 429', $c === 429, "HTTP $c");

// --- Moderación ---
[$c] = http('POST', "$B/api/moderar", json_encode(['id' => $pub, 'oculto' => true]), $origen);
caso('un visitante no puede ocultar (401)', $c === 401, "HTTP $c");
[$c, $r] = http('GET', "$B/api/moderar");
$mj = json_decode($r, true) ?: [];
caso('un visitante no ve la lista de moderación (sin datos)', ($mj['permitido'] ?? null) === false && ($mj['reportes'] ?? null) === [], "HTTP $c");
$db->prepare('update public.reportes_campo set oculto = true where publico_id = :p')->execute([':p' => $pub]);   // simula la moderación del equipo
[$c] = http('GET', "$B/api/foto?id=$fid&t=full");
caso('la foto de un reporte oculto → 404', $c === 404, "HTTP $c");
[$c, $r] = http('GET', "$B/api/reportes?lang=es");
caso('el reporte oculto desaparece de la API pública', !str_contains($r, $pub));

// --- Limpieza (filas y objetos) ---
$fotos = $db->query("select f.ruta, f.ruta_mini from public.reportes_fotos f join public.reportes_campo r on r.id = f.reporte_id
                      where r.nota like '%prueba QA%'")->fetchAll();
foreach ($fotos as $f) {
    Reportes::borrar($f['ruta']);
    Reportes::borrar($f['ruta_mini']);
}
$db->exec("delete from public.reportes_campo where nota like '%prueba QA%'");
@unlink($tmp);
@unlink($txt);
$resto = (int)$db->query("select count(*) from public.reportes_campo where nota like '%prueba QA%'")->fetchColumn();
[$c] = http('GET', "$B/api/foto?id=$fid&t=full");
caso('limpieza: 0 filas de prueba y la foto ya no existe', $resto === 0 && $c === 404);
echo "\n$ok OK, $mal fallas\n";
exit($mal ? 1 : 0);
