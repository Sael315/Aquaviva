<?php
/**
 * Probabilidad de inundación por parcela, sector y región (mapa). Servicio APARTE del índice de agua:
 * no cambia el índice, la recomendación ni la huella de la IA.
 *
 * a) Frecuencia histórica (dato medido): % de pasadas del radar OPERA DSWx-S1 con agua (≥ pct_agua_min de píxeles)
 *    en la parcela. Usa el historial aparte (DSWX_S1_HIST, desde dic. 2023) + las pasadas del motor (DSWX_S1).
 * b) Probabilidad estimada, próximos 7 días. EVENTO: «agua en superficie en la parcela detectable por el radar en
 *    algún momento de los próximos 7 días». Método (docs/METODO_PROBABILIDAD.md):
 *      base  = frecuencia de la época del año (± ventana_dias) encogida hacia la media de la zona:
 *              (k + a·p_zona) / (m + a). Así 0 de 30 no da 0 % y pocas pasadas pesan poco. La zona baja (NASADEM)
 *              ya está reflejada en la frecuencia: no se suma otra vez.
 *      ajustes en log-odds, cada uno con tope: pronóstico NOAA GFS/GEFS · lluvia reciente IMERG + humedad del
 *              suelo (POWER/SMAP; tope COMPARTIDO porque están correlacionadas) · sensor (solo < 2 h; tope bajo si la
 *              calibración no es real) · reportes de agricultores (solo suben, tope, dispositivos distintos, ≤ 7 días).
 *      salida entre 1 y 95 %, redondeada a 5. Un dato que falta se OMITE (no cuenta como 0) y baja la confianza.
 * Pesos en backend/config/reglas.php → 'probabilidad'; los calibrados con el historial real, en
 * backend/config/probabilidad_calibracion.json (si existe y tiene eventos suficientes).
 * No es un pronóstico oficial: ante peligro, INDOMET y el COE.
 */
declare(strict_types=1);

final class ProbabilidadService
{
    private static function cfg(): array
    {
        $P = RotacionService::config('reglas')['probabilidad'];
        $f = AV_RAIZ . '/backend/config/probabilidad_calibracion.json';
        if (is_file($f)) {
            $c = json_decode((string)file_get_contents($f), true);
            if (is_array($c) && !empty($c['usar'])) {
                $P['calibracion'] = $c;
                foreach (($c['coeficientes'] ?? []) as $k => $v) {
                    if (isset($P['coef'][$k]) && is_numeric($v)) {
                        $P['coef'][$k] = (float)$v;
                    }
                }
            }
        }
        return $P;
    }

    private static function logit(float $p): float
    {
        $p = min(0.999, max(0.001, $p));
        return log($p / (1 - $p));
    }

    private static function sig(float $x): float
    {
        return 1 / (1 + exp(-$x));
    }

    private static function tope(float $v, float $min, float $max): float
    {
        return max($min, min($max, $v));
    }

    /** Pasadas con y sin agua: [k, m, desde, hasta] para una lista [{fecha, pct_agua, validos}]. */
    public static function contar(array $pasadas, float $umbral, ?callable $filtro = null): array
    {
        $k = $m = 0;
        $fechas = [];
        foreach ($pasadas as $x) {
            if (!isset($x['pct_agua']) || !is_numeric($x['pct_agua']) || (isset($x['validos']) && (int)$x['validos'] <= 0)) {
                continue;
            }
            if ($filtro && !$filtro($x['fecha'])) {
                continue;
            }
            $m++;
            $k += (float)$x['pct_agua'] >= $umbral ? 1 : 0;
            $fechas[] = $x['fecha'];
        }
        sort($fechas);
        return [$k, $m, $fechas[0] ?? null, $fechas ? end($fechas) : null];
    }

    /** ¿La fecha cae dentro de ± $dias del día del año de $hoy (cualquier año)? */
    public static function enEpoca(string $fecha, string $hoy, int $dias): bool
    {
        $a = (int)date('z', strtotime($fecha));
        $b = (int)date('z', strtotime($hoy));
        $d = abs($a - $b);
        return min($d, 365 - $d) <= $dias;
    }

