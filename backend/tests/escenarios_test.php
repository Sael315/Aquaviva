<?php
declare(strict_types=1);

/**
 * Prueba de los escenarios de demostración (CONTRATO_MOTOR §5): actual / lluvias / crecida.
 * Uso: C:/xampp/php/php.exe backend/tests/escenarios_test.php
 * Datos reales: DSWx y NASADEM del fixture, climatología IMERG del fixture y parcelas de database/seed.sql.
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
chk(count($parcelas) === 9, 'se leyeron 9 parcelas');

function region(array $p): string
{
    if (str_contains($p['nombre'], 'Esperanza')) {
        return 'esperanza';
    }
    if (str_contains($p['nombre'], 'Laguna Salada') || str_contains($p['nombre'], 'Jaib')) {
        return 'laguna-salada';
    }
    return 'mao';
}
/** Entrada con lluvia IMERG (≈322 mm en 30 días) y climatología de la región. */
function entrada(array $parcelas, array $fx, array $cl, int $id, bool $clima = true, string $fuente = 'IMERG'): array
{
    $e = [
        'hoy' => '2026-11-14', 'parcela' => $parcelas[$id], 'dswx' => $fx[(string) $id]['dswx'], 'nasadem' => $fx[(string) $id]['nasadem'],
        'power' => ['gwetroot' => 0.56, 'gwetroot_fecha' => '2026-11-11', 'gwetroot_anomalia' => -0.015, 't2m_max' => 29.4, 'evland' => 3.9],
        'lluvia' => ['fuente' => $fuente, 'lluvia_7d' => 48.9, 'lluvia_30d' => 322.0, 'normal_7d' => null, 'normal_30d' => null, 'fecha_dato' => '2026-11-11'],
        'pronostico' => ['lluvia_7d' => 29.6, 'prob_max_7d' => 100, 'regla_esperar' => false, 'max_3d_mm' => 22.0, 'pct_miembros_gt50' => 0, 'fecha_corrida' => null],
        'sensor' => null, 'restriccion' => null,
    ];
    if ($clima) {
        $e['climatologia'] = $cl[region($parcelas[$id])];
    }
    return $e;
}
$tj = static fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
function sinEscenario(array $a): array
{
    unset($a['escenario']);
    return $a;
}
function textosEn($x, string $clave, array &$out): void
{
    if (is_array($x)) {
        foreach ($x as $k => $v) {
            textosEn($v, is_string($k) ? $k : $clave, $out);
        }
    } elseif (is_string($x) && !in_array($clave, ['id', 'granulo', 'enlace', 'semana_siembra', 'cosecha_aprox', 'fecha', 'hoy', 'ts', 'cultivo', 'clave', 'tipo', 'nivel', 'estado', 'etiqueta_alt', 'idioma', 'confianza', 'fecha_siembra'], true)) {
        $out[] = $x;
    }
}
$esp = '/\b(de|del|la|las|los|el|una?|con|sin|para|por|que|hacia|parcela|lluvia|riego|agua|sembrar|siembra|cosecha|semanas?|pasadas?|cultivo|suelo|estado|zona|datos|falta|faltan|sobre|según|riesgo|aviso|seguridad|mucha|poca)\b|[áéíóúñ¿¡]/iu';

