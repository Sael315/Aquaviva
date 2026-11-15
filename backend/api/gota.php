<?php
/**
 * POST /api/gota  {mensaje, lang, parcela_id?, dispositivo?} — chat de Gota (Gemini) con contexto real.
 * El contexto sale de las mismas funciones que usan el panel y el mapa (SensorEstado, Repositorio, api/probabilidad).
 * Gemini solo ve ese JSON. Respaldo sin IA: «Gota no está disponible ahora» + 3 datos clave.
 * GET /api/gota?contexto=1 devuelve el contexto (para verificar los datos).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';

$cuerpo = metodo() === 'POST' ? leerCuerpo() : [];
$verCtx = metodo() === 'GET' && isset($_GET['contexto']);
if (!$verCtx) {
    exigirMetodo('POST');
}
$idioma = (($cuerpo['lang'] ?? $_GET['lang'] ?? 'es') === 'en') ? 'en' : 'es';
$en = $idioma === 'en';
$mensaje = trim(mb_substr((string)($cuerpo['mensaje'] ?? ''), 0, 400));
$parcelaVista = filter_var($cuerpo['parcela_id'] ?? $_GET['parcela_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
if (!$verCtx && $mensaje === '') {
    errorJson($en ? 'Write a message.' : 'Escribe un mensaje.', 400);
}

/* ---- Límite: 10 mensajes por minuto por dispositivo (id enviado + IP, en /tmp) ---- */
if (!$verCtx) {
    $disp = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($cuerpo['dispositivo'] ?? ''));
    $ip = trim((string)(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]));
    $f = sys_get_temp_dir() . '/av_gota_rl_' . md5($disp . '|' . $ip);
    $ahora = time();
    $marcas = array_values(array_filter(array_map('intval', is_file($f) ? (file($f, FILE_IGNORE_NEW_LINES) ?: []) : []), fn($t) => $t > $ahora - 60));
    if (count($marcas) >= 10) {
        errorJson($en ? 'Too many messages. Wait a minute.' : 'Demasiados mensajes. Espera un minuto.', 429, ['codigo' => 'limite']);
    }
    $marcas[] = $ahora;
    @file_put_contents($f, implode("\n", $marcas));
}

