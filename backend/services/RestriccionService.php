<?php
declare(strict_types=1);

require_once __DIR__ . '/RotacionService.php';

/**
 * Zonas de restricción por inundación (7B.3). Función pura. Niveles:
 * sin_restriccion / precaucion / restringida / no_sembrar. Propuesta inicial, calibrar.
 * Zonas estimadas con datos satelitales: verificar en el terreno.
 */
final class RestriccionService
{
    /**
     * @param array<string,mixed> $entrada  mismo contrato que RotacionService (+ 'climatologia' opcional: bloque de una región)
     * @param array<int,mixed>|null $sensorHist lecturas del sensor: números (cm) o ['nivel_agua_cm'=>..]
     * @return array<string,mixed>
     */
    public static function evaluar(array $entrada, ?array $sensorHist = null, string $idioma = 'es'): array
    {
        $R = RotacionService::config('reglas');
        $X = $R['restriccion'];
        $L = $R['enlaces'];
        $t = fn(string $k, array $v = []) => RotacionService::t($k, $v, $idioma);
        $p = is_array($entrada['parcela'] ?? null) ? $entrada['parcela'] : [];
        $hoy = (string) ($entrada['hoy'] ?? date('Y-m-d'));
        $razones = [];
        $faltan = [];
        $puntos = 0;
        $mk = static fn(string $texto, string $dato, string $fuente, ?string $fecha, ?string $enlace) => [
            'texto' => $texto, 'dato' => $dato, 'fuente' => $fuente, 'fecha' => $fecha, 'enlace' => $enlace,
        ];

        // 1. DSWx fuera del ciclo de arroz, en todo el histórico disponible
        $vent = RotacionService::ventanasArroz($p);
        $rot = is_array($p['rotacion_actual'] ?? null) ? $p['rotacion_actual'] : [];
        // Con arroz en el historial, el agua de otra campaña de arroz no declarada no se distingue de una inundación
        $estimadas = in_array('arroz', $rot, true) || in_array('arroz', [$p['cultivo_actual'] ?? null, $p['cultivo_anterior'] ?? null], true);
        $n = 0;
        $m = 0;
        $ultima = null;
        $dswxSim = false;
        $d = $entrada['dswx'] ?? null;
        if (is_array($d) && $d !== []) {
            foreach ($d as $x) {
                if (!is_array($x) || !isset($x['pct_agua']) || !is_numeric($x['pct_agua']) || (isset($x['validos']) && $x['validos'] <= 0)) {
                    continue;
                }
                $f = new DateTimeImmutable((string) $x['fecha']);
                $dentro = false;
                foreach ($vent as $w) {
                    if ($f >= $w[0] && $f <= $w[1]) {
                        $dentro = true;
                        break;
                    }
                }
                if ($dentro) {
                    continue;
                }
                $m++;
                $dswxSim = $dswxSim || !empty($x['simulado']);
                if ((float) $x['pct_agua'] >= (float) $R['dswx']['pct_agua_min']) {
                    $n++;
                }
                $ultima = (string) $x['fecha'];
            }
        } else {
            $faltan[] = $t('res_falta_dswx');
        }
        $frec = $m > 0 ? $n / $m : 0.0;
        $pts = $X['puntos'];
        if ($m >= 3) {
            $cat = $frec >= $X['dswx_persistente'] ? 'persistente' : ($frec >= $X['dswx_frecuente'] ? 'frecuente' : ($frec >= $X['dswx_algunas'] ? 'algunas' : null));
            if ($cat !== null) {
                $puntos += $pts[$cat];
                $razones[] = $mk($t('res_dswx', ['n' => $n, 'm' => $m, 'pct' => round(100 * $frec)]), "$n/$m", $t('fuente_dswx') . ($dswxSim ? ' (' . $t('simulado') . ')' : ''), $dswxSim ? null : $ultima, $dswxSim ? null : $L['dswx']) + ['simulado' => $dswxSim];
            }
        }

        // 2. Zona baja y pendiente (NASADEM)
        $nd = is_array($entrada['nasadem'] ?? null) ? $entrada['nasadem'] : null;
        if ($nd && is_numeric($nd['percentil_altura_3km'] ?? null)) {
            $pc = (float) $nd['percentil_altura_3km'];
            $baja = $pc <= (float) $R['zona_baja']['umbral_bajo'];
            if ($baja) {
                $puntos += $pts['zona_baja'];
                $razones[] = $mk($t('res_zona_baja', ['v' => round($pc, 1)]), (string) round($pc, 1), $t('fuente_nasadem'), (string) ($nd['fecha_dato'] ?? ''), $L['nasadem']);
                if (is_numeric($nd['pendiente_media_pct'] ?? null) && (float) $nd['pendiente_media_pct'] < (float) $X['pendiente_baja_pct']) {
                    $puntos += $pts['baja_y_plana'];
                    $razones[] = $mk($t('res_pendiente', ['v' => round((float) $nd['pendiente_media_pct'], 1)]), (string) $nd['pendiente_media_pct'], $t('fuente_nasadem'), (string) ($nd['fecha_dato'] ?? ''), $L['nasadem']);
                }
            }
        } else {
            $faltan[] = $t('res_falta_nasadem');
        }

        // 3. Lluvia extrema climatológica (si viene la climatología de la región)
        $cl = $entrada['climatologia'] ?? null;
        if (is_array($cl) && isset($cl['semanas'])) {
            $k = 0;
            foreach ($cl['semanas'] as $s) {
                if (($s['lluvia_p90'] ?? 0) >= $X['clima_p90_semana_mm']) {
                    $k++;
                }
            }
            if ($k >= $X['clima_min_semanas']) {
                $puntos += $pts['clima'];
                $razones[] = $mk($t('res_clima', ['n' => $k, 'mm' => $X['clima_p90_semana_mm']]), (string) $k, $t('cal_fuente_lluvia'), null, $L['imerg']);
            }
        } else {
            $faltan[] = $t('res_falta_clima');
        }

        // 4. Sensor sobre el umbral (solo con ubicación verificada)
        $sensor = is_array($entrada['sensor'] ?? null) ? $entrada['sensor'] : null;
        if ($sensor && !empty($sensor['ubicacion_verificada']) && is_numeric($sensor['umbral_desborde_cm'] ?? null)) {
            $u = (float) $sensor['umbral_desborde_cm'];
            if (is_numeric($sensor['nivel_agua_cm'] ?? null) && (float) $sensor['nivel_agua_cm'] >= $u) {
                $puntos += $pts['sensor'];
                $ss = !empty($sensor['simulado']);
                $razones[] = $mk($t('res_sensor', ['v' => round((float) $sensor['nivel_agua_cm'], 1), 'u' => round($u, 1)]), (string) $sensor['nivel_agua_cm'], $t('fuente_sensor') . ($ss ? ' (' . $t('simulado') . ')' : ''), $ss ? null : (string) ($sensor['ts'] ?? ''), null) + ['simulado' => $ss];
            }
            if ($sensorHist) {
                $sobre = 0;
                $tot = 0;
                foreach ($sensorHist as $h) {
                    $v = is_array($h) ? ($h['nivel_agua_cm'] ?? null) : $h;
                    if (is_numeric($v)) {
                        $tot++;
                        $sobre += ((float) $v >= $u) ? 1 : 0;
                    }
                }
                if ($tot >= 5 && $sobre / $tot >= $X['sensor_hist_frac']) {
                    $puntos += $pts['sensor_hist'];
                    $razones[] = $mk($t('res_sensor_hist', ['pct' => round(100 * $sobre / $tot)]), "$sobre/$tot", $t('fuente_sensor'), null, null);
                }
            }
        }

        // Datos que faltan, siempre dichos
        $faltan[] = $t('res_falta_rios');
        $faltan[] = $t('res_falta_reportes');
        if ($estimadas) {
            $faltan[] = $t('res_falta_ciclos');
        }
        if ($m < $X['confianza_pasadas']['media']) {
            $faltan[] = $t('res_falta_pocas');
        }

        // Nivel y confianza
        $N = $X['niveles'];
        $zbBaja = $nd && is_numeric($nd['percentil_altura_3km'] ?? null) && (float) $nd['percentil_altura_3km'] < (float) $X['zona_baja_escalada'];
        $climaExtrema = false;
        foreach ($razones as $z) {
            $climaExtrema = $climaExtrema || str_starts_with($z['fuente'], $t('cal_fuente_lluvia'));
        }
        $sensorSobre = false;
        foreach ($razones as $z) {
            $sensorSobre = $sensorSobre || str_starts_with($z['fuente'], $t('fuente_sensor'));
        }
        $nivel = $puntos >= $N['no_sembrar'] ? 'no_sembrar' : ($puntos >= $N['restringida'] ? 'restringida' : ($puntos >= $N['precaucion'] ? 'precaucion' : 'sin_restriccion'));
        $campana = false;
        $perenneDswx = !empty(RotacionService::config('cultivos')[(string) ($p['cultivo_actual'] ?? '')]['perenne']) && !$dswxSim && !$sensorSobre;
        if (($estimadas || $perenneDswx) && in_array($nivel, ['restringida', 'no_sembrar'], true) && !($zbBaja && $climaExtrema) && !$sensorSobre) {
            // Con arroz en el historial, el agua fuera del ciclo declarado puede ser otra campaña de arroz (riego)
            $nivel = 'precaucion';
            $campana = true;
        } elseif (($estimadas || $perenneDswx) && $n > 0 && $nivel !== 'sin_restriccion' && $m >= 3) {
            $campana = true;
        }
        if ($perenneDswx && $n > 0 && $m >= 3) {
            $faltan[] = $t('res_falta_confirmar_campo');
        }
        $conf = $m >= $X['confianza_pasadas']['alta'] ? 'alta' : ($m >= $X['confianza_pasadas']['media'] ? 'media' : 'baja');
        if (($estimadas || ($perenneDswx && $n > 0)) && $conf === 'alta') {
            $conf = 'media';
        }
        if (!empty($entrada['datos_zona']['dswx']) || !empty($entrada['datos_zona']['nasadem'])) {
            $conf = 'baja';   // radar/relieve de las parcelas vecinas, no de esta parcela
        }
        if ($campana) {
            array_unshift($razones, $mk($t($perenneDswx ? 'res_campana_perenne' : 'res_campana_arroz'), "$n/$m", $t('fuente_dswx'), $ultima, $L['dswx']));
        }
        if ($razones === []) {
            $razones[] = $mk($t('res_sin_senales'), '0', $t('fuente_motor'), $hoy, null);
        }

        return [
            'nivel' => $nivel,
            'etiqueta' => $t('res_nivel_' . $nivel),
            'mensaje' => $t('res_msg_' . $nivel),
            'puntos' => $puntos,
            'confianza' => $conf,
            'confianza_etiqueta' => $t('conf_' . $conf),
            'frecuencia_dswx' => ['n' => $n, 'm' => $m, 'fraccion' => round($frec, 2)],
            'razones' => $razones,
            'datos_faltantes' => array_values(array_unique($faltan)),
            'aviso' => $t('res_aviso'),
        ];
    }
}
