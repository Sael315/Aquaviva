<?php
declare(strict_types=1);

/**
 * Prueba del plan de preparación (7B.1). Uso: C:/xampp/php/php.exe backend/tests/plan_test.php
 */

require_once __DIR__ . '/../services/RotacionService.php';

$fallos = 0;
$total = 0;
function chk(bool $ok, string $msg): void
{
    global $fallos, $total;
    $total++;
    if (!$ok) {
        $fallos++;
        echo "  FALLA: $msg\n";
    }
}

$fx = json_decode((string) file_get_contents(__DIR__ . '/fixtures/datos_reales_parcelas.json'), true);
$cl = json_decode((string) file_get_contents(__DIR__ . '/fixtures/climatologia.json'), true);
$seed = (string) file_get_contents(__DIR__ . '/../../database/seed.sql');
$parcelas = [];
preg_match_all("/^select s\\.id, '([^']+)', .*?, ([\\d.]+), '(\\w+)', '(\\w+)', (\\d+), '([\\d-]+)', '(\\w+)', array\\[([^\\]]*)\\]::text\\[\\], (true|false), '([^']*)', '([^']*)', '(\\[[^\\]]*\\])'::jsonb, true/m", $seed, $mm, PREG_SET_ORDER);
foreach ($mm as $m) {
    preg_match('/ejemplo (\d)/', $m[1], $n);
    $id = (int) $n[1];
    $parcelas[$id] = [
        'id' => $id, 'nombre' => $m[1], 'cultivo_actual' => $m[3], 'cultivo_anterior' => $m[4], 'ciclos_mismo_cultivo' => (int) $m[5],
        'fecha_siembra' => $m[6], 'tipo_suelo' => null, 'prioridad' => $m[7],
        'prioridades' => array_map(static fn($x) => trim($x, " '"), explode(',', $m[8])), 'tiene_riego' => $m[9] === 'true',
        'maquinaria' => $m[10], 'mercado_preferido' => $m[11], 'rotacion_actual' => json_decode($m[12], true), 'area_ha' => (float) $m[2], 'es_demo' => true,
    ];
}
ksort($parcelas);

function escenarioHumedo(array $parcelas, array $fx): array
{
    // Parcela 5 (arroz) con su siembra anterior ya cosechada (fuera de ciclo) y su DSWx real: agua recurrente reciente
    $e = entrada($parcelas, $fx, 5);
    $e["parcela"]["fecha_siembra"] = "2026-06-01";
    return $e;
}

function entrada(array $parcelas, array $fx, int $id): array
{
    return [
        'hoy' => '2026-11-14', 'parcela' => $parcelas[$id], 'dswx' => $fx[(string) $id]['dswx'], 'nasadem' => $fx[(string) $id]['nasadem'],
        'power' => ['gwetroot' => 0.56, 'gwetroot_fecha' => '2026-11-11', 'gwetroot_anomalia' => -0.015, 't2m_max' => 29.4, 'evland' => 3.9],
        'lluvia' => ['fuente' => 'POWER', 'lluvia_7d' => 48.9, 'lluvia_30d' => 185.9, 'normal_7d' => null, 'normal_30d' => null, 'fecha_dato' => '2026-11-11'],
        'pronostico' => ['lluvia_7d' => 29.6, 'prob_max_7d' => 100, 'regla_esperar' => false, 'max_3d_mm' => 22.0, 'pct_miembros_gt50' => 0, 'fecha_corrida' => null],
        'sensor' => null, 'restriccion' => null,
    ];
}
$tj = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);

function textos(array $plan): array
{
    $t = [$plan['nivel_texto'], $plan['aviso']];
    foreach (['antes', 'durante', 'despues'] as $f) {
        foreach ($plan[$f] as $a) {
            $t[] = $a['accion'];
            $t[] = $a['por_que'];
        }
    }
    return array_merge($t, $plan['reglas_fijas'], $plan['motivos']);
}
function sinEntrarAlAgua(array $plan): bool
{
    foreach (textos($plan) as $x) {
        if (preg_match('/entr(ar|e|a)\b|enter|go into|cross|cruz|nadar|swim|wade|vadear/iu', $x) && !preg_match('/\b(no|nunca|never|not)\b/iu', $x)) {
            echo "   texto sospechoso: $x\n";
            return false;
        }
    }
    return true;
}

