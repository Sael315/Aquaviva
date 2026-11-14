<?php
/**
 * Lector mínimo de .env (sin dependencias). Las variables reales del entorno
 * (p. ej. las de Vercel) tienen prioridad sobre el archivo.
 */
declare(strict_types=1);

function cargarEnv(string $ruta): void
{
    static $cargado = false;
    if ($cargado) {
        return;
    }
    $cargado = true;
    if (!is_file($ruta)) {
        return;
    }
    foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode('=', $linea, 2));
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
            $v = substr($v, 1, -1);
        }
        if (getenv($k) === false) {
            $_ENV[$k] = $v;
        }
    }
}

function env(string $clave, ?string $defecto = null): ?string
{
    $v = getenv($clave);
    if ($v === false) {
        $v = $_ENV[$clave] ?? null;
    }
    return ($v === null || $v === '') ? $defecto : (string)$v;
}

cargarEnv(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env');
