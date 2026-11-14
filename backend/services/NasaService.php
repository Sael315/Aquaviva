<?php
/**
 * NASA POWER (diario, por punto, comunidad AG, sin clave). Dato REGIONAL (~55 km), estimado por modelo (MERRA-2/GEOS).
 * Caché duradera en la tabla datos_nasa; si la base falla se consulta en vivo ("cache":"no_disponible").
 * -999 = faltante -> null, nunca 0.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/HttpJson.php';

final class NasaService
{
    public const URL_POWER = 'https://power.larc.nasa.gov/api/temporal/daily/point';
    public const ENLACE = 'https://power.larc.nasa.gov/';
    /** variable => [nombre, unidad]. EVLAND y EVPTRNS verificadas con llamada real (2026-11-14). */
    public const VARIABLES = [
        'GWETTOP'           => ['Humedad del suelo superficial (0-5 cm)', 'fracción 0-1'],
        'GWETROOT'          => ['Humedad del suelo, zona de raíces', 'fracción 0-1'],
        'GWETPROF'          => ['Humedad del suelo, perfil completo', 'fracción 0-1'],
        'PRECTOTCORR'       => ['Lluvia corregida (POWER/MERRA-2)', 'mm/día'],
        'T2M'               => ['Temperatura del aire a 2 m (media)', '°C'],
        'T2M_MAX'           => ['Temperatura máxima a 2 m', '°C'],
        'ALLSKY_SFC_SW_DWN' => ['Radiación solar en superficie (cielo real)', 'MJ/m²/día'],
        'EVLAND'            => ['Evaporación del suelo (evapotranspiración, componente suelo)', 'mm/día'],
        'EVPTRNS'           => ['Flujo de energía de evapotranspiración (POWER lo da en MJ/m²/día, no en mm)', 'MJ/m²/día'],
    ];
    private const DIAS_VENTANA = 45;

    /** @return array resultado listo para el endpoint */
    public static function consultar(array $region): array
    {
        $hoy = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        [$refIni, $refFin] = self::mesReferencia($hoy);
        $db = pdoOpcional();
        $cache = 'no_disponible';
        $series = null;
        $obtenido = null;
        $estado = 'insuficiente';
        $granulo = null;
        $dbRegion = $db && $region['id'] !== null;

        $guardado = null;
        if ($dbRegion) {
            $cache = 'sin_datos';
            try {
                $guardado = self::leerBd($db, $region['id'], $hoy, $refIni, $refFin);
            } catch (Throwable $e) {
                error_log('[AquaViva] datos_nasa leer: ' . get_class($e));
                $cache = 'no_disponible';
                $dbRegion = false;
            }
            if ($guardado && $guardado['obtenido_en']) {
                $edad = time() - strtotime($guardado['obtenido_en']);
                if ($edad < horasCacheNasa() * 3600) {
                    $series = $guardado['series'];
                    $obtenido = $guardado['obtenido_en'];
                    $granulo = $guardado['granulo'];
                    $estado = 'cache';
                    $cache = 'fresca';
                }
            }
        }

        if ($series === null) {
            try {
                $vivo = self::consultarPower($region['lat'], $region['lon'], $hoy, $refIni, $refFin);
                $series = $vivo['series'];
                $granulo = $vivo['granulo'];
                $obtenido = gmdate('Y-m-d\TH:i:s\Z');
                $estado = 'ok';
                if ($dbRegion) {
                    try {
                        self::guardarBd($db, $region['id'], $series, $granulo);
                        $cache = 'actualizada';
                    } catch (Throwable $e) {
                        error_log('[AquaViva] datos_nasa guardar: ' . get_class($e));
                        $cache = 'no_guardada';
                    }
                }
            } catch (Throwable $e) {
                error_log('[AquaViva] POWER: ' . $e->getMessage());
                if ($guardado && $guardado['series']) {
                    $series = $guardado['series'];
                    $obtenido = $guardado['obtenido_en'];
                    $granulo = $guardado['granulo'];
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
        ];
        if ($series === null || !self::hayDatos($series)) {
            return array_merge($base, [
                'estado' => 'insuficiente',
                'datos' => null,
                'mensaje' => 'Información insuficiente: NASA POWER no respondió y no hay datos guardados.',
            ]);
        }
        return $base + self::calcular($series, $hoy, $refIni, $refFin, $granulo);
    }

    private static function mesReferencia(DateTimeImmutable $hoy): array
    {
        $m = $hoy->modify('-3 days')->modify('-1 year')->modify('first day of this month');
        return [$m, $m->modify('last day of this month')];
    }

    private static function hayDatos(array $series): bool
    {
        foreach ($series as $v) {
            foreach ($v as $x) {
                if ($x !== null) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Cliente genérico POWER: devuelve [variable => [Ymd => float|null]] y el gránulo de origen. */
    public static function pedirPower(array $parametros, float $lat, float $lon, string $ini, string $fin): array
    {
        $url = self::URL_POWER . '?' . http_build_query([
            'parameters' => implode(',', $parametros),
            'community' => 'AG',
            'longitude' => $lon,
            'latitude' => $lat,
            'start' => $ini,
            'end' => $fin,
            'format' => 'JSON',
        ]);
        $j = HttpJson::get($url, 8);
        $par = $j['properties']['parameter'] ?? null;
        if (!is_array($par)) {
            throw new HttpJsonError('POWER no devolvió parámetros');
        }
        $series = [];
        foreach ($par as $nombre => $dias) {
            foreach ($dias as $d => $v) {
                // -999 es el valor de relleno de POWER: faltante, nunca 0.
                $series[$nombre][$d] = (is_numeric($v) && (float)$v > -998) ? (float)$v : null;
            }
        }
        $fuentes = $j['header']['sources'] ?? [];
        $granulo = 'POWER diario AG, punto ' . $lat . ',' . $lon . (is_array($fuentes) && $fuentes ? ' (modelo ' . implode('/', $fuentes) . ')' : '');
        return ['series' => $series, 'granulo' => $granulo];
    }

    private static function consultarPower(float $lat, float $lon, DateTimeImmutable $hoy, DateTimeImmutable $refIni, DateTimeImmutable $refFin): array
    {
        $ini = $hoy->modify('-' . self::DIAS_VENTANA . ' days')->format('Ymd');
        $r = self::pedirPower(array_keys(self::VARIABLES), $lat, $lon, $ini, $hoy->format('Ymd'));
        try {
            $ref = self::pedirPower(['GWETROOT'], $lat, $lon, $refIni->format('Ymd'), $refFin->format('Ymd'));
            foreach ($ref['series']['GWETROOT'] ?? [] as $d => $v) {
                $r['series']['GWETROOT'][$d] = $v;
            }
        } catch (Throwable $e) {
            error_log('[AquaViva] POWER referencia: ' . $e->getMessage());
        }
        return $r;
    }

    private static function leerBd(PDO $db, int $regionId, DateTimeImmutable $hoy, DateTimeImmutable $refIni, DateTimeImmutable $refFin): ?array
    {
        $st = $db->prepare(
            "select variable, to_char(fecha_dato,'YYYYMMDD') as d, valor, granulo_origen, obtenido_en
               from public.datos_nasa
              where region_id = :r and producto = 'POWER'
                and (fecha_dato >= :desde or (variable = 'GWETROOT' and fecha_dato between :ri and :rf))"
        );
        $st->execute([
            ':r' => $regionId,
            ':desde' => $hoy->modify('-' . self::DIAS_VENTANA . ' days')->format('Y-m-d'),
            ':ri' => $refIni->format('Y-m-d'),
            ':rf' => $refFin->format('Y-m-d'),
        ]);
        $series = [];
        $max = null;
        $granulo = null;
        foreach ($st->fetchAll() as $f) {
            $series[$f['variable']][$f['d']] = $f['valor'] === null ? null : (float)$f['valor'];
            if ($max === null || strtotime($f['obtenido_en']) > strtotime($max)) {
                $max = $f['obtenido_en'];
                $granulo = $f['granulo_origen'];
            }
        }
        if (!$series) {
            return null;
        }
        return ['series' => $series, 'obtenido_en' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string)$max)), 'granulo' => $granulo];
    }

    private static function guardarBd(PDO $db, int $regionId, array $series, ?string $granulo): void
    {
        $filas = [];
        foreach ($series as $var => $dias) {
            foreach ($dias as $d => $v) {
                if ($v !== null) { // los faltantes (-999) no se guardan
                    $filas[] = [$var, substr((string)$d, 0, 4) . '-' . substr((string)$d, 4, 2) . '-' . substr((string)$d, 6, 2), $v];
                }
            }
        }
        foreach (array_chunk($filas, 150) as $lote) {
            $vals = [];
            $par = [];
            foreach ($lote as $f) {
                $vals[] = "(?, 'POWER', ?, ?, ?::date, ?)";
                array_push($par, $regionId, $f[0], $f[2], $f[1], $granulo);
            }
            $db->prepare(
                'insert into public.datos_nasa (region_id, producto, variable, valor, fecha_dato, granulo_origen) values ' . implode(',', $vals)
                . ' on conflict (region_id, producto, variable, fecha_dato) where region_id is not null'
                . ' do update set valor = excluded.valor, granulo_origen = excluded.granulo_origen, obtenido_en = now()'
            )->execute($par);
        }
    }

    private static function fuente(): array
    {
        return ['nombre' => 'NASA POWER (comunidad AG), reanálisis MERRA-2/GEOS de NASA GMAO', 'enlace' => self::ENLACE];
    }

    private static function dato(string $var, ?float $valor, ?string $fecha, ?string $granulo, array $extra = []): array
    {
        return array_merge([
            'nombre' => self::VARIABLES[$var][0] ?? $var,
            'valor' => $valor,
            'unidad' => self::VARIABLES[$var][1] ?? null,
            'fecha_dato' => $fecha,
            'fuente' => self::fuente(),
            'tipo' => 'estimado (modelo)',
            'resolucion' => '~55 km, regional',
            'granulo_origen' => $granulo,
        ], $extra);
    }

    private static function iso(string $ymd): string
    {
        return substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2) . '-' . substr($ymd, 6, 2);
    }

    /** Último valor válido de una serie: [Ymd, valor] o null. */
    private static function ultimo(array $serie): ?array
    {
        krsort($serie);
        foreach ($serie as $d => $v) {
            if ($v !== null) {
                return [(string)$d, $v];
            }
        }
        return null;
    }

    /** Suma/media de los N días calendario que terminan en $fin, con conteo de válidos y faltantes. */
    private static function ventana(array $serie, string $fin, int $n): array
    {
        $f = DateTimeImmutable::createFromFormat('Ymd', $fin, new DateTimeZone('UTC'));
        $vals = [];
        for ($i = 0; $i < $n; $i++) {
            $d = $f->modify("-$i days")->format('Ymd');
            if (isset($serie[$d])) {
                $vals[] = $serie[$d];
            }
        }
        $ok = count($vals);
        return [
            'suma' => $ok ? round(array_sum($vals), 2) : null,
            'media' => $ok ? round(array_sum($vals) / $ok, 3) : null,
            'dias_validos' => $ok,
            'dias_faltantes' => $n - $ok,
            'desde' => $f->modify('-' . ($n - 1) . ' days')->format('Y-m-d'),
            'hasta' => $f->format('Y-m-d'),
        ];
    }

    private static function calcular(array $series, DateTimeImmutable $hoy, DateTimeImmutable $refIni, DateTimeImmutable $refFin, ?string $granulo): array
    {
        $datos = [];
        $fechas = [];
        foreach (array_keys(self::VARIABLES) as $var) {
            $u = isset($series[$var]) ? self::ultimo($series[$var]) : null;
            if ($u === null) {
                $datos[$var] = self::dato($var, null, null, $granulo, ['nota' => 'Información insuficiente']);
                continue;
            }
            $fechas[] = $u[0];
            $datos[$var] = self::dato($var, $u[1], self::iso($u[0]), $granulo);
        }

        $derivados = [];
        // GWETROOT medio de 7 días y anomalía frente al mismo mes del año anterior
        $raiz = $series['GWETROOT'] ?? [];
        $uRaiz = self::ultimo($raiz);
        if ($uRaiz) {
            $v7 = self::ventana($raiz, $uRaiz[0], 7);
            $derivados['gwetroot_media_7d'] = self::dato('GWETROOT', $v7['media'], self::iso($uRaiz[0]), $granulo, [
                'nombre' => 'Humedad de raíz, media de 7 días',
                'ventana' => ['desde' => $v7['desde'], 'hasta' => $v7['hasta']],
                'dias_validos' => $v7['dias_validos'],
                'dias_faltantes' => $v7['dias_faltantes'],
            ]);
            $refSerie = [];
            foreach ($raiz as $d => $v) {
                if ((string)$d >= $refIni->format('Ymd') && (string)$d <= $refFin->format('Ymd') && $v !== null) {
                    $refSerie[] = $v;
                }
            }
            if (count($refSerie) >= 10 && $v7['media'] !== null) {
                $mediaRef = round(array_sum($refSerie) / count($refSerie), 3);
                $derivados['gwetroot_anomalia'] = self::dato('GWETROOT', round($v7['media'] - $mediaRef, 3), self::iso($uRaiz[0]), $granulo, [
                    'nombre' => 'Anomalía de humedad de raíz (media 7 días menos media del mes de referencia)',
                    'referencia' => ['mes' => $refIni->format('Y-m'), 'media' => $mediaRef, 'dias_validos' => count($refSerie)],
                    'nota' => 'Referencia de un solo año (el último disponible), no una climatología de 30 años.',
                ]);
            } else {
                $derivados['gwetroot_anomalia'] = self::dato('GWETROOT', null, null, $granulo, [
                    'nombre' => 'Anomalía de humedad de raíz',
                    'nota' => 'No se puede calcular: faltan datos del mes ' . $refIni->format('Y-m') . ' del año anterior.',
                ]);
            }
        }
        // Lluvia acumulada 7 y 30 días (POWER/MERRA-2, no IMERG)
        $ll = $series['PRECTOTCORR'] ?? [];
        $uLl = self::ultimo($ll);
        if ($uLl) {
            foreach ([7, 30] as $n) {
                $w = self::ventana($ll, $uLl[0], $n);
                $derivados["lluvia_{$n}d"] = self::dato('PRECTOTCORR', $w['suma'], self::iso($uLl[0]), $granulo, [
                    'nombre' => "Lluvia acumulada {$n} días (POWER/MERRA-2, no IMERG)",
                    'unidad' => 'mm',
                    'ventana' => ['desde' => $w['desde'], 'hasta' => $w['hasta']],
                    'dias_validos' => $w['dias_validos'],
                    'dias_faltantes' => $w['dias_faltantes'],
                    'parcial' => $w['dias_faltantes'] > 0,
                ]);
            }
        }

        $ultimaFecha = $fechas ? max($fechas) : null;
        $retraso = $ultimaFecha ? (int)$hoy->diff(DateTimeImmutable::createFromFormat('Ymd', $ultimaFecha, new DateTimeZone('UTC')))->days : null;
        return [
            'fecha_dato_mas_reciente' => $ultimaFecha ? self::iso($ultimaFecha) : null,
            'dias_de_retraso' => $retraso,
            'datos' => $datos,
            'derivados' => $derivados,
            'fuente' => self::fuente(),
            'tipo' => 'estimado (modelo)',
            'resolucion' => '~55 km, regional',
            'limites' => [
                'Dato regional (celda de ~55 km, toda Valverde cae en una o dos celdas), no de la parcela.',
                'Humedad del suelo MODELADA, no medida en campo; no es nivel freático ni reemplaza un análisis de suelo.',
                'Los últimos días suelen venir sin dato (-999 en POWER); se tratan como faltantes y se muestra la fecha real del último valor.',
                'La lluvia de POWER/MERRA-2 es una estimación de modelo; no es NASA IMERG.',
            ],
        ];
    }
}