echo "== Plan de preparación, 9 parcelas (sin climatología) ==\n";
$con = [];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $id);
    $a = RotacionService::analizar($e, 'es');
    $pl = $a['plan_preparacion'];
    echo str_pad((string) $id, 3) . str_pad($p['cultivo_actual'], 11) . str_pad($a['estado_hidrico']['estado'], 10) . ($pl ? $pl['nivel_atencion'] . ' · ' . count($pl['antes']) . '/' . count($pl['durante']) . '/' . count($pl['despues']) . ' acciones' : '—') . "\n";
    chk(array_key_exists('plan_preparacion', $a), "parcela $id: clave plan_preparacion presente");
    if ($pl !== null) {
        $con[] = $id;
    }
}
$a5 = RotacionService::analizar(escenarioHumedo($parcelas, $fx), "es");
$pl = $a5['plan_preparacion'];
chk($pl !== null, 'escenario húmedo (parcela 5 fuera de ciclo con agua recurrente): hay plan');
chk($pl !== null && in_array($pl['nivel_atencion'], ['normal', 'atencion', 'prepararse'], true) && $pl['generado_por'] === 'plantilla', 'forma: nivel_atencion y generado_por');
foreach (['nivel_atencion', 'nivel_texto', 'icono', 'antes', 'durante', 'despues', 'reglas_fijas', 'aviso', 'generado_por'] as $k) {
    chk($pl !== null && array_key_exists($k, $pl), "plan: campo $k");
}
foreach (['antes', 'durante', 'despues'] as $f) {
    chk($pl !== null && $pl[$f] !== [], "plan: fase $f con acciones");
    foreach ($pl[$f] ?? [] as $x) {
        chk(isset($x['accion'], $x['por_que']) && $x['accion'] !== '' && $x['por_que'] !== '' && in_array($x['prioridad'], [1, 2, 3], true), "plan $f: acción con accion, por_que y prioridad 1-3");
    }
}
chk($pl !== null && $pl['aviso'] === 'Medidas generales a validar con el técnico.', 'aviso exacto');
chk($pl !== null && count($pl['reglas_fijas']) === 3 && stripos($tj($pl['reglas_fijas']), 'Nunca entre al agua') !== false && stripos($tj($pl['reglas_fijas']), 'no es un aviso oficial') !== false && stripos($tj($pl['reglas_fijas']), 'COE o a Defensa Civil') !== false, 'reglas fijas: no entrar al agua, no es aviso oficial, COE/Defensa Civil');
$ids = array_column(array_merge($pl['antes'], $pl['durante'], $pl['despues']), 'id');
chk(in_array('a_drenajes', $ids, true) && in_array('a_insumos', $ids, true) && in_array('a_fotos', $ids, true) && in_array('d_no_entrar', $ids, true) && in_array('d_avisos', $ids, true) && in_array('p_esperar', $ids, true) && in_array('p_compactacion', $ids, true) && in_array('p_resiembra', $ids, true), 'acciones base de la tabla 7B.1');
chk(sinEntrarAlAgua($pl), 'escenario húmedo: ningún texto recomienda entrar al agua');
chk(RotacionService::analizar(entrada($parcelas, $fx, 2), 'es')['plan_preparacion'] === null, 'parcela 2 (óptima, sin alertas): no hay plan');

// Idioma inglés y sin IMERG con lluvia POWER
$en = RotacionService::analizar(escenarioHumedo($parcelas, $fx), "en")['plan_preparacion'];
chk($en !== null && $en['aviso'] === 'General measures to validate with the technician.' && sinEntrarAlAgua($en), 'inglés: aviso y sin entrar al agua');
chk(stripos($tj($pl) . $tj($en), 'IMERG') === false, 'plan sin IMERG con lluvia POWER');