/* ---- Contexto real ---- */
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
$ctx = ['hoy' => $hoy, 'zona_horaria' => 'America/Santo_Domingo'];
$clave3 = [];
try {
    $db = pdo();

    // 1) Sensor AR-001: última lectura con hora
    $pr = $db->query("select * from public.prototipos where codigo = 'AR-001' limit 1")->fetch();
    if ($pr) {
        $s = SensorEstado::deProto($db, $pr);
        $u = $s['ultima'] ?? null;
        $ctx['sensor_AR-001'] = $u ? [
            'fuente' => 'Prototipo AquaViva AR-001 (ultrasonido + DHT)',
            'hora_lectura_utc' => $u['ts'], 'hace_minutos' => $u['edad_min'],
            'humedad_relativa_aire_pct' => $u['humedad_rel'], 'temperatura_aire_c' => $u['temperatura_c'],
            'distancia_al_agua_cm' => $u['distancia_cm'], 'nivel_de_agua_cm' => $u['nivel_agua_cm'],
            'estado' => $s['estado'], 'calibracion' => $s['calibracion']['modo'] ?? null, 'umbral_desborde_cm' => $s['umbral_desborde_cm'],
            'nota' => 'El sensor mide humedad relativa del aire y nivel de agua; NO mide humedad del suelo.',
        ] : ['nota' => 'Sin lecturas guardadas.'];
        if ($u) {
            $clave3[] = ($en ? 'Sensor AR-001: air humidity ' : 'Sensor AR-001: humedad del aire ') . ($u['humedad_rel'] ?? '—') . ' % (' . $u['ts'] . ' UTC)';
        }
    }

    // 2) Último dato de cada fuente NASA/NOAA con fecha
    $fuentes = [];
    foreach ($db->query("select distinct on (r.slug, d.producto, d.variable) r.slug as region, d.producto, d.variable, d.valor, d.fecha_dato
                           from public.datos_nasa d left join public.regiones r on r.id = d.region_id
                          where d.region_id is not null and r.slug in ('mao','valverde')
                          order by r.slug, d.producto, d.variable, d.fecha_dato desc")->fetchAll() as $x) {
        $fuentes[] = ['region' => $x['region'], 'fuente' => 'NASA ' . $x['producto'], 'variable' => $x['variable'], 'valor' => (float)$x['valor'], 'fecha_dato' => $x['fecha_dato']];
    }
    foreach ($db->query("select distinct on (d.producto) d.producto, d.fecha_dato from public.datos_nasa d where d.parcela_id is not null order by d.producto, d.fecha_dato desc")->fetchAll() as $x) {
        $fuentes[] = ['fuente' => 'NASA ' . $x['producto'] . ' (por parcela)', 'ultima_fecha_dato' => $x['fecha_dato']];
    }
    $ctx['fuentes_nasa'] = $fuentes;
    foreach (['mao', 'valverde'] as $reg) {
        $l = Repositorio::lluviaImerg($reg, $hoy);
        if ($l) {
            $ctx['lluvia_imerg_' . $reg] = ['fuente' => 'NASA GPM IMERG Late', 'region' => $reg, 'lluvia_7_dias_mm' => $l['lluvia_7d'], 'lluvia_30_dias_mm' => $l['lluvia_30d'], 'fecha_dato_mas_reciente' => $l['fecha_dato']];
            if ($reg === 'mao') {
                $clave3[] = ($en ? 'Rain Mao 7 d: ' : 'Lluvia Mao 7 d: ') . $l['lluvia_7d'] . ' mm (IMERG, ' . $l['fecha_dato'] . ')';
            }
        }
    }
    try {
        require_once AV_RAIZ . '/backend/services/GfsService.php';
        require_once AV_RAIZ . '/backend/services/NasaService.php';
        $g = GfsService::consultar(resolverRegion('mao'));
        $ctx['pronostico_noaa_mao'] = json_decode(mb_substr(json_encode(['fuente' => 'NOAA GFS/GEFS vía Open-Meteo', 'datos' => $g], JSON_UNESCAPED_UNICODE), 0, 3000), true)
            ?? 'disponible, sin detalle';
    } catch (Throwable $e) {
        $ctx['pronostico_noaa_mao'] = null;
    }

    // 3) Parcelas: estado, recomendación, probabilidad de inundación (api/probabilidad, con su caché)
    $prob = [];
    try {
        $esquema = !empty($_SERVER['HTTP_X_FORWARDED_PROTO']) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
        $ch = curl_init($esquema . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . AV_BASE . '/api/probabilidad?lang=' . $idioma);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5]);
        $pj = json_decode((string)curl_exec($ch), true);
        foreach ($pj['parcelas'] ?? [] as $o) {
            $prob[(int)$o['id']] = isset($o['prob']['pct']) ? ['porcentaje' => $o['prob']['pct'], 'nivel' => $o['prob']['banda_texto'] ?? null, 'fuente' => 'AquaViva (radar NASA DSWx-S1 + lluvia + sensor)', 'calculado_en' => $pj['generado_en'] ?? null] : null;
        }
    } catch (Throwable $e) {
    }
    $parcelas = [];
    foreach (Repositorio::resumenes($idioma, $hoy) as $p) {
        $parcelas[] = ['id' => $p['id'], 'nombre' => $p['nombre'], 'region' => $p['region_nombre'], 'sector' => $p['sector_nombre'], 'cultivo_actual' => $p['cultivo_actual'],
            'estado_hidrico' => $p['estado'], 'indice' => $p['indice'], 'confianza' => $p['confianza'],
            'recomendacion_cultivo' => $p['cultivo_sugerido_nombre'], 'accion' => $p['accion'], 'razon_principal' => $p['razon_principal'],
            'restriccion' => $p['restriccion']['etiqueta'] ?? null,
            'probabilidad_inundacion_7d' => $prob[(int)$p['id']] ?? null, 'calculado_en' => $p['calculado_en'],
            'es_ejemplo' => (bool)$p['es_demo']];
    }
    $ctx['parcelas'] = $parcelas;
    $ctx['parcela_que_el_usuario_ve'] = $parcelaVista;

    // 4) Reportes de agricultores (30 días) por zona
    $rep = $db->query("select coalesce(s.nombre,'sin sector') as zona, r.estado, count(*) as n, max(r.fecha) as ultimo
                         from public.reportes_campo r left join public.sectores s on s.id = r.sector_id
                        where not r.oculto and r.fecha >= current_date - 30 group by 1,2 order by 1,2")->fetchAll();
    $ctx['reportes_agricultores_30d'] = ['nota' => 'Reportes de agricultores, no verificados', 'por_zona_y_estado' => $rep];
} catch (Throwable $e) {
    error_log('[AquaViva] gota contexto: ' . get_class($e) . ' ' . $e->getMessage());
    $ctx['error_contexto'] = 'Parte de los datos no está disponible.';
}

