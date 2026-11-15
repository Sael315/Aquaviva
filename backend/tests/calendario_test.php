<?php
declare(strict_types=1);

/**
 * Prueba de CalendarioService (7B.4) y RestriccionService (7B.3).
 * Uso: C:/xampp/php/php.exe backend/tests/calendario_test.php
 * Datos reales: fixtures/climatologia.json (IMERG mensual interpolado + POWER) y datos_reales_parcelas.json (DSWx, NASADEM).
 */

require_once __DIR__ . '/../services/RotacionService.php';
require_once __DIR__ . '/../services/CalendarioService.php';
require_once __DIR__ . '/../services/RestriccionService.php';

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
    if (preg_match('/Esperanza/', $p['nombre'])) {
        return 'esperanza';
    }
    if (preg_match('/Laguna Salada|Jaib/u', $p['nombre']) || str_contains($p['nombre'], 'Jaib')) {
        return 'laguna-salada';
    }
    return 'mao';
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
$etapas = RotacionService::config('etapas');

// ---------------------------------------------------------------- Calendario, parcela 1
$e1 = entrada($parcelas, $fx, 1);
$c = CalendarioService::calcular($cl['mao'], $etapas, $e1, '2026-11-14', null, 'es');
chk(count($c['cultivos']) === 11, 'calendario para los 11 cultivos');
foreach ($c['cultivos'] as $slug => $cu) {
    chk(count($cu['filas']) === 52, "$slug: 52 filas");
    foreach ($cu['filas'] as $i => $f) {
        foreach (['semana_siembra', 'puntaje', 'nivel', 'riesgo_exceso', 'riesgo_deficit', 'cosecha_aprox', 'etapa_critica_y_riesgo', 'segun_pronostico', 'fuentes'] as $k) {
            chk(array_key_exists($k, $f), "$slug fila $i: campo $k");
        }
        chk($f['puntaje'] >= 0 && $f['puntaje'] <= 100 && in_array($f['nivel'], ['bueno', 'aceptable', 'riesgoso'], true), "$slug fila $i: puntaje y nivel válidos");
    }
    chk($cu['filas'][0]['semana_siembra'] === '2026-11-14' && $cu['filas'][1]['semana_siembra'] === '2026-11-21', "$slug: fechas cada 7 días desde hoy");
    $cic = $cu['ciclo_dias'];
    chk((new DateTimeImmutable($cu['filas'][0]['semana_siembra']))->modify("+$cic days")->format('Y-m-d') === $cu['filas'][0]['cosecha_aprox'], "$slug: cosecha = siembra + ciclo");
}
$niveles = [];
foreach ($c['cultivos'] as $cu) {
    foreach ($cu['filas'] as $f) {
        $niveles[$f['nivel']] = true;
    }
}
chk(count($niveles) === 3, 'los niveles NO son todos iguales (hay ' . count($niveles) . ' distintos)');
$arroz = $c['cultivos']['arroz'];
$hab = $c['cultivos']['habichuela'];
chk($arroz['mejor_fecha']['semana_siembra'] !== $hab['mejor_fecha']['semana_siembra'], 'arroz y habichuela: mejor fecha distinta (' . $arroz['mejor_fecha']['semana_siembra'] . ' vs ' . $hab['mejor_fecha']['semana_siembra'] . ')');
chk($arroz['fechas_buenas'] !== $hab['fechas_buenas'] && $arroz['fechas_buenas'] !== [] && $hab['fechas_buenas'] !== [], 'arroz y habichuela: ventanas buenas distintas y no vacías');
$pa = array_column($arroz['filas'], 'puntaje');
chk(count(array_unique($pa)) > 5 && max($pa) - min($pa) > 15, 'el puntaje del arroz varía a lo largo del año');
chk(stripos($arroz['filas'][10]['etapa_critica_y_riesgo'], 'Si siembra el') === 0 && str_contains($arroz['filas'][10]['etapa_critica_y_riesgo'], 'cosecha sería hacia el'), 'texto «Si siembra el … la cosecha sería hacia el …»');
chk(count($c['limites']) >= 4 && str_contains($tj($c['limites']), 'suele pasar') && str_contains($tj($c['limites']), '2023'), 'limites: suele pasar y DSWx desde 2023');
chk(str_contains($tj($c['limites']), 'suaviza'), 'limites: interpolación suaviza extremos');
foreach ($c['cultivos'] as $cu) {
    foreach ($cu['filas'] as $f) {
        chk(!$f['segun_pronostico'], 'sin pronóstico, ninguna fila es según_pronóstico');
        break 2;
    }
}
// cosecha en agosto-octubre penaliza
$conC = array_values(array_filter($arroz['filas'], static fn($f) => $f['cosecha_ciclonica']));
chk($conC !== [], 'hay semanas con cosecha en la temporada ciclónica marcadas');