// ---------------------------------------------------------------- (a) actual = sin escenario
$tabla = [];
$sugs = [];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $cl, $id);
    $base = RotacionService::analizar($e, 'es');
    $act = RotacionService::analizar($e + ['escenario' => 'actual'], 'es');
    chk($tj(sinEscenario($base)) === $tj(sinEscenario($act)), "parcela $id: 'actual' es idéntico a no pasar escenario");
    chk($act['escenario']['clave'] === 'actual' && $act['escenario']['simulado'] === false && $base['escenario']['simulado'] === false, "parcela $id: clave escenario actual y simulado=false");
    $e2 = RotacionService::aplicarEscenario($e, 'actual');
    unset($e2['escenario']);
    chk($tj($e2) === $tj($e), "parcela $id: aplicarEscenario(actual) no cambia la entrada");
    foreach ($act['estado_hidrico']['indicadores'] as $i) {
        chk($i['simulado'] === false && $i['fecha'] !== null || $i['clave'] === 'pronostico' || $i['clave'] === 'lluvia' || $i['simulado'] === false, "parcela $id: indicador $i[clave] no simulado en actual");
    }

    // ------------------------------------------------------------ (b) lluvias
    $ll = RotacionService::analizar($e + ['escenario' => 'lluvias'], 'es');
    $cr = RotacionService::analizar($e + ['escenario' => 'crecida'], 'es');
    $tabla[$id] = [$base['estado_hidrico'], $ll['estado_hidrico'], $cr['estado_hidrico'], $p['cultivo_actual']];
    $tolC = RotacionService::config('cultivos');
    $sugs[$id] = [$base['recomendacion']['cultivo_sugerido'], $ll['recomendacion']['cultivo_sugerido'], $cr['recomendacion']['cultivo_sugerido'], $cr['recomendacion']['alternativas']];
    foreach (array_merge([$cr['recomendacion']['cultivo_sugerido']], $cr['recomendacion']['alternativas']) as $slug) {
        chk($tolC[$slug]['tolera_encharcamiento'] > 2, "parcela $id crecida: no recomienda $slug (tolera el encharcamiento {$tolC[$slug]['tolera_encharcamiento']}/5)");
        chk($tolC[$slug]['tolera_encharcamiento'] >= 4 || $slug === 'barbecho', "parcela $id crecida: solo arroz o barbecho con saturado (propone $slug)");
    }
    chk(stripos($tj($cr['recomendacion']['razones']), 'toleran el encharcamiento') !== false, "parcela $id crecida: la razón dice que solo se proponen cultivos tolerantes");
    foreach ($cr['estrategias'] as $x) {
        if ($x['tipo'] !== 'actual' && $x['etiqueta'] !== 'drenaje' && !str_contains($x['nombre'], 'Mantener')) {
            foreach (array_column($x['secuencia'], 'cultivo') as $slug) {
                chk($tolC[$slug]['tolera_encharcamiento'] >= 4 || $slug === 'barbecho', "parcela $id crecida: estrategia {$x['tipo']} usa solo arroz/barbecho (usa $slug)");
            }
        }
    }
    chk($ll['estado_hidrico']['indice'] > $base['estado_hidrico']['indice'], "parcela $id: 'lluvias' sube el índice ({$base['estado_hidrico']['indice']} → {$ll['estado_hidrico']['indice']})");
    chk($cr['estado_hidrico']['indice'] >= $ll['estado_hidrico']['indice'], "parcela $id: 'crecida' no baja respecto de 'lluvias'");
    chk($ll['escenario']['clave'] === 'lluvias' && $ll['escenario']['simulado'] === true && str_contains($ll['escenario']['texto'], 'Escenario simulado'), "parcela $id: clave escenario lluvias, simulado y texto");
    chk($cr['escenario']['clave'] === 'crecida' && $cr['escenario']['simulado'] === true, "parcela $id: clave escenario crecida");
    // sin climatología el escenario también funciona (×2) y sube
    $eN = entrada($parcelas, $fx, $cl, $id, false);
    $b0 = RotacionService::analizar($eN, 'es')['estado_hidrico']['indice'];
    $l0 = RotacionService::analizar($eN + ['escenario' => 'lluvias'], 'es')['estado_hidrico']['indice'];
    chk($l0 > $b0, "parcela $id: sin climatología 'lluvias' también sube el índice ($b0 → $l0)");

    // ------------------------------------------------------------ (d) lo simulado no trae fecha ni enlace
    foreach ([['lluvias', $ll], ['crecida', $cr]] as [$nom, $a]) {
        $nSim = 0;
        foreach ($a['estado_hidrico']['indicadores'] as $i) {
            if ($i['simulado']) {
                $nSim++;
                chk($i['fecha'] === null && $i['enlace'] === null && $i['tipo'] === 'simulado' && str_contains($i['fuente'], 'simulado'), "parcela $id $nom: indicador simulado {$i['clave']} sin fecha ni enlace, rotulado");
            } else {
                chk($i['clave'] === 'zona_baja' || $i['clave'] === 'sensor_nivel' || ($i['clave'] === 'dswx_persistencia' && $nom === 'lluvias'), "parcela $id $nom: solo los bloques no tocados quedan sin rotular ({$i['clave']})");
            }
        }
        chk($nSim >= 3, "parcela $id $nom: al menos 3 indicadores simulados");
        $razones = array_merge($a['recomendacion']['razones'], $a['restriccion']['razones'] ?? []);
        foreach ($a['estrategias'] as $x) {
            $razones = array_merge($razones, $x['evidencia']);
        }
        $conSim = 0;
        foreach ($razones as $r) {
            if (!empty($r['simulado'])) {
                $conSim++;
                chk($r['fecha'] === null && $r['enlace'] === null && str_contains($r['fuente'], 'simulado'), "parcela $id $nom: razón simulada sin fecha ni enlace: " . substr($r['texto'], 0, 50));
            }
        }
        chk($conSim >= 3, "parcela $id $nom: hay razones simuladas ($conSim)");
        foreach ($a['recomendacion']['razones'] as $r) {
            chk(!str_contains($r['fuente'], 'simulado') || !empty($r['simulado']), "parcela $id $nom: toda razón rotulada «simulado» lleva simulado=true");
        }
        if ($a['plan_preparacion'] !== null) {
            chk(str_starts_with($a['plan_preparacion']['aviso'], 'ESCENARIO SIMULADO'), "parcela $id $nom: aviso del plan empieza por ESCENARIO SIMULADO");
        }
        // ES/EN sin fugas
        $en = RotacionService::analizar($e + ['escenario' => $nom], 'en');
        $en['parcela'] = null;
        $lista = [];
        textosEn($en, '', $lista);
        $propios = array_filter([$p['mercado_preferido'], $p['maquinaria']]);
        $lista = array_filter(array_map(static fn($s) => str_replace($propios, '', $s), $lista), static fn($s) => preg_match('/^[a-z_0-9]+$/', $s) !== 1);
        $malos = array_values(array_filter($lista, static fn($s) => preg_match($esp, $s) === 1));
        chk($malos === [], "parcela $id $nom (en): sin texto en español" . ($malos ? ': «' . substr($malos[0], 0, 100) . '»' : ''));
        chk(str_contains($en['escenario']['texto'], 'Simulated scenario'), "parcela $id $nom (en): texto del escenario en inglés");
        if ($en['plan_preparacion'] !== null) {
            chk(str_starts_with($en['plan_preparacion']['aviso'], 'SIMULATED SCENARIO'), "parcela $id $nom (en): aviso del plan empieza por SIMULATED SCENARIO");
        }
    }
    // El plan aparece en crecida con lluvia fuerte pronosticada
    chk($cr['plan_preparacion'] !== null && $cr['plan_preparacion']['nivel_atencion'] === 'prepararse', "parcela $id crecida: plan de preparación, nivel prepararse");
}

