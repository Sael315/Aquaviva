<?php
/**
 * Conexión PDO a Supabase por el pooler (Supavisor) en modo transacción, puerto 6543.
 * - Perezosa: solo se abre cuando un endpoint la pide.
 * - EMULATE_PREPARES = true: el modo transacción no admite sentencias preparadas del servidor.
 * - OJO (Fase 2): este usuario se salta la RLS. Todo endpoint público debe ser de solo
 *   lectura y con parámetros; las escrituras públicas van por RPC validadas.
 */
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/constants.php';

final class BaseDatosError extends RuntimeException
{
    /** Tipo de error sin datos sensibles: configuracion | extension | autenticacion_fallida |
     *  usuario_o_proyecto_no_encontrado | host_no_encontrado | timeout | conexion_rechazada | ssl | otro */
    public string $tipo = 'otro';

    public function __construct(string $mensaje, string $tipo = 'otro')
    {
        parent::__construct($mensaje);
        $this->tipo = $tipo;
    }
}

/** Clasifica el mensaje de libpq/Supavisor sin devolver su texto (puede incluir host o usuario). */
function tipoErrorPdo(string $m): string
{
    $m = strtolower($m);
    return match (true) {
        str_contains($m, 'password authentication failed'), str_contains($m, 'authentication failed') => 'autenticacion_fallida',
        str_contains($m, 'tenant or user not found'), str_contains($m, 'does not exist') => 'usuario_o_proyecto_no_encontrado',
        str_contains($m, 'could not translate host name'), str_contains($m, 'name or service not known'),
        str_contains($m, 'nodename nor servname') => 'host_no_encontrado',
        str_contains($m, 'timeout'), str_contains($m, 'timed out') => 'timeout',
        str_contains($m, 'connection refused') => 'conexion_rechazada',
        str_contains($m, 'ssl') => 'ssl',
        default => 'otro',
    };
}

function pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!extension_loaded('pdo_pgsql')) {
        throw new BaseDatosError('La extensión pdo_pgsql no está disponible.', 'extension');
    }
    $host = env('SUPABASE_DB_HOST');
    $usuario = env('SUPABASE_DB_USER');
    $clave = env('SUPABASE_DB_PASSWORD');
    if (!$host || !$usuario || !$clave || str_contains($host, 'REGION')) {
        throw new BaseDatosError('Faltan SUPABASE_DB_HOST, SUPABASE_DB_USER o SUPABASE_DB_PASSWORD.', 'configuracion');
    }
    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s;sslmode=require;connect_timeout=5',
        $host,
        env('SUPABASE_DB_PORT', '6543'),
        env('SUPABASE_DB_NAME', 'postgres')
    );
    try {
        $pdo = new PDO($dsn, $usuario, $clave, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (PDOException $e) {
        // No propagar el mensaje original: puede incluir el host o el usuario.
        error_log('[AquaViva] PDO: ' . $e->getMessage());
        throw new BaseDatosError('No se pudo conectar a la base de datos.', tipoErrorPdo($e->getMessage()));
    }
    return $pdo;
}
