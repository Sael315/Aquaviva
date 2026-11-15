<?php
/**
 * Probabilidad de inundación (ProbabilidadService): límites 1-95 %, monotonía, topes, dato ausente ≠ 0, reportes solo
 * suben y con tope, sensor provisional con tope bajo, datos de zona → confianza baja. Sin base de datos.
 * Uso: C:/xampp/php/php.exe backend/tests/probabilidad_test.php
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/services/RotacionService.php';
require AV_RAIZ . '/backend/services/ProbabilidadService.php';

$ok = $mal = 0;
function comprobar(string $n, bool $c, string $x = ''): void
{
    global $ok, $mal;
    $c ? $ok++ : $mal++;
    echo ($c ? '  ✓ ' : '  ✗ ') . $n . ($x !== '' ? " — $x" : '') . "\n";
}
$hoy = '2026-11-15';
$pasadas = function (int $k, int $m, string $desde = '2024-09-01'): array {
    $o = [];
    $d = new DateTimeImmutable($desde);
    for ($i = 0; $i < $m; $i++) {
        $o[] = ['fecha' => $d->modify('+' . ($i * 8) . ' days')->format('Y-m-d'), 'pct_agua' => $i < $k ? 40.0 : 0.0, 'validos' => 100];
    }
    return $o;
};
$entrada = fn(array $mod = []) => array_replace_recursive([
    'hoy' => $hoy, 'parcela' => ['cultivo_actual' => 'maiz', 'rotacion_actual' => ['maiz'], 'fecha_siembra' => null],
    'dswx' => [], 'nasadem' => ['percentil_altura_3km' => 30],
    'pronostico' => ['lluvia_7d' => 30, 'pct_miembros_gt50' => 0],
    'lluvia' => ['lluvia_7d' => 29, 'fuente' => 'IMERG'], 'power' => ['gwetroot' => 0.55],
    'climatologia' => ['semanas' => [['semana' => 46, 'lluvia_p50' => 29.2]]], 'sensor' => null,
], $mod);
$P = fn(array $e, array $h, ?float $z = 0.2, array $r = []) => ProbabilidadService::parcela($e, $h, $z, $r, 'es');

echo "Probabilidad de inundación\n";
$cero = $P($entrada(), $pasadas(0, 80));
$todo = $P($entrada(), $pasadas(80, 80));
comprobar('0 de 80 pasadas no da 0 % (mínimo 1 %)', $cero['pct'] >= 1, "{$cero['pct']} %");
comprobar('80 de 80 no pasa de 95 %', $todo['pct'] <= 95, "{$todo['pct']} %");
$a = $P($entrada(), $pasadas(10, 80))['pct_crudo'];
$b = $P($entrada(), $pasadas(30, 80))['pct_crudo'];
comprobar('más pasadas con agua → más probabilidad (monotonía)', $b > $a, "$a → $b");
$seca = $P($entrada(['pronostico' => ['lluvia_7d' => 5, 'pct_miembros_gt50' => 0]]), $pasadas(20, 80))['pct_crudo'];
$llu = $P($entrada(['pronostico' => ['lluvia_7d' => 200, 'pct_miembros_gt50' => 100]]), $pasadas(20, 80))['pct_crudo'];
$llu2 = $P($entrada(['pronostico' => ['lluvia_7d' => 2000, 'pct_miembros_gt50' => 100]]), $pasadas(20, 80))['pct_crudo'];
comprobar('más lluvia pronosticada → más probabilidad', $llu > $seca, "$seca → $llu");
comprobar('el pronóstico tiene tope (2000 mm = 200 mm)', abs($llu2 - $llu) < 0.01, "$llu · $llu2");
$sin = $P($entrada(['pronostico' => null, 'lluvia' => null, 'power' => null]), $pasadas(20, 80));
$neutro = $P($entrada(), $pasadas(20, 80));
comprobar('datos ausentes se omiten (no cuentan como 0) y lo dicen', count($sin['faltan']) === 3, implode(' · ', $sin['faltan']));
comprobar('datos ausentes bajan la confianza', $sin['confianza'] === 'baja' && $neutro['confianza'] !== 'baja', "{$neutro['confianza']} → {$sin['confianza']}");
$rep1 = $P($entrada(), $pasadas(20, 80), 0.2, [['estado' => 'inundado', 'dispositivo' => 'a']]);
$repN = $P($entrada(), $pasadas(20, 80), 0.2, array_map(fn($i) => ['estado' => 'inundado', 'dispositivo' => "d$i"], range(1, 50)));
$repMismo = $P($entrada(), $pasadas(20, 80), 0.2, array_fill(0, 20, ['estado' => 'inundado', 'dispositivo' => 'a']));
$repSeco = $P($entrada(), $pasadas(20, 80), 0.2, [['estado' => 'seco', 'dispositivo' => 'a']]);
comprobar('un reporte de agua sube la probabilidad', $rep1['pct_crudo'] > $neutro['pct_crudo']);
comprobar('20 reportes del MISMO dispositivo cuentan como 1', abs($repMismo['pct_crudo'] - $rep1['pct_crudo']) < 0.01);
comprobar('los reportes tienen tope (50 dispositivos ≤ +0.7 log-odds)', $repN['pct_crudo'] - $neutro['pct_crudo'] < 18, "+" . round($repN['pct_crudo'] - $neutro['pct_crudo'], 1) . ' puntos');
comprobar('un reporte «seco» no baja la probabilidad (solo suben)', abs($repSeco['pct_crudo'] - $neutro['pct_crudo']) < 0.01);
$sProv = $P($entrada(['sensor' => ['codigo' => 'X', 'nivel_agua_cm' => 100, 'umbral_desborde_cm' => 50, 'calibracion' => 'provisional']]), $pasadas(20, 80));
$sReal = $P($entrada(['sensor' => ['codigo' => 'X', 'nivel_agua_cm' => 100, 'umbral_desborde_cm' => 50, 'calibracion' => 'real']]), $pasadas(20, 80));
comprobar('sensor provisional: tope bajo; real: tope mayor', $sReal['pct_crudo'] > $sProv['pct_crudo'] && $sProv['pct_crudo'] > $neutro['pct_crudo'],
    "{$neutro['pct_crudo']} · prov {$sProv['pct_crudo']} · real {$sReal['pct_crudo']}");
$z = $P($entrada(['datos_zona' => ['dswx' => true]]), [], 0.2);
comprobar('parcela con datos de la zona → confianza baja', $z['confianza'] === 'baja');
$pocas = $P($entrada(), $pasadas(3, 3));
comprobar('3 de 3 pasadas no dan una probabilidad extrema (encogimiento hacia la zona)', $pocas['pct'] < 70, "{$pocas['pct']} %");
$ar = $P($entrada(['parcela' => ['cultivo_actual' => 'arroz', 'rotacion_actual' => ['arroz'], 'fecha_siembra' => '2026-10-01']]), $pasadas(70, 80));
comprobar('arroz en ciclo: nota de riego y confianza ≤ media', $ar['arroz_riego'] && $ar['confianza'] !== 'alta' && count($ar['notas']) > 0);
comprobar('el desglose suma los puntos de cada dato y nombra la base', $neutro['factores'][0]['clave'] === 'base' && count($neutro['factores']) >= 3);
comprobar('siempre lleva el aviso de que no es oficial', str_contains($neutro['aviso'], 'INDOMET'));
$d = ProbabilidadService::division([['area_ha' => 10, 'prob' => $cero], ['area_ha' => 30, 'prob' => $todo]]);
comprobar('división: promedio ponderado por área', abs($d['pct_crudo'] - (10 * $cero['pct_crudo'] + 30 * $todo['pct_crudo']) / 40) < 0.1, "{$d['pct']} %");
comprobar('división sin parcelas → sin datos (no 0 %)', ProbabilidadService::division([]) === null);

echo "\nRESULTADO: " . ($mal ? "FALLA ($mal)" : 'OK') . " — $ok comprobaciones\n";
exit($mal ? 1 : 0);