// Con climatología: la resiembra toma la mejor fecha del calendario
$e = escenarioHumedo($parcelas, $fx);
$e['climatologia'] = $cl['esperanza'];
$pc = RotacionService::analizar($e, 'es')['plan_preparacion'];
$res = array_values(array_filter($pc['despues'], static fn($x) => $x['id'] === 'p_resiembra'))[0] ?? null;
chk($res !== null && str_contains($res['accion'], 'calendario') && preg_match('/hacia el \d+ de \w+/u', $res['accion']) === 1, 'resiembra con la fecha del calendario: ' . ($res['accion'] ?? ''));

// Lluvia fuerte pronosticada: prepararse, posponer siembra; parcela óptima también muestra plan
$e = entrada($parcelas, $fx, 8);
$e['pronostico'] = ['lluvia_7d' => 120.0, 'prob_max_7d' => 100, 'regla_esperar' => true, 'max_3d_mm' => 75.0, 'pct_miembros_gt50' => 70, 'fecha_corrida' => '2026-11-14'];
$pe = RotacionService::analizar($e, 'es')['plan_preparacion'];
chk($pe !== null && $pe['nivel_atencion'] === 'prepararse', 'regla_esperar: plan con nivel prepararse');
$ide = array_column(array_merge($pe['antes'], $pe['durante'], $pe['despues']), 'id');
chk(in_array('a_perenne_drenaje', $ide, true) && in_array('p_perenne_revisar', $ide, true) && !in_array('p_resiembra', $ide, true), 'perenne (plátano): acciones de drenaje y revisión de raíces, sin resiembra');
chk(sinEntrarAlAgua($pe), 'perenne: sin entrar al agua');

// Arroz en etapa de cosecha + lluvia fuerte: adelantar la cosecha con prioridad 1
$e = entrada($parcelas, $fx, 5);
$e['parcela']['fecha_siembra'] = '2026-07-31'; // día 107 de 120: cosecha
$e['pronostico']['regla_esperar'] = true;
$pa = RotacionService::analizar($e, 'es')['plan_preparacion'];
$cos = array_values(array_filter($pa['antes'], static fn($x) => $x['id'] === 'a_cosecha'))[0] ?? null;
chk($cos !== null && $cos['prioridad'] === 1 && $pa['etapa_actual'] === 'cosecha', 'arroz en cosecha: adelantar la cosecha (prioridad 1)');
chk($pa['antes'][0]['prioridad'] <= $pa['antes'][count($pa['antes']) - 1]['prioridad'], 'acciones ordenadas por prioridad');

// Restricción con agua reciente
$e = entrada($parcelas, $fx, 6);
$e['restriccion'] = ['nivel' => 'restringida', 'confianza' => 'baja'];
$pr = RotacionService::analizar($e, 'es')['plan_preparacion'];
chk($pr !== null && $pr['nivel_atencion'] === 'prepararse', 'restringida con agua reciente: prepararse');
$resr = array_values(array_filter($pr['despues'] ?? [], static fn($x) => $x['id'] === 'p_resiembra'));
chk($resr === [], 'perenne en restringida: sin resiembra');
$e = escenarioHumedo($parcelas, $fx);
$e['restriccion'] = ['nivel' => 'restringida', 'confianza' => 'baja'];
$pr5 = RotacionService::analizar($e, 'es')['plan_preparacion'];
$r5 = array_values(array_filter($pr5['despues'], static fn($x) => $x['id'] === 'p_resiembra'))[0];
chk(preg_match('/Arroz|Barbecho/u', $r5['accion']) === 1 && !preg_match('/Habichuela|caupí|Gandul/ui', $r5['accion']), 'resiembra en zona restringida: solo arroz o barbecho');

// Todas las parcelas con plan: sin entrar al agua en ES y EN
foreach ($parcelas as $id => $p) {
    foreach (['es', 'en'] as $lg) {
        $x = RotacionService::analizar(entrada($parcelas, $fx, $id), $lg)['plan_preparacion'];
        if ($x !== null) {
            chk(sinEntrarAlAgua($x), "parcela $id ($lg): sin entrar al agua");
        }
    }
}

echo "\nParcelas con plan: " . ($con ? implode(', ', $con) : 'ninguna') . "\n";
echo 'Pruebas: ' . ($total - $fallos) . "/$total ok\n";
if ($fallos > 0) {
    echo "RESULTADO: FALLO ($fallos)\n";
    exit(1);
}
echo "RESULTADO: OK\n";
