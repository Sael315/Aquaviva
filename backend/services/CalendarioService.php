<?php
declare(strict_types=1);

require_once __DIR__ . '/RotacionService.php';

/**
 * Calendario inteligente de siembra (7B.4). Función pura: no lee archivos ni red.
 * La climatología dice lo que SUELE pasar, no lo que va a pasar. Propuesta inicial, calibrar.
 */
final class CalendarioService
{
    private const MESES_ES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    private const MESES_EN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    public static function fecha(DateTimeImmutable $d, string $idioma): string
    {
        $m = (int) $d->format('n') - 1;
        return $idioma === 'en' ? self::MESES_EN[$m] . ' ' . $d->format('j') : $d->format('j') . ' de ' . self::MESES_ES[$m];
    }

    private static function cdf(float $z): float
    {
        // Φ(z) con la aproximación de Abramowitz y Stegun (erf)
        $x = abs($z) / M_SQRT2;
        $t = 1 / (1 + 0.3275911 * $x);
        $erf = 1 - (((((1.061405429 * $t - 1.453152027) * $t) + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);
        return $z >= 0 ? 0.5 * (1 + $erf) : 0.5 * (1 - $erf);
    }

    /** P(lluvia semanal > umbral) con una lognormal ajustada a p50 y p90. */
    private static function probMayor(float $p50, float $p90, float $umbral): float
    {
        $p50 = max($p50, 0.1);
        $sigma = $p90 > $p50 ? log($p90 / $p50) / 1.2816 : 0.3;
        $sigma = max($sigma, 0.15);
        return 1 - self::cdf((log($umbral) - log($p50)) / $sigma);
    }

    private static function semanaDelAnio(DateTimeImmutable $d): int
    {
        return min(52, intdiv((int) $d->format('z'), 7) + 1);
    }

    /**
     * @param array<string,mixed> $climaRegion  bloque de una región de climatologia.json: {fuente, periodo, semanas[52]}
     * @param array<string,mixed> $etapasCultivo contenido de config/etapas.php (o solo su clave 'cultivos')
     * @param array<string,mixed> $entrada      contrato del motor (parcela, dswx, power, restriccion…)
     * @param array<string,mixed>|null $pronostico16d ['semanas'=>[['mm'=>..,'prob'=>..],['mm'=>..,'prob'=>..]], 'regla_esperar'=>bool]
     *                                          o el bloque 'pronostico' del contrato (solo lluvia_7d y prob_max_7d: semana 1)
     * @return array<string,mixed>
     */
    public static function calcular(array $climaRegion, array $etapasCultivo, array $entrada, string $hoy, ?array $pronostico16d, string $idioma = 'es'): array
    {
        $idioma = $idioma === 'en' ? 'en' : 'es';
        $R = RotacionService::config('reglas');
        $K = $R['calendario'];
        $C = RotacionService::config('cultivos');
        $t = fn(string $k, array $v = []) => RotacionService::t($k, $v, $idioma);
        $etapasMap = $etapasCultivo['cultivos'] ?? $etapasCultivo;
        $nombresEtapa = RotacionService::config('etapas')['nombres'];
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $d0 = new DateTimeImmutable($hoy);
        $riego = ($p['tiene_riego'] ?? null) === true;
        $restr = is_array($entrada['restriccion'] ?? null) ? (string) ($entrada['restriccion']['nivel'] ?? '') : '';

        // Climatología por semana del año
        $sem = [];
        foreach (($climaRegion['semanas'] ?? []) as $s) {
            $sem[(int) $s['semana']] = $s;
        }

        // Meses con agua detectada (DSWx fuera del ciclo de arroz)
        $meses = [];
        $vent = RotacionService::ventanasArroz($p);
        foreach (($entrada['dswx'] ?? []) as $x) {
            if (!is_array($x) || !isset($x['pct_agua']) || !is_numeric($x['pct_agua']) || (isset($x['validos']) && $x['validos'] <= 0)) {
                continue;
            }
            $f = new DateTimeImmutable((string) $x['fecha']);
            foreach ($vent as $w) {
                if ($f >= $w[0] && $f <= $w[1]) {
                    continue 2;
                }
            }
            $mes = (int) $f->format('n');
            $meses[$mes] ??= ['n' => 0, 'm' => 0];
            $meses[$mes]['m']++;
            if ((float) $x['pct_agua'] >= (float) $R['dswx']['pct_agua_min']) {
                $meses[$mes]['n']++;
            }
        }
        ksort($meses);
        $frecMes = [];
        foreach ($meses as $mes => $v) {
            $frecMes[$mes] = $v['m'] >= $K['min_pasadas_mes'] ? $v['n'] / $v['m'] : 0.0;
        }

        // Pronóstico: semanas 0 y 1 desde hoy
        $fc = [];
        if (is_array($pronostico16d)) {
            if (isset($pronostico16d['semanas']) && is_array($pronostico16d['semanas'])) {
                $fc = array_values($pronostico16d['semanas']);
            } elseif (isset($pronostico16d['lluvia_7d'])) {
                $fc = [['mm' => (float) $pronostico16d['lluvia_7d'], 'prob' => (float) ($pronostico16d['prob_max_7d'] ?? 50)]];
            }
        }
        $esperar = !empty($pronostico16d['regla_esperar']);

        // P(exceso) y P(déficit) de la semana que empieza en $d, y si viene del pronóstico
        $prob = function (DateTimeImmutable $d) use ($sem, $frecMes, $fc, $esperar, $K, $riego, $d0, $entrada): array {
            $off = (int) $d0->diff($d)->format('%r%a');
            $pe = null;
            $pd = null;
            $dePron = false;
            if ($off >= 0 && $off < 14 && isset($fc[intdiv($off, 7)])) {
                $f = $fc[intdiv($off, 7)];
                $mm = (float) $f['mm'];
                $pr = max(0.0, min(1.0, ((float) ($f['prob'] ?? 50)) / 100));
                $pe = pow(min(1.0, $mm / $K['exceso_semana_mm']), 2) * $pr;
                if ($esperar && $off < 7) {
                    $pe = max($pe, 0.9);
                }
                $pd = $mm < $K['deficit_semana_mm'] ? 0.6 * (1 - $mm / $K['deficit_semana_mm']) * (1 - 0.5 * $pr) : 0.0;
                $dePron = true;
            }
            $w = $sem[self::semanaDelAnio($d)] ?? null;
            if ($pe === null) {
                $pe = $w ? self::probMayor((float) $w['lluvia_p50'], (float) $w['lluvia_p90'], (float) $K['exceso_semana_mm']) : 0.1;
                $pd = $w ? 1 - self::probMayor((float) $w['lluvia_p50'], (float) $w['lluvia_p90'], (float) $K['deficit_semana_mm']) : 0.2;
                $fm = $frecMes[(int) $d->format('n')] ?? 0.0;
                $pe = 1 - (1 - $pe) * (1 - $K['peso_dswx_mes'] * $fm);
                $g = $w ? (float) ($w['gwet_medio'] ?? 0.5) : 0.5;
                $pe *= 1 + max(0.0, $g - 0.5);
                $pd *= 1 + max(0.0, 0.5 - $g);
            }
            if ($riego) {
                $pd *= $K['factor_riego_deficit'];
            }
            return [min(1.0, $pe), min(1.0, $pd), $dePron];
        };

        $cultivos = [];
        foreach ($C as $slug => $cu) {
            if (!isset($etapasMap[$slug])) {
                continue;
            }
            $ciclo = (int) $etapasMap[$slug]['ciclo_dias'];
            $etapas = $etapasMap[$slug]['etapas'];
            $filas = [];
            for ($i = 0; $i < (int) $K['semanas']; $i++) {
                $siembra = $d0->modify('+' . (7 * $i) . ' days');
                $rex = 0.0;
                $rde = 0.0;
                $crit = null;
                $usaPron = false;
                foreach ($etapas as $e) {
                    $ini = (int) $e['dias_inicio'] - 1;
                    $fin = (int) $e['dias_fin'] - 1;
                    $dur = ($fin - $ini + 1) / $ciclo;
                    $pes = [];
                    $pds = [];
                    for ($dia = $ini; $dia <= $fin; $dia += 7) {
                        [$a, $b, $fl] = $prob($siembra->modify("+$dia days"));
                        $pes[] = $a;
                        $pds[] = $b;
                        $usaPron = $usaPron || $fl;
                    }
                    $mid = intdiv($ini + $fin, 2);
                    [$a, $b, $fl] = $prob($siembra->modify("+$mid days"));
                    $pes[] = $a;
                    $pds[] = $b;
                    $usaPron = $usaPron || $fl;
                    $mpe = array_sum($pes) / count($pes);
                    $mpd = array_sum($pds) / count($pds);
                    $vex = $mpe * (float) $e['sensibilidad_exceso'];
                    $vde = $mpd * (float) $e['sensibilidad_deficit'];
                    $rex += $dur * $vex;
                    $rde += $dur * $vde;
                    $v = max($vex, $vde);
                    if ($crit === null || $v > $crit['v']) {
                        $crit = ['v' => $v, 'tipo' => $vex >= $vde ? 'exceso' : 'deficit', 'e' => $e];
                    }
                }
                $cosecha = $siembra->modify("+$ciclo days");
                $mesCosecha = (int) $cosecha->format('n');
                $ciclonica = $mesCosecha >= 8 && $mesCosecha <= 10;
                $pun = 100 * (1 - min(1.0, $K['escala_riesgo'] * ($rex + $rde)));
                if ($ciclonica) {
                    $pun -= $K['penal_cosecha_ciclonica'];
                }
                $pr = $K['penal_restriccion'][$restr] ?? 0;
                if ($pr > 0) {
                    $pun -= $pr * ($cu['tolera_encharcamiento'] >= 4 ? 0.4 : 1.0);
                }
                $pun = round(max(0.0, min(100.0, $pun)), 1);
                $nivel = $pun >= $K['niveles']['bueno'] ? 'bueno' : ($pun >= $K['niveles']['aceptable'] ? 'aceptable' : 'riesgoso');
                $rn = $crit['v'] >= $K['riesgo_etapa']['alto'] ? 'alto' : ($crit['v'] >= $K['riesgo_etapa']['medio'] ? 'medio' : 'bajo');
                $e = $crit['e'];
                $texto = $t('cal_texto', [
                    'siembra' => self::fecha($siembra, $idioma), 'cosecha' => self::fecha($cosecha, $idioma),
                    'etapa' => mb_strtolower($nombresEtapa[$e['clave']][$idioma]),
                    'desde' => self::fecha($siembra->modify('+' . ((int) $e['dias_inicio'] - 1) . ' days'), $idioma),
                    'hasta' => self::fecha($siembra->modify('+' . ((int) $e['dias_fin'] - 1) . ' days'), $idioma),
                    'nivel' => $t('cal_nivel_' . $rn), 'tipo' => $t('cal_tipo_' . $crit['tipo']),
                ]);
                if ($usaPron) {
                    $texto .= $t('cal_pronostico');
                }
                if ($ciclonica) {
                    $texto .= $t('cal_ciclonica');
                }
                if ($pr > 0) {
                    $texto .= $t('cal_restriccion', ['nivel' => $restr]);
                }
                $filas[] = [
                    'semana_siembra' => $siembra->format('Y-m-d'),
                    'puntaje' => $pun,
                    'nivel' => $nivel,
                    'riesgo_exceso' => round($rex, 3),
                    'riesgo_deficit' => round($rde, 3),
                    'cosecha_aprox' => $cosecha->format('Y-m-d'),
                    'cosecha_ciclonica' => $ciclonica,
                    'etapa_critica' => ['clave' => $e['clave'], 'tipo' => $crit['tipo'], 'riesgo' => $rn],
                    'etapa_critica_y_riesgo' => $texto,
                    'segun_pronostico' => $usaPron,
                    'fuentes' => ['lluvia', 'humedad_raiz', 'dswx', 'etapas'],
                ];
            }
            $mejor = $filas[0];
            $buenas = [];
            foreach ($filas as $f) {
                if ($f['puntaje'] > $mejor['puntaje']) {
                    $mejor = $f;
                }
                if ($f['nivel'] === 'bueno') {
                    $buenas[] = $f['semana_siembra'];
                }
            }
            $cultivos[$slug] = [
                'nombre' => $idioma === 'en' ? $cu['nombre_en'] : $cu['nombre_es'],
                'ciclo_dias' => $ciclo,
                'ciclo_representativo' => (bool) ($etapasMap[$slug]['ciclo_representativo'] ?? false),
                'filas' => $filas,
                'mejor_fecha' => ['semana_siembra' => $mejor['semana_siembra'], 'puntaje' => $mejor['puntaje'], 'nivel' => $mejor['nivel'], 'cosecha_aprox' => $mejor['cosecha_aprox']],
                'semanas_buenas' => count($buenas),
                'fechas_buenas' => $buenas,
            ];
        }

        $mesesSalida = [];
        foreach ($meses as $mes => $v) {
            $mesesSalida[] = ['mes' => $mes, 'pasadas_con_agua' => $v['n'], 'pasadas' => $v['m'], 'frecuencia' => round($frecMes[$mes], 2)];
        }
        return [
            'hoy' => $hoy,
            'idioma' => $idioma,
            'region_periodo' => $climaRegion['periodo'] ?? null,
            'cultivos' => $cultivos,
            'meses_con_agua' => $mesesSalida,
            'pronostico_usado' => $fc !== [],
            'fuentes' => [
                ['dato' => 'lluvia', 'fuente' => $t('cal_fuente_lluvia'), 'enlace' => $R['enlaces']['imerg']],
                ['dato' => 'humedad_raiz', 'fuente' => $t('cal_fuente_gwet'), 'enlace' => $R['enlaces']['power']],
                ['dato' => 'dswx', 'fuente' => $t('cal_fuente_dswx'), 'enlace' => $R['enlaces']['dswx']],
                ['dato' => 'etapas', 'fuente' => $t('cal_fuente_etapas'), 'enlace' => null],
            ],
            'limites' => [$t('cal_lim_clima'), $t('cal_lim_dswx'), $t('cal_lim_interpolado'), $t('cal_lim_etapas'), RotacionService::t('aviso_ciclos', [], $idioma), RotacionService::config('reglas')['aviso']],
        ];
    }

    /**
     * Compara la fecha que el agricultor piensa sembrar con las semanas cercanas (±4).
     * @param list<array<string,mixed>> $filas  cultivos[slug]['filas'] de calcular()
     * @return array<string,mixed>
     */
    public static function compararConPlan(array $filas, string $fecha, string $idioma = 'es'): array
    {
        $idioma = $idioma === 'en' ? 'en' : 'es';
        $K = RotacionService::config('reglas')['calendario'];
        $t = fn(string $k, array $v = []) => RotacionService::t($k, $v, $idioma);
        if ($filas === []) {
            return [];
        }
        $f = new DateTimeImmutable($fecha);
        $idx = 0;
        $fuera = false;
        foreach ($filas as $i => $r) {
            if (new DateTimeImmutable($r['semana_siembra']) <= $f) {
                $idx = $i;
            }
        }
        if ($f < new DateTimeImmutable($filas[0]['semana_siembra']) || $f > (new DateTimeImmutable($filas[count($filas) - 1]['semana_siembra']))->modify('+6 days')) {
            $fuera = true;
        }
        $w = (int) $K['ventana_plan_semanas'];
        $ini = max(0, $idx - $w);
        $fin = min(count($filas) - 1, $idx + $w);
        $mejor = $idx;
        for ($i = $ini; $i <= $fin; $i++) {
            if ($filas[$i]['puntaje'] > $filas[$mejor]['puntaje']) {
                $mejor = $i;
            }
        }
        $a = $filas[$idx];
        $b = $filas[$mejor];
        $fa = self::fecha(new DateTimeImmutable($fecha), $idioma);
        $texto = $mejor === $idx
            ? $t('cal_plan_ya_mejor', ['fecha' => $fa, 'p' => $a['puntaje'], 'nivel' => $t('cal_' . $a['nivel'])])
            : $t('cal_plan_mejor', ['fecha' => $fa, 'p' => $a['puntaje'], 'nivel' => $t('cal_' . $a['nivel']),
                'mejor' => self::fecha(new DateTimeImmutable($b['semana_siembra']), $idioma), 'pm' => $b['puntaje']]);
        return [
            'fecha_plan' => $fecha,
            'fuera_de_rango' => $fuera,
            'fila' => $a,
            'riesgo_exceso' => $a['riesgo_exceso'],
            'riesgo_deficit' => $a['riesgo_deficit'],
            'mejor_cercana' => $b,
            'mejora_puntos' => round($b['puntaje'] - $a['puntaje'], 1),
            'texto' => $texto,
        ];
    }
}