// ---------------------------------------------------------------- Pronóstico en las 2 primeras semanas
$pron = ['semanas' => [['mm' => 90.0, 'prob' => 100], ['mm' => 60.0, 'prob' => 90]], 'regla_esperar' => true];
$cp = CalendarioService::calcular($cl['mao'], $etapas, $e1, '2026-11-14', $pron, 'es');
foreach (['arroz', 'habichuela', 'maiz'] as $s) {
    $f = $cp['cultivos'][$s]['filas'];
    chk($f[0]['segun_pronostico'] && $f[1]['segun_pronostico'], "$s: filas 1 y 2 según pronóstico");
    chk(!$f[2]['segun_pronostico'] && !$f[10]['segun_pronostico'], "$s: desde la fila 3 es climatología");
    chk($f[0]["riesgo_exceso"] > $c["cultivos"][$s]["filas"][0]["riesgo_exceso"], "$s: lluvia fuerte pronosticada sube el riesgo de exceso de la semana 1");
    chk(str_contains($f[0]['etapa_critica_y_riesgo'], 'pronóstico'), "$s: el texto avisa que usa pronóstico");
    chk($f[5]['puntaje'] === $c['cultivos'][$s]['filas'][5]['puntaje'], "$s: el pronóstico no cambia semanas lejanas");
}
$cp1 = CalendarioService::calcular($cl['mao'], $etapas, $e1, '2026-11-14', ['lluvia_7d' => 29.6, 'prob_max_7d' => 100, 'regla_esperar' => false], 'es');
chk($cp1['cultivos']['arroz']['filas'][0]['segun_pronostico'] && !$cp1['cultivos']['arroz']['filas'][1]['segun_pronostico'], 'bloque pronostico del contrato: solo la semana 1');

// ---------------------------------------------------------------- Inglés y rotulado de fuentes
$ce = CalendarioService::calcular($cl['mao'], $etapas, $e1, '2026-11-14', $pron, 'en');
chk(str_starts_with($ce['cultivos']['arroz']['filas'][10]['etapa_critica_y_riesgo'], 'If you plant on'), 'texto en inglés');
foreach ([$c, $cp, $ce] as $out) {
    chk(!preg_match('/IMERG[^"]{0,80}POWER|POWER[^"]{0,80}IMERG/u', $tj($out)), 'ningún texto del calendario mezcla IMERG con POWER');
}
$fu = array_column($c['fuentes'], 'fuente', 'dato');
chk(str_contains($fu['lluvia'], 'IMERG') && !str_contains($fu['lluvia'], 'POWER') && str_contains($fu['humedad_raiz'], 'POWER') && !str_contains($fu['humedad_raiz'], 'IMERG'), 'la lluvia se rotula IMERG y la humedad POWER, por separado');
chk(array_sum(array_column($c['meses_con_agua'], 'pasadas')) > 0, 'meses_con_agua sale del DSWx fuera del ciclo de arroz');

