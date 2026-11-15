<?php
declare(strict_types=1);

require_once __DIR__ . '/CalendarioService.php';
require_once __DIR__ . '/RestriccionService.php';

/**
 * Motor de rotación de AquaViva (Fase 4). Funciones puras: sin base de datos ni red.
 * El motor de reglas DECIDE; la IA solo explica. Todo es «propuesta inicial» a validar con
 * técnicos del Ministerio de Agricultura, IDIAF o la asociación de productores.
 *
 * Contrato de entrada y salida: docs/CONTRATO_MOTOR.md.
 */
final class RotacionService
{
    /** @var array<string,mixed>|null */
    private static ?array $cfg = null;

    // ------------------------------------------------------------------ configuración y utilidades

    /** @return array<string,mixed> */
    private static function cfg(): array
    {
        if (self::$cfg === null) {
            $dir = __DIR__ . '/../config/';
            self::$cfg = [
                'cultivos' => require $dir . 'cultivos.php',
                'etapas'   => require $dir . 'etapas.php',
                'reglas'   => require $dir . 'reglas.php',
                'textos'   => require $dir . 'textos_motor.php',
                'plan'     => require $dir . 'plan_preparacion.php',
            ];
            self::fusionarCultivosBd();
        }
        return self::$cfg;
    }

    /**
     * Cultivos agregados por el equipo (tabla cultivos, personalizado) → se suman a los de base sin sobrescribirlos.
     * Solo si hay conexión a la base (en las pruebas sin base, el motor usa solo los de base).
     */
    private static function fusionarCultivosBd(): void
    {
        if (!function_exists('pdo') || !is_file(__DIR__ . '/../models/CultivosBd.php')) {
            return;
        }
        try {
            require_once __DIR__ . '/../models/CultivosBd.php';
            $bd = CultivosBd::leer(pdo());
        } catch (Throwable $e) {
            error_log('[AquaViva] cultivos de la base no disponibles: ' . get_class($e));
            return;
        }
        foreach ($bd['cultivos'] as $slug => $c) {
            if (!isset(self::$cfg['cultivos'][$slug]) && isset($bd['etapas'][$slug])) {
                self::$cfg['cultivos'][$slug] = $c;
                self::$cfg['etapas']['cultivos'][$slug] = $bd['etapas'][$slug];
            }
        }
    }

    /** Vuelve a leer la configuración (tras guardar o borrar un cultivo en la misma petición). */
    public static function recargar(): void
    {
        self::$cfg = null;
    }

    /** Suma de la lluvia climatológica (columna dada) de los N días que terminan en $fin, repartiendo cada semana en 7 días. */
    private static function sumaClima(array $clima, DateTimeImmutable $fin, int $dias, string $col): float
    {
        $sem = [];
        foreach ($clima['semanas'] as $s) {
            $sem[(int) $s['semana']] = (float) ($s[$col] ?? 0);
        }
        $tot = 0.0;
        for ($i = 0; $i < $dias; $i++) {
            $d = $fin->modify('-' . $i . ' days');
            $tot += ($sem[min(52, intdiv((int) $d->format('z'), 7) + 1)] ?? 0.0) / 7;
        }
        return round($tot, 1);
    }

    /**
     * Escenarios de demostración (CONTRATO_MOTOR §5): transforma la ENTRADA. Todo bloque modificado lleva simulado=true
     * y pierde su fecha. 'lluvias': lluvia 7/30 d al p90 climatológico (nunca menos que lo observado; ×2 sin climatología),
     * GWETROOT +0.2 (máx. 0.95), pronóstico 120 mm con regla_esperar. 'crecida': lo anterior + las 6 últimas pasadas DSWx al 60 %
     * de agua, sensor (si existe) al 110 % del umbral con ubicación verificada y GWETROOT 0.95.
     * @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public static function aplicarEscenario(array $entrada, string $escenario, string $idioma = 'es'): array
    {
        $escenario = in_array($escenario, ['lluvias', 'crecida'], true) ? $escenario : 'actual';
        $entrada['escenario'] = ['clave' => $escenario, 'simulado' => $escenario !== 'actual'];
        if ($escenario === 'actual') {
            return $entrada;
        }
        $hoy = self::dt($entrada['hoy'] ?? null);
        $clim = is_array($entrada['climatologia'] ?? null) && isset($entrada['climatologia']['semanas']) ? $entrada['climatologia'] : null;

        // Lluvia 7 y 30 días
        $ll = is_array($entrada['lluvia'] ?? null) ? $entrada['lluvia'] : ['fuente' => 'POWER', 'lluvia_7d' => null, 'lluvia_30d' => null, 'normal_7d' => null, 'normal_30d' => null];
        $a7 = self::num($ll['lluvia_7d'] ?? null);
        $a30 = self::num($ll['lluvia_30d'] ?? null);
        if ($clim !== null) {
            $ll['lluvia_7d'] = round(max($a7 ?? 0.0, self::sumaClima($clim, $hoy, 7, 'lluvia_p90')), 1);
            $ll['lluvia_30d'] = round(max($a30 ?? 0.0, self::sumaClima($clim, $hoy, 30, 'lluvia_p90')), 1);
        } else {
            $ll['lluvia_7d'] = round(($a7 ?? 25.0) * 2, 1);
            $ll['lluvia_30d'] = round(($a30 ?? 100.0) * 2, 1);
        }
        $ll['fecha_dato'] = null;
        $ll['simulado'] = true;
        $entrada['lluvia'] = $ll;

        // Humedad del suelo de raíz
        $pw = is_array($entrada['power'] ?? null) ? $entrada['power'] : [];
        $g = self::num($pw['gwetroot'] ?? null) ?? 0.5;
        $pw['gwetroot'] = $escenario === 'crecida' ? 0.95 : min(0.95, round($g + 0.2, 2));
        $pw['gwetroot_fecha'] = null;
        $pw['simulado'] = true;
        $entrada['power'] = $pw;

        // Pronóstico fuerte
        $entrada['pronostico'] = ['lluvia_7d' => 120.0, 'prob_max_7d' => 100, 'regla_esperar' => true, 'max_3d_mm' => 75.0,
            'pct_miembros_gt50' => 70, 'fecha_corrida' => null, 'simulado' => true];

        if ($escenario === 'crecida') {
            // Las 6 últimas pasadas del radar con 60 % de agua
            $d = is_array($entrada['dswx'] ?? null) ? array_values($entrada['dswx']) : [];
            usort($d, static fn($a, $b) => strcmp((string) ($a['fecha'] ?? ''), (string) ($b['fecha'] ?? '')));
            if (count($d) < 6) {
                $d = [];
                for ($i = 5; $i >= 0; $i--) {
                    $d[] = ['fecha' => $hoy->modify('-' . (6 * $i) . ' days')->format('Y-m-d'), 'pct_agua' => 0.0, 'validos' => 50, 'granulo' => null];
                }
            }
            for ($i = count($d) - 6; $i < count($d); $i++) {
                $d[$i]['pct_agua'] = 60.0;
                $d[$i]['validos'] = max(1, (int) ($d[$i]['validos'] ?? 1));
                $d[$i]['simulado'] = true;
            }
            $entrada['dswx'] = $d;
            if (is_array($entrada['sensor'] ?? null) && is_numeric($entrada['sensor']['umbral_desborde_cm'] ?? null)) {
                $entrada['sensor']['nivel_agua_cm'] = round(1.1 * (float) $entrada['sensor']['umbral_desborde_cm'], 1);
                $entrada['sensor']['ubicacion_verificada'] = true;
                $entrada['sensor']['ts'] = null;
                $entrada['sensor']['simulado'] = true;
            }
        }
        return $entrada;
    }

    /**
     * Avisos de calidad de los datos de la parcela.
     * @return array{parcela_mixta:bool,avisos:list<string>}
     */
    private static function calidadDatos(array $p, array $estado, string $idioma): array
    {
        $avisos = [];
        $mixta = stripos((string) ($p['nombre'] ?? ''), 'parcela mixta') !== false;
        if ($mixta) {
            $avisos[] = self::t('calidad_mixta', [], $idioma);
        }
        if (!empty($estado['regla_perenne_dswx'])) {
            $avisos[] = self::t('calidad_dswx_perenne', [], $idioma);
        }
        return ['parcela_mixta' => $mixta, 'avisos' => $avisos];
    }

    /** Acceso de solo lectura a la configuración (cultivos, etapas, reglas, textos). */
    public static function config(string $nombre): array
    {
        return self::cfg()[$nombre];
    }

    /**
     * Ventanas de ciclo de arroz de la parcela: el ciclo actual (fecha_siembra a +ciclo_dias) y los
     * anteriores, que se ESTIMAN recorriendo rotacion_actual hacia atrás con un hueco supuesto entre ciclos.
     * @return list<array{0:DateTimeImmutable,1:DateTimeImmutable,2:bool}> [inicio, fin, es_estimada]
     */
    public static function ventanasArroz(array $p): array
    {
        $C = self::cfg()['cultivos'];
        $gap = (int) self::cfg()['reglas']['restriccion']['gap_ciclos_arroz_dias'];
        if (empty($p['fecha_siembra'])) {
            return [];
        }
        $rot = (isset($p['rotacion_actual']) && is_array($p['rotacion_actual']) && $p['rotacion_actual'] !== [])
            ? array_values($p['rotacion_actual']) : [(string) ($p['cultivo_actual'] ?? '')];
        $siembra = self::dt((string) $p['fecha_siembra']);
        $out = [];
        $ultimo = count($rot) - 1;
        $cursorFin = $siembra;
        for ($i = $ultimo; $i >= 0; $i--) {
            $slug = (string) $rot[$i];
            $ciclo = isset($C[$slug]) ? (int) $C[$slug]['ciclo_dias'] : 90;
            if ($i === $ultimo) {
                $ini = $siembra;
                $fin = $siembra->modify("+$ciclo days");
            } else {
                $fin = $cursorFin->modify("-$gap days");
                $ini = $fin->modify("-$ciclo days");
            }
            if ($slug === 'arroz') {
                $out[] = [$ini, $fin, $i !== $ultimo];
            }
            $cursorFin = $ini;
        }
        return $out;
    }

    /** @param array<string,scalar|null> $v */
    public static function t(string $clave, array $v = [], string $idioma = 'es'): string
    {
        $tx = self::cfg()['textos'];
        $idioma = isset($tx[$idioma]) ? $idioma : 'es';
        $s = $tx[$idioma][$clave] ?? $tx['es'][$clave] ?? $clave;
        foreach ($v as $k => $val) {
            $s = str_replace('{' . $k . '}', (string) $val, $s);
        }
        return $s;
    }

    private static function nombre(string $slug, string $idioma): string
    {
        $c = self::cfg()['cultivos'][$slug] ?? null;
        if ($c === null) {
            return $slug;
        }
        return $idioma === 'en' ? $c['nombre_en'] : $c['nombre_es'];
    }

