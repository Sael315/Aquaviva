<?php
/**
 * «Sin tocar código»: un cultivo agregado por el equipo (RPC guardar_cultivo) entra en el motor, el calendario y las
 * estrategias. Todo dentro de una transacción que se deshace (0 filas de prueba). Usa la misma conexión PDO que el motor.
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql backend/tests/cultivo_nuevo_test.php
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';
require AV_RAIZ . '/backend/models/Repositorio.php';
require AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/services/CalendarioService.php';

$ok = $mal = 0;
function comprobar(string $n, bool $c, string $x = ''): void
{
    global $ok, $mal;
    $c ? $ok++ : $mal++;
    echo ($c ? '  ✓ ' : '  ✗ ') . $n . ($x !== '' ? " — $x" : '') . "\n";
}

$db = pdo();
$slug = 'sorgo_prueba';
$uid = '00000000-0000-4000-8000-0000000000e2';
$db->beginTransaction();
try {
    $db->exec("insert into auth.users (id, instance_id, aud, role, email) values ('$uid', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'cultivo@prueba.invalid')");
    $db->exec("insert into public.equipo (user_id) values ('$uid')");
    $db->exec('set local role authenticated');
    $db->exec("select set_config('request.jwt.claims', '{\"sub\":\"$uid\",\"role\":\"authenticated\"}', true)");
    // Sorgo de prueba: tolera sequía y algo de encharcamiento; sin fuente en «agua»
    $etapas = json_encode([
        ['etapa' => 'establecimiento', 'dias_inicio' => 0, 'dias_fin' => 20, 'sens_exceso' => .6, 'sens_deficit' => .5, 'fuente' => ''],
        ['etapa' => 'crecimiento', 'dias_inicio' => 20, 'dias_fin' => 55, 'sens_exceso' => .4, 'sens_deficit' => .3, 'fuente' => ''],
        ['etapa' => 'floracion_llenado', 'dias_inicio' => 55, 'dias_fin' => 90, 'sens_exceso' => .5, 'sens_deficit' => .6, 'fuente' => ''],
        ['etapa' => 'cosecha', 'dias_inicio' => 90, 'dias_fin' => 110, 'sens_exceso' => .4, 'sens_deficit' => .1, 'fuente' => '']]);
    $st = $db->prepare("select public.guardar_cultivo(:s, 'Sorgo (prueba)', 'Sorghum (test)', 'cultivo', 2::smallint, 3::smallint, 5::smallint, false, 'profunda',
                        110::smallint, null, null, false, null, null, null, '', '{\"tolera_sequia\":\"Prueba\"}'::jsonb, :e::jsonb, '{arroz}')");
    $st->execute([':s' => $slug, ':e' => $etapas]);
    $db->exec('reset role');

    RotacionService::recargar();
    $C = RotacionService::config('cultivos');
    comprobar('el cultivo nuevo está en la tabla del motor', isset($C[$slug]), $C[$slug]['nombre_es'] ?? '');
    comprobar('las etapas entran contiguas y terminan en el ciclo', (RotacionService::config('etapas')['cultivos'][$slug]['etapas'][3]['dias_fin'] ?? 0) === 110
        && (RotacionService::config('etapas')['cultivos'][$slug]['etapas'][1]['dias_inicio'] ?? 0) === 21);
    comprobar('«sin fuente» marcado en los datos sin fuente', in_array('agua_necesaria', $C[$slug]['sin_fuente'] ?? [], true)
        && !in_array('tolera_sequia', $C[$slug]['sin_fuente'] ?? [], true), implode(',', $C[$slug]['sin_fuente'] ?? []));
    comprobar('valores no pedidos: por defecto y rotulados', in_array('ingreso', $C[$slug]['por_defecto'] ?? [], true));

    $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
    $p = Repositorio::parcela(1);
    $p['cultivo_actual'] = $slug;            // la parcela lo tiene sembrado → entra en las estrategias como «actual»
    $p['rotacion_actual'] = ['maiz', $slug];
    $ent = Repositorio::entradaMotor($p, $hoy);
    $a = RotacionService::analizar($ent, 'es');
    $json = json_encode($a, JSON_UNESCAPED_UNICODE);
    comprobar('el motor analiza una parcela con el cultivo nuevo sin errores', isset($a['recomendacion']['cultivo_sugerido']), $a['recomendacion']['nombre_sugerido'] ?? '');
    comprobar('aparece en las estrategias', str_contains(json_encode($a['estrategias'] ?? [], JSON_UNESCAPED_UNICODE), 'Sorgo (prueba)'));
    $cal = CalendarioService::calcular($ent['climatologia'] ?? [], RotacionService::config('etapas'), $ent, $hoy, $ent['pronostico16d'] ?? null, 'es');
    comprobar('aparece en el calendario de siembra', isset($cal['cultivos'][$slug]) || str_contains(json_encode($cal, JSON_UNESCAPED_UNICODE), $slug));
} finally {
    $db->rollBack();
}
RotacionService::recargar();
$resto = (int)$db->query("select count(*) from public.cultivos where slug = '$slug'")->fetchColumn();
comprobar('0 filas de prueba tras deshacer', $resto === 0 && !isset(RotacionService::config('cultivos')[$slug]));
echo "\nRESULTADO: " . ($mal ? "FALLA ($mal)" : 'OK') . " — $ok comprobaciones\n";
exit($mal ? 1 : 0);
