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
}

function pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!extension_loaded('pdo_pgsql')) {
        throw new BaseDatosError('La extensión pdo_pgsql no está disponible.');
    }
    $host = env('SUPABASE_DB_HOST');
    $usuario = env('SUPABASE_DB_USER');
    $clave = env('SUPABASE_DB_PASSWORD');
    if (!$host || !$usuario || !$clave || str_contains($host, 'REGION')) {
        throw new BaseDatosError('Faltan SUPABASE_DB_HOST, SUPABASE_DB_USER o SUPABASE_DB_PASSWORD.');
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
        throw new BaseDatosError('No se pudo conectar a la base de datos.');
    }
    return $pdo;
}