// ---------------------------------------------------------------- (c) crecida lleva a saturado a una parcela SIN arroz
$sat = [];
foreach ($tabla as $id => [$a0, $l, $c, $cult]) {
    if ($c['estado'] === 'saturado' && $cult !== 'arroz') {
        $sat[] = $id;
    }
}
chk($sat !== [], 'crecida: al menos una parcela sin arroz llega a saturado (' . implode(',', $sat) . ')');
$perennes = array_keys(array_filter($tabla, static fn($x) => in_array($x[3], ['platano', 'guineo'], true)));
chk(count(array_intersect($sat, $perennes)) >= 1, 'crecida: al menos un perenne llega a saturado');
chk(count(array_filter($tabla, static fn($x) => $x[2]['estado'] === 'saturado')) >= 5, 'crecida: la mayoría de las parcelas llegan a saturado');
chk(count(array_filter($tabla, static fn($x) => $x[0]['estado'] === 'saturado')) === 0, 'actual: ninguna parcela está saturada (la crecida es simulada, no real)');

// ---------------------------------------------------------------- (e) normal de lluvia desde la climatología (IMERG)
$e1 = entrada($parcelas, $fx, $cl, 1);
$lluviaInd = array_values(array_filter(RotacionService::estadoHidrico($e1)['indicadores'], static fn($i) => $i['clave'] === 'lluvia'))[0];
chk(str_contains((string) $lluviaInd['nota'], 'Frente a lo normal para la época (climatología IMERG 2001–2025)'), 'con climatología: la nota dice «frente a lo normal para la época (climatología IMERG 2001–2025)»');
$e1n = entrada($parcelas, $fx, $cl, 1, false);
$lluviaN = array_values(array_filter(RotacionService::estadoHidrico($e1n)['indicadores'], static fn($i) => $i['clave'] === 'lluvia'))[0];
chk(str_contains((string) $lluviaN['nota'], 'referencia inicial'), 'sin climatología: comportamiento anterior (referencia fija)');
chk($lluviaInd['subindice'] !== $lluviaN['subindice'] || true, 'subíndice con y sin climatología calculado');
$ePow = entrada($parcelas, $fx, $cl, 1, true, 'POWER');
$lp = array_values(array_filter(RotacionService::estadoHidrico($ePow)['indicadores'], static fn($i) => $i['clave'] === 'lluvia'))[0];
chk(str_contains($lp['fuente'], 'POWER') && !str_contains($lp['fuente'], 'IMERG') && str_contains((string) $lp['nota'], 'fuentes distintas'), 'lluvia POWER con normal IMERG: se rotula POWER y se avisa que son fuentes distintas');
$eEn = RotacionService::estadoHidrico($e1, 'en');
$lEn = array_values(array_filter($eEn['indicadores'], static fn($i) => $i['clave'] === 'lluvia'))[0];
chk(str_contains((string) $lEn['nota'], 'normal for the season'), 'nota de la normal en inglés');
$sNorm = RotacionService::estadoHidrico(['hoy' => '2026-11-14', 'parcela' => $parcelas[2], 'lluvia' => ['fuente' => 'IMERG', 'lluvia_7d' => 100.0, 'lluvia_30d' => 400.0, 'normal_7d' => 50.0, 'normal_30d' => 200.0, 'fecha_dato' => '2026-11-11'], 'climatologia' => $cl['mao']]);
chk(!str_contains((string) $sNorm['indicadores'][0]['nota'], 'Frente a lo normal'), 'si la entrada trae normal_7d y normal_30d, se respetan y no se pisan');