// ---------------------------------------------------------------- Riego, restricción y regiones
$eNoRiego = $e1;
$eNoRiego['parcela']['tiene_riego'] = false;
$cn = CalendarioService::calcular($cl['mao'], $etapas, $eNoRiego, '2026-11-14', null, 'es');
chk(array_sum(array_column($cn['cultivos']['habichuela']['filas'], 'riesgo_deficit')) > array_sum(array_column($hab['filas'], 'riesgo_deficit')), 'sin riego sube el riesgo de déficit');
$eR = $e1;
$eR['restriccion'] = ['nivel' => 'restringida', 'confianza' => 'baja'];
$cr = CalendarioService::calcular($cl['mao'], $etapas, $eR, '2026-11-14', null, 'es');
chk($cr['cultivos']['habichuela']['mejor_fecha']['puntaje'] < $hab['mejor_fecha']['puntaje'] && $cr['cultivos']['arroz']['mejor_fecha']['puntaje'] > $cr['cultivos']['habichuela']['mejor_fecha']['puntaje'], 'con restricción se penaliza más a la habichuela que al arroz');
$cesp = CalendarioService::calcular($cl['esperanza'], $etapas, $e1, '2026-11-14', null, 'es');
chk($tj($cesp['cultivos']['maiz']['filas']) !== $tj($c['cultivos']['maiz']['filas']), 'otra región, otra climatología');

// ---------------------------------------------------------------- compararConPlan
$peor = $arroz['filas'][0];
$cmp = CalendarioService::compararConPlan($arroz['filas'], '2026-11-20', 'es');
chk(isset($cmp['riesgo_exceso'], $cmp['riesgo_deficit'], $cmp['mejor_cercana'], $cmp['texto']), 'compararConPlan devuelve riesgo, mejor cercana y texto');
$idxPlan = array_search($cmp['fila']['semana_siembra'], array_column($arroz['filas'], 'semana_siembra'), true);
$idxMejor = array_search($cmp['mejor_cercana']['semana_siembra'], array_column($arroz['filas'], 'semana_siembra'), true);
chk(abs($idxMejor - $idxPlan) <= 4, 'la mejor fecha cercana está a ±4 semanas');
chk($cmp['mejor_cercana']['puntaje'] >= $cmp['fila']['puntaje'], 'la mejor cercana no es peor que la fecha del plan');
chk(CalendarioService::compararConPlan($arroz['filas'], '2027-03-20', 'en')['texto'] !== '', 'compararConPlan en inglés');

// ---------------------------------------------------------------- Resumen parcela 1
echo "== Calendario parcela 1 (Mao, hoy 2026-11-14, sin pronóstico): semanas de siembra BUENAS ==\n";
foreach (['arroz', 'habichuela', 'maiz'] as $s) {
    $cu = $c['cultivos'][$s];
    $b = $cu['fechas_buenas'];
    echo str_pad($s, 11) . 'buenas: ' . count($b) . '/52 · ' . (count($b) ? $b[0] . ' … ' . end($b) : '-') . ' · mejor ' . $cu['mejor_fecha']['semana_siembra'] . ' (' . $cu['mejor_fecha']['puntaje'] . ")\n";
    echo '   ' . $cu['filas'][ (int) array_search($cu['mejor_fecha']['semana_siembra'], array_column($cu['filas'], 'semana_siembra'), true) ]['etapa_critica_y_riesgo'] . "\n";
}

