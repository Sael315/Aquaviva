<?php
/**
 * Calibración de un prototipo (AR-001) con las medidas tomadas en el sitio.
 *
 * Uso (desde C:\AquaViva):
 *   C:/xampp/php/php.exe -d extension=pdo_pgsql database/calibrar_prototipo.php AR-001 --altura=180 --umbral=60 --lat=19.5612 --lon=-71.0423
 *   → muestra lo que cambiaría (simulación). Para guardar, añade --aplicar
 *
 * Medidas:
 *   --altura  altura de montaje en cm: del sensor ultrasónico al suelo (o al fondo del canal) en el punto medido.
 *   --umbral  umbral de desborde en cm, medido desde el suelo: a partir de ese nivel de agua hay riesgo de desborde.
 *   --lat --lon  coordenadas GPS del sensor (grados decimales; RD: lat 17–20, lon -72 a -68).
 * Efecto con --aplicar:
 *   - prototipos: altura_montaje_cm, umbral_desborde_cm, lat, lon y ubicacion_verificada = true
 *     (la app deja de mostrar «calibración pendiente» y el motor empieza a usar el nivel de agua).
 *   - lecturas del prototipo: recalcula nivel_agua_cm = max(0, altura − distancia) en las que tienen distancia.
 * Nivel de agua = altura de montaje − distancia medida (fórmula del prompt, §10).
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/database.php';

// getopt() se detiene en el primer argumento sin guiones (el código), así que se leen a mano.
$codigo = '';
$op = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--(altura|umbral|lat|lon)=(.+)$/', $a, $m)) {
        $op[$m[1]] = $m[2];
    } elseif ($a === '--aplicar') {
        $op['aplicar'] = true;
    } elseif ($a !== '' && $a[0] !== '-') {
        $codigo = $a;
    }
}
$num = fn($k) => isset($op[$k]) && is_numeric($op[$k]) ? (float)$op[$k] : null;
[$alt, $umb, $lat, $lon] = [$num('altura'), $num('umbral'), $num('lat'), $num('lon')];

$err = [];
if (!preg_match('/^AR-\d{3}$/', $codigo)) { $err[] = 'código de prototipo (ej. AR-001)'; }
if ($alt === null || $alt < 10 || $alt > 400) { $err[] = '--altura entre 10 y 400 cm (rango del sensor 2–400)'; }
if ($umb === null || $umb <= 0 || ($alt !== null && $umb >= $alt)) { $err[] = '--umbral mayor que 0 y menor que la altura'; }
if ($lat === null || $lat < 17 || $lat > 20.5) { $err[] = '--lat entre 17 y 20.5 (República Dominicana)'; }
if ($lon === null || $lon < -72.1 || $lon > -68.2) { $err[] = '--lon entre -72.1 y -68.2 (República Dominicana)'; }
if ($err) {
    fwrite(STDERR, "Revisa: " . implode('; ', $err) . "\n");
    exit(1);
}

$db = pdo();
$p = $db->prepare('select id, codigo, altura_montaje_cm, umbral_desborde_cm, lat, lon, ubicacion_verificada from public.prototipos where codigo = :c');
$p->execute([':c' => $codigo]);
$proto = $p->fetch();
if (!$proto) {
    fwrite(STDERR, "No existe el prototipo $codigo\n");
    exit(1);
}
$n = $db->prepare('select count(*) from public.lecturas where prototipo_id = :i and distancia_cm is not null');
$n->execute([':i' => $proto['id']]);

echo "Prototipo $codigo\n";
printf("  altura de montaje: %s → %s cm\n", $proto['altura_montaje_cm'], $alt);
printf("  umbral de desborde: %s → %s cm (desde el suelo)\n", $proto['umbral_desborde_cm'], $umb);
printf("  GPS: %s, %s → %s, %s\n", $proto['lat'], $proto['lon'], $lat, $lon);
printf("  ubicación verificada: %s → sí\n", $proto['ubicacion_verificada'] ? 'sí' : 'no');
printf("  lecturas con distancia a recalcular: %d\n", (int)$n->fetchColumn());

if (!isset($op['aplicar'])) {
    echo "\nSimulación: no se guardó nada. Repite con --aplicar para guardar.\n";
    exit(0);
}
$db->beginTransaction();
$db->prepare('update public.prototipos set altura_montaje_cm = :a, umbral_desborde_cm = :u, lat = :la, lon = :lo, ubicacion_verificada = true where id = :i')
   ->execute([':a' => $alt, ':u' => $umb, ':la' => $lat, ':lo' => $lon, ':i' => $proto['id']]);
$r = $db->prepare('update public.lecturas set nivel_agua_cm = greatest(0, :a - distancia_cm) where prototipo_id = :i and distancia_cm is not null');
$r->execute([':a' => $alt, ':i' => $proto['id']]);
$db->commit();
printf("\nGuardado. %d lecturas recalculadas. La app mostrará el nivel de agua y el motor lo usará (lecturas de < 2 h).\n", $r->rowCount());