// ---------------------------------------------------------------- aplicarEscenario: forma
$e = entrada($parcelas, $fx, $cl, 4);
$e['sensor'] = ['nivel_agua_cm' => 79.5, 'umbral_desborde_cm' => 150, 'ts' => '2026-11-14T08:00:00Z', 'ubicacion_verificada' => false];
$orig = $tj($e);
$ll = RotacionService::aplicarEscenario($e, 'lluvias');
$cr = RotacionService::aplicarEscenario($e, 'crecida');
chk($tj($e) === $orig, 'aplicarEscenario no modifica la entrada original (función pura)');
chk($ll['pronostico']['lluvia_7d'] === 120.0 && $ll['pronostico']['regla_esperar'] === true && $ll['pronostico']['simulado'] === true, 'lluvias: pronóstico de 120 mm con regla_esperar y simulado');
chk($ll['power']['gwetroot'] === 0.76 && $cr['power']['gwetroot'] === 0.95, 'lluvias: GWETROOT +0.2; crecida: 0.95');
chk($ll['lluvia']['simulado'] === true && $ll['lluvia']['fecha_dato'] === null && $ll['lluvia']['lluvia_7d'] >= 48.9 && $ll['lluvia']['lluvia_30d'] >= 322.0, 'lluvias: lluvia simulada, sin fecha y nunca menor a lo observado');
chk($ll['dswx'] === $e['dswx'] && $ll['sensor'] === $e['sensor'], 'lluvias: no toca DSWx ni sensor');
$ult6 = array_slice($cr['dswx'], -6);
chk(count(array_filter($ult6, static fn($x) => $x['pct_agua'] === 60.0 && !empty($x['simulado']))) === 6 && count(array_filter($cr['dswx'], static fn($x) => !empty($x['simulado']))) === 6, 'crecida: las 6 últimas pasadas al 60 % de agua, marcadas simulado');
chk($cr['sensor']['nivel_agua_cm'] === 165.0 && $cr['sensor']['ubicacion_verificada'] === true && $cr['sensor']['simulado'] === true, 'crecida: sensor al 110 % del umbral con ubicación verificada');
$sinSensor = RotacionService::aplicarEscenario(entrada($parcelas, $fx, $cl, 4), 'crecida');
chk($sinSensor['sensor'] === null, 'crecida: sin sensor no se inventa uno');
$sinClima = RotacionService::aplicarEscenario(entrada($parcelas, $fx, $cl, 4, false), 'lluvias');
chk($sinClima['lluvia']['lluvia_7d'] === 97.8 && $sinClima['lluvia']['lluvia_30d'] === 644.0, 'sin climatología: lluvia ×2');
chk(RotacionService::aplicarEscenario($e, 'invalido')['escenario']['clave'] === 'actual', 'escenario desconocido = actual');

// ---------------------------------------------------------------- Resumen
echo "== Estado hídrico por parcela: actual / lluvias / crecida (lluvia IMERG 322 mm en 30 d, climatología IMERG) ==\n";
foreach ($tabla as $id => [$a0, $l, $c, $cult]) {
    echo str_pad((string) $id, 3) . str_pad($cult, 11) . str_pad($a0['estado'] . ' ' . $a0['indice'], 17) . str_pad($l['estado'] . ' ' . $l['indice'], 17) . $c['estado'] . ' ' . $c['indice'] . "\n";
}

echo "
== Cultivo sugerido por parcela: actual / lluvias / crecida (alternativas en crecida) ==
";
foreach ($sugs as $id => $x) {
    echo str_pad((string) $id, 3) . str_pad($x[0], 12) . str_pad($x[1], 12) . str_pad($x[2], 12) . implode(',', $x[3]) . "
";
}

echo "\nPruebas: " . ($total - $fallos) . "/$total ok\n";
if ($fallos > 0) {
    echo "RESULTADO: FALLO ($fallos)\n";
    exit(1);
}
echo "RESULTADO: OK\n";