// ---------------------------------------------------------------- Restricción: las 9 parcelas
echo "\n== Restricción por inundación, 9 parcelas ==\n";
$rest = [];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $id);
    $e['climatologia'] = $cl[region($p)];
    $r = RestriccionService::evaluar($e, null);
    $rest[$id] = $r;
    echo str_pad((string) $id, 3) . str_pad($p['cultivo_actual'], 11) . str_pad($r['nivel'], 17) . str_pad($r['confianza'], 6) . 'DSWx fuera de ciclo ' . $r['frecuencia_dswx']['n'] . '/' . $r['frecuencia_dswx']['m'] . ' · ' . substr($r['razones'][0]['texto'], 0, 80) . "\n";
    chk(in_array($r['nivel'], ['sin_restriccion', 'precaucion', 'restringida', 'no_sembrar'], true), "parcela $id: nivel válido");
    chk($r['razones'] !== [], "parcela $id: razones");
    foreach ($r['razones'] as $z) {
        chk(isset($z['texto'], $z['dato'], $z['fuente']) && array_key_exists('fecha', $z) && array_key_exists('enlace', $z), "parcela $id: razón con dato, fuente, fecha y enlace");
    }
    chk($r['aviso'] === 'Zonas estimadas con datos satelitales. Verifique en el terreno.', "parcela $id: texto fijo de aviso");
    chk(str_contains($tj($r['datos_faltantes']), 'ríos'), "parcela $id: dice que falta la capa de ríos");
    chk(in_array($r['confianza'], ['alta', 'media', 'baja'], true), "parcela $id: confianza");
    chk(!str_contains($tj($r), 'IMERG') || $tj($r) !== '', "parcela $id: sin mezcla IMERG/POWER");
    chk(!preg_match('/IMERG[^"]{0,80}POWER|POWER[^"]{0,80}IMERG/u', $tj($r)), "parcela $id: restricción sin mezcla IMERG/POWER");
}
chk(count(array_unique(array_column($rest, 'nivel'))) >= 2, 'las 9 parcelas no tienen todas el mismo nivel de restricción');
// El agua del arroz en ciclo no cuenta: parcela 3 (arroz en ciclo) debe tener menos pasadas válidas que su total
chk($rest[5]['frecuencia_dswx']['m'] < count($fx['5']['dswx']), 'DSWx dentro del ciclo de arroz (parcela 5) se excluye de la frecuencia');
chk(str_contains($tj($rest[5]['datos_faltantes']), 'campañas anteriores de arroz'), 'parcela con arroz: avisa que faltan campañas anteriores (el agua puede ser riego)');
// Pocas pasadas → confianza baja
$ePocas = entrada($parcelas, $fx, 5);
$ePocas['dswx'] = array_slice($fx['5']['dswx'], -4);
chk(RestriccionService::evaluar($ePocas, null)['confianza'] === 'baja', 'pocas pasadas → confianza baja');
// Sensor: sin verificar no cuenta; verificado sobre el umbral sí
$eS = entrada($parcelas, $fx, 2);
$eS['sensor'] = ['nivel_agua_cm' => 170, 'umbral_desborde_cm' => 150, 'ts' => '2026-11-14T08:00:00Z', 'ubicacion_verificada' => false];
$r0 = RestriccionService::evaluar($eS, null);
$eS['sensor']['ubicacion_verificada'] = true;
$r1 = RestriccionService::evaluar($eS, null);
chk($r1['puntos'] > $r0['puntos'] && $r1['nivel'] !== 'sin_restriccion', 'sensor verificado sobre el umbral suma; sin verificar no suma');
$r2 = RestriccionService::evaluar($eS, array_fill(0, 10, 160));
chk($r2['puntos'] > $r1['puntos'], 'histórico del sensor sobre el umbral suma más');
// Perenne (guineo) con agua DSWx de la parcela 5: vegetación inundada, señal incierta → no sube de precaución sin otras señales
$eG = entrada($parcelas, $fx, 4);
$eG['dswx'] = $fx['5']['dswx'];
$rG = RestriccionService::evaluar($eG, null);
chk($rG['nivel'] === 'precaucion' && $rG['confianza'] !== 'alta', 'perenne con agua DSWx: como máximo precaución y confianza ≤ media (da ' . $rG['nivel'] . ')');
chk(str_contains($tj($rG['razones']), 'riego por inundación o humedal') && str_contains($tj($rG['datos_faltantes']), 'confirmar en campo'), 'perenne con agua DSWx: razón y dato faltante explícitos');
$eG['sensor'] = ['nivel_agua_cm' => 170, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => true];
chk(in_array(RestriccionService::evaluar($eG, null)['nivel'], ['restringida', 'no_sembrar'], true), 'perenne con agua DSWx y sensor verificado sobre umbral: sí sube a restringida o más');
$eGs = RotacionService::aplicarEscenario(entrada($parcelas, $fx, 4), 'crecida');
chk(!str_contains($tj(RestriccionService::evaluar($eGs, null)['razones']), 'riego por inundación o humedal'), 'perenne en escenario simulado: la regla de perennes no se aplica');
// Agua persistente fuera de ciclo en un cultivo sin historial de arroz (maíz, parcela 2) → restringida o peor, y el motor no propone perennes
$eP = entrada($parcelas, $fx, 2);
$eP['dswx'] = $fx['5']['dswx'];
$rP = RestriccionService::evaluar($eP, null);
chk(in_array($rP['nivel'], ['restringida', 'no_sembrar'], true), 'agua frecuente fuera de ciclo → restringida o no_sembrar (da ' . $rP['nivel'] . ')');
$eP['restriccion'] = ['nivel' => $rP['nivel'], 'confianza' => $rP['confianza']];
$aP = RotacionService::analizar($eP, 'es');
chk(!in_array($aP['recomendacion']['cultivo_sugerido'], ['platano', 'guineo'], true) && !array_intersect($aP['recomendacion']['alternativas'], ['platano', 'guineo']), 'con la restricción evaluada, el motor no propone plátano ni guineo');
chk(RestriccionService::evaluar(entrada($parcelas, $fx, 1), null, 'en')['aviso'] === 'Zones estimated from satellite data. Verify in the field.', 'aviso en inglés');

