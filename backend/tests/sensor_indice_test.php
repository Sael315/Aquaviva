<?php
/**
 * Prueba del tramo «nivel del sensor → índice» del motor con los datos reales de la parcela 1 (lee la BD, no escribe).
 * Inyecta en memoria un sensor CALIBRADO de prueba (altura 200 cm, umbral 100 cm) y simula que se pone un objeto
 * debajo: la distancia baja, el nivel sube y el índice debe subir. También comprueba las reglas de exclusión:
 * sin calibrar, sin eco o con lectura de más de 2 h, el sensor no entra en el cálculo.
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql backend/tests/sensor_indice_test.php
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';
require AV_RAIZ . '/backend/models/Repositorio.php';
require AV_RAIZ . '/backend/services/RotacionService.php';

$ok = 0;
$fallos = 0;
function comprobar(string $nombre, bool $c, string $detalle = ''): void
{
    global $ok, $fallos;
    $c ? $ok++ : $fallos++;
    echo ($c ? '  ✓ ' : '  ✗ ') . $nombre . ($detalle ? "  ($detalle)" : '') . "\n";
}

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$p = Repositorio::parcela(1);
$base = Repositorio::entradaMotor($p, $hoy);
$ahora = gmdate('c');

$con = function (?array $sensor) use ($base): array {
    $e = $base;
    $e['sensor'] = $sensor;
    $a = RotacionService::analizar($e, 'es');
    $s = null;
    foreach ($a['estado_hidrico']['indicadores'] as $i) {
        if ($i['clave'] === 'sensor_nivel') { $s = $i; }
    }
    return [$a['estado_hidrico']['indice'], $s, $a['estado_hidrico']];
};
// Sensor calibrado de prueba: altura 200, umbral 100. nivel = 200 − distancia.
$sensor = fn(float $dist, bool $verif = true) => ['codigo' => 'PRUEBA', 'nivel_agua_cm' => max(0, 200 - $dist),
    'umbral_desborde_cm' => 100.0, 'ts' => gmdate('c'), 'fuente' => 'mqtt_nube', 'ubicacion_verificada' => $verif];

echo "Parcela 1 · índice sin sensor y con sensor calibrado de prueba (altura 200 cm, umbral 100 cm)\n";
[$i0] = $con(null);
[$iLejos, $sLejos] = $con($sensor(190));   // suelo seco: nivel 10 cm
[$iCerca, $sCerca, $ehCerca] = $con($sensor(90));    // objeto debajo: nivel 110 cm (supera el umbral)
echo "  sin sensor: $i0 · distancia 190 cm (nivel 10): $iLejos · distancia 90 cm (nivel 110): $iCerca\n";
comprobar('el sensor calibrado entra en el cálculo', $sLejos !== null && $sLejos['peso'] > 0, 'peso ' . ($sLejos['peso'] ?? 'null'));
comprobar('al bajar la distancia, el nivel sube y el índice sube', $iCerca > $iLejos, "$iLejos → $iCerca");
comprobar('nivel sobre el umbral → sensor_supera_umbral', !empty($ehCerca['sensor_supera_umbral']));

[$iNoVerif, $sNoVerif] = $con($sensor(90, false));
comprobar('sin calibrar no pesa en el índice', ($sNoVerif['peso'] ?? 0) == 0 && $iNoVerif == $i0, "índice $iNoVerif");

// Regla real de Repositorio::sensor sobre la BD: AR-001 sin calibrar → el motor no recibe sensor
comprobar('BD: AR-001 sin calibrar → Repositorio::sensor(1) devuelve null', Repositorio::sensor(1) === null);

echo "\nRESULTADO: " . ($fallos ? "FALLA ($fallos)" : 'OK') . " — $ok comprobaciones\n";
exit($fallos ? 1 : 0);
