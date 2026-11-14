<?php
/**
 * Pronóstico NOAA GFS (determinista) y GEFS (conjunto) vía Open-Meteo, sin clave.
 * NO es un producto de la NASA: se rotula siempre "NOAA GFS/GEFS vía Open-Meteo".
 * Caché duradera en la tabla pronostico; sin base de datos se consulta en vivo.
 *  - Filas GFS : fecha_objetivo = día, lluvia_mm = precipitation_sum, prob_lluvia = precipitation_probability_max.
 *  - Filas GEFS: fecha_objetivo = día de INICIO de la ventana de 3 días, lluvia_mm = media de miembros (mm en 3 d),
 *                prob_lluvia = % de miembros con más de 50 mm en esa ventana.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/HttpJson.php';

final class GfsService
{
    public const URL_GFS = 'https://api.open-meteo.com/v1/gfs';
    public const URL_GEFS = 'https://ensemble-api.open-meteo.com/v1/ensemble';
    public const ATRIBUCION = 'Weather data by Open-Meteo.com (CC BY 4.0)';
    private const TZ = 'America/Santo_Domingo';

    public static function consultar(array $region): array
    {
        $tz = new DateTimeZone(self::TZ);
        $hoy = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $db = pdoOpcional();
        $dbRegion = $db && $region['id'] !== null;
        $cache = 'no_disponible';
        $estado = 'insuficiente';
        $gfs = null;
        $gefs = null;
        $obtenido = null;
        $guardado = null;

        if ($dbRegion) {
            $cache = 'sin_datos';
            try {
                $guardado = self::leerBd($db, $region['id'], $hoy);
            } catch (Throwable $e) {
                error_log('[AquaViva] pronostico leer: ' . get_class($e));
                $cache = 'no_disponible';
                $dbRegion = false;
            }
            if ($guardado && $guardado['gfs'] && time() - strtotime($guardado['obtenido_en']) < horasCacheGfs() * 3600) {
                [$gfs, $gefs, $obtenido] = [$guardado['gfs'], $guardado['gefs'], $guardado['obtenido_en']];
                $estado = 'cache';
                $cache = 'fresca';
            }
        }

        if ($gfs === null) {
            try {
                $gfs = self::pedirGfs($region['lat'], $region['lon']);
                try {
                    $gefs = self::pedirGefs($region['lat'], $region['lon']);
                } catch (Throwable $e) {
                    error_log('[AquaViva] GEFS: ' . $e->getMessage());
                    $gefs = null;
                }
                $obtenido = gmdate('Y-m-d\TH:i:s\Z');
                $estado = 'ok';
                if ($dbRegion) {
                    try {
                        self::guardarBd($db, $region['id'], $gfs, $gefs);
                        $cache = 'actualizada';
                    } catch (Throwable $e) {
                        error_log('[AquaViva] pronostico guardar: ' . get_class($e));
                        $cache = 'no_guardada';
                    }
                }
            } catch (Throwable $e) {
                error_log('[AquaViva] GFS: ' . $e->getMessage());
                if ($guardado && $guardado['gfs']) {
                    [$gfs, $gefs, $obtenido] = [$guardado['gfs'], $guardado['gefs'], $guardado['obtenido_en']];
                    $estado = 'cache_vieja';
                    $cache = 'guardada_vieja';
                }
            }
        }

        $base = [
            'region' => $region['slug'],
            'punto' => ['lat' => $region['lat'], 'lon' => $region['lon']],
            'estado' => $estado,
            'cache' => $cache,
            'obtenido_en' => $obtenido,
            'corrida' => null,
            'corrida_nota' => 'Open-Meteo no informa la hora de la corrida del GFS; se muestra la hora de consulta (obtenido_en).',
            'fuente' => [
                'nombre' => 'NOAA GFS/GEFS vía Open-Meteo',
                'organismo' => 'NOAA / NCEP (no es un producto de la NASA)',
                'enlace' => 'https://open-meteo.com/en/docs/gfs-api',
                'enlace_noaa' => 'https://www.ncei.noaa.gov/products/weather-climate-models/global-forecast',
            ],
            'atribucion' => self::ATRIBUCION,
            'tipo' => 'pronosticado (modelo)',
            'resolucion' => '~13-25 km, hasta 16 días',
            'limites' => [
                'La precisión baja mucho después de 5–7 días.',
                'Celdas de ~13–25 km: no distingue parcelas.',
                'No es un aviso oficial: para alertas, INDOMET y COE.',
            ],
        ];
        if ($gfs === null) {
            return array_merge($base, ['estado' => 'insuficiente', 'dias' => null, 'mensaje' => 'Información insuficiente: el pronóstico NOAA no respondió y no hay datos guardados.']);
        }
        return $base + self::calcular($gfs, $gefs, $hoy);
    }

    /** @return array<string,array{lluvia_mm:?float,prob:?float}> fecha => valores */
    private static function pedirGfs(float $lat, float $lon): array
    {
        $j = HttpJson::get(self::URL_GFS . '?' . http_build_query([
            'latitude' => $lat, 'longitude' => $lon,
            'daily' => 'precipitation_sum,precipitation_probability_max',
            'timezone' => self::TZ, 'forecast_days' => 16,
        ]), 8);
        $t = $j['daily']['time'] ?? null;
        if (!is_array($t) || !$t) {
            throw new HttpJsonError('GFS sin datos diarios');
        }
        $out = [];
        foreach ($t as $i => $f) {
            $ll = $j['daily']['precipitation_sum'][$i] ?? null;
            $pr = $j['daily']['precipitation_probability_max'][$i] ?? null;
            $out[$f] = ['lluvia_mm' => is_numeric($ll) ? (float)$ll : null, 'prob' => is_numeric($pr) ? (float)$pr : null];
        }
        return $out;
    }

    /** @return array<string,array{media_mm:float,pct_miembros_gt50:float,miembros:int}> fecha de inicio de ventana => valores */
    private static function pedirGefs(float $lat, float $lon): array
    {
        $j = HttpJson::get(self::URL_GEFS . '?' . http_build_query([
            'latitude' => $lat, 'longitude' => $lon, 'models' => 'gfs025',
            'daily' => 'precipitation_sum', 'timezone' => self::TZ, 'forecast_days' => 16,
        ]), 8);
        $t = $j['daily']['time'] ?? null;
        if (!is_array($t) || !$t) {
            throw new HttpJsonError('GEFS sin datos diarios');
        }
        $miembros = [];
        foreach ($j['daily'] as $clave => $serie) {
            if (preg_match('/^precipitation_sum_member\d+$/', (string)$clave) && is_array($serie)) {
                $miembros[] = $serie;
            }
        }
        if (!$miembros) {
            throw new HttpJsonError('GEFS sin miembros');
        }
        $n = AV_GEFS_VENTANA_DIAS;
        $out = [];
        for ($i = 0; $i + $n <= count($t); $i++) {
            $sumas = [];
            foreach ($miembros as $m) {
                $v = array_slice($m, $i, $n);
                if (count($v) === $n && !in_array(null, $v, true)) {
                    $sumas[] = array_sum($v);
                }
            }
            if (count($sumas) >= 5) {
                $sobre = count(array_filter($sumas, fn($s) => $s > AV_GEFS_UMBRAL_MM));
                $out[$t[$i]] = [
                    'media_mm' => round(array_sum($sumas) / count($sumas), 1),
                    'pct_miembros_gt50' => round(100 * $sobre / count($sumas), 1),
                    'miembros' => count($sumas),
                ];
            }
        }
        return $out;
    }

    private static function leerBd(PDO $db, int $regionId, string $hoy): ?array
    {
        $st = $db->prepare(
            "select modelo, to_char(fecha_objetivo,'YYYY-MM-DD') as f, lluvia_mm, prob_lluvia, obtenido_en
               from public.pronostico where region_id = :r and fecha_objetivo >= :h order by fecha_objetivo"
        );
        $st->execute([':r' => $regionId, ':h' => $hoy]);
        $gfs = [];
        $gefs = [];
        $max = null;
        foreach ($st->fetchAll() as $f) {
            if ($max === null || strtotime($f['obtenido_en']) > strtotime($max)) {
                $max = $f['obtenido_en'];
            }
            if ($f['modelo'] === 'GFS') {
                $gfs[$f['f']] = ['lluvia_mm' => $f['lluvia_mm'] === null ? null : (float)$f['lluvia_mm'], 'prob' => $f['prob_lluvia'] === null ? null : (float)$f['prob_lluvia']];
            } else {
                $gefs[$f['f']] = ['media_mm' => (float)$f['lluvia_mm'], 'pct_miembros_gt50' => (float)$f['prob_lluvia'], 'miembros' => null];
            }
        }
        if (!$gfs) {
            return null;
        }
        return ['gfs' => $gfs, 'gefs' => $gefs ?: null, 'obtenido_en' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string)$max))];
    }

    private static function guardarBd(PDO $db, int $regionId, array $gfs, ?array $gefs): void
    {
        $filas = [];
        foreach ($gfs as $f => $v) {
            $filas[] = [$f, $v['lluvia_mm'], $v['prob'], 'GFS'];
        }
        foreach ($gefs ?? [] as $f => $v) {
            $filas[] = [$f, $v['media_mm'], $v['pct_miembros_gt50'], 'GEFS'];
        }
        $vals = [];
        $par = [];
        foreach ($filas as $f) {
            $vals[] = '(?, ?::date, ?, ?, ?)';
            array_push($par, $regionId, $f[0], $f[1], $f[2], $f[3]);
        }
        $db->prepare(
            'insert into public.pronostico (region_id, fecha_objetivo, lluvia_mm, prob_lluvia, modelo) values ' . implode(',', $vals)
            . ' on conflict (region_id, fecha_objetivo, modelo) do update set lluvia_mm = excluded.lluvia_mm,'
            . ' prob_lluvia = excluded.prob_lluvia, obtenido_en = now()'
        )->execute($par);
    }

    private static function calcular(array $gfs, ?array $gefs, string $hoy): array
    {
        ksort($gfs);
        $dias = [];
        foreach ($gfs as $f => $v) {
            if ($f < $hoy) {
                continue;
            }
            $dias[] = ['fecha' => $f, 'lluvia_mm' => $v['lluvia_mm'], 'prob_lluvia_pct' => $v['prob']];
        }
        $sem = array_slice($dias, 0, 7);
        $lluvias = array_filter(array_column($sem, 'lluvia_mm'), fn($x) => $x !== null);
        $probs = array_filter(array_column($sem, 'prob_lluvia_pct'), fn($x) => $x !== null);
        $resumen = [
            'dias' => count($sem),
            'dias_con_dato' => count($lluvias),
            'lluvia_total_mm' => $lluvias ? round(array_sum($lluvias), 1) : null,
            'prob_maxima_pct' => $probs ? max($probs) : null,
            'dias_con_prob_mayor_60' => count(array_filter($probs, fn($p) => $p > AV_GEFS_UMBRAL_PROB)),
            'desde' => $sem[0]['fecha'] ?? null,
            'hasta' => $sem ? $sem[count($sem) - 1]['fecha'] : null,
        ];

        // Regla de ventana de siembra: > 50 mm en 3 días y más de 60 % de los miembros del conjunto lo confirman.
        $ventanas = [];
        $cumple = [];
        foreach (array_slice($dias, 0, 7) as $i => $d) {
            $tres = array_slice($dias, $i, AV_GEFS_VENTANA_DIAS);
            $okTres = count($tres) === AV_GEFS_VENTANA_DIAS && !in_array(null, array_column($tres, 'lluvia_mm'), true);
            $gf = $okTres ? round(array_sum(array_column($tres, 'lluvia_mm')), 1) : null;
            $ge = $gefs[$d['fecha']] ?? null;
            $pct = $ge['pct_miembros_gt50'] ?? null;
            $c = $pct !== null && $pct > AV_GEFS_UMBRAL_PROB;
            if ($c) {
                $cumple[] = $d['fecha'];
            }
            $ventanas[] = [
                'inicio' => $d['fecha'],
                'lluvia_gfs_3d_mm' => $gf,
                'lluvia_gefs_media_3d_mm' => $ge['media_mm'] ?? null,
                'miembros_gt50mm_pct' => $pct,
                'cumple_regla' => $pct === null ? null : $c,
            ];
        }
        $regla = [
            'descripcion' => 'Esperar la siembra si se pronostican más de 50 mm en 3 días y más del 60 % de los miembros del conjunto GEFS lo prevén.',
            'umbral_mm' => AV_GEFS_UMBRAL_MM,
            'ventana_dias' => AV_GEFS_VENTANA_DIAS,
            'umbral_prob_pct' => AV_GEFS_UMBRAL_PROB,
            'cumplida' => $gefs === null ? null : (bool)$cumple,
            'ventanas_que_cumplen' => $cumple,
            'ventanas' => $ventanas,
            'nota' => $gefs === null ? 'Información insuficiente: el conjunto GEFS no está disponible.' : 'Umbrales propuestos; calibrar con el equipo y el técnico.',
        ];
        return ['dias' => $dias, 'resumen_7d' => $resumen, 'regla_ventana_siembra' => $regla];
    }
}