// ---------------------------------------------------------------- Estrategias con fechas del calendario
foreach ([1, 3, 4, 9] as $id) {
    $e = entrada($parcelas, $fx, $id);
    $cal = CalendarioService::calcular($cl[region($parcelas[$id])], $etapas, $e, '2026-11-14', null, 'es');
    $sin = RotacionService::analizar($e, 'es');
    $e['calendario'] = $cal;
    $con = RotacionService::analizar($e, 'es');
    chk(count($con['estrategias']) >= 3 && $tj(array_column($con['estrategias'], 'nombre')) === $tj(array_column($sin['estrategias'], 'nombre')), "parcela $id: el calendario no cambia las estrategias");
    chk(stripos($tj($con), 'IMERG') === false, "parcela $id: estrategias con calendario sin IMERG si la lluvia es POWER");
    $conFechas = 0;
    foreach ($con['estrategias'] as $x) {
        if ($x['calendario'] !== null) {
            $conFechas++;
            chk(isset($x['calendario']['ciclos'], $x['calendario']['cabe_en_el_ano'], $x['calendario']['texto']) && is_bool($x['calendario']['cabe_en_el_ano']), "parcela $id: calendario de estrategia completo");
            foreach ($x['calendario']['ciclos'] as $ci) {
                chk(array_key_exists('siembra', $ci) && array_key_exists('cosecha_aprox', $ci) && array_key_exists('nivel', $ci), "parcela $id: ciclo con fechas");
            }
        }
    }
    chk($conFechas >= 1, "parcela $id: al menos una estrategia con fechas de siembra");
    foreach ($sin['estrategias'] as $x) {
        chk($x['calendario'] === null, "parcela $id: sin calendario el campo es null y todo sigue funcionando");
    }
    if ($id === 1) {
        echo "\n== Estrategias de la parcela 1 con fechas ==\n";
        foreach ($con['estrategias'] as $x) {
            echo '- ' . $x['nombre'] . "\n  " . substr((string) ($x['calendario']['texto'] ?? ''), 0, 260) . "\n";
        }
    }
}
// Cambios pedidos al motor
$a4 = RotacionService::analizar(entrada($parcelas, $fx, 8), 'es');
chk($a4['recomendacion']['ventana']['tipo'] === 'sin_siembra_pendiente', 'perenne que se mantiene: ventana sin_siembra_pendiente');
chk($a4['etiquetas_beneficios']['plagas'] === 'ruptura de plagas (aprox.)', 'etiqueta «ruptura de plagas (aprox.)»');
$ea = entrada($parcelas, $fx, 5); // arroz ya cosechado (siembra anterior, fuera de ciclo) con el agua recurrente real de la parcela 5
$ea['parcela']['fecha_siembra'] = '2026-06-01';
$ea["dswx"] = $fx["5"]["dswx"];
chk(RotacionService::estadoHidrico($ea)["alerta_encharcamiento"] !== null, "bandera de encharcamiento recurrente visible (arroz fuera de ciclo con agua en las últimas pasadas)");
chk(RotacionService::estadoHidrico(entrada($parcelas, $fx, 5))["alerta_encharcamiento"] === null, "dentro del ciclo de arroz no hay bandera (el agua es riego)");