    /**
     * Probabilidad de una parcela.
     * @param array $entrada entrada del motor (Repositorio::entradaMotor)
     * @param array $historial pasadas DSWX_S1_HIST [{fecha, pct_agua, validos}]
     * @param float|null $pZona frecuencia estacional media de la zona (0-1) para encoger la base
     * @param array $reportes reportes recientes cercanos [{estado, dispositivo, fecha}] (ya filtrados por radio y días; ocultos fuera)
     */
    public static function parcela(array $entrada, array $historial, ?float $pZona, array $reportes, string $idioma = 'es'): array
    {
        $P = self::cfg();
        $C = $P['coef'];
        $t = fn(string $k, array $v = []) => RotacionService::t('pi_' . $k, $v, $idioma);
        $hoy = (string)($entrada['hoy'] ?? date('Y-m-d'));
        $umbral = (float)RotacionService::config('reglas')['dswx']['pct_agua_min'];
        $p = $entrada['parcela'] ?? [];
        $zona = !empty($entrada['datos_zona']['dswx']);

        // a) Frecuencia histórica (historial aparte + pasadas del motor; sin duplicar fechas)
        // Con datos de la zona (parcela nueva) solo hay las pasadas de las vecinas; sin historial propio
        $todas = [];
        foreach (array_merge($zona ? [] : $historial, $entrada['dswx'] ?? []) as $x) {
            $todas[$x['fecha']] = $x;
        }
        [$k, $m, $desde, $hasta] = self::contar(array_values($todas), $umbral);
        [$ke, $me] = self::contar(array_values($todas), $umbral, fn($f) => self::enEpoca($f, $hoy, (int)$P['ventana_epoca_dias']));
        $frec = $m > 0 ? $k / $m : null;

        // Base: frecuencia de la época del año (o de todo el año si hay pocas pasadas), encogida hacia la zona
        $usaEpoca = $me >= (int)$P['min_pasadas_epoca'];
        [$kb, $mb] = $usaEpoca ? [$ke, $me] : [$k, $m];
        $prior = $pZona ?? (float)$P['p_zona_defecto'];
        $a = (float)$P['fuerza_zona'];
        $base = ($kb + $a * $prior) / ($mb + $a);
        $faltan = [];
        $notas = [];
        if ($m === 0) {
            $faltan[] = $t('falta_radar');
        }

        // Ajustes (log-odds) — cada uno con su tope
        $aj = [];
        $pr = $entrada['pronostico'] ?? null;
        if (is_array($pr) && ($pr['lluvia_7d'] ?? null) !== null) {
            $v = (float)$C['gefs_miembros'] * (float)($pr['pct_miembros_gt50'] ?? 0) / 100
               + (float)$C['gfs_lluvia'] * (((float)$pr['lluvia_7d'] - (float)$P['gfs_lluvia_ref']) / (float)$P['gfs_lluvia_ref']);
            $aj['pronostico'] = ['v' => self::tope($v, $P['topes']['pronostico'][0], $P['topes']['pronostico'][1]),
                'texto' => $t('v_pronostico', ['l' => round((float)$pr['lluvia_7d']), 'm' => round((float)($pr['pct_miembros_gt50'] ?? 0))]),
                'fuente' => 'NOAA GFS/GEFS (Open-Meteo)', 'calibrado' => false];
        } else {
            $faltan[] = $t('falta_pronostico');
        }
        // Lluvia reciente + suelo: tope compartido
        $llu = $entrada['lluvia'] ?? null;
        $pw = $entrada['power'] ?? null;
        $vs = 0.0;
        $txt = [];
        $hay = false;
        $sem = (int)date('W', strtotime($hoy));
        $p50 = null;
        foreach (($entrada['climatologia']['semanas'] ?? []) as $s) {
            if ((int)$s['semana'] === $sem) {
                $p50 = (float)$s['lluvia_p50'];
            }
        }
        if (is_array($llu) && ($llu['lluvia_7d'] ?? null) !== null) {
            $hay = true;
            $r = ($p50 && $p50 > 1) ? ((float)$llu['lluvia_7d'] + 5) / ($p50 + 5) : null;
            if ($r !== null) {
                $vs += (float)$C['lluvia_anomalia'] * log($r);
            }
            $txt[] = $t('v_lluvia', ['l' => round((float)$llu['lluvia_7d']), 'n' => $p50 !== null ? round($p50) : '—', 'f' => $llu['fuente'] ?? 'IMERG']);
        } else {
            $faltan[] = $t('falta_lluvia');
        }
        if (is_array($pw) && ($pw['gwetroot'] ?? null) !== null) {
            $hay = true;
            $vs += (float)$C['suelo'] * ((float)$pw['gwetroot'] - (float)$P['suelo_ref']);
            $txt[] = $t('v_suelo', ['g' => round(100 * (float)$pw['gwetroot'])]);
        } else {
            $faltan[] = $t('falta_suelo');
        }
        if ($hay) {
            $aj['lluvia_suelo'] = ['v' => self::tope($vs, $P['topes']['lluvia_suelo'][0], $P['topes']['lluvia_suelo'][1]), 'texto' => implode(' · ', $txt),
                'fuente' => 'NASA GPM IMERG · NASA POWER', 'calibrado' => !empty($P['calibracion']['usar'])];
        }
        // Sensor (solo si el motor lo usa: lecturas < 2 h)
        $s = $entrada['sensor'] ?? null;
        if (is_array($s) && ($s['nivel_agua_cm'] ?? null) !== null && (float)($s['umbral_desborde_cm'] ?? 0) > 0) {
            $real = ($s['calibracion'] ?? '') === 'real';
            $ratio = (float)$s['nivel_agua_cm'] / (float)$s['umbral_desborde_cm'];
            $v = (float)$C['sensor'] * ($ratio - 0.5) + (!empty($s['subida_cm_h']) && (float)$s['subida_cm_h'] >= 10 ? 0.5 : 0);
            $tp = $real ? $P['topes']['sensor_real'] : $P['topes']['sensor_provisional'];
            $aj['sensor'] = ['v' => self::tope($v, $tp[0], $tp[1]),
                'texto' => $t('v_sensor', ['c' => $s['codigo'] ?? '', 'n' => round((float)$s['nivel_agua_cm']), 'u' => round((float)$s['umbral_desborde_cm'])])
                    . ($real ? '' : ' · ' . $t('sensor_no_real')),
                'fuente' => $t('fuente_sensor'), 'calibrado' => false];
        }
        // Reportes de agricultores con agua (inundado/encharcado): solo suben, con tope. Fuentes distintas = el MENOR
        // entre dispositivos distintos e IP distintas (el id de dispositivo lo inventa el navegador).
        $disp = $ips = [];
        foreach ($reportes as $r) {
            if (in_array($r['estado'] ?? '', ['inundado', 'encharcado'], true)) {
                $disp[(string)($r['dispositivo'] ?? $r['id'] ?? '')] = true;
                if (!empty($r['ip'])) {
                    $ips[(string)$r['ip']] = true;
                }
            }
        }
        $nRep = $ips ? min(count($disp), count($ips)) : count($disp);
        if ($nRep > 0) {
            $aj['reportes'] = ['v' => self::tope((float)$C['reporte'] * $nRep, 0.0, $P['topes']['reportes'][1]),
                'texto' => $t('v_reportes', ['n' => $nRep]), 'fuente' => $t('fuente_reportes'), 'calibrado' => false];
        }

        $suma = array_sum(array_column($aj, 'v'));
        $crudo = self::sig(self::logit($base) + $suma);
        // Entre 1 y 95 %, redondeado a 5 (1 % si redondea a 0)
        $final = fn(float $x) => max(1, (int)(5 * round(max(0.01, min(0.95, $x)) * 100 / 5)));
        $factores = [['clave' => 'base', 'texto' => $usaEpoca ? $t('v_base_epoca', ['k' => $kb, 'm' => $mb]) : $t('v_base', ['k' => $kb, 'm' => $mb]),
            'puntos' => round(100 * $base, 1), 'fuente' => 'NASA/JPL OPERA DSWx-S1' . ($zona ? ' · ' . $t('de_la_zona') : ''), 'calibrado' => true, 'es_base' => true]];
        foreach ($aj as $clave => $x) {
            $sin = self::sig(self::logit($base) + $suma - $x['v']);
            $factores[] = ['clave' => $clave, 'texto' => $x['texto'], 'puntos' => round(100 * ($crudo - $sin), 1), 'fuente' => $x['fuente'], 'calibrado' => $x['calibrado']];
        }
        $factores[] = ['clave' => 'zona_baja', 'texto' => isset($entrada['nasadem']['percentil_altura_3km'])
            ? $t('v_zona_baja', ['p' => round((float)$entrada['nasadem']['percentil_altura_3km'])]) : $t('falta_relieve'),
            'puntos' => 0.0, 'fuente' => 'NASADEM', 'calibrado' => false, 'incluido' => true];

        // Confianza cruzada con el radar: ¿la última pasada (≤ 12 días) vio agua donde los agricultores la reportan?
        $cruce = null;
        $ult = null;
        foreach ($todas as $x) {
            if (isset($x['pct_agua']) && (!$ult || $x['fecha'] > $ult['fecha'])) {
                $ult = $x;
            }
        }
        $nSeco = 0;
        foreach ($reportes as $r) {
            $nSeco += ($r['estado'] ?? '') === 'seco' ? 1 : 0;
        }
        if ($ult && (strtotime($hoy) - strtotime($ult['fecha'])) <= 12 * 86400) {
            $radarAgua = (float)$ult['pct_agua'] >= $umbral;
            if ($nRep > 0 && !$radarAgua) {
                $cruce = $t('cruce_rep_si_radar_no', ['n' => $nRep, 'f' => $ult['fecha']]);
            } elseif ($nRep > 0 && $radarAgua) {
                $cruce = $t('cruce_coinciden', ['n' => $nRep, 'f' => $ult['fecha']]);
            } elseif ($nSeco > 0 && $radarAgua) {
                $cruce = $t('cruce_rep_seco_radar_si', ['n' => $nSeco, 'f' => $ult['fecha']]);
            }
        }
        if ($cruce) {
            $notas[] = $cruce;
        }

        // Cultivo: arroz en ciclo (agua de riego) y perennes (el radar no ve bajo el dosel)
        $C2 = RotacionService::config('cultivos');
        $cult = (string)($p['cultivo_actual'] ?? '');
        $arroz = false;
        foreach (RotacionService::ventanasArroz($p) as [$ini, $fin]) {
            $h = new DateTimeImmutable($hoy);
            $arroz = $arroz || ($h >= $ini && $h <= $fin);
        }
        if ($arroz) {
            $notas[] = $t('nota_arroz');
        }
        $perenne = !empty($C2[$cult]['perenne']);
        if ($perenne) {
            $notas[] = $t('nota_perenne');
        }
        // Confianza según los datos disponibles
        $conf = 'alta';
        if ($zona || $m < (int)$P['min_pasadas_media']) {
            $conf = 'baja';
        } elseif ($m < (int)$P['min_pasadas_alta'] || $perenne || count($faltan) > 0 || !$usaEpoca) {
            $conf = 'media';
        }
        if (count($faltan) >= 2) {
            $conf = 'baja';
        }
        if ($arroz && $conf === 'alta') {
            $conf = 'media';   // parte del agua que ve el radar es riego, no inundación
        }
        $pct = $final($crudo);
        $banda = $pct >= (int)$P['bandas']['alta'] ? 'alta' : ($pct >= (int)$P['bandas']['media'] ? 'media' : 'baja');
        return [
            'pct' => $pct, 'pct_crudo' => round(100 * $crudo, 1), 'banda' => $banda, 'banda_texto' => $t('banda_' . $banda),
            'frecuencia' => ['k' => $k, 'm' => $m, 'pct' => $frec !== null ? round(100 * $frec) : null, 'desde' => $desde, 'hasta' => $hasta,
                             'epoca' => ['k' => $ke, 'm' => $me], 'de_la_zona' => $zona],
            'base_pct' => round(100 * $base, 1), 'factores' => $factores, 'faltan' => $faltan, 'notas' => $notas,
            'confianza' => $conf, 'confianza_texto' => $t('conf_' . $conf), 'arroz_riego' => $arroz,
            'reportes_7d' => $nRep, 'cruce' => $cruce, 'aviso' => $t('aviso'),
        ];
    }

