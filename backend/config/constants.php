<?php
/**
 * Constantes de AquaViva. Los pesos y reglas del motor se añaden en la Fase 4
 * (comentados como «propuesta inicial, calibrar»).
 */
declare(strict_types=1);

const AV_VERSION = '0.1.0';

/** Carpeta temporal escribible (en Vercel solo /tmp lo es). */
function dirTemporal(): string
{
    $d = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'aquaviva';
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/* ---------- Regiones y utilidades de la Fase 3 (datos NASA / NOAA) ---------- */

/** Respaldo cuando no hay base de datos. Centro aproximado de cada región (Mao: dato del equipo). */
const AV_REGIONES_RESPALDO = [
    'mao'           => ['nombre' => 'Mao',           'lat' => 19.55, 'lon' => -71.08],
    'esperanza'     => ['nombre' => 'Esperanza',     'lat' => 19.60, 'lon' => -70.97],
    'laguna-salada' => ['nombre' => 'Laguna Salada', 'lat' => 19.59, 'lon' => -71.13],
];

const AV_USER_AGENT = 'AquaViva/0.1 (NASA Space Apps 2026)';

/** Umbrales de la regla de ventana de siembra (docs/FUENTES_DATOS §3.1). Propuesta inicial, calibrar. */
const AV_GEFS_UMBRAL_MM = 50.0;      // mm acumulados en la ventana
const AV_GEFS_VENTANA_DIAS = 3;
const AV_GEFS_UMBRAL_PROB = 60.0;    // % de miembros que superan el umbral

/** Conexión PDO o null si la base no está disponible (los servicios deben seguir funcionando). */
function pdoOpcional(): ?PDO
{
    static $intentado = false;
    static $pdo = null;
    if ($intentado) {
        return $pdo;
    }
    $intentado = true;
    try {
        require_once __DIR__ . '/database.php';
        $pdo = pdo();
    } catch (Throwable $e) {
        error_log('[AquaViva] Sin base de datos: ' . get_class($e));
        $pdo = null;
    }
    return $pdo;
}

/** Centro (centro de la caja envolvente) de un Polygon/MultiPolygon GeoJSON, o null. */
function centroGeojson(mixed $geo): ?array
{
    if (is_string($geo)) {
        $geo = json_decode($geo, true);
    }
    if (!is_array($geo) || !isset($geo['coordinates'])) {
        return null;
    }
    $pts = [];
    $recorrer = function ($n) use (&$recorrer, &$pts): void {
        if (is_array($n) && count($n) >= 2 && is_numeric($n[0]) && is_numeric($n[1])) {
            $pts[] = [(float)$n[0], (float)$n[1]];
            return;
        }
        if (is_array($n)) {
            foreach ($n as $h) {
                $recorrer($h);
            }
        }
    };
    $recorrer($geo['coordinates']);
    if (!$pts) {
        return null;
    }
    $xs = array_column($pts, 0);
    $ys = array_column($pts, 1);
    return ['lat' => round((min($ys) + max($ys)) / 2, 3), 'lon' => round((min($xs) + max($xs)) / 2, 3)];
}

/**
 * Resuelve el slug de una región: ['slug','nombre','id'(int|null),'lat','lon','bd'(bool)] o null si no existe.
 * Con base de datos valida contra la tabla regiones; sin ella, contra la lista de respaldo.
 */
function resolverRegion(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]{1,40}$/', $slug)) {
        return null;
    }
    $respaldo = AV_REGIONES_RESPALDO[$slug] ?? null;
    $db = pdoOpcional();
    if ($db) {
        try {
            $st = $db->prepare('select id, slug, nombre, geojson from public.regiones where slug = :s');
            $st->execute([':s' => $slug]);
            $f = $st->fetch();
            if (!$f) {
                return null;
            }
            $c = centroGeojson($f['geojson']) ?? ($respaldo ? ['lat' => $respaldo['lat'], 'lon' => $respaldo['lon']] : ['lat' => 19.55, 'lon' => -71.08]);
            return ['slug' => $f['slug'], 'nombre' => $f['nombre'], 'id' => (int)$f['id'], 'lat' => $c['lat'], 'lon' => $c['lon'], 'bd' => true];
        } catch (Throwable $e) {
            error_log('[AquaViva] regiones: ' . get_class($e));
        }
    }
    return $respaldo ? ['slug' => $slug, 'nombre' => $respaldo['nombre'], 'id' => null, 'lat' => $respaldo['lat'], 'lon' => $respaldo['lon'], 'bd' => false] : null;
}

/** Horas de caché de NASA (6) y GFS (1), de .env. */
function horasCacheNasa(): float
{
    return max(0.0, (float)(env('NASA_CACHE_HORAS', '6')));
}

function horasCacheGfs(): float
{
    return max(0.0, (float)(env('GFS_CACHE_HORAS', '1')));
}
