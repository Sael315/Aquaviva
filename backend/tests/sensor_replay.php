<?php
/**
 * Reproducción del motor sobre las lecturas GUARDADAS de AR-001 (solo lectura; no escribe en la BD).
 * Para cada lectura guardada calcula lo que el motor habría hecho en ese instante, con las mismas reglas que en vivo:
 *   - calibración provisional automática con las lecturas de las 24 h anteriores (altura = máx., umbral = mitad);
 *   - nivel = mediana de las 5 lecturas hasta ese instante (≤ 2 h; sin eco = 0);
 *   - velocidad de subida = mediana de distancia (con eco) ahora vs. ventana de hace 25–35 min;
 *   - aire = mediana de temperatura y humedad;
 *   - motor completo de la parcela 1 con sus datos satelitales actuales.
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql backend/tests/sensor_replay.php [--todas]
 *      (por defecto muestra una fila cada 15 min y todas las filas con un cambio de estado, plan o umbral)
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';
require AV_RAIZ . '/backend/models/Repositorio.php';
require AV_RAIZ . '/backend/services/RotacionService.php';
require AV_RAIZ . '/backend/models/SensorEstado.php';

$todas = in_array('--todas', $argv, true);
$db = pdo();
$C = RotacionService::config('reglas')['sensor_prototipo'];
$proto = SensorEstado::protoDeParcela($db, 1);
$ls = $db->query("select ts, extract(epoch from ts)::float as e, distancia_cm, temperatura_c, humedad_rel, fuente
                    from public.lecturas where prototipo_id = {$proto['id']} order by ts")->fetchAll();
if (!$ls) {
    exit("Sin lecturas guardadas\n");
}
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$base = Repositorio::entradaMotor(Repositorio::parcela(1), $hoy);
$base['sensor'] = null;
$sinSensor = RotacionService::analizar($base, 'es')['estado_hidrico']['indice'];

$med = function (array $v): ?float {
    $v = array_values(array_filter($v, fn($x) => $x !== null));
    if (!$v) { return null; }
    sort($v);
    $n = count($v);
    return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
};
$num = fn($x) => $x === null ? null : (float) $x;
$tz = new DateTimeZone('America/Santo_Domingo');

printf("AR-001 · %d lecturas guardadas (%s → %s, hora RD) · parcela 1 sin sensor: índice %s\n\n",
    count($ls), (new DateTime($ls[0]['ts']))->setTimezone($tz)->format('d/m H:i'),
    (new DateTime(end($ls)['ts']))->setTimezone($tz)->format('d/m H:i'), $sinSensor);
printf("%-11s %-9s %-9s %-7s %-7s %-8s %-7s %-6s %-9s %-10s %s\n",
    'hora', 'distancia', 'altura', 'umbral', 'nivel', 'subida', 'aire', 'índice', 'estado', 'plan', 'motivo sensor');

$stats = ['filas' => 0, 'supera' => 0, 'subida' => 0, 'plan_prep' => 0, 'min' => null, 'max' => null];
$prev = null;
$ultimoBloque = null;
foreach ($ls as $k => $l) {
    $e = (float) $l['e'];
    $vent24 = array_filter($ls, fn($x) => $x['e'] > $e - 86400 && $x['e'] <= $e);
    $alt = max(array_map(fn($x) => $x['distancia_cm'] === null ? 0 : (float) $x['distancia_cm'], $vent24));
    if ($alt <= 0) { continue; } // sin distancias válidas aún: calibración pendiente
    $cal = ['modo' => 'provisional', 'altura_cm' => $alt, 'umbral_cm' => round($alt / 2, 1)];
    $ult = array_slice(array_values(array_filter($ls, fn($x) => $x['e'] <= $e && $x['e'] > $e - 7200)), -(int) $C['mediana_n']);
    $niveles = array_map(fn($x) => SensorEstado::nivel($num($x['distancia_cm']), $cal), $ult);
    $minL = (int) ($C['subida_min_lecturas'] ?? 3);
    $conEco = array_values(array_filter(array_map(fn($x) => $num($x['distancia_cm']), $ult), fn($x) => $x !== null));
    $dAhora = count($conEco) >= $minL ? $med($conEco) : null;
    $v = (int) $C['ventana_subida_min'];
    $antes = array_filter($ls, fn($x) => $x['distancia_cm'] !== null && $x['e'] >= $e - ($v + 5) * 60 && $x['e'] <= $e - ($v - 5) * 60);
    $dAntes = count($antes) >= $minL ? $med(array_map(fn($x) => (float) $x['distancia_cm'], $antes)) : null;
    $subida = ($dAntes !== null && $dAhora !== null) ? round(($dAntes - $dAhora) * 60 / $v, 1) : null;
    $sensor = ['codigo' => 'AR-001', 'nivel_agua_cm' => $med($niveles), 'umbral_desborde_cm' => $cal['umbral_cm'], 'altura_cm' => $alt,
        'calibracion' => 'provisional', 'ubicacion_verificada' => false, 'subida_cm_h' => $subida,
        'temperatura_c' => $med(array_map(fn($x) => $num($x['temperatura_c']), $ult)),
        'humedad_rel' => $med(array_map(fn($x) => $num($x['humedad_rel']), $ult)), 'ts' => $l['ts'], 'fuente' => $l['fuente']];
    $entrada = $base;
    $entrada['sensor'] = $sensor;
    $a = RotacionService::analizar($entrada, 'es');
    $eh = $a['estado_hidrico'];
    $plan = $a['plan_preparacion']['nivel_atencion'] ?? '—';
    $motivo = $eh['sensor_subida_rapida'] ? 'subida rápida' : ($eh['sensor_supera_umbral'] ? 'sobre el umbral' : '');
    $stats['filas']++;
    $stats['supera'] += $eh['sensor_supera_umbral'] ? 1 : 0;
    $stats['subida'] += $eh['sensor_subida_rapida'] ? 1 : 0;
    $stats['plan_prep'] += $plan === 'prepararse' ? 1 : 0;
    $stats['min'] = $stats['min'] === null ? $eh['indice'] : min($stats['min'], $eh['indice']);
    $stats['max'] = $stats['max'] === null ? $eh['indice'] : max($stats['max'], $eh['indice']);

    $clave = $eh['estado'] . '|' . $plan . '|' . $motivo;
    $bloque = intdiv((int) $e, 900);
    if ($todas || $clave !== $prev || $bloque !== $ultimoBloque || $k === count($ls) - 1) {
        printf("%-11s %-9s %-9s %-7s %-7s %-8s %-7s %-6s %-9s %-10s %s%s\n",
            (new DateTime($l['ts']))->setTimezone($tz)->format('d/m H:i'),
            $l['distancia_cm'] === null ? 'sin eco' : $l['distancia_cm'] . ' cm', $alt . ' cm', $cal['umbral_cm'],
            $sensor['nivel_agua_cm'], $subida === null ? '—' : $subida, round((float) $sensor['humedad_rel']) . '%',
            $eh['indice'], $eh['estado'], $plan, $motivo, $clave !== $prev && $prev !== null ? '   ← cambio' : '');
        $ultimoBloque = $bloque;
    }
    $prev = $clave;
}
printf("\nResumen: %d instantes · índice entre %s y %s (sin sensor %s) · sobre el umbral %d · subida rápida %d · plan «prepararse» %d\n",
    $stats['filas'], $stats['min'], $stats['max'], $sinSensor, $stats['supera'], $stats['subida'], $stats['plan_prep']);