    /** Valor de una división (sector o región): promedio ponderado por área de sus parcelas. null si no tiene parcelas. */
    public static function division(array $items): ?array
    {
        $ha = 0.0;
        $sp = $sf = 0.0;
        $haF = 0.0;
        $conf = ['alta' => 0, 'media' => 0, 'baja' => 0];
        foreach ($items as $it) {
            $w = max(0.1, (float)($it['area_ha'] ?? 1));
            $ha += $w;
            $sp += $w * (float)$it['prob']['pct_crudo'];
            if ($it['prob']['frecuencia']['pct'] !== null) {
                $sf += $w * (float)$it['prob']['frecuencia']['pct'];
                $haF += $w;
            }
            $conf[$it['prob']['confianza']]++;
        }
        if ($ha <= 0) {
            return null;
        }
        $crudo = $sp / $ha;
        $pct = max(1, (int)(5 * round(max(1, min(95, $crudo)) / 5)));
        // Confianza de la división: nunca mayor que la de la mayoría de sus parcelas, y «baja» con 1 sola parcela
        $c = count($items) < 2 ? 'baja' : ($conf['baja'] > 0 ? 'baja' : ($conf['media'] > 0 ? 'media' : 'alta'));
        return ['pct' => $pct, 'pct_crudo' => round($crudo, 1), 'frecuencia_pct' => $haF > 0 ? round($sf / $haF) : null,
                'n_parcelas' => count($items), 'area_ha' => round($ha, 1), 'confianza' => $c];
    }
}