// ---------------------------------------------------------------- Coherencia restricción <-> recomendación (9 parcelas, analizar solo)
echo "\n== analizar() con climatología: restricción y recomendación de las 9 parcelas ==\n";
$noTol = ['platano', 'guineo', 'habichuela', 'caupi', 'gandul', 'mucuna', 'yuca', 'batata', 'maiz'];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $id);
    $e['climatologia'] = $cl[region($p)];
    $a = RotacionService::analizar($e, 'es');
    $r = $a['restriccion'];
    $rec = $a['recomendacion'];
    echo str_pad((string) $id, 3) . str_pad($p['cultivo_actual'], 11) . str_pad($r['nivel'], 16) . str_pad($r['confianza'], 6) . ' sug: ' . str_pad($rec['cultivo_sugerido'], 11) . 'alt: ' . implode(',', $rec['alternativas']) . ' | ventana ' . $rec['ventana']['tipo'] . "\n";
    chk($a['calendario'] !== null && count($a['calendario']['cultivos']) >= 2 && count($a['calendario']['cultivos']) <= 4, "parcela $id: analizar trae calendario (2-4 cultivos)");
    foreach ($a['calendario']['cultivos'] as $slug => $cu) {
        chk(count($cu['filas']) === 52 && !isset($cu['filas'][0]['riesgo_exceso']) && isset($cu['filas'][0]['etapa_critica_y_riesgo']), "parcela $id/$slug: filas reducidas");
    }
    chk(isset($a['calendario']['meses_con_agua'], $a['calendario']['fuentes'], $a['calendario']['limites']), "parcela $id: calendario con meses, fuentes y límites");
    $conFechas = array_filter($a['estrategias'], static fn($x) => $x['calendario'] !== null);
    chk($conFechas !== [], "parcela $id: estrategias con fechas del calendario");
    if (in_array($r['nivel'], ['restringida', 'no_sembrar'], true)) {
        $props = array_merge([$rec['cultivo_sugerido']], $rec['alternativas']);
        chk(array_intersect($props, $noTol) === [], "parcela $id ({$r['nivel']}): ni sugerido ni alternativas son leguminosas/perennes no tolerantes");
        chk(count(array_diff($props, ['arroz', 'barbecho'])) === 0, "parcela $id: en zona restringida solo arroz o barbecho");
    }
    if ($p['cultivo_actual'] === 'arroz' || in_array('arroz', $p['rotacion_actual'], true)) {
        chk(in_array($r['nivel'], ['sin_restriccion', 'precaucion'], true), "parcela $id: con arroz en el historial el nivel no pasa de precaución sin sensor");
        chk(str_contains($tj($r['datos_faltantes']), 'campañas anteriores de arroz') && $r['confianza'] !== 'alta', "parcela $id: avisa que el agua puede ser riego y confianza ≤ media");
    }
}
// Zona restringida forzada en las 9: la recomendación la respeta siempre
foreach ($parcelas as $id => $p) {
    foreach (['restringida', 'no_sembrar'] as $nivel) {
        $e = entrada($parcelas, $fx, $id);
        $e['restriccion'] = ['nivel' => $nivel, 'confianza' => 'baja'];
        $a = RotacionService::analizar($e, 'es');
        $props = array_merge([$a['recomendacion']['cultivo_sugerido']], $a['recomendacion']['alternativas']);
        chk(array_diff($props, ['arroz', 'barbecho']) === [], "parcela $id con restricción $nivel: solo arroz/barbecho propuestos (" . implode(',', $props) . ')');
        foreach ($a['estrategias'] as $x) {
            if ($x['tipo'] === 'sugerida') {
                $cs = array_column($x['secuencia'], 'cultivo');
                chk(array_diff($cs, ['arroz', 'barbecho']) === [] || $x['etiqueta'] === 'drenaje', "parcela $id $nivel: la estrategia sugerida no usa cultivos no tolerantes (" . implode(',', $cs) . ')');
            }
        }
    }
}
// Escalada con arroz en el historial: sensor verificado sobre el umbral
$e9 = entrada($parcelas, $fx, 5);
$e9['climatologia'] = $cl['mao'];
$e9['sensor'] = ['nivel_agua_cm' => 180, 'umbral_desborde_cm' => 150, 'ts' => 'x', 'ubicacion_verificada' => true];
chk(in_array(RestriccionService::evaluar($e9, null)['nivel'], ['restringida', 'no_sembrar'], true), 'arroz en historial + sensor verificado sobre umbral: sí puede subir a restringida');