if ($verCtx) {
    responderJson(['ok' => true, 'contexto' => $ctx]);
}

/* ---- Respaldo sin IA ---- */
$respaldo = function () use ($en, $clave3): array {
    $t = $en ? 'Gota is not available right now.' : 'Gota no está disponible ahora.';
    return ['ok' => true, 'fuente' => 'respaldo', 'respuesta' => $t . ($clave3 ? "\n• " . implode("\n• ", array_slice($clave3, 0, 3)) : '')];
};

/* ---- Caché de respuestas iguales (5 min) ---- */
$huella = md5(json_encode([$mensaje, $idioma, $parcelaVista, intdiv(time(), 300), $ctx['sensor_AR-001']['hace_minutos'] ?? null], JSON_UNESCAPED_UNICODE));
$cf = sys_get_temp_dir() . '/av_gota_' . $huella . '.json';
if (is_file($cf) && ($c = json_decode((string)file_get_contents($cf), true))) {
    responderJson($c + ['cache' => true]);
}

$clave = env('GEMINI_API_KEY');
if (!$clave) {
    responderJson($respaldo());
}
$sistema = $en
    ? "You are Gota, the AquaViva assistant. Answer ONLY with the data in the context, citing value, source and date. If it is not there, say 'I do not have that data'. Do not invent. Never recommend entering water; you are not an official warning. Reply in English, in 1-4 short sentences."
    : "Eres Gota, asistente de AquaViva. Responde SOLO con los datos del contexto, citando valor, fuente y fecha. Si no está, di 'No tengo ese dato'. No inventes. Nunca recomiendes entrar al agua; no eres un aviso oficial. Responde en español, en 1 a 4 frases cortas.";
$cuerpoG = [
    'systemInstruction' => ['parts' => [['text' => $sistema . "\nHoy: {$hoy}. «parcela 1» es la parcela con id 1 (Parcela de ejemplo 1); «Mao» es la región Mao."]]],
    'contents' => [['role' => 'user', 'parts' => [['text' => "CONTEXTO:\n" . json_encode($ctx, JSON_UNESCAPED_UNICODE) . "\n\nPREGUNTA: " . $mensaje]]]],
    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 700],
];
$modelos = array_values(array_unique(array_filter([trim((string)env('GEMINI_MODEL', '')) ?: 'gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-3.5-flash-lite'])));
$t0 = microtime(true);
foreach ($modelos as $i => $modelo) {
    $resta = (int)floor(40 - (microtime(true) - $t0));
    if ($resta < 5 || !preg_match('/^[a-z0-9.\-]+$/', $modelo)) {
        break;
    }
    $c = $cuerpoG;
    if (!str_contains($modelo, '-lite')) {
        $c['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
    }
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$modelo}:generateContent");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => $i === 0 ? min(12, $resta) : min(18, $resta),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $clave], CURLOPT_POSTFIELDS => json_encode($c, JSON_UNESCAPED_UNICODE)]);
    $res = curl_exec($ch);
    if ($res === false || (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
        continue;
    }
    $txt = '';
    foreach (json_decode((string)$res, true)['candidates'][0]['content']['parts'] ?? [] as $p) {
        if (isset($p['text']) && empty($p['thought'])) {
            $txt .= $p['text'];
        }
    }
    $txt = trim($txt);
    if ($txt === '') {
        continue;
    }
    // Regla fija: nunca recomendar entrar al agua
    if (preg_match('/\b(entr(ar|e|en)|cruz(ar|e|en)|enter|cross|wade)\b.{0,40}\b(canal|r[ií]o|agua|inundad|river|water|flood)/iu', $txt) && !preg_match('/\b(no|nunca|evit|never|do not|avoid)/iu', $txt)) {
        $txt .= $en ? "\nDo not enter canals, rivers or flooded land. I am not an official warning." : "\nNo entres en canales, ríos ni terrenos inundados. No soy un aviso oficial.";
    }
    $sal = ['ok' => true, 'fuente' => 'ia', 'modelo' => $modelo, 'respuesta' => mb_substr($txt, 0, 1200)];
    @file_put_contents($cf, json_encode($sal, JSON_UNESCAPED_UNICODE));
    responderJson($sal);
}
responderJson($respaldo());