    private static function clamp(float $x, float $lo = 0.0, float $hi = 1.0): float
    {
        return max($lo, min($hi, $x));
    }

    private static function num(mixed $x): ?float
    {
        return (is_int($x) || is_float($x) || (is_string($x) && is_numeric($x))) && (float) $x > -990 ? (float) $x : null;
    }

    private static function dt(?string $f): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($f ?: 'today');
        } catch (Throwable) {
            return new DateTimeImmutable('today');
        }
    }

    private static function dias(DateTimeImmutable $a, DateTimeImmutable $b): int
    {
        return (int) $a->diff($b)->format('%r%a');
    }

    private static function aviso(string $idioma = 'es'): string
    {
        return self::t('aviso_estandar', [], $idioma);
    }

    private static function arrozEnCiclo(array $p, DateTimeImmutable $hoy): bool
    {
        if (($p['cultivo_actual'] ?? null) !== 'arroz' || empty($p['fecha_siembra'])) {
            return false;
        }
        $ciclo = (int) self::cfg()['cultivos']['arroz']['ciclo_dias'];
        $d = self::dias(self::dt((string) $p['fecha_siembra']), $hoy);
        return $d >= 0 && $d <= $ciclo;
    }

    // ------------------------------------------------------------------ 1. estado hídrico

    /**
     * @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public static function estadoHidrico(array $entrada, string $idioma = 'es'): array
    {
        $R = self::cfg()['reglas'];
        $W = $R['pesos'];
        $L = $R['enlaces'];
        $hoy = self::dt($entrada['hoy'] ?? null);
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);

        // Banderas para la regla del arroz
        $enCiclo = self::arrozEnCiclo($p, $hoy);
        $sensor = is_array($entrada['sensor'] ?? null) ? $entrada['sensor'] : null;
        $sNivel = $sensor ? self::num($sensor['nivel_agua_cm'] ?? null) : null;
        $sUmbral = $sensor ? self::num($sensor['umbral_desborde_cm'] ?? null) : null;
        $sOk = $sNivel !== null && $sUmbral !== null && $sUmbral > 0;
        $sProvisional = $sOk && in_array($sensor['calibracion'] ?? '', ['provisional', 'maqueta'], true);   // maqueta: medidas puestas a mano, sin sitio real
        $sVerif = $sOk && (!empty($sensor['ubicacion_verificada']) || $sProvisional);
        $SP = $R['sensor_prototipo'] ?? ['subida_rapida_cm_h' => 10, 'provisional_cuenta_confianza' => false];
        $sSubida = $sensor ? self::num($sensor['subida_cm_h'] ?? null) : null;
        $sSubidaRapida = $sVerif && $sSubida !== null && $sSubida >= (float) $SP['subida_rapida_cm_h'];
        $sSupera = $sVerif && $sNivel >= $sUmbral;
        $lluvia = is_array($entrada['lluvia'] ?? null) ? $entrada['lluvia'] : null;
        $pron = is_array($entrada['pronostico'] ?? null) ? $entrada['pronostico'] : null;
        $l7 = $lluvia ? self::num($lluvia['lluvia_7d'] ?? null) : null;
        $l30 = $lluvia ? self::num($lluvia['lluvia_30d'] ?? null) : null;
        $lExtrema = (!empty($pron['regla_esperar'])) || ($l7 !== null && $l7 >= (float) $R['lluvia']['extrema_7d_mm']);
        $arrozRiego = $enCiclo && !$sSupera && !$lExtrema;
        // Perennes: el agua del radar es «vegetación inundada» (incierta bajo dosel); salvo sensor sobre umbral o escenario simulado
        $perenneDswx = !empty(self::cfg()['cultivos'][(string) ($p['cultivo_actual'] ?? '')]['perenne']) && !$sSupera && empty($entrada['escenario']['simulado']);
        $reglaPerenne = false;

        $ind = [];
        $sim = [];
        $cobertura = 0.0;
        $sinConfianza = 0.0; // peso que suma al índice pero no a la confianza (sensor provisional, aire)
        $suma = 0.0;
        $fechas = [];
        $dswxN = null;
        $dswxM = null;
        $recurrente = false;
        $zonaBaja = false;

        // DSWx-S1: persistencia en las últimas 6 pasadas válidas
        $d = $entrada['dswx'] ?? null;
        if (is_array($d)) {
            $val = array_values(array_filter($d, static fn($x) => is_array($x)
                && self::num($x['pct_agua'] ?? null) !== null && (!isset($x['validos']) || $x['validos'] > 0)));
            usort($val, static fn($a, $b) => strcmp((string) ($a['fecha'] ?? ''), (string) ($b['fecha'] ?? '')));
            $ult = array_slice($val, -(int) $R['dswx']['pasadas']);
            $m = count($ult);
            if ($m >= (int) $R['dswx']['min_pasadas_validas']) {
                $n = 0;
                foreach ($ult as $x) {
                    if ((float) $x['pct_agua'] >= (float) $R['dswx']['pct_agua_min']) {
                        $n++;
                    }
                }
                $dswxN = $n;
                $dswxM = $m;
                $reglaPerenne = $perenneDswx && $n > 0;
                $sub = $arrozRiego ? 0.0 : ($perenneDswx ? (float) $R['perenne_dswx']['factor'] : 1.0) * $n / $m;
                $nota = $arrozRiego ? $t('nota_arroz_ciclo') : ($enCiclo ? $t('nota_arroz_excepcion') : ($reglaPerenne ? $t('nota_perenne_dswx') : null));
                $f = (string) ($ult[$m - 1]['fecha'] ?? '');
                $fechas['dswx_persistencia'] = $f;
                foreach ($ult as $x) {
                    $sim['dswx_persistencia'] = ($sim['dswx_persistencia'] ?? false) || !empty($x['simulado']);
                }
                $ind[] = [
                    'clave' => 'dswx_persistencia', 'valor' => $t('valor_n_de', ['n' => $n, 'm' => $m]),
                    'subindice' => round($sub, 2), 'peso' => $W['dswx_persistencia'],
                    'fuente' => $t('fuente_dswx'), 'fecha' => $f, 'tipo' => $t('tipo_satelite'),
                    'enlace' => $L['dswx'], 'nota' => $nota,
                ];
                $cobertura += $W['dswx_persistencia'];
                $suma += $W['dswx_persistencia'] * $sub;
                $recurrente = !$arrozRiego && !$perenneDswx && $n >= (int) $R['dswx']['recurrente_min'];
            }
        }

        // Sensor de nivel (prototipo): solo pesa con ubicación verificada
        if ($sOk) {
            $sub = self::clamp($sNivel / $sUmbral);
            $sim['sensor_nivel'] = !empty($sensor['simulado']);
            $ind[] = [
                'clave' => 'sensor_nivel', 'valor' => $t('valor_cm', ['v' => round($sNivel, 1), 'u' => round($sUmbral, 1)])
                    . ($sSubida !== null ? ' · ' . $t('valor_subida', ['v' => $sSubida]) : ''),
                'subindice' => round($sub, 2), 'peso' => $sVerif ? $W['sensor'] : 0.0,
                'fuente' => $t('fuente_sensor'), 'fecha' => (string) ($sensor['ts'] ?? ''), 'tipo' => $t('tipo_prototipo'),
                'enlace' => null, 'raw' => ['v' => round($sNivel, 1), 'u' => round($sUmbral, 1)],
                'nota' => $sVerif
                    ? trim(($sProvisional ? $t(($sensor['calibracion'] ?? '') === 'maqueta' ? 'nota_sensor_maqueta' : 'nota_sensor_provisional') . ' ' : '') . ($sSupera ? $t('nota_sensor_supera') . ' ' : '')
                        . ($sSubidaRapida ? $t('nota_sensor_subida') : '')) ?: null
                    : $t('nota_sensor_no_verificado'),
                'calibracion' => $sProvisional ? (string) $sensor['calibracion'] : ($sVerif ? 'real' : null),
            ];
            if ($sVerif) {
                $cobertura += $W['sensor'];
                $suma += $W['sensor'] * $sub;
                if ($sProvisional && empty($SP['provisional_cuenta_confianza'])) {
                    $sinConfianza += $W['sensor'];
                }
            }
        }

        // Lluvia 7 y 30 días, rotulada con su fuente real
        $fuenteLluvia = 'POWER';
        if ($lluvia && ($l7 !== null || $l30 !== null)) {
            $fuenteLluvia = strtoupper((string) ($lluvia['fuente'] ?? 'POWER')) === 'IMERG' ? 'IMERG' : 'POWER';
            $n7 = self::num($lluvia['normal_7d'] ?? null);
            $n30 = self::num($lluvia['normal_30d'] ?? null);
            $normalClima = false;
            $clim = is_array($entrada['climatologia'] ?? null) ? $entrada['climatologia'] : null;
            if ($clim !== null && isset($clim['semanas'])) {
                $fn = ($lluvia['fecha_dato'] ?? null) ? self::dt((string) $lluvia['fecha_dato']) : $hoy;
                if (!($n7 !== null && $n7 > 0)) {
                    $n7 = self::sumaClima($clim, $fn, 7, 'lluvia_p50');
                    $normalClima = $n7 > 0;
                }
                if (!($n30 !== null && $n30 > 0)) {
                    $n30 = self::sumaClima($clim, $fn, 30, 'lluvia_p50');
                    $normalClima = $normalClima || $n30 > 0;
                }
            }
            $subs = [];
            $sinNormal = false;
            if ($l7 !== null) {
                $subs[] = ($n7 !== null && $n7 > 0) ? self::clamp($l7 / (2 * $n7)) : self::clamp($l7 / (float) $R['lluvia']['ref_7d_mm']);
                $sinNormal = $sinNormal || !($n7 !== null && $n7 > 0);
            }
            if ($l30 !== null) {
                $subs[] = ($n30 !== null && $n30 > 0) ? self::clamp($l30 / (2 * $n30)) : self::clamp($l30 / (float) $R['lluvia']['ref_30d_mm']);
                $sinNormal = $sinNormal || !($n30 !== null && $n30 > 0);
            }
            $sub = array_sum($subs) / count($subs);
            $f = (string) ($lluvia['fecha_dato'] ?? '');
            if ($f !== '') {
                $fechas['lluvia'] = $f;
            }
            $sim['lluvia'] = !empty($lluvia['simulado']);
            $ind[] = [
                'clave' => 'lluvia', 'valor' => $t('valor_lluvia', ['l7' => $l7 !== null ? round($l7, 1) : '—', 'l30' => $l30 !== null ? round($l30, 1) : '—']),
                'subindice' => round($sub, 2), 'peso' => $W['lluvia'],
                'fuente' => $fuenteLluvia === 'IMERG' ? $t('fuente_imerg') : $t('fuente_power'),
                'fecha' => $f, 'tipo' => $fuenteLluvia === 'IMERG' ? $t('tipo_satelite') : $t('tipo_reanalisis'),
                'enlace' => $fuenteLluvia === 'IMERG' ? $L['imerg'] : $L['power'],
                'raw' => ['l7' => $l7 !== null ? round($l7, 1) : '—', 'l30' => $l30 !== null ? round($l30, 1) : '—'],
                'nota' => $normalClima ? $t('nota_lluvia_normal_clima') . ($fuenteLluvia === 'POWER' ? ' ' . $t('nota_lluvia_normal_otra_fuente') : '') : ($sinNormal ? $t('nota_lluvia_sin_normal') : null),
            ];
            $cobertura += $W['lluvia'];
            $suma += $W['lluvia'] * $sub;
        }

        // Humedad del suelo de raíz (POWER GWETROOT)
        $pw = is_array($entrada['power'] ?? null) ? $entrada['power'] : null;
        $gw = $pw ? self::num($pw['gwetroot'] ?? null) : null;
        if ($gw !== null) {
            $sub = self::clamp($gw);
            $f = (string) ($pw['gwetroot_fecha'] ?? '');
            if ($f !== '') {
                $fechas['gwetroot'] = $f;
            }
            $sim['gwetroot'] = !empty($pw['simulado']);
            $ind[] = [
                'clave' => 'gwetroot', 'valor' => $t('valor_gwet', ['v' => round($gw, 2)]),
                'subindice' => round($sub, 2), 'peso' => $W['gwetroot'],
                'fuente' => $t('fuente_power'), 'fecha' => $f, 'tipo' => $t('tipo_reanalisis'),
                'enlace' => $L['power'], 'nota' => null, 'raw' => ['v' => round($gw, 2)],
            ];
            $cobertura += $W['gwetroot'];
            $suma += $W['gwetroot'] * $sub;
        }

        // Aire: temperatura y humedad del sensor (más húmedo y fresco = el suelo se seca más despacio), junto a POWER T2M_MAX
        $sT = $sensor && $sVerif ? self::num($sensor['temperatura_c'] ?? null) : null;
        $sH = $sensor && $sVerif ? self::num($sensor['humedad_rel'] ?? null) : null;
        if ($sH !== null && isset($W['aire'])) {
            $A = $R['aire'];
            $subH = self::clamp(($sH - $A['hr_seca']) / ($A['hr_humeda'] - $A['hr_seca']));
            $subT = $sT === null ? $subH : self::clamp(($A['t_caliente'] - $sT) / ($A['t_caliente'] - $A['t_fresca']));
            $sub = $A['peso_hr'] * $subH + (1 - $A['peso_hr']) * $subT;
            $tPower = $pw ? self::num($pw['t2m_max'] ?? null) : null;
            $ind[] = [
                'clave' => 'aire', 'valor' => $t('valor_aire', ['h' => round($sH), 't' => $sT === null ? '—' : round($sT, 1)])
                    . ($tPower !== null ? ' · ' . $t('valor_aire_power', ['t' => round($tPower, 1)]) : ''),
                'subindice' => round($sub, 2), 'peso' => $W['aire'],
                'fuente' => $t('fuente_sensor') . ($tPower !== null ? ' + ' . $t('fuente_power') : ''), 'fecha' => (string) ($sensor['ts'] ?? ''),
                'tipo' => $t('tipo_prototipo'), 'enlace' => null, 'nota' => $t('nota_aire'),
            ];
            $cobertura += $W['aire'];
            $suma += $W['aire'] * $sub;
            $sinConfianza += $W['aire'];
        }

        // Zona baja (NASADEM)
        $nd = is_array($entrada['nasadem'] ?? null) ? $entrada['nasadem'] : null;
        $pct = $nd ? self::num($nd['percentil_altura_3km'] ?? null) : null;
        if ($pct !== null) {
            $ref = (float) $R['zona_baja']['percentil_ref'];
            $sub = self::clamp(($ref - $pct) / $ref);
            $zonaBaja = $pct <= (float) $R['zona_baja']['umbral_bajo'];
            $ind[] = [
                'clave' => 'zona_baja', 'valor' => $t('valor_percentil', ['v' => round($pct, 1)]),
                'subindice' => round($sub, 2), 'peso' => $W['zona_baja'],
                'fuente' => $t('fuente_nasadem'), 'fecha' => (string) ($nd['fecha_dato'] ?? ''), 'tipo' => $t('tipo_dem'),
                'enlace' => $L['nasadem'], 'raw' => ['v' => round($pct, 1)], 'nota' => $zonaBaja ? $t('nota_zona_baja') : null,
            ];
            $cobertura += $W['zona_baja'];
            $suma += $W['zona_baja'] * $sub;
        }

        // Pronóstico de lluvia a 7 días
        $pl7 = $pron ? self::num($pron['lluvia_7d'] ?? null) : null;
        if ($pl7 !== null) {
            $prob = self::num($pron['prob_max_7d'] ?? null) ?? 0.0;
            $sub = self::clamp($pl7 / (float) $R['pronostico']['ref_7d_mm']) * (0.5 + 0.5 * self::clamp($prob / 100));
            $sim['pronostico'] = !empty($pron['simulado']);
            $ind[] = [
                'clave' => 'pronostico', 'valor' => $t('valor_pron', ['l7' => round($pl7, 1), 'p' => round($prob)]),
                'subindice' => round($sub, 2), 'peso' => $W['pronostico'],
                'fuente' => $t('fuente_gfs'), 'fecha' => (string) ($pron['fecha_corrida'] ?? $hoy->format('Y-m-d')),
                'tipo' => $t('tipo_pronostico'), 'enlace' => $L['gfs'], 'raw' => ['l7' => round($pl7, 1)],
                'nota' => !empty($pron['regla_esperar']) ? $t('nota_pron_espera') : null,
            ];
            $cobertura += $W['pronostico'];
            $suma += $W['pronostico'] * $sub;
        }

        // Bloques simulados (escenario): rotulados, sin fecha ni enlace NASA
        foreach ($ind as $i => $x) {
            $esSim = !empty($sim[$x['clave']]);
            $ind[$i]['simulado'] = $esSim;
            if ($esSim) {
                $ind[$i]['fuente'] = $x['fuente'] . ' (' . $t('simulado') . ')';
                $ind[$i]['fecha'] = null;
                $ind[$i]['enlace'] = null;
                $ind[$i]['tipo'] = $t('tipo_simulado');
                unset($fechas[$x['clave']]);
            }
        }

        // Estado, índice y confianza
        $cobertura = round($cobertura, 4);
        $fresco = $fechas !== [];
        foreach ($fechas as $f) {
            if (self::dias(self::dt($f), $hoy) > (int) $R['confianza']['frescura_dias']) {
                $fresco = false;
            }
        }
        if ($cobertura < (float) $R['cobertura_minima']) {
            $estado = 'insuficiente';
            $indice = null;
            $conf = 'baja';
        } else {
            $indice = round(100 * $suma / $cobertura, 1);
            $E = $R['estados'];
            $estado = $indice < $E['seco'] ? 'seco' : ($indice < $E['optimo'] ? 'optimo' : ($indice < $E['humedo'] ? 'humedo' : 'saturado'));
            $cobConf = $cobertura - $sinConfianza;
            $conf = ($cobConf >= $R['confianza']['alta_cobertura'] && $fresco) ? 'alta'
                : ($cobConf >= $R['confianza']['media_cobertura'] ? 'media' : 'baja');
        }
        if ($sSupera) {
            $recurrente = true;
        }
        // Parcela nueva con radar/relieve de las parcelas vecinas (datos de zona): como mucho «baja»
        if (!empty($entrada['datos_zona']['dswx']) || !empty($entrada['datos_zona']['nasadem'])) {
            $conf = 'baja';
        }
        if ($reglaPerenne && $conf === 'alta') {
            $conf = $R['perenne_dswx']['confianza_max'];
        }

        return [
            'estado' => $estado,
            'etiqueta' => $t('estado_' . $estado),
            'indice' => $indice,
            'confianza' => $conf,
            'confianza_etiqueta' => $t('conf_' . $conf),
            'cobertura' => round(min(1.0, $cobertura), 2),
            'indicadores' => $ind,
            'simulado' => in_array(true, $sim, true),
            'arroz_en_ciclo' => $enCiclo,
            'regla_arroz_aplicada' => $arrozRiego && $dswxN !== null,
            'regla_perenne_dswx' => $reglaPerenne,
            'dswx_perenne_incierto' => $reglaPerenne && $dswxN >= (int) $R['dswx']['recurrente_min'],
            'encharcamiento_recurrente' => $recurrente,
            'zona_baja' => $zonaBaja,
            'persistencia' => $dswxN === null ? null : ['n' => $dswxN, 'm' => $dswxM],
            'lluvia_fuente' => $lluvia ? $fuenteLluvia : null,
            'sensor_supera_umbral' => $sSupera,
            'sensor_subida_rapida' => $sSubidaRapida,
            'sensor_subida_cm_h' => $sSubida,
            'sensor_calibracion' => $sProvisional ? (string) $sensor['calibracion'] : ($sVerif ? 'real' : null),
            'lluvia_extrema' => $lExtrema,
            'alerta_encharcamiento' => ($dswxN !== null && !$arrozRiego && !$perenneDswx && $dswxN >= (int) $R['dswx']['recurrente_min'])
                ? $t('alerta_recurrente', ['n' => $dswxN, 'm' => $dswxM]) : null,
        ];
    }

    // ------------------------------------------------------------------ puntajes por cultivo

    /** Ajuste del cultivo al estado hídrico, 0-1. */
    private static function ajusteHidrico(string $slug, array $estado, array $p): float
    {
        $cu = self::cfg()['cultivos'][$slug];
        $enc = $cu['tolera_encharcamiento'] / 5;
        $seco = 0.6 * ((6 - $cu['agua_necesaria']) / 5) + 0.4 * ($cu['tolera_sequia'] / 5);
        $f = match ($estado['estado']) {
            'saturado' => $enc,
            'humedo' => ($enc <= 0.4 ? 0.5 : 1.0) * (0.4 + 0.6 * $enc), // tolerancia <= 2: penalización fuerte
            'seco' => $seco,
            'optimo' => ($cu['agua_necesaria'] >= 4 && ($p['tiene_riego'] ?? true) === false) ? 0.5 * $seco + 0.25 : 0.85,
            default => 0.6,
        };
        if (!empty($estado['encharcamiento_recurrente'])) {
            $f = 0.5 * $f + 0.5 * $enc;
        }
        return self::clamp($f);
    }

    /** Valor 1-5 de un cultivo para un criterio de prioridad. */
    private static function valorCriterio(string $slug, string $crit): float
    {
        $cu = self::cfg()['cultivos'][$slug];
        $raiz = ['superficial' => 1, 'media' => 3, 'profunda' => 5][$cu['raiz']] ?? 3;
        return (float) match ($crit) {
            'agua' => 6 - $cu['agua_necesaria'],
            'ingreso', 'mercado' => $cu['ingreso'],
            'estructura_suelo' => ($raiz + $cu['cobertura_suelo']) / 2,
            'forraje' => $cu['valor_forraje'],
            'nitrogeno' => $cu['fija_nitrogeno'] ? 5 : 1,
            'erosion' => $cu['cobertura_suelo'],
            'materia_organica' => $cu['materia_organica'],
            default => 3,
        };
    }

    /** @return list<string> */
    private static function prioridades(array $p): array
    {
        $R = self::cfg()['reglas'];
        $lista = [];
        if (!empty($p['prioridades']) && is_array($p['prioridades'])) {
            $lista = array_values(array_filter($p['prioridades'], static fn($x) => in_array($x, $R['prioridades'], true)));
        }
        if ($lista === [] && !empty($p['prioridad'])) {
            $lista = $R['prioridad_antigua'][$p['prioridad']] ?? (in_array($p['prioridad'], $R['prioridades'], true) ? [$p['prioridad']] : []);
        }
        return $lista;
    }

    private static function puntajePrioridades(string $slug, array $prio): float
    {
        if ($prio === []) {
            return 0.5;
        }
        $s = 0.0;
        foreach ($prio as $c) {
            $s += self::valorCriterio($slug, $c) / 5;
        }
        return $s / count($prio);
    }

    private static function puntajeRestricciones(string $slug, array $p): float
    {
        $cu = self::cfg()['cultivos'][$slug];
        $s = 0.6;
        if (($p['tiene_riego'] ?? null) === false && $cu['agua_necesaria'] >= 4) {
            $s -= 0.4;
        }
        $maq = (string) ($p['maquinaria'] ?? '');
        if ($maq !== '' && preg_match('/manual/i', $maq) && in_array($slug, ['arroz', 'maiz'], true)) {
            $s -= 0.2;
        }
        $mer = (string) ($p['mercado_preferido'] ?? '');
        if ($slug === 'arroz' && preg_match('/molino|arroz/i', $mer)) {
            $s += 0.2;
        }
        if ($cu['perenne'] && preg_match('/export/i', $mer)) {
            $s += 0.2;
        }
        return self::clamp($s);
    }

    private static function puntajeRotacion(string $slug, array $p): float
    {
        $cu = self::cfg()['cultivos'][$slug];
        $actual = (string) ($p['cultivo_actual'] ?? '');
        $n = (int) ($p['ciclos_mismo_cultivo'] ?? 0);
        $s = 0.5;
        if ($slug === $actual) {
            $s -= 0.12 * min($n, 4);
        } else {
            $s += 0.1;
        }
        if ($actual === 'arroz') {
            $s += 0.08 * ($cu['ruptura_plagas_arroz'] - 2);
        }
        if ($n >= 2 && $cu['fija_nitrogeno'] && $slug !== $actual) {
            $s += 0.2;
        }
        return self::clamp($s);
    }

    /** @return array<string,mixed> */
    private static function contexto(array $entrada, array $estado): array
    {
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $restr = is_array($entrada['restriccion'] ?? null) ? (string) ($entrada['restriccion']['nivel'] ?? '') : '';
        $est = (string) $estado['estado'];
        $recurrente = !empty($estado['encharcamiento_recurrente']);
        return [
            'p' => $p, 'restr' => $restr,
            'restringida' => in_array($restr, ['restringida', 'no_sembrar'], true),
            'agua_exceso' => in_array($est, ['humedo', 'saturado'], true) || $recurrente,
            'agua_fuerte' => $est === 'saturado' || $recurrente,
            'zona_baja' => !empty($estado['zona_baja']),
            'prio' => self::prioridades($p),
        ];
    }

    /**
     * Ranking de cultivos candidatos (no perennes salvo que la regla lo permita).
     * @return list<array{slug:string,score:float,hidrico:float}>
     */
    private static function ranking(array $entrada, array $estado): array
    {
        $C = self::cfg()['cultivos'];
        $W = self::cfg()['reglas']['puntaje'];
        $ctx = self::contexto($entrada, $estado);
        $p = $ctx['p'];
        $perenneOk = $estado['estado'] === 'optimo' && !$ctx['zona_baja'] && !$ctx['restringida']
            && !$ctx['agua_exceso'] && in_array('ingreso', $ctx['prio'], true);
        $out = [];
        foreach ($C as $slug => $cu) {
            if ($ctx['agua_fuerte'] && $cu['tolera_encharcamiento'] < 4 && $slug !== 'barbecho') {
                continue; // R1: saturado o encharcamiento recurrente -> arroz o barbecho con cobertura
            }
            if ($ctx['restringida'] && !in_array($slug, self::cfg()['reglas']['restringida_permitidos'], true)) {
                continue; // zona restringida: solo arroz o barbecho con cobertura
            }
            if ($cu['perenne'] && !$perenneOk) {
                continue;
            }
            $h = self::ajusteHidrico($slug, $estado, $p);
            $score = $W['hidrico'] * $h + $W['rotacion'] * self::puntajeRotacion($slug, $p)
                + $W['prioridades'] * self::puntajePrioridades($slug, $ctx['prio'])
                + $W['restricciones'] * self::puntajeRestricciones($slug, $p);
            if ($cu['perenne']) {
                $score -= 0.1; // compromiso de largo plazo: se exige más
            }
            $out[] = ['slug' => $slug, 'score' => $score, 'hidrico' => $h];
        }
        usort($out, static fn($a, $b) => $b['score'] <=> $a['score']);
        return $out;
    }

    // ------------------------------------------------------------------ 2. recomendación

    /**
     * Razones basadas en los indicadores del estado (dato + fuente + fecha + enlace).
     * @return list<array<string,mixed>>
     */
    private static function razonesEstado(array $estado, string $idioma): array
    {
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);
        $out = [];
        $porClave = [];
        foreach ($estado['indicadores'] as $i) {
            $porClave[$i['clave']] = $i;
        }
        $mk = static fn(string $texto, ?string $dato, array $i) => [
            'texto' => $texto, 'dato' => $dato, 'fuente' => $i['fuente'], 'fecha' => $i['fecha'], 'enlace' => $i['enlace'],
            'simulado' => !empty($i['simulado']),
        ];
        if (isset($porClave['dswx_persistencia']) && $estado['persistencia']) {
            $n = $estado['persistencia']['n'];
            $m = $estado['persistencia']['m'];
            $out[] = $mk($t($estado['regla_arroz_aplicada'] ? 'razon_dswx_riego' : (!empty($estado['regla_perenne_dswx']) ? 'razon_dswx_perenne' : 'razon_dswx'), ['n' => $n, 'm' => $m]), "$n/$m", $porClave['dswx_persistencia']);
        }
        if (isset($porClave['sensor_nivel']) && $estado['sensor_supera_umbral']) {
            $i = $porClave['sensor_nivel'];
            $out[] = $mk($t('razon_sensor_supera', $i['raw']), $i['valor'], $i);
        }
        if (isset($porClave['gwetroot'])) {
            $i = $porClave['gwetroot'];
            $out[] = $mk($t('razon_gwet', $i['raw']), (string) $i['raw']['v'], $i);
        }
        if (isset($porClave['lluvia'])) {
            $i = $porClave['lluvia'];
            $out[] = $mk($t('razon_lluvia', $i['raw']) . ' (' . $i['fuente'] . ')', $i['valor'], $i);
        }
        if (isset($porClave['zona_baja'])) {
            $i = $porClave['zona_baja'];
            $out[] = $mk($t($estado['zona_baja'] ? 'razon_zona_baja' : 'razon_zona_alta', $i['raw']), $i['valor'], $i);
        }
        if (isset($porClave['pronostico'])) {
            $i = $porClave['pronostico'];
            $out[] = $mk($t('razon_pron', $i['raw']), $i['valor'], $i);
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $estado
     * @return array<string,mixed>
     */
    public static function recomendar(array $entrada, array $estado, string $idioma = 'es'): array
    {
        $C = self::cfg()['cultivos'];
        $R = self::cfg()['reglas'];
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);
        $hoy = self::dt($entrada['hoy'] ?? null);
        $hoyS = $hoy->format('Y-m-d');
        $ctx = self::contexto($entrada, $estado);
        $p = $ctx['p'];
        $actual = (string) ($p['cultivo_actual'] ?? '');
        $n = (int) ($p['ciclos_mismo_cultivo'] ?? 0);
        $perenneActual = isset($C[$actual]) && $C[$actual]['perenne'];
        $rank = self::ranking($entrada, $estado);
        $reglas = [];
        $avisos = [];
        $razones = [];
        $simEsc = !empty($entrada['escenario']['simulado']);
        $motor = fn(string $texto, ?string $dato = null) => $simEsc ? [
            'texto' => $texto, 'dato' => $dato, 'fuente' => $t('fuente_motor') . ' (' . $t('simulado') . ')', 'fecha' => null, 'enlace' => null, 'simulado' => true,
        ] : [
            'texto' => $texto, 'dato' => $dato, 'fuente' => $t('fuente_motor'), 'fecha' => $hoyS, 'enlace' => null,
        ];

        // Sugerido, acción y alternativas
        $accion = 'rotar';
        if ($perenneActual) {
            $renovar = $ctx['restringida'] || $estado['estado'] === 'saturado' || !empty($estado['encharcamiento_recurrente']);
            if ($renovar) {
                $accion = 'renovar';
                $sugerido = $rank[0]['slug'];
                $alt = array_slice(array_column(array_slice($rank, 1), 'slug'), 0, 2);
                $reglas[] = 'R5_perenne_encharcamiento';
            } else {
                $accion = ($estado['estado'] === 'humedo' || $ctx['zona_baja']) ? 'mantener_con_drenaje' : 'mantener';
                $sugerido = $actual;
                $alt = array_slice(array_column($rank, 'slug'), 0, 2);
            }
        } else {
            $sugerido = $rank[0]['slug'];
            $alt = array_slice(array_column(array_slice($rank, 1), 'slug'), 0, 2);
        }

        // Cultivos a evitar
        $evitar = [];
        $riesgoPerenne = $ctx['agua_exceso'] || $ctx['zona_baja'] || $ctx['restringida'];
        foreach ($C as $slug => $cu) {
            if ($cu['perenne'] && $riesgoPerenne) {
                $evitar[] = $slug;
            }
        }
        if ($ctx['agua_fuerte']) {
            foreach ($C as $slug => $cu) {
                if (!$cu['perenne'] && $cu['tolera_encharcamiento'] <= 1) {
                    $evitar[] = $slug;
                }
            }
        }
        if ($actual === 'arroz' && $n >= 3 && !$ctx['agua_fuerte']) {
            $evitar[] = 'arroz';
        }
        if ($estado['estado'] === 'seco' && (in_array('agua', $ctx['prio'], true) || ($p['tiene_riego'] ?? null) === false)) {
            $evitar[] = 'arroz';
            $reglas[] = 'R4_seco_ahorro_agua';
        }
        if ($ctx['restringida']) {
            foreach ($C as $slug => $cu) {
                if (!in_array($slug, $R['restringida_permitidos'], true)) {
                    $evitar[] = $slug;
                }
            }
        }
        $evitar = array_values(array_diff(array_unique($evitar), [$sugerido], $alt));

        // Reglas aplicadas y avisos
        if ($ctx['agua_fuerte']) {
            $reglas[] = 'R1_saturado';
        }
        if ($actual === 'arroz' && $n >= 2 && in_array($estado['estado'], ['optimo', 'humedo'], true)) {
            $reglas[] = 'R2_arroz_continuo';
        }
        if ($estado['estado'] === 'optimo' && in_array('ingreso', $ctx['prio'], true)) {
            $reglas[] = 'R3_optimo_ingreso';
        }
        if ($ctx['restringida']) {
            $reglas[] = 'R7_restriccion';
            $avisos[] = $t('aviso_restriccion');
        } elseif ($ctx['restr'] === 'precaucion') {
            $avisos[] = $t('aviso_restriccion_precaucion');
        }
        if ($perenneActual) {
            $nom = self::nombre($actual, $idioma);
            if ($ctx['agua_exceso'] || $ctx['restringida']) {
                $avisos[] = $t('aviso_perenne_riesgo', ['cultivo' => $nom]);
                $reglas[] = 'R5_perenne_encharcamiento';
            } elseif (!empty($estado['dswx_perenne_incierto'])) {
                $avisos[] = $t('aviso_perenne_confirmar', ['cultivo' => $nom]);
            } elseif ($ctx['zona_baja']) {
                $avisos[] = $t('aviso_perenne_zona_baja', ['cultivo' => $nom]);
            }
        }
        if ($actual === 'arroz' && $n >= 2 && $sugerido === 'arroz') {
            $avisos[] = $t('aviso_arroz_continuo', ['n' => $n]);
        }
        if ($estado['estado'] === 'insuficiente') {
            $avisos[] = $t('aviso_insuficiente');
        }
        $avisos[] = $t('aviso_ciclos');

        // Ventana de siembra
        $pron = is_array($entrada['pronostico'] ?? null) ? $entrada['pronostico'] : [];
        $mm3 = (float) ($pron['max_3d_mm'] ?? 0);
        $prob = (float) ($pron['prob_max_7d'] ?? 0);
        $ciclo = isset($C[$actual]) ? (int) $C[$actual]['ciclo_dias'] : 0;
        $trans = (!empty($p['fecha_siembra']) && $ciclo > 0) ? self::dias(self::dt((string) $p['fecha_siembra']), $hoy) : null;
        $ocupada = !$perenneActual && $trans !== null && $trans >= 0 && $trans < $ciclo;
        $ventana = ['tipo' => 'sembrar_ya', 'dias' => null, 'texto' => $t('ventana_sembrar_ya')];
        if ($perenneActual && $accion !== 'renovar') {
            $ventana = ['tipo' => 'sin_siembra_pendiente', 'dias' => null, 'texto' => $t('ventana_perenne')];
        } elseif (($ctx['restr'] === 'no_sembrar')) {
            $ventana = ['tipo' => 'esperar_agua', 'dias' => null, 'texto' => $t('ventana_no_sembrar')];
        } elseif (!empty($pron['regla_esperar'])) {
            $d = (int) $R['espera']['dias_espera'];
            $ventana = ['tipo' => 'esperar_dias', 'dias' => $d,
                'texto' => $t('ventana_esperar_lluvia', ['dias' => $d, 'mm' => round($mm3), 'p' => round($prob)])];
            $reglas[] = 'R6_lluvia_fuerte';
            $razones[] = $motor($t('razon_esperar_lluvia', ['mm' => round($mm3), 'p' => round($prob)]), round($mm3) . ' mm');
        } elseif ($ctx['agua_fuerte'] && $C[$sugerido]['tolera_encharcamiento'] <= 2) {
            $ventana = ['tipo' => 'esperar_agua', 'dias' => null, 'texto' => $t('ventana_esperar_agua', ['cultivo' => self::nombre($sugerido, $idioma)])];
        } elseif ($ocupada) {
            $resta = $ciclo - $trans;
            $ventana = ['tipo' => 'esperar_dias', 'dias' => $resta,
                'texto' => $t('ventana_ocupada', ['cultivo' => self::nombre($actual, $idioma), 'dias' => $resta, 'ciclo' => $ciclo])];
        }

        // Razones: estado, indicadores, historial, ajuste y prioridades
        $razones = array_merge(
            [$motor($t('razon_estado', ['estado' => $estado['etiqueta'], 'indice' => $estado['indice'] ?? '—']), $estado['indice'] === null ? null : (string) $estado['indice'])],
            self::razonesEstado($estado, $idioma),
            $razones
        );
        if (!empty($estado['alerta_encharcamiento']) && $estado['persistencia']) {
            $razones[] = $motor($t('razon_recurrente', ['n' => $estado['persistencia']['n'], 'm' => $estado['persistencia']['m']]), $estado['persistencia']['n'] . '/' . $estado['persistencia']['m']);
        }
        if ($estado['estado'] === 'insuficiente') {
            $razones[] = $motor($t('razon_insuficiente'));
        }
        if ($ctx['agua_fuerte']) {
            $razones[] = $motor($t('razon_solo_tolerantes', ['estado' => $estado['etiqueta']]));
        }
        if ($actual === 'arroz' && $n >= 2) {
            $razones[] = $motor($t('razon_arroz_continuo', ['n' => $n]), (string) $n);
        }
        if ($perenneActual) {
            $nom = self::nombre($actual, $idioma);
            $razones[] = $motor($t($accion === 'renovar' || $ctx['agua_exceso'] ? 'razon_perenne_riesgo' : 'razon_perenne_mantener', ['cultivo' => $nom]));
        }
        $cs = $C[$sugerido];
        $razones[] = [
            'texto' => $t('razon_encaje_hidrico', ['cultivo' => self::nombre($sugerido, $idioma), 'e' => $cs['tolera_encharcamiento'], 'a' => $cs['agua_necesaria']]),
            'dato' => $cs['tolera_encharcamiento'] . '/5', 'fuente' => $t('fuente_tabla_cultivos') . ' — ' . $t('fuente_estimacion'), 'fecha' => null, 'enlace' => null,
        ];
        $coinc = [];
        foreach ($ctx['prio'] as $pr) {
            if (self::valorCriterio($sugerido, $pr) >= 4) {
                $coinc[] = $t('prio_' . $pr);
            }
        }
        if ($coinc !== []) {
            $razones[] = $motor($t('razon_prioridades', ['lista' => implode(', ', $coinc)]));
        }
        if ($ctx['restringida']) {
            $razones[] = $motor($t('razon_restriccion', ['nivel' => $ctx['restr']]));
        }
        if (($p['tiene_riego'] ?? null) === false) {
            $razones[] = $motor($t('razon_sin_riego'));
        }

        $conf = (string) $estado['confianza'];
        $reglasInfo = [];
        foreach (array_unique($reglas) as $id) {
            foreach ($R['reglas_rotacion'] as $r) {
                if ($r['id'] === $id) {
                    $reglasInfo[] = ['id' => $id, 'condicion' => $idioma === 'en' ? self::t('regla_' . $id, [], 'en') : $r['condicion'], 'fuente_agronomica' => $t('fuente_estimacion')];
                }
            }
        }

        return [
            'cultivo_sugerido' => $sugerido,
            'nombre_sugerido' => self::nombre($sugerido, $idioma),
            'accion' => $accion,
            'alternativas' => $alt,
            'evitar' => $evitar,
            'ventana' => $ventana,
            'razones' => $razones,
            'avisos' => $avisos,
            'confianza' => $conf,
            'aviso' => self::aviso($idioma),
            'reglas_aplicadas' => $reglasInfo,
        ];
    }

    // ------------------------------------------------------------------ 3. estrategias

    /** @param list<string> $slugs */
    private static function secuencia(array $slugs, string $idioma, bool $renovar = false): array
    {
        $C = self::cfg()['cultivos'];
        $out = [];
        foreach ($slugs as $i => $s) {
            $e = [
                'ciclo' => $i + 1, 'cultivo' => $s, 'nombre' => self::nombre($s, $idioma),
                'suelo_desnudo' => !$C[$s]['perenne'] && $C[$s]['cobertura_suelo'] <= 2,
            ];
            if ($renovar && $i === 0) {
                $e['implica_renovar'] = true;
            }
            $out[] = $e;
        }
        return $out;
    }

    /** @param list<string> $seq */
    private static function textoSecuencia(array $seq, string $idioma): string
    {
        return implode(' → ', array_map(fn($s) => self::nombre($s, $idioma), $seq));
    }

    /**
     * @param list<string> $seq
     * @return array<string,int>
     */
    private static function beneficios(array $seq, array $estado, array $p): array
    {
        $C = self::cfg()['cultivos'];
        $actual = (string) ($p['cultivo_actual'] ?? '');
        $acum = ['agua' => 0, 'nitrogeno' => 0, 'materia_organica' => 0, 'erosion' => 0, 'plagas' => 0, 'ingreso' => 0, 'forraje' => 0, 'encaje_hidrico' => 0];
        foreach ($seq as $i => $s) {
            $cu = $C[$s];
            $prev = $i === 0 ? $actual : $seq[$i - 1];
            $desnudo = !$cu['perenne'] && $cu['cobertura_suelo'] <= 2;
            $acum['agua'] += 6 - $cu['agua_necesaria'];
            $acum['nitrogeno'] += $cu['fija_nitrogeno'] ? 5 : 1;
            $acum['materia_organica'] += $cu['materia_organica'];
            $acum['erosion'] += max(1, $cu['cobertura_suelo'] - ($desnudo ? 1 : 0));
            $acum['plagas'] += ($s === $prev) ? ($cu['perenne'] ? 3 : 1) : max(2, $cu['ruptura_plagas_arroz']);
            $acum['ingreso'] += $cu['ingreso'];
            $acum['forraje'] += $cu['valor_forraje'];
            $acum['encaje_hidrico'] += 1 + 4 * self::ajusteHidrico($s, $estado, $p);
        }
        $n = max(1, count($seq));
        return array_map(static fn($v) => (int) max(1, min(5, round($v / $n))), $acum);
    }

    /** @param list<string> $seq */
    private static function encajePrioridades(array $seq, array $ctx): float
    {
        $s = 0.0;
        $r = 0.0;
        foreach ($seq as $c) {
            $s += self::puntajePrioridades($c, $ctx['prio']);
            $r += self::puntajeRestricciones($c, $ctx['p']);
        }
        $n = max(1, count($seq));
        return round(self::clamp(0.85 * $s / $n + 0.15 * $r / $n), 2);
    }

    /**
     * @param list<string> $seq
     * @return array{evidencia:list<array<string,mixed>>,riesgos:list<string>}
     */
    private static function evidenciaYRiesgos(array $seq, array $estado, array $ctx, string $idioma, bool $renovar, bool $drenaje): array
    {
        $C = self::cfg()['cultivos'];
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);
        $p = $ctx['p'];
        $actual = (string) ($p['cultivo_actual'] ?? '');
        // Evidencia: hasta 3 datos del estado y los datos de los cultivos distintos de la secuencia
        $ev = [];
        foreach (array_slice(self::razonesEstado($estado, $idioma), 0, 3) as $r) {
            $ev[] = ['texto' => $r['texto'], 'fuente' => $r['fuente'], 'fecha' => $r['fecha'], 'enlace' => $r['enlace'], 'simulado' => !empty($r['simulado'])];
        }
        foreach (array_slice(array_values(array_unique($seq)), 0, 2) as $s) {
            $ev[] = ['texto' => $t('evid_cultivo', ['cultivo' => self::nombre($s, $idioma), 'a' => $C[$s]['agua_necesaria'], 'e' => $C[$s]['tolera_encharcamiento']]),
                'fuente' => $t('fuente_tabla_cultivos') . ' — ' . $t('fuente_estimacion'), 'fecha' => null, 'enlace' => null];
        }
        foreach ($seq as $s) {
            if (!$C[$s]['perenne'] && $C[$s]['cobertura_suelo'] <= 2) {
                $ev[] = ['texto' => $t('evid_secuencia_desnudo', ['cultivo' => self::nombre($s, $idioma), 'c' => $C[$s]['cobertura_suelo']]),
                    'fuente' => $t('fuente_tabla_cultivos'), 'fecha' => null, 'enlace' => null];
                break;
            }
        }
        // Riesgos
        $ri = [];
        $n = (int) ($p['ciclos_mismo_cultivo'] ?? 0);
        foreach (array_values(array_unique($seq)) as $s) {
            $cu = $C[$s];
            $nom = self::nombre($s, $idioma);
            if ($cu['tolera_encharcamiento'] <= 2 && $ctx['agua_exceso'] && !$cu['perenne']) {
                $ri[] = $t('riesgo_encharcamiento', ['cultivo' => $nom]);
            }
            if ($estado['estado'] === 'seco' && $cu['agua_necesaria'] >= 3) {
                $ri[] = $t('riesgo_sequia', ['cultivo' => $nom]);
            } elseif (($p['tiene_riego'] ?? null) === false && $cu['agua_necesaria'] >= 4) {
                $ri[] = $t('riesgo_agua', ['cultivo' => $nom]);
            }
            if ($cu['fija_nitrogeno'] && $s !== 'mucuna') {
                $ri[] = $t('riesgo_leguminosa_plaga');
            }
            if (in_array($s, ['barbecho', 'mucuna'], true)) {
                $ri[] = $t('riesgo_cobertura_sin_ingreso');
            }
            $maq = (string) ($p['maquinaria'] ?? '');
            if ($maq !== '' && preg_match('/manual/i', $maq) && in_array($s, ['arroz', 'maiz'], true)) {
                $ri[] = $t('riesgo_maquinaria', ['maq' => $maq, 'cultivo' => $nom]);
            }
            $mer = (string) ($p['mercado_preferido'] ?? '');
            if ($mer !== '' && $s !== $actual && !in_array($s, ['barbecho', 'mucuna'], true)) {
                $ri[] = $t('riesgo_mercado', ['cultivo' => $nom, 'mercado' => $mer]);
            }
        }
        if ($seq !== [] && count(array_unique($seq)) === 1 && $seq[0] === 'arroz') {
            $ri[] = $t('riesgo_arroz_continuo');
        }
        if ($renovar) {
            $ri[] = $t('riesgo_renovar');
        }
        if ($drenaje && $ctx['zona_baja']) {
            $ri[] = $t('riesgo_perenne_zona_baja');
        }
        if (($p['tiene_riego'] ?? null) === false) {
            $ri[] = $t('riesgo_sin_riego');
        }
        $ri[] = $t('riesgo_ciclo');
        return ['evidencia' => $ev, 'riesgos' => array_values(array_unique($ri))];
    }

    /** @return list<string> */
    private static function vacios(array $entrada, array $estado, array $seqsSlugs, string $idioma): array
    {
        $R = self::cfg()['reglas'];
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $v = [];
        if (empty($p['tipo_suelo'])) {
            $v[] = $t('vacio_suelo');
        }
        $v[] = $t('vacio_precio');
        $v[] = $t('vacio_ndvi');
        $sensor = $entrada['sensor'] ?? null;
        if (!is_array($sensor) || empty($sensor['ubicacion_verificada'])) {
            $v[] = $t('vacio_sensor');
        }
        if (($estado['lluvia_fuente'] ?? null) === 'POWER') {
            $v[] = $t('vacio_lluvia_reanalisis', ['fuente' => $t('fuente_power')]);
        }
        if (empty($entrada['dswx'])) {
            $v[] = $t('vacio_sin_dswx');
        } elseif ($estado['persistencia'] === null) {
            $v[] = $t('vacio_dswx_pocas', ['min' => $R['dswx']['min_pasadas_validas']]);
        }
        if (empty($entrada['pronostico'])) {
            $v[] = $t('vacio_sin_pron');
        }
        if (empty($entrada['nasadem'])) {
            $v[] = $t('vacio_sin_nasadem');
        }
        if (!empty($estado['regla_arroz_aplicada']) && in_array('arroz', $seqsSlugs, true)) {
            $v[] = $t('vacio_riego_arroz');
        }
        return $v;
    }

    /**
     * @param array<string,mixed> $entrada
     * @param array<string,mixed> $estado
     * @return list<array<string,mixed>>
     */
    public static function compararEstrategias(array $entrada, array $estado, string $idioma = 'es'): array
    {
        $C = self::cfg()['cultivos'];
        $R = self::cfg()['reglas'];
        $t = fn(string $k, array $v = []) => self::t($k, $v, $idioma);
        $ctx = self::contexto($entrada, $estado);
        $p = $ctx['p'];
        $rec = self::recomendar($entrada, $estado, $idioma);
        $rank = self::ranking($entrada, $estado);
        $nc = max(2, (int) $R['ciclos_estrategia']);
        $actual = isset($C[$p['cultivo_actual'] ?? '']) ? (string) $p['cultivo_actual'] : 'barbecho';
        $perenne = $C[$actual]['perenne'];
        $estLbl = $estado['etiqueta'];
        $sug = $rec['cultivo_sugerido'];
        /** @var list<array{tipo:string,etiqueta:string,clave_nombre:string,seq:list<string>,por_que:string,renovar:bool,drenaje:bool,nom:array}> $defs */
        $defs = [];

        if ($perenne) {
            $nom = self::nombre($actual, $idioma);
            $iguales = array_fill(0, $nc, $actual);
            $drenaje = $rec['accion'] !== 'mantener';
            $mejor = array_values(array_filter($rank, static fn($r) => !$C[$r['slug']]['perenne']));
            $x = $rec['accion'] === 'renovar' ? $sug : $mejor[0]['slug'];
            $y = $mejor[0]['slug'] === $x ? ($mejor[1]['slug'] ?? $x) : $mejor[0]['slug'];
            $renov = [];
            for ($i = 0; $i < $nc; $i++) {
                $renov[] = $i % 2 === 0 ? $x : $y;
            }
            $defs[] = ['tipo' => 'actual', 'nombre' => $t('est_perenne_actual', ['cultivo' => $nom]), 'seq' => $iguales,
                'por_que' => $t('por_que_actual_perenne', ['cultivo' => $nom]), 'renovar' => false, 'drenaje' => false, 'etiqueta' => 'actual'];
            $esSug = $rec['accion'] !== 'renovar';
            $defs[] = ['tipo' => $esSug ? 'sugerida' : 'alternativa',
                'nombre' => $t($drenaje ? 'est_mantener_drenaje' : 'est_mantener_cobertura', ['cultivo' => $nom]), 'seq' => $iguales,
                'por_que' => $t($drenaje ? 'por_que_mantener_drenaje' : 'por_que_mantener_cobertura', ['estado' => $estLbl]),
                'renovar' => false, 'drenaje' => true, 'etiqueta' => $esSug ? 'sugerida' : 'drenaje'];
            $defs[] = ['tipo' => $esSug ? 'alternativa' : 'sugerida',
                'nombre' => $t('est_renovar', ['secuencia' => self::textoSecuencia($renov, $idioma)]), 'seq' => $renov,
                'por_que' => $t('por_que_renovar', ['cultivo' => $nom]), 'renovar' => true, 'drenaje' => false,
                'etiqueta' => $esSug ? 'renovar' : 'sugerida'];
        } else {
            $ok = array_values(array_filter($rank, static fn($r) => $r['hidrico'] >= 0.35));
            $slugs = array_column($ok, 'slug');
            $armar = static function (string $a, string $b) use ($nc): array {
                $s = [];
                for ($i = 0; $i < $nc; $i++) {
                    $s[] = $i % 2 === 0 ? $a : $b;
                }
                return $s;
            };
            // 1. Actual
            $defs[] = ['tipo' => 'actual', 'nombre' => $t('est_continuo', ['cultivo' => self::nombre($actual, $idioma)]),
                'seq' => array_fill(0, $nc, $actual), 'por_que' => '', 'renovar' => false, 'drenaje' => false, 'etiqueta' => 'actual'];
            // 2. Sugerida: el sugerido intercalado con el cultivo principal o la mejor alternativa
            $medio = ($actual !== $sug && self::ajusteHidrico($actual, $estado, $p) >= 0.4) ? $actual : null;
            if ($medio === null) {
                foreach ($rec['alternativas'] as $a) {
                    if ($a !== $sug) {
                        $medio = $a;
                        break;
                    }
                }
            }
            $medio ??= $actual;
            if (($ctx['restringida'] || $ctx['agua_fuerte']) && !in_array($medio, array_column($rank, 'slug'), true)) {
                $medio = $sug === 'arroz' ? 'barbecho' : 'arroz';
            }
            $defs[] = ['tipo' => 'sugerida', 'nombre' => '', 'seq' => $armar($sug, $medio), 'por_que' => $t('por_que_sugerida', ['estado' => $estLbl]),
                'renovar' => false, 'drenaje' => false, 'etiqueta' => 'sugerida'];
            // 3. Ahorra agua
            $porAgua = $ok;
            usort($porAgua, static fn($a, $b) => [$C[$a['slug']]['agua_necesaria'], -$a['score']] <=> [$C[$b['slug']]['agua_necesaria'], -$b['score']]);
            $aguaSlugs = array_values(array_filter(array_column($porAgua, 'slug'), static fn($s) => $s !== $sug));
            if (isset($aguaSlugs[0])) {
                $b = $aguaSlugs[1] ?? $aguaSlugs[0];
                $defs[] = ['tipo' => 'alternativa', 'nombre' => '', 'seq' => $armar($aguaSlugs[0], $b), 'por_que' => $t('por_que_alt_agua'),
                    'renovar' => false, 'drenaje' => false, 'etiqueta' => 'agua'];
            }
            // 4. Recupera el suelo
            $porSuelo = $ok;
            usort($porSuelo, static function ($a, $b) use ($C) {
                $f = static fn($s) => $C[$s]['materia_organica'] + $C[$s]['cobertura_suelo'] + ($C[$s]['fija_nitrogeno'] ? 2 : 0);
                return [$f($b['slug']), $b['score']] <=> [$f($a['slug']), $a['score']];
            });
            $sueloSlugs = array_values(array_filter(array_column($porSuelo, 'slug'), static fn($s) => $s !== $sug));
            if (isset($sueloSlugs[0])) {
                $x = $sueloSlugs[0];
                $y = ($medio !== $x) ? $medio : ($sueloSlugs[1] ?? $medio);
                $defs[] = ['tipo' => 'alternativa', 'nombre' => '', 'seq' => $armar($x, $y), 'por_que' => $t('por_que_alt_suelo'),
                    'renovar' => false, 'drenaje' => false, 'etiqueta' => 'suelo'];
            }
            // Quitar duplicados de secuencia (se conserva la primera) y completar hasta 3
            $vistos = [];
            $defs = array_values(array_filter($defs, static function ($d) use (&$vistos) {
                $k = implode('|', $d['seq']);
                if (isset($vistos[$k])) {
                    return false;
                }
                $vistos[$k] = true;
                return true;
            }));
            foreach ($slugs as $s) {
                if (count($defs) >= 3) {
                    break;
                }
                $otro = $slugs[1] ?? $s;
                $seq = $armar($s, $otro === $s ? (($ctx['restringida'] || $ctx['agua_fuerte']) ? ($s === 'arroz' ? 'barbecho' : 'arroz') : $actual) : $otro);
                if (!isset($vistos[implode('|', $seq)])) {
                    $vistos[implode('|', $seq)] = true;
                    $defs[] = ['tipo' => 'alternativa', 'nombre' => '', 'seq' => $seq, 'por_que' => $t('por_que_alt_otra'),
                        'renovar' => false, 'drenaje' => false, 'etiqueta' => 'otra'];
                }
            }
            // Nombres con la secuencia, y el porqué de la actual
            foreach ($defs as $i => $d) {
                $sec = self::textoSecuencia($d['seq'], $idioma);
                if ($d['nombre'] === '') {
                    $clave = ['sugerida' => 'est_sugerida', 'agua' => 'est_alt_agua', 'suelo' => 'est_alt_suelo'][$d['etiqueta']] ?? 'est_alt_otra';
                    $defs[$i]['nombre'] = $t($clave, ['secuencia' => $sec]);
                }
                if ($d['tipo'] === 'actual') {
                    $defs[$i]['por_que'] = $t('por_que_actual', ['secuencia' => $sec]);
                }
            }
        }

        // Completar cada estrategia
        $todas = [];
        foreach ($defs as $d) {
            $seq = $d['seq'];
            $er = self::evidenciaYRiesgos($seq, $estado, $ctx, $idioma, $d['renovar'], $d['drenaje']);
            $todas[] = [
                'tipo' => $d['tipo'],
                'etiqueta' => $d['etiqueta'],
                'nombre' => $d['nombre'],
                'secuencia' => self::secuencia($seq, $idioma, $d['renovar']),
                'por_que' => $d['por_que'],
                'evidencia' => $er['evidencia'],
                'beneficios' => self::beneficios($seq, $estado, $p),
                'vacios' => self::vacios($entrada, $estado, $seq, $idioma),
                'riesgos' => $er['riesgos'],
                'encaje_prioridades' => self::encajePrioridades($seq, $ctx),
                'calendario' => ($d['tipo'] === 'actual' && $perenne) || ($perenne && !$d['renovar']) ? null : self::fechasEstrategia($seq, $entrada, $idioma),
                'mejor_encaje' => false,
            ];
        }
        $mejor = 0;
        foreach ($todas as $i => $e) {
            if ($e['encaje_prioridades'] > $todas[$mejor]['encaje_prioridades']) {
                $mejor = $i;
            }
        }
        $todas[$mejor]['mejor_encaje'] = true;
        return $todas;
    }

    /**
     * Fechas de siembra por ciclo a partir de entrada['calendario'] (salida de CalendarioService::calcular).
     * Sin calendario devuelve null. Cada ciclo toma la mejor semana (hasta 8 semanas después de quedar libre el lote).
     * @param list<string> $seq
     * @return array<string,mixed>|null
     */
    private static function fechasEstrategia(array $seq, array $entrada, string $idioma): ?array
    {
        $cal = $entrada['calendario'] ?? null;
        if (!is_array($cal) || !isset($cal['cultivos'])) {
            return null;
        }
        $C = self::cfg()['cultivos'];
        $K = self::cfg()['reglas']['calendario'];
        $hoy = self::dt($entrada['hoy'] ?? null);
        $limite = $hoy->modify('+365 days');
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $libre = $hoy;
        $act = (string) ($p['cultivo_actual'] ?? '');
        if (isset($C[$act]) && !$C[$act]['perenne'] && !empty($p['fecha_siembra'])) {
            $fin = self::dt((string) $p['fecha_siembra'])->modify('+' . (int) $C[$act]['ciclo_dias'] . ' days');
            if ($fin > $libre) {
                $libre = $fin;
            }
        }
        $ciclos = [];
        $cabe = true;
        $choca = false;
        $inicio = $libre;
        $lineas = [];
        foreach ($seq as $i => $slug) {
            $filas = $cal['cultivos'][$slug]['filas'] ?? [];
            $mejor = null;
            foreach ($filas as $f) {
                $d = new DateTimeImmutable($f['semana_siembra']);
                if ($d < $inicio->modify('-6 days') || $d > $inicio->modify('+56 days')) {
                    continue;
                }
                if ($mejor === null || $f['puntaje'] > $mejor['puntaje']) {
                    $mejor = $f;
                }
            }
            $nom = self::nombre($slug, $idioma);
            if ($mejor === null) {
                $ciclos[] = ['ciclo' => $i + 1, 'cultivo' => $slug, 'nombre' => $nom, 'siembra' => null, 'cosecha_aprox' => null, 'puntaje' => null, 'nivel' => null];
                $lineas[] = $nom . ': ' . self::t('cal_estr_fuera', [], $idioma);
                $cabe = false;
                continue;
            }
            $cos = new DateTimeImmutable($mejor['cosecha_aprox']);
            $ciclos[] = ['ciclo' => $i + 1, 'cultivo' => $slug, 'nombre' => $nom, 'siembra' => $mejor['semana_siembra'], 'cosecha_aprox' => $mejor['cosecha_aprox'],
                'puntaje' => $mejor['puntaje'], 'nivel' => $mejor['nivel']];
            $lineas[] = self::t('cal_estr_item', ['cultivo' => $nom, 'siembra' => CalendarioService::fecha(new DateTimeImmutable($mejor['semana_siembra']), $idioma),
                'cosecha' => CalendarioService::fecha($cos, $idioma), 'nivel' => self::t('cal_' . $mejor['nivel'], [], $idioma)], $idioma);
            if ($cos > $limite) {
                $cabe = false;
            }
            if ($mejor['nivel'] === 'riesgoso') {
                $choca = true;
            }
            $inicio = $cos->modify('+' . (int) $K['dias_entre_ciclos'] . ' days');
        }
        $ok = $cabe && !$choca;
        return [
            'ciclos' => $ciclos, 'cabe_en_el_ano' => $cabe, 'choca_con_meses_de_riesgo' => $choca,
            'texto' => implode('. ', $lineas) . '. ' . self::t($ok ? 'cal_estr_cabe' : 'cal_estr_no_cabe', [], $idioma),
        ];
    }

    /**
     * Plan de preparación ante exceso de agua (7B.1): plantilla elegida por reglas; Gemini la personaliza después.
     * Devuelve null si no hay señales (estado húmedo/saturado, encharcamiento recurrente, restricción con agua
     * reciente o regla de esperar por lluvia fuerte).
     * @return array<string,mixed>|null
     */
    private static function planPreparacion(array $entrada, array $estado, array $rec, string $idioma): ?array
    {
        $PL = self::cfg()['plan'];
        $R = self::cfg()['reglas'];
        $C = self::cfg()['cultivos'];
        $hoy = self::dt($entrada['hoy'] ?? null);
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $nivelR = is_array($entrada['restriccion'] ?? null) ? (string) ($entrada['restriccion']['nivel'] ?? '') : '';
        $pron = is_array($entrada['pronostico'] ?? null) ? $entrada['pronostico'] : [];
        $pron16 = is_array($entrada['pronostico16d'] ?? null) ? $entrada['pronostico16d'] : [];
        $lluviaFuerte = !empty($pron['regla_esperar']) || !empty($pron16['regla_esperar']);

        // Agua reciente: alguna de las últimas 3 pasadas válidas (30 días) con agua, salvo riego del arroz en ciclo
        $reciente = false;
        if (empty($estado['regla_arroz_aplicada']) && is_array($entrada['dswx'] ?? null)) {
            $val = array_values(array_filter($entrada['dswx'], static fn($x) => is_array($x) && is_numeric($x['pct_agua'] ?? null) && (!isset($x['validos']) || $x['validos'] > 0)));
            usort($val, static fn($a, $b) => strcmp((string) ($a['fecha'] ?? ''), (string) ($b['fecha'] ?? '')));
            foreach (array_slice($val, -3) as $x) {
                if ((float) $x['pct_agua'] >= (float) $R['dswx']['pct_agua_min'] && self::dias(self::dt((string) $x['fecha']), $hoy) <= 30) {
                    $reciente = true;
                }
            }
        }
        $M = $PL['motivos'][$idioma];
        $motivos = [];
        if (in_array($estado['estado'], ['humedo', 'saturado'], true)) {
            $motivos[] = str_replace('{estado}', (string) $estado['etiqueta'], $M['estado']);
        }
        if (!empty($estado['alerta_encharcamiento'])) {
            $motivos[] = $M['recurrente'];
        }
        if (in_array($nivelR, ['precaucion', 'restringida', 'no_sembrar'], true) && $reciente) {
            $motivos[] = str_replace('{nivel}', $nivelR, $M['restriccion']);
        }
        if ($lluviaFuerte) {
            $motivos[] = $M['pronostico'];
        }
        if (!empty($estado['sensor_supera_umbral'])) {
            $motivos[] = $M['sensor'];
        }
        if (!empty($estado['sensor_subida_rapida'])) {
            $motivos[] = str_replace('{v}', (string) $estado['sensor_subida_cm_h'], $M['subida']);
        }
        if ($motivos === []) {
            return null;
        }

        $fuerteR = in_array($nivelR, ['restringida', 'no_sembrar'], true);
        $saturado = $estado['estado'] === 'saturado' || !empty($estado['sensor_supera_umbral']) || $fuerteR;
        $nivel = ($saturado || $lluviaFuerte || !empty($estado['sensor_subida_rapida'])) ? 'prepararse' : 'atencion';

        // Cultivo y etapa actual (desde fecha_siembra y etapas.php)
        $actual = (string) ($p['cultivo_actual'] ?? '');
        $perenne = isset($C[$actual]) && $C[$actual]['perenne'];
        $etapaClave = null;
        if (isset($C[$actual]) && !$perenne && !empty($p['fecha_siembra'])) {
            $dia = self::dias(self::dt((string) $p['fecha_siembra']), $hoy) + 1;
            foreach (self::cfg()['etapas']['cultivos'][$actual]['etapas'] as $e) {
                if ($dia >= $e['dias_inicio'] && $dia <= $e['dias_fin']) {
                    $etapaClave = $e['clave'];
                }
            }
        }
        $nombreEtapa = $etapaClave ? self::cfg()['etapas']['nombres'][$etapaClave][$idioma] : '';

        // Resiembra: ciclo corto o tolerante, con la mejor fecha del calendario si existe
        $fuerte = $saturado || !empty($estado['encharcamiento_recurrente']);
        $cand = $fuerte ? ['arroz', 'barbecho'] : ['caupi', 'habichuela', 'arroz'];
        if ($fuerteR) {
            $cand = array_values(array_intersect($cand, $R['restringida_permitidos']));
        }
        $mejor = null;
        $cal = $entrada['calendario']['cultivos'] ?? null;
        foreach ($cand as $c) {
            $mf = is_array($cal) ? ($cal[$c]['mejor_fecha'] ?? null) : null;
            if ($mf !== null && ($mejor === null || $mf['puntaje'] > $mejor['mf']['puntaje'])) {
                $mejor = ['slug' => $c, 'mf' => $mf];
            }
        }
        $resiembra = $mejor ? $mejor['slug'] : ($cand[0] ?? 'barbecho');
        $fechaTxt = $mejor ? CalendarioService::fecha(new DateTimeImmutable($mejor['mf']['semana_siembra']), $idioma) : null;

        // Acciones elegidas por reglas
        $ocupada = !$perenne && $etapaClave !== null;
        $incluye = [
            'a_drenajes' => true,
            'a_cosecha' => !$perenne && ($etapaClave === 'cosecha' || ($etapaClave === 'floracion_llenado' && $nivel === 'prepararse')),
            'a_posponer' => !$perenne && !$ocupada && ($lluviaFuerte || $rec['ventana']['tipo'] === 'esperar_agua' || $estado['estado'] === 'saturado'),
            'a_perenne_drenaje' => $perenne,
            'a_zona_baja' => !empty($estado['zona_baja']),
            'a_insumos' => true, 'a_fotos' => true, 'a_animales_equipo' => $nivel === 'prepararse' || !$perenne,
            'd_no_entrar' => true, 'd_avisos' => true, 'd_peligro' => true,
            'd_sensor' => is_array($entrada['sensor'] ?? null),
            'p_esperar' => true, 'p_compactacion' => !$perenne, 'p_danos' => true,
            'p_resiembra' => !$perenne, 'p_perenne_revisar' => $perenne,
        ];
        $plan = ['antes' => [], 'durante' => [], 'despues' => []];
        foreach ($PL['acciones'] as $a) {
            if (empty($incluye[$a['id']])) {
                continue;
            }
            $v = ['{estado}' => (string) $estado['etiqueta'], '{etapa}' => mb_strtolower($nombreEtapa),
                '{cultivo}' => self::nombre($a['id'] === 'p_resiembra' ? $resiembra : $actual, $idioma)];
            $acc = strtr($a[$idioma][0], $v);
            $porQue = strtr($a[$idioma][1], $v);
            if ($a['id'] === 'p_resiembra') {
                $acc .= $fechaTxt !== null ? str_replace('{fecha}', $fechaTxt, $PL['resiembra'][$idioma]['con_fecha']) : $PL['resiembra'][$idioma]['sin_fecha'];
            }
            $prio = ($a['id'] === 'a_cosecha' || ($a['id'] === 'a_posponer' && $lluviaFuerte)) ? 1 : $a['prioridad'];
            $plan[$a['fase']][] = ['id' => $a['id'], 'accion' => $acc, 'por_que' => $porQue, 'prioridad' => $prio];
        }
        foreach ($plan as $f => $lista) {
            usort($lista, static fn($x, $y) => $x['prioridad'] <=> $y['prioridad']);
            $plan[$f] = $lista;
        }

        return [
            'nivel_atencion' => $nivel,
            'nivel_texto' => $PL['niveles'][$nivel][$idioma],
            'icono' => $PL['niveles'][$nivel]['icono'],
            'motivos' => $motivos,
            'etapa_actual' => $etapaClave,
            'antes' => $plan['antes'],
            'durante' => $plan['durante'],
            'despues' => $plan['despues'],
            'reglas_fijas' => $PL['reglas_fijas'][$idioma],
            'aviso' => (!empty($entrada['escenario']['simulado']) ? self::t('plan_simulado', [], $idioma) . ' ' : '') . $PL['aviso'][$idioma],
            'generado_por' => 'plantilla',
        ];
    }

    // ------------------------------------------------------------------ 4. todo junto

    /**
     * @param array<string,mixed> $entrada
     * @return array<string,mixed>
     */
    public static function analizar(array $entrada, string $idioma = 'es'): array
    {
        $idioma = $idioma === 'en' ? 'en' : 'es';
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $clima = is_array($entrada['climatologia'] ?? null) ? $entrada['climatologia'] : null;

        // Escenario de demostración: clave en texto ('actual', 'lluvias', 'crecida') o ya aplicado
        if (!is_array($entrada['escenario'] ?? null)) {
            $entrada = self::aplicarEscenario($entrada, (string) ($entrada['escenario'] ?? 'actual'), $idioma);
        }
        $esc = $entrada['escenario'];

        // Restricción por inundación: se calcula sola si no viene y hay climatología
        $restr = null;
        if (empty($entrada['restriccion']) && $clima !== null) {
            $restr = RestriccionService::evaluar($entrada, is_array($entrada['sensor_historial'] ?? null) ? $entrada['sensor_historial'] : null, $idioma);
            $entrada['restriccion'] = ['nivel' => $restr['nivel'], 'confianza' => $restr['confianza']];
        } elseif (!empty($entrada['restriccion']) && $clima !== null) {
            $restr = RestriccionService::evaluar($entrada, is_array($entrada['sensor_historial'] ?? null) ? $entrada['sensor_historial'] : null, $idioma);
            $restr['nivel_usado'] = $entrada['restriccion']['nivel'] ?? null;
        }

        // Calendario completo (lo usan las estrategias) y versión reducida para la salida
        $calSalida = null;
        if ($clima !== null) {
            $cal = CalendarioService::calcular($clima, self::cfg()['etapas'], $entrada, (string) ($entrada['hoy'] ?? date('Y-m-d')),
                is_array($entrada['pronostico16d'] ?? null) ? $entrada['pronostico16d'] : null, $idioma);
            $entrada['calendario'] = $cal;
        }

        $estado = self::estadoHidrico($entrada, $idioma);
        $rec = self::recomendar($entrada, $estado, $idioma);
        $est = self::compararEstrategias($entrada, $estado, $idioma);

        if ($clima !== null) {
            $elegidos = [];
            foreach (array_merge([(string) ($p['cultivo_actual'] ?? '')], [$rec['cultivo_sugerido']], $rec['alternativas']) as $s) {
                if ($s !== '' && isset($cal['cultivos'][$s]) && !in_array($s, $elegidos, true) && count($elegidos) < 4) {
                    $elegidos[] = $s;
                }
            }
            $cult = [];
            foreach ($elegidos as $s) {
                $c = $cal['cultivos'][$s];
                $cult[$s] = [
                    'nombre' => $c['nombre'], 'ciclo_dias' => $c['ciclo_dias'], 'mejor_fecha' => $c['mejor_fecha'],
                    'semanas_buenas' => $c['semanas_buenas'], 'fechas_buenas' => $c['fechas_buenas'],
                    'filas' => array_map(static fn($f) => [
                        'semana_siembra' => $f['semana_siembra'], 'puntaje' => $f['puntaje'], 'nivel' => $f['nivel'],
                        'etapa_critica_y_riesgo' => $f['etapa_critica_y_riesgo'], 'segun_pronostico' => $f['segun_pronostico'],
                    ], $c['filas']),
                ];
            }
            $calSalida = [
                'hoy' => $cal['hoy'], 'cultivos' => $cult, 'meses_con_agua' => $cal['meses_con_agua'],
                'pronostico_usado' => $cal['pronostico_usado'], 'fuentes' => $cal['fuentes'], 'limites' => $cal['limites'],
            ];
        }

        return [
            'parcela' => ['id' => $p['id'] ?? null, 'nombre' => $p['nombre'] ?? null, 'es_demo' => (bool) ($p['es_demo'] ?? false)],
            'hoy' => (string) ($entrada['hoy'] ?? ''),
            'idioma' => $idioma,
            'estado_hidrico' => $estado,
            'calidad_datos' => self::calidadDatos($p, $estado, $idioma),
            'escenario' => ['clave' => $esc['clave'], 'simulado' => (bool) $esc['simulado'], 'texto' => self::t('escenario_' . $esc['clave'], [], $idioma)],
            'restriccion' => $restr,
            'recomendacion' => $rec,
            'estrategias' => $est,
            'calendario' => $calSalida,
            'plan_preparacion' => self::planPreparacion($entrada, $estado, $rec, $idioma),
            'etiquetas_beneficios' => array_combine(
                ['agua', 'nitrogeno', 'materia_organica', 'erosion', 'plagas', 'ingreso', 'forraje', 'encaje_hidrico'],
                array_map(fn($k) => self::t('ben_' . $k, [], $idioma), ['agua', 'nitrogeno', 'materia_organica', 'erosion', 'plagas', 'ingreso', 'forraje', 'encaje_hidrico'])
            ),
            'prioridades' => array_map(fn($x) => ['clave' => $x, 'texto' => self::t('prio_' . $x, [], $idioma)], self::prioridades($p)),
        ];
    }
}