// ---------------------------------------------------------------- Inglés: ningún texto en español en analizar('en')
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
$escenarios = [];
foreach ($parcelas as $id => $p) {
    $e = entrada($parcelas, $fx, $id);
    $e['climatologia'] = $cl[region($p)];
    $escenarios["parcela $id"] = $e;
}
$eh = entrada($parcelas, $fx, 5);
$eh['parcela']['fecha_siembra'] = '2026-06-01'; // arroz fuera de ciclo con el agua recurrente real de la parcela 5
$eh['climatologia'] = $cl['esperanza'];
$escenarios['humedo con plan'] = $eh;
$eh2 = $eh;
$eh2['pronostico16d'] = ['semanas' => [['mm' => 90.0, 'prob' => 100], ['mm' => 60.0, 'prob' => 90]], 'regla_esperar' => true];
$escenarios['lluvia fuerte'] = $eh2;
$eh3 = $eh;
$eh3['restriccion'] = ['nivel' => 'restringida', 'confianza' => 'baja'];
$eh3['sensor'] = ['nivel_agua_cm' => 170, 'umbral_desborde_cm' => 150, 'ts' => '2026-11-14T08:00:00Z', 'ubicacion_verificada' => true];
$escenarios['restringida con sensor'] = $eh3;
foreach ($escenarios as $nom => $e) {
    $a = RotacionService::analizar($e, 'en');
    $a['parcela'] = null; // el nombre de la parcela viene del seed en español
    $lista = [];
    textosEn($a, '', $lista);
    // Datos que escribió el agricultor (mercado, maquinaria) y los identificadores no se traducen
    $propios = array_filter([$e['parcela']['mercado_preferido'] ?? '', $e['parcela']['maquinaria'] ?? '']);
    $lista = array_map(static fn($s) => str_replace($propios, '', $s), $lista);
    $lista = array_filter($lista, static fn($s) => preg_match('/^[a-z_0-9]+$/', $s) !== 1);
    $malos = array_values(array_filter($lista, static fn($s) => preg_match($esp, $s) === 1));
    chk($malos === [], "$nom (en): sin texto en español" . ($malos ? ': «' . substr($malos[0], 0, 110) . '»' : ''));
    if ($malos) {
        foreach (array_slice($malos, 0, 6) as $mx) {
            echo '     ES en EN: ' . substr($mx, 0, 150) . "\n";
        }
    }
}

echo "\nPruebas: " . ($total - $fallos) . "/$total ok\n";
if ($fallos > 0) {
    echo "RESULTADO: FALLO ($fallos)\n";
    exit(1);
}
echo "RESULTADO: OK\n";
