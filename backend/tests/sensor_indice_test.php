<?php
/**
 * Sensor → índice con la «calibración provisional automática» (decisión del equipo, 2026-11-15).
 * Lee la BD (no escribe). Usa los datos reales de la parcela 1 e inyecta sensores de prueba en memoria.
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql backend/tests/sensor_indice_test.php
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';
require AV_RAIZ . '/backend/models/Repositorio.php';
require AV_RAIZ . '/backend/services/RotacionService.php';
require AV_RAIZ . '/backend/models/SensorEstado.php';

$ok = 0;
$fallos = 0;
function comprobar(string $nombre, bool $c, string $detalle = ''): void
{
    global $ok, $fallos;
    $c ? $ok++ : $fallos++;
    echo ($c ? '  ✓ ' : '  ✗ ') . $nombre . ($detalle ? "  ($detalle)" : '') . "\n";
}

$db = pdo();
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$p = Repositorio::parcela(1);
$base = Repositorio::entradaMotor($p, $hoy);

echo "1. Calibración provisional automática de AR-001 (BD)\n";
$proto = SensorEstado::protoDeParcela($db, 1);
$cal = SensorEstado::calibracion($db, $proto);
$max = $db->query("select max(distancia_cm) from lecturas where prototipo_id = {$proto['id']} and ts > now() - interval '24 hours'")->fetchColumn();
comprobar('modo provisional mientras la ubicación no esté verificada', $cal['modo'] === 'provisional');
comprobar('altura = distancia máxima válida de 24 h', (float) $cal['altura_cm'] === (float) $max, "altura {$cal['altura_cm']} · máx. $max");
comprobar('umbral = la mitad de la altura', abs($cal['umbral_cm'] - $cal['altura_cm'] / 2) < 0.06, "umbral {$cal['umbral_cm']}");
comprobar('sin eco (999) = nivel 0', SensorEstado::nivel(null, $cal) === 0.0);
comprobar('nivel = altura − distancia', SensorEstado::nivel(60.0, $cal) === max(0.0, round($cal['altura_cm'] - 60, 1)));
$rs = Repositorio::sensor(1);
$reciente = (bool) $db->query("select exists (select 1 from lecturas where prototipo_id = {$proto['id']} and ts > now() - interval '2 hours')")->fetchColumn();
if (!$reciente) {
    // Sensor apagado: sin lecturas de < 2 h el motor NO debe usarlo (la parcela queda solo con datos satelitales)
    comprobar('sensor apagado (> 2 h sin lecturas) → el motor no lo usa', $rs === null);
} else
comprobar('el motor recibe el sensor (lecturas de < 2 h)', $rs !== null && $rs['calibracion'] === 'provisional',
    $rs ? "nivel mediana {$rs['nivel_agua_cm']} cm de {$rs['umbral_desborde_cm']} · " . count($rs['lecturas_usadas']) . ' lecturas' : 'null');

echo "\n2. Motor con un sensor provisional de prueba (altura 108, umbral 54) en la parcela 1\n";
$con = function (?array $s) use ($base): array {
    $e = $base;
    $e['sensor'] = $s;
    return RotacionService::analizar($e, 'es');
};
$sensor = fn(float $nivel, ?float $subida = null) => ['codigo' => 'PRUEBA', 'nivel_agua_cm' => $nivel, 'umbral_desborde_cm' => 54.0,
    'altura_cm' => 108.0, 'calibracion' => 'provisional', 'ubicacion_verificada' => false, 'subida_cm_h' => $subida,
    'temperatura_c' => 32.0, 'humedad_rel' => 77.0, 'ts' => gmdate('c'), 'fuente' => 'mqtt_nube'];
$sin = $con(null);
$seco = $con($sensor(0.0));
$alto = $con($sensor(60.0));
$sube = $con($sensor(20.0, 15.0));
$i0 = $sin['estado_hidrico']['indice'];
echo "  índice sin sensor $i0 · nivel 0 → {$seco['estado_hidrico']['indice']} · nivel 60 (sobre el umbral) → {$alto['estado_hidrico']['indice']}\n";
$ind = array_column($seco['estado_hidrico']['indicadores'], null, 'clave');
comprobar('la calibración provisional pesa en el índice (20 %)', ($ind['sensor_nivel']['peso'] ?? 0) == 0.2);
comprobar('temperatura y humedad entran como indicador «aire» (peso 5 %)', ($ind['aire']['peso'] ?? 0) == 0.05, $ind['aire']['valor'] ?? '');
comprobar('al subir el nivel, el índice sube', $alto['estado_hidrico']['indice'] > $seco['estado_hidrico']['indice']);
comprobar('sobre el umbral → sensor_supera_umbral y plan «prepararse»', !empty($alto['estado_hidrico']['sensor_supera_umbral'])
    && ($alto['plan_preparacion']['nivel_atencion'] ?? '') === 'prepararse');
comprobar('subida rápida (15 cm/h ≥ 10) → plan «prepararse» con su motivo', !empty($sube['estado_hidrico']['sensor_subida_rapida'])
    && ($sube['plan_preparacion']['nivel_atencion'] ?? '') === 'prepararse'
    && (bool) array_filter($sube['plan_preparacion']['motivos'] ?? [], fn($m) => str_contains($m, 'sube rápido')));
comprobar('la calibración provisional no sube la confianza', $seco['estado_hidrico']['confianza'] === $sin['estado_hidrico']['confianza'],
    "{$sin['estado_hidrico']['confianza']} → {$seco['estado_hidrico']['confianza']}");
comprobar('cobertura mostrada ≤ 100 %', $seco['estado_hidrico']['cobertura'] <= 1.0);
$real = $con(array_merge($sensor(60.0), ['calibracion' => 'real', 'ubicacion_verificada' => true]));
comprobar('con calibración real se comporta igual (sobre el umbral → prepararse)', ($real['plan_preparacion']['nivel_atencion'] ?? '') === 'prepararse');
$maq = $con(array_merge($sensor(0.0), ['calibracion' => 'maqueta']));
$maqAlto = $con(array_merge($sensor(60.0), ['calibracion' => 'maqueta']));
comprobar('maqueta de prueba: pesa como la provisional y no sube la confianza', $maq['estado_hidrico']['indice'] == $seco['estado_hidrico']['indice']
    && $maq['estado_hidrico']['confianza'] === $sin['estado_hidrico']['confianza'] && $maq['estado_hidrico']['sensor_calibracion'] === 'maqueta');
comprobar('maqueta sobre el umbral → plan «prepararse»', ($maqAlto['plan_preparacion']['nivel_atencion'] ?? '') === 'prepararse');
$noCal = $con(array_merge($sensor(60.0), ['calibracion' => null]));
comprobar('sin calibración (ni real ni provisional) no pesa', ($noCal['estado_hidrico']['indice'] ?? null) == $i0);

echo "\nRESULTADO: " . ($fallos ? "FALLA ($fallos)" : 'OK') . " — $ok comprobaciones\n";
exit($fallos ? 1 : 0);
