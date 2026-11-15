<?php
/**
 * Sesión del equipo (Supabase Auth) y escrituras por RPC con el token del usuario.
 *
 * - Ver es público. Solo el equipo escribe: cuentas creadas por el dueño (registro cerrado) que además estén en public.equipo.
 * - El navegador NUNCA habla con Supabase para escribir: llama a api/gestion (PHP), que llama a /rest/v1/rpc/<fn>
 *   con la clave pública y el JWT del usuario. La base comprueba la firma del JWT y es_equipo() en cada RPC.
 *   (La conexión PDO del servidor es privilegiada: por eso NO se usa para escribir lo que pide un usuario.)
 * - Tokens en cookies HttpOnly, SameSite=Lax, Secure en HTTPS. Las escrituras exigen POST + JSON + Origin propio (CSRF).
 */
declare(strict_types=1);

const AV_COOKIE_AT = 'av_at';
const AV_COOKIE_RT = 'av_rt';

final class GestionError extends RuntimeException
{
    public function __construct(string $mensaje, public readonly int $http = 400, public readonly string $sqlstate = '')
    {
        parent::__construct($mensaje);
    }
}

function avHttps(): bool
{
    return (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Petición a Supabase (Auth o REST) con la clave pública; $token = JWT del usuario si aplica. @return array{0:int,1:mixed} */
function sbPeticion(string $metodo, string $ruta, ?array $cuerpo = null, ?string $token = null, int $timeout = 12): array
{
    $base = rtrim((string)env('SUPABASE_URL'), '/');
    $clave = (string)env('SUPABASE_ANON_KEY');
    if ($base === '' || $clave === '') {
        throw new GestionError('Servicio de cuentas no configurado.', 503);
    }
    $ch = curl_init($base . $ruta);
    $cab = ['apikey: ' . $clave, 'Accept: application/json', 'Content-Type: application/json'];
    if ($token !== null) {
        $cab[] = 'Authorization: Bearer ' . $token;
    }
    $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_CUSTOMREQUEST => $metodo,
           CURLOPT_HTTPHEADER => $cab, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP];
    if ($cuerpo !== null) {
        $op[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
    }
    $ca = env('CURL_CA_BUNDLE');
    if ($ca && is_file($ca)) {
        $op[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $op);
    $r = curl_exec($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($r === false) {
        throw new GestionError('El servicio de cuentas no respondió.', 503);
    }
    return [$codigo, json_decode((string)$r, true)];
}

function avPonerCookie(string $nombre, string $valor, int $segundos): void
{
    setcookie($nombre, $valor, ['expires' => $segundos > 0 ? time() + $segundos : time() - 3600, 'path' => '/',
        'secure' => avHttps(), 'httponly' => true, 'samesite' => 'Lax']);
    if ($segundos > 0) {
        $_COOKIE[$nombre] = $valor;
    } else {
        unset($_COOKIE[$nombre]);
    }
}

function avGuardarTokens(array $j): void
{
    avPonerCookie(AV_COOKIE_AT, (string)$j['access_token'], max(60, (int)($j['expires_in'] ?? 3600)));
    avPonerCookie(AV_COOKIE_RT, (string)$j['refresh_token'], 7 * 86400);
}

/** Datos del JWT SIN verificar la firma: solo para la interfaz (la base verifica la firma al escribir). */
function avJwtDatos(string $jwt): ?array
{
    $partes = explode('.', $jwt);
    if (count($partes) !== 3) {
        return null;
    }
    $d = json_decode((string)base64_decode(strtr($partes[1], '-_', '+/')), true);
    return is_array($d) ? $d : null;
}

/** Inicia sesión. Devuelve null si va bien o la clave de i18n del error. */
function sesionIniciar(string $correo, string $clave): ?string
{
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $clave === '' || strlen($clave) > 200) {
        return 'login.err_datos';
    }
    [$c, $j] = sbPeticion('POST', '/auth/v1/token?grant_type=password', ['email' => $correo, 'password' => $clave]);
    if ($c === 429) {
        return 'login.err_limite';
    }
    if ($c !== 200 || empty($j['access_token'])) {
        return 'login.err_credenciales';
    }
    // Solo cuentas del equipo: si no está en public.equipo, no se abre sesión
    [$c2, $es] = sbPeticion('POST', '/rest/v1/rpc/es_equipo', [], (string)$j['access_token']);
    if ($c2 !== 200 || $es !== true) {
        sbPeticion('POST', '/auth/v1/logout', [], (string)$j['access_token']);
        return 'login.err_no_equipo';
    }
    avGuardarTokens($j);
    return null;
}

/** Sesión actual (refresca el token si caducó). @return array{uid:string,correo:string,token:string}|null */
function sesionActual(): ?array
{
    static $memo = false;
    if ($memo !== false) {
        return $memo;
    }
    $at = (string)($_COOKIE[AV_COOKIE_AT] ?? '');
    $d = $at !== '' ? avJwtDatos($at) : null;
    if (!$d || (int)($d['exp'] ?? 0) < time() + 30) {
        $rt = (string)($_COOKIE[AV_COOKIE_RT] ?? '');
        if ($rt === '' || strlen($rt) > 500) {
            return $memo = null;
        }
        try {
            [$c, $j] = sbPeticion('POST', '/auth/v1/token?grant_type=refresh_token', ['refresh_token' => $rt]);
        } catch (GestionError) {
            return $memo = null;
        }
        if ($c !== 200 || empty($j['access_token'])) {
            avPonerCookie(AV_COOKIE_AT, '', 0);
            avPonerCookie(AV_COOKIE_RT, '', 0);
            return $memo = null;
        }
        avGuardarTokens($j);
        $at = (string)$j['access_token'];
        $d = avJwtDatos($at);
    }
    return $memo = ['uid' => (string)($d['sub'] ?? ''), 'correo' => (string)($d['email'] ?? ''), 'token' => $at];
}

function sesionCerrar(): void
{
    $at = (string)($_COOKIE[AV_COOKIE_AT] ?? '');
    if ($at !== '') {
        try {
            sbPeticion('POST', '/auth/v1/logout', [], $at, 5);
        } catch (Throwable) {
            // la cookie se borra igual
        }
    }
    avPonerCookie(AV_COOKIE_AT, '', 0);
    avPonerCookie(AV_COOKIE_RT, '', 0);
}

/** El Origin (o Referer) de la petición es este mismo sitio. */
function avMismoOrigen(): bool
{
    $host = (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');
    $origen = cabecera('Origin') ?? cabecera('Referer');
    if ($host === '' || $origen === null) {
        return false;
    }
    return strcasecmp((string)parse_url($origen, PHP_URL_HOST) . (parse_url($origen, PHP_URL_PORT) ? ':' . parse_url($origen, PHP_URL_PORT) : ''), $host) === 0;
}

/** Escritura del equipo: POST + JSON + mismo origen + sesión. Si no, responde 401/403 y termina. */
function exigirEquipo(): array
{
    header('Cache-Control: private, no-store');
    exigirMetodo('POST');
    if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') || !avMismoOrigen()) {
        errorJson('Petición no permitida.', 403, ['codigo' => 'origen']);
    }
    $s = sesionActual();
    if ($s === null) {
        errorJson('Inicia sesión con una cuenta del equipo para guardar.', 401, ['codigo' => 'sin_sesion']);
    }
    return $s;
}

/** Llama a una RPC con el token del usuario. Traduce los errores de la base a HTTP. */
function rpcEquipo(string $fn, array $params, string $token)
{
    [$c, $j] = sbPeticion('POST', '/rest/v1/rpc/' . $fn, $params, $token, 20);
    if ($c >= 200 && $c < 300) {
        return $j;
    }
    $estado = (string)($j['code'] ?? '');
    $msg = (string)($j['message'] ?? 'Error');
    if ($c === 401 || $estado === 'PGRST301' || $estado === 'PGRST303') {
        throw new GestionError('La sesión caducó. Vuelve a iniciar sesión.', 401, $estado);
    }
    if ($estado === '42501') {
        throw new GestionError('No tienes permiso para esta acción.', 403, $estado);
    }
    if (in_array($estado, ['22023', 'P0002', '23503', '23505', '22P02', '22007', '22008'], true)) {
        throw new GestionError(mb_substr($msg, 0, 200), 422, $estado);
    }
    error_log('[AquaViva] rpc ' . $fn . ' HTTP ' . $c . ' ' . $estado);
    throw new GestionError('No se pudo guardar.', 500, $estado);
}

/* ======================================================================
 * App de un solo usuario (2026-11-15): SIN login. Cualquiera puede escribir, pero solo por el servidor:
 * POST + JSON + mismo origen (CSRF) + límite por IP y minuto (RPC limite_escritura). Las RPC no son ejecutables
 * desde el navegador (EXECUTE revocado a anon/authenticated); PHP las llama por su conexión con parámetros ligados.
 * ==================================================================== */

/** Escritura: POST + JSON + mismo origen + límite por IP. Si no, responde 403/429 y termina. */
function exigirEscritura(): void
{
    header('Cache-Control: no-store');
    exigirMetodo('POST');
    if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') || !avMismoOrigen()) {
        errorJson('Petición no permitida.', 403, ['codigo' => 'origen']);
    }
    require_once AV_RAIZ . '/backend/config/database.php';
    require_once AV_RAIZ . '/backend/models/Reportes.php';
    try {
        pdo()->prepare('select public.limite_escritura(:h)')->execute([':h' => Reportes::hmac('ip|' . Reportes::ipCliente())]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === 'AV429') {
            header('Retry-After: 60');
            errorJson('Demasiados cambios seguidos. Espera un minuto.', 429, ['codigo' => 'limite']);
        }
        throw $e;
    }
}

/**
 * Llama a una RPC por la conexión del servidor (notación con nombre). $casts: tipo Postgres por parámetro
 * (jsonb, smallint[], text[], date, bigint…). Traduce los errores de la base a GestionError.
 */
function rpcServidor(string $fn, array $params, array $casts = [])
{
    if (!preg_match('/^[a-z_]+$/', $fn)) {
        throw new GestionError('Función no válida.', 400);
    }
    $args = [];
    $vals = [];
    foreach ($params as $k => $v) {
        if (!preg_match('/^p_[a-z_]+$/', $k)) {
            throw new GestionError('Parámetro no válido.', 400);
        }
        $c = $casts[$k] ?? null;
        if ($v !== null && ($c === 'jsonb' || is_array($v) || is_object($v)) && !in_array($c, ['smallint[]', 'text[]'], true)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE);
            $c = 'jsonb';
        } elseif ($v !== null && in_array($c, ['smallint[]', 'text[]'], true)) {
            foreach ((array)$v as $x) {
                if (!preg_match('/^[a-z0-9_.-]+$/', (string)$x)) {
                    throw new GestionError('Valor no válido.', 422);
                }
            }
            $v = '{' . implode(',', (array)$v) . '}';
        } elseif (is_bool($v)) {
            $v = $v ? 'true' : 'false';
            $c ??= 'boolean';
        }
        $args[] = "$k => :$k" . ($c ? "::$c" : '');
        $vals[":$k"] = $v;
    }
    try {
        $st = pdo()->prepare("select public.$fn(" . implode(', ', $args) . ') as r');
        $st->execute($vals);
        $r = $st->fetchColumn();
    } catch (PDOException $e) {
        $estado = (string)$e->getCode();
        $msg = preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ ERROR:\s*/', '', $e->getMessage());
        $msg = trim(explode("\n", (string)$msg)[0]);
        if (in_array($estado, ['22023', 'P0002', '23503', '23505', '22P02', '22007', '22008', '42501'], true)) {
            throw new GestionError(mb_substr($msg, 0, 200), $estado === '42501' ? 403 : 422, $estado);
        }
        error_log('[AquaViva] rpc ' . $fn . ' ' . $estado);
        throw new GestionError('No se pudo guardar.', 500, $estado);
    }
    return is_string($r) && $r !== '' && ($r[0] === '{' || $r[0] === '[') ? json_decode($r, true) : $r;
}
