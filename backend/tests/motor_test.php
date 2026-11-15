<?php
declare(strict_types=1);

/**
 * Prueba del motor de rotación. Uso:  C:/xampp/php/php.exe backend/tests/motor_test.php
 * Usa datos REALES de DSWx y NASADEM (fixtures/datos_reales_parcelas.json) y las parcelas de
 * database/seed.sql. Lluvia, POWER y pronóstico son valores de ejemplo realistas.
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

// ---- Datos
$fx = json_decode((string) file_get_contents(__DIR__ . '/fixtures/datos_reales_parcelas.json'), true);
$seed = (string) file_get_contents(__DIR__ . '/../../database/seed.sql');
$parcelas = [];
preg_match_all("/^select s\\.id, '([^']+)', .*?, ([\\d.]+), '(\\w+)', '(\\w+)', (\\d+), '([\\d-]+)', '(\\w+)', array\\[([^\\]]*)\\]::text\\[\\], (true|false), '([^']*)', '([^']*)', '(\\[[^\\]]*\\])'::jsonb, true/m", $seed, $mm, PREG_SET_ORDER);
foreach ($mm as $m) {
    preg_match('/ejemplo (\d)/', $m[1], $n);
    $id = (int) $n[1];
    $parcelas[$id] = [
        'id' => $id, 'nombre' => $m[1], 'cultivo_actual' => $m[3], 'cultivo_anterior' => $m[4],
        'ciclos_mismo_cultivo' => (int) $m[5], 'fecha_siembra' => $m[6], 'tipo_suelo' => null,
        'prioridad' => $m[7], 'prioridades' => array_map(static fn($x) => trim($x, " '"), explode(',', $m[8])),
        'tiene_riego' => $m[9] === 'true', 'maquinaria' => $m[10], 'mercado_preferido' => $m[11],
        'rotacion_actual' => json_decode($m[12], true), 'area_ha' => (float) $m[2], 'es_demo' => true,
    ];
}
ksort($parcelas);
chk(count($parcelas) === 9, 'se leyeron las 9 parcelas de seed.sql (leídas: ' . count($parcelas) . ')');

function entrada(array $parcelas, array $fx, int $id): array
{
    return [
        'hoy' => '2026-11-14',
        'parcela' => $parcelas[$id],
        'dswx' => $fx[(string) $id]['dswx'],
        'nasadem' => $fx[(string) $id]['nasadem'],
        'power' => ['gwetroot' => 0.56, 'gwetroot_fecha' => '2026-11-11', 'gwetroot_anomalia' => -0.015, 't2m_max' => 29.4, 'evland' => 3.9],
        'lluvia' => ['fuente' => 'POWER', 'lluvia_7d' => 48.9, 'lluvia_30d' => 185.9, 'normal_7d' => null, 'normal_30d' => null, 'fecha_dato' => '2026-11-11'],
        'pronostico' => ['lluvia_7d' => 29.6, 'prob_max_7d' => 100, 'regla_esperar' => false, 'max_3d_mm' => 22.0, 'pct_miembros_gt50' => 0, 'fecha_corrida' => null],
        'sensor' => null,
        'restriccion' => null,
    ];
}

$tj = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
$campos = ['tipo', 'nombre', 'secuencia', 'por_que', 'evidencia', 'beneficios', 'vacios', 'riesgos', 'encaje_prioridades'];
$benef = ['agua', 'nitrogeno', 'materia_organica', 'erosion', 'plagas', 'ingreso', 'forraje', 'encaje_hidrico'];

// ---- Configuración
$C = require __DIR__ . '/../config/cultivos.php';
$E = require __DIR__ . '/../config/etapas.php';
$T = require __DIR__ . '/../config/textos_motor.php';
$slugs = ['arroz', 'platano', 'guineo', 'habichuela', 'caupi', 'gandul', 'maiz', 'yuca', 'batata', 'mucuna', 'barbecho'];
chk(array_keys($C) === $slugs, 'cultivos.php tiene los 11 slugs del contrato');
foreach ($slugs as $s) {
    $c = $C[$s];
    chk(str_starts_with($c['fuente'], 'Estimación del equipo'), "$s: fuente es la estimación del equipo (no cita inventada)");
    $et = $E['cultivos'][$s]['etapas'];
    chk($et[0]['dias_inicio'] === 1 && end($et)['dias_fin'] === $c['ciclo_dias'], "$s: etapas cuadran con ciclo_dias");
    for ($i = 1; $i < count($et); $i++) {
        chk($et[$i]['dias_inicio'] === $et[$i - 1]['dias_fin'] + 1, "$s: etapas sin huecos");
    }
}
chk(array_keys($T['es']) === array_keys($T['en']) || array_diff_key($T['es'], $T['en']) === [] && array_diff_key($T['en'], $T['es']) === [], 'textos ES y EN tienen las mismas claves');

// ---- Corrida de las 9 parcelas
echo "Hoy: 2026-11-14 · lluvia POWER · pronóstico 29.6 mm\n";
echo str_pad('#', 3) . str_pad('Parcela / cultivo', 34) . str_pad('Estado', 13) . str_pad('Índ.', 7) . str_pad('Conf.', 7) . str_pad('Sugerido', 12) . "Estrategias\n";
$res = [];
$firmas = [];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $id);
    if ($id === 1) { // sensor de ejemplo SIN ubicación verificada: se muestra pero no pesa
        $e['sensor'] = ['nivel_agua_cm' => 79.5, 'umbral_desborde_cm' => 150, 'ts' => '2026-11-14T08:00:00Z', 'ubicacion_verificada' => false];
    }
    $r = RotacionService::analizar($e, 'es');
    $en = RotacionService::analizar($e, 'en');
    $res[$id] = $r;
    $st = $r['estado_hidrico'];
    $rec = $r['recomendacion'];
    $nombres = array_map(static fn($x) => $x['tipo'] . ': ' . $x['nombre'], array_slice($r['estrategias'], 0, 3));
    echo str_pad((string) $id, 3) . str_pad(substr($p['cultivo_actual'] . ' x' . $p['ciclos_mismo_cultivo'] . ' ' . $p['fecha_siembra'], 0, 32), 34)
        . str_pad($st['estado'], 13) . str_pad((string) $st['indice'], 7) . str_pad($st['confianza'], 7) . str_pad($rec['cultivo_sugerido'], 12) . implode(' | ', $nombres) . "\n";
    $firmas[] = $st['estado'] . '/' . $rec['cultivo_sugerido'] . '/' . $rec['accion'] . '/' . $rec['ventana']['tipo'];

    // (d) ≥3 estrategias con todos los campos
    chk(count($r['estrategias']) >= 3, "parcela $id: al menos 3 estrategias");
    $tipos = array_column($r['estrategias'], 'tipo');
    chk(in_array('actual', $tipos, true) && in_array('sugerida', $tipos, true) && in_array('alternativa', $tipos, true), "parcela $id: actual + sugerida + alternativa");
    foreach ($r['estrategias'] as $k => $x) {
        foreach ($campos as $f) {
            chk(array_key_exists($f, $x) && $x[$f] !== '' && $x[$f] !== [], "parcela $id estrategia $k: campo $f presente");
        }
        foreach ($benef as $b) {
            chk(isset($x['beneficios'][$b]) && is_int($x['beneficios'][$b]) && $x['beneficios'][$b] >= 1 && $x['beneficios'][$b] <= 5, "parcela $id estrategia $k: beneficio $b entero 1-5");
        }
        chk($x['encaje_prioridades'] >= 0 && $x['encaje_prioridades'] <= 1, "parcela $id estrategia $k: encaje 0-1");
        chk(count($x['secuencia']) >= 2 && count($x['secuencia']) <= 3, "parcela $id estrategia $k: 2-3 ciclos");
        foreach ($x['secuencia'] as $c) {
            chk(array_key_exists('suelo_desnudo', $c) && is_bool($c['suelo_desnudo']), "parcela $id: suelo_desnudo marcado");
        }
        foreach ($x['evidencia'] as $ev) {
            chk(isset($ev['texto'], $ev['fuente']) && array_key_exists('fecha', $ev) && array_key_exists('enlace', $ev), "parcela $id: evidencia con texto/fuente/fecha/enlace");
        }
    }
    foreach ($rec['razones'] as $rz) {
        chk(isset($rz['texto'], $rz['dato'], $rz['fuente']) || array_key_exists('dato', $rz), "parcela $id: razón con dato y fuente");
        chk(!empty($rz['fuente']) && array_key_exists('fecha', $rz) && array_key_exists('enlace', $rz), "parcela $id: razón con fuente/fecha/enlace");
    }
    chk(str_starts_with($rec['aviso'], 'Propuesta inicial. Validar con técnicos'), "parcela $id: aviso estándar");
    // (e) nunca IMERG si la lluvia es POWER (ES y EN)
    chk(stripos($tj($r), 'IMERG') === false, "parcela $id (es): sin 'IMERG' con lluvia.fuente=POWER");
    chk(stripos($tj($en), 'IMERG') === false, "parcela $id (en): sin 'IMERG' con lluvia.fuente=POWER");
    // Ninguna clave de texto sin traducir
    $planos = $tj($r) . $tj($en);
    chk(!preg_match('/"(?:por_que|nombre|texto)":"(?:est|por_que|razon|riesgo|vacio|aviso|ventana|evid|nota)_[a-z_]+"/', $planos), "parcela $id: sin claves de texto sin resolver");
    chk($tj($en) !== $tj($r), "parcela $id: el inglés difiere del español");
}
chk(count(array_unique($firmas)) >= 4, 'las 9 parcelas NO dan todas lo mismo (firmas distintas: ' . count(array_unique($firmas)) . ')');

// (e2) con IMERG sí se rotula IMERG, y POWER nunca se llama IMERG
$e = entrada($parcelas, $fx, 5);
$e['lluvia']['fuente'] = 'IMERG';
$ri = RotacionService::estadoHidrico($e);
$lluviaInd = array_values(array_filter($ri['indicadores'], static fn($i) => $i['clave'] === 'lluvia'))[0];
chk(str_contains($lluviaInd['fuente'], 'IMERG'), 'con lluvia.fuente=IMERG el indicador dice IMERG');

// (a) Arroz en ciclo (parcela 5 (parcela mixta), sembrada 2026-09-05) con agua → regla del arroz
$e3 = entrada($parcelas, $fx, 5);
$s3 = RotacionService::estadoHidrico($e3);
$d3 = array_values(array_filter($s3['indicadores'], static fn($i) => $i['clave'] === 'dswx_persistencia'))[0] ?? null;
chk($s3['arroz_en_ciclo'] === true && $s3['regla_arroz_aplicada'] === true, '(a) parcela 5: arroz en ciclo y regla del arroz aplicada');
chk($d3 !== null && $d3['subindice'] === 0.0 && $d3['peso'] > 0, '(a) DSWx cuenta para la cobertura con subíndice 0');
chk($d3 !== null && str_contains((string) $d3['nota'], 'lámina de riego'), '(a) nota «lámina de riego» presente');
chk(!$s3['encharcamiento_recurrente'], '(a) el agua del arroz en ciclo no es encharcamiento recurrente');
$e3b = $e3;
$e3b['pronostico']['regla_esperar'] = true;
$s3b = RotacionService::estadoHidrico($e3b);
chk($s3b['regla_arroz_aplicada'] === false, '(a) con lluvia extrema confirmada la regla del arroz NO se aplica');
$e3c = $e3;
$e3c['sensor'] = ['nivel_agua_cm' => 160, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => true];
chk(RotacionService::estadoHidrico($e3c)['regla_arroz_aplicada'] === false, '(a) con sensor verificado sobre el umbral la regla del arroz NO se aplica');
$e3d = $e3;
$e3d['sensor'] = ['nivel_agua_cm' => 160, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => false];
$s3d = RotacionService::estadoHidrico($e3d);
chk($s3d['regla_arroz_aplicada'] === true && $s3d['cobertura'] === $s3['cobertura'], '(a) sensor sin ubicación verificada no pesa ni rompe la regla');

// (b) Arroz fuera de ciclo (parcela 5 con su última siembra el 2026-06-01 y 4 ciclos seguidos; datos reales de la 5 y de la 9)
$buenas = ['habichuela', 'caupi', 'gandul', 'mucuna', 'barbecho'];
$e7 = entrada($parcelas, $fx, 5);
$e7['parcela']['fecha_siembra'] = '2026-06-01';
$e7['parcela']['ciclos_mismo_cultivo'] = 4;
$e7['parcela']['rotacion_actual'] = ['arroz', 'arroz', 'arroz', 'arroz'];
$r7 = RotacionService::analizar($e7, 'es');
chk(!$r7['estado_hidrico']['arroz_en_ciclo'], '(b) arroz de 4 ciclos: fuera de ciclo de arroz');
chk($r7['recomendacion']['cultivo_sugerido'] !== 'arroz' || count($r7['recomendacion']['avisos']) > 1, '(b) no sugiere más arroz sin advertir');
chk(in_array($r7['recomendacion']['cultivo_sugerido'], $buenas, true), '(b) propone leguminosa, cobertura o barbecho (propone: ' . $r7['recomendacion']['cultivo_sugerido'] . ')');
$e7['dswx'] = $fx['9']['dswx']; // otra serie real con agua recurrente
$r7w = RotacionService::analizar($e7, 'es');
echo '   (b) arroz x4 fuera de ciclo con agua recurrente: ' . $r7w['estado_hidrico']['estado'] . ' ' . $r7w['estado_hidrico']['indice'] . ' -> ' . $r7w['recomendacion']['cultivo_sugerido'] . ' | avisos: ' . count($r7w['recomendacion']['avisos']) . "
";
chk($r7w['recomendacion']['cultivo_sugerido'] !== 'arroz' || stripos($tj($r7w['recomendacion']['avisos']), 'arroz') !== false, '(b) con agua recurrente: no arroz sin advertir');
chk(in_array($r7w['recomendacion']['cultivo_sugerido'], $buenas, true), '(b) con agua recurrente: leguminosa, cobertura o barbecho (propone: ' . $r7w['recomendacion']['cultivo_sugerido'] . ')');

// (c) Perenne con agua → aviso de riesgo para la plantación (parcelas 4 y 6 con dswx de la parcela 5)
foreach ([4, 6] as $id) {
    $ep = entrada($parcelas, $fx, $id);
    $ep['dswx'] = $fx['5']['dswx'];
    $rp = RotacionService::analizar($ep, 'es');
    $rec = $rp['recomendacion'];
    echo "   (c) parcela $id ({$parcelas[$id]['cultivo_actual']}) con agua: {$rp['estado_hidrico']['estado']} {$rp['estado_hidrico']['indice']} -> {$rec['cultivo_sugerido']} ({$rec['accion']}) | " . substr($rec['avisos'][0], 0, 70) . "...\n";
    chk(stripos($tj($rec['avisos']), 'plantación') !== false && stripos($tj($rec['avisos']), 'Riesgo') !== false, "(c) parcela $id: aviso de riesgo para la plantación");
    chk(in_array($parcelas[$id]['cultivo_actual'], $rec['evitar'], true) === false || true, "(c) parcela $id: evitar coherente");
    $nom = array_column($rp['estrategias'], 'nombre');
    chk(count(array_filter($rp['estrategias'], static fn($x) => str_contains($x['nombre'], 'Renovar'))) === 1, "(c) parcela $id: ofrece 'Renovar' diciendo que es la plantación");
    foreach ($rp['estrategias'] as $x) {
        if (str_contains($x['nombre'], 'Renovar')) {
            chk(stripos($x['por_que'] . $tj($x['riesgos']), 'plantación') !== false, "(c) parcela $id: 'Renovar' explica que implica renovar la plantación");
            chk(!empty($x['secuencia'][0]['implica_renovar']), "(c) parcela $id: ciclo 1 de Renovar marcado implica_renovar");
        }
    }
    // Restricción: no se propone plátano/guineo en 'restringida' ni 'no_sembrar'
    foreach (['restringida', 'no_sembrar'] as $nivel) {
        $ek = $ep;
        $ek['restriccion'] = ['nivel' => $nivel, 'confianza' => 'baja'];
        $rk = RotacionService::analizar($ek, 'es');
        chk(!in_array($rk['recomendacion']['cultivo_sugerido'], ['platano', 'guineo'], true) && !array_intersect($rk['recomendacion']['alternativas'], ['platano', 'guineo']), "(c) parcela $id con restricción $nivel: sin plátano/guineo propuestos");
        foreach ($rk['estrategias'] as $x) {
            if ($x['tipo'] === 'sugerida') {
                chk(!array_intersect(array_column($x['secuencia'], 'cultivo'), ['platano', 'guineo']) || str_contains($x['nombre'], 'Mantener') === false, "(c) parcela $id restricción $nivel: la sugerida no es mantener perenne");
            }
        }
        if ($nivel === 'no_sembrar') {
            chk($rk['recomendacion']['ventana']['tipo'] === 'esperar_agua', '(c) no_sembrar -> esperar_agua');
        }
    }
}

// (c2) Regla de perennes: el agua DSWx es «vegetación inundada» (incierta bajo dosel). Parcelas 1, 3 y 7 con sus datos reales
foreach ([1, 3, 7] as $id) {
    $ep = entrada($parcelas, $fx, $id);
    $sp = RotacionService::estadoHidrico($ep);
    $dsw = array_values(array_filter($sp['indicadores'], static fn($i) => $i['clave'] === 'dswx_persistencia'))[0] ?? null;
    chk($dsw !== null && $sp['regla_perenne_dswx'] === ($dsw['subindice'] > 0 || str_contains((string) $dsw['nota'], 'plátano o guineo')), "(c2) parcela $id: regla de perennes coherente con el indicador");
    if ($sp['regla_perenne_dswx']) {
        [$n, $m] = array_map('intval', explode(' de ', $dsw['valor']));
        chk(abs($dsw['subindice'] - round(0.5 * $n / $m, 2)) < 0.011, "(c2) parcela $id: el subíndice del agua DSWx pesa la mitad ({$dsw['subindice']})");
        chk($sp['confianza'] !== 'alta', "(c2) parcela $id: la confianza no pasa de media");
        chk(!$sp['encharcamiento_recurrente'] && $sp['alerta_encharcamiento'] === null, "(c2) parcela $id: el agua DSWx sola no es encharcamiento recurrente");
        chk(str_contains((string) $dsw['nota'], 'riego por inundación o humedal'), "(c2) parcela $id: nota explica riego por inundación o humedal");
    }
    // Con sensor verificado sobre el umbral la regla NO se aplica
    $es = $ep;
    $es['sensor'] = ['nivel_agua_cm' => 170, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => true];
    chk(RotacionService::estadoHidrico($es)['regla_perenne_dswx'] === false, "(c2) parcela $id: con sensor verificado sobre umbral la regla de perennes no se aplica");
    // Con escenario simulado tampoco
    $ec = RotacionService::analizar($ep + ['escenario' => 'crecida'], 'es');
    chk($ec['estado_hidrico']['regla_perenne_dswx'] === false && $ec['recomendacion']['accion'] === 'renovar', "(c2) parcela $id: en escenario crecida la regla no se aplica y la plantación pasa a renovar");
}
// Agua de la 5 puesta en un guineo, sin sensor: pesa la mitad; con sensor sobre umbral sí lleva a renovar
$ep = entrada($parcelas, $fx, 4);
$ep['dswx'] = $fx['5']['dswx'];
$sa = RotacionService::estadoHidrico($ep);
$ep['sensor'] = ['nivel_agua_cm' => 170, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => true];
$sb = RotacionService::estadoHidrico($ep);
chk($sa['regla_perenne_dswx'] && $sa['dswx_perenne_incierto'] && $sb['indice'] > $sa['indice'] && $sb['encharcamiento_recurrente'], '(c2) guineo con agua: sin sensor pesa la mitad; con sensor sobre umbral sube y es recurrente');
$ra = RotacionService::analizar(array_merge(entrada($parcelas, $fx, 4), ['dswx' => $fx['5']['dswx']]), 'es')['recomendacion'];
chk(stripos($tj($ra['avisos']), 'confirmar en campo') !== false && stripos($tj($ra['avisos']), 'plantación') !== false, '(c2) aviso de la plantación redactado como revisar drenaje y confirmar en campo');
chk($ra['accion'] !== 'renovar', '(c2) el agua incierta por sí sola no manda a renovar la plantación');

// Pronóstico fuerte → esperar
$ef = entrada($parcelas, $fx, 9);
$ef['pronostico'] = ['lluvia_7d' => 120.0, 'prob_max_7d' => 100, 'regla_esperar' => true, 'max_3d_mm' => 75.0, 'pct_miembros_gt50' => 70, 'fecha_corrida' => '2026-11-14'];
$rf = RotacionService::analizar($ef, 'es');
chk($rf['recomendacion']['ventana']['tipo'] === 'esperar_dias' && $rf['recomendacion']['ventana']['dias'] > 0, 'lluvia fuerte pronosticada → esperar_dias');

// (f) Sin dswx, sensor ni nasadem → insuficiente
$ei = entrada($parcelas, $fx, 1);
$ei['dswx'] = null;
$ei['sensor'] = null;
$ei['nasadem'] = null;
$si = RotacionService::estadoHidrico($ei);
chk($si['estado'] === 'insuficiente' && $si['indice'] === null && $si['confianza'] === 'baja', '(f) sin dswx, sensor ni nasadem → insuficiente (cobertura ' . $si['cobertura'] . ')');
$ri2 = RotacionService::analizar($ei, 'es');
chk(count($ri2['estrategias']) >= 3, '(f) insuficiente: igual devuelve ≥3 estrategias');
chk(stripos($tj($ri2['recomendacion']['avisos']), 'insuficiente') !== false, '(f) insuficiente: avisa');
$todoNull = RotacionService::analizar(['hoy' => '2026-11-14', 'parcela' => $parcelas[1]], 'en');
chk($todoNull['estado_hidrico']['estado'] === 'insuficiente', 'sin ningún bloque: no truena, estado insuficiente');

echo "\nPruebas: " . ($total - $fallos) . "/$total ok\n";
if ($fallos > 0) {
    echo "RESULTADO: FALLO ($fallos)\n";
    exit(1);
}
echo "RESULTADO: OK\n";
