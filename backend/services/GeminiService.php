<?php
/**
 * GeminiService — Gemini como analista que REDACTA a partir de la salida del motor (PROMPT §8 y 7B.1).
 * - Llamada REST con cURL desde el servidor; la clave nunca llega al navegador.
 * - Salida estructurada (responseSchema). Caché en public.analisis_ia por parcela, idioma y hash de la entrada.
 * - Cadena de modelos: GEMINI_MODEL (o gemini-3.8-flash) → gemini-3.5-flash → gemini-3.5-flash-lite (503 saturado o 429 cuota).
 * - Reglas que la IA no puede romper: no contradice al motor (nivel de atención y cultivo vienen del motor),
 *   nunca recomienda entrar al agua, no es aviso oficial. Se aplican DESPUÉS de la respuesta.
 * - Sin clave, error o cuota agotada: respaldo de plantilla con los textos del motor. La app nunca se rompe por la IA.
 */
declare(strict_types=1);

final class GeminiService
{
    /** Sube al cambiar el texto del prompt (p. ej. el nombre «Gota»): invalida la caché y cada parcela se regenera al verla. */
    public const VERSION_PROMPT = 'gota-1';

    private const MODELO_RESPALDO = 'gemini-3.5-flash';
    private const MODELO_LIGERO = 'gemini-3.5-flash-lite';   // cuota gratuita aparte: último recurso antes de la plantilla
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /**
     * @param array  $analisis  salida de RotacionService::analizar (+ parcela)
     * @return array{fuente:string, modelo:?string, generado_en:string, cache:bool, analisis:array, error?:string}
     */
    public static function analizar(int $parcelaId, array $analisis, string $idioma, bool $permitirIa = true): array
    {
        $entrada = self::entrada($analisis, $idioma);
        $respaldo = self::plantilla($analisis, $idioma);
        if (!$permitirIa) {
            return ['fuente' => 'plantilla', 'modelo' => null, 'generado_en' => gmdate('c'), 'cache' => false, 'analisis' => $respaldo];
        }
        $hash = hash('sha256', json_encode(['prompt' => self::VERSION_PROMPT] + self::huella($entrada), JSON_UNESCAPED_UNICODE));

        $db = function_exists('pdoOpcional') ? pdoOpcional() : null;
        if ($db) {
            try {
                $st = $db->prepare('select salida, modelo, creado_en from public.analisis_ia where parcela_id = :p and idioma = :i and hash_entrada = :h limit 1');
                $st->execute([':p' => $parcelaId, ':i' => $idioma, ':h' => $hash]);
                if ($f = $st->fetch()) {
                    $sal = json_decode((string)$f['salida'], true);
                    if (is_array($sal)) {
                        return ['fuente' => 'ia', 'modelo' => $f['modelo'], 'generado_en' => (string)$f['creado_en'], 'cache' => true, 'analisis' => $sal];
                    }
                }
            } catch (Throwable $e) {
                error_log('[AquaViva] caché IA: ' . get_class($e));
            }
        }

        $clave = env('GEMINI_API_KEY');
        if (!$clave) {
            return ['fuente' => 'plantilla', 'modelo' => null, 'generado_en' => gmdate('c'), 'cache' => false, 'analisis' => $respaldo, 'error' => 'sin_clave'];
        }
        $modelos = array_values(array_unique(array_filter([trim((string)env('GEMINI_MODEL', '')) ?: 'gemini-3.8-flash', self::MODELO_RESPALDO, self::MODELO_LIGERO])));
        $error = 'desconocido';
        $t0 = microtime(true);
        foreach ($modelos as $i => $modelo) {
            // Presupuesto total < maxDuration de Vercel (60 s), contando el arranque y el motor.
            $resta = (int)floor(45 - (microtime(true) - $t0));
            if ($resta < 6) {
                break;
            }
            [$sal, $error] = self::llamar($clave, $modelo, $entrada, $idioma, $i === 0 ? min(10, $resta) : min(20, $resta));
            if ($sal !== null) {
                $sal = self::asegurar($sal, $analisis, $idioma);
                if ($db) {
                    try {
                        $db->prepare('insert into public.analisis_ia (parcela_id, idioma, hash_entrada, salida, modelo) values (:p, :i, :h, :s, :m)
                                      on conflict (parcela_id, idioma, hash_entrada) do nothing')
                           ->execute([':p' => $parcelaId, ':i' => $idioma, ':h' => $hash, ':s' => json_encode($sal, JSON_UNESCAPED_UNICODE), ':m' => $modelo]);
                    } catch (Throwable $e) {
                        error_log('[AquaViva] guardar IA: ' . get_class($e));
                    }
                }
                return ['fuente' => 'ia', 'modelo' => $modelo, 'generado_en' => gmdate('c'), 'cache' => false, 'analisis' => $sal];
            }
        }
        return ['fuente' => 'plantilla', 'modelo' => null, 'generado_en' => gmdate('c'), 'cache' => false, 'analisis' => $respaldo, 'error' => $error];
    }

    /**
     * Huella gruesa de la entrada para la caché: el sensor mueve el índice cada minuto y la ficha recarga cada 30 s;
     * el texto solo se regenera si cambia algo que lo haría distinto (índice en tramos de 10, estado, cultivo,
     * acciones del plan...). Sin cifras sueltas en las razones y sin los indicadores del sensor y del aire.
     */
    private static function huella(array $e): array
    {
        $sinCifras = fn($s) => is_string($s) ? preg_replace('/\d+([.,]\d+)?/u', '#', $s) : $s;
        $h = $e;
        if (isset($h['estado_hidrico']['indice']) && is_numeric($h['estado_hidrico']['indice'])) {
            $h['estado_hidrico']['indice'] = (int) round((float) $h['estado_hidrico']['indice'] / 10) * 10;
        }
        $h['estado_hidrico']['indicadores'] = array_values(array_filter(
            $h['estado_hidrico']['indicadores'] ?? [], fn($x) => !in_array($x['clave'] ?? '', ['sensor_nivel', 'aire'], true)));
        $h['recomendacion']['razones'] = array_map($sinCifras, $h['recomendacion']['razones'] ?? []);
        if (is_array($h['plan_preparacion_motor'] ?? null)) {
            $h['plan_preparacion_motor']['motivos'] = array_map($sinCifras, $h['plan_preparacion_motor']['motivos'] ?? []);
        }
        return $h;
    }

    /** Datos que ve Gemini: solo lo que la ficha muestra, sin marcas de tiempo de cálculo (para que el hash sea estable). */
    private static function entrada(array $a, string $idioma): array
    {
        $eh = $a['estado_hidrico'] ?? [];
        $r = $a['recomendacion'] ?? [];
        // El sensor cambia cada minuto: para no regenerar el texto (y gastar cuota) solo entra su nota
        // (p. ej. «supera el umbral»), no el valor ni la hora.
        $ind = array_map(fn($x) => array_intersect_key($x, array_flip(($x['clave'] ?? '') === 'sensor_nivel'
            ? ['clave', 'fuente', 'tipo', 'nota'] : ['clave', 'valor', 'fuente', 'fecha', 'tipo', 'nota'])), $eh['indicadores'] ?? []);
        $est = array_map(fn($e) => [
            'nombre' => $e['nombre'] ?? '', 'tipo' => $e['tipo'] ?? '',
            'secuencia' => array_map(fn($s) => $s['nombre'] ?? '', $e['secuencia'] ?? []),
            'por_que' => $e['por_que'] ?? '',
        ], array_slice($a['estrategias'] ?? [], 0, 4));
        $cal = [];
        foreach (($a['calendario']['cultivos'] ?? []) as $slug => $c) {
            if ($slug === ($r['cultivo_sugerido'] ?? null) || in_array($slug, $r['alternativas'] ?? [], true)) {
                $cal[] = ['cultivo' => $c['nombre'] ?? $slug, 'mejor_semana' => $c['mejor_fecha']['semana_siembra'] ?? null,
                    'nivel' => $c['mejor_fecha']['nivel'] ?? null, 'semanas_buenas' => $c['semanas_buenas'] ?? null];
            }
        }
        $plan = $a['plan_preparacion'] ?? null;
        $pl = null;
        if (is_array($plan)) {
            $pl = ['nivel_atencion' => $plan['nivel_atencion'] ?? 'normal', 'motivos' => $plan['motivos'] ?? []];
            foreach (['antes', 'durante', 'despues'] as $m) {
                $pl[$m] = array_map(fn($x) => ['accion' => $x['accion'] ?? '', 'por_que' => $x['por_que'] ?? ''], $plan[$m] ?? []);
            }
        }
        return [
            'idioma' => $idioma,
            'parcela' => ['nombre' => $a['parcela']['nombre'] ?? '', 'cultivo_actual' => $a['parcela']['cultivo_actual'] ?? null,
                'region' => $a['parcela']['region_nombre'] ?? null, 'es_ejemplo' => (bool)($a['parcela']['es_demo'] ?? true)],
            'estado_hidrico' => ['etiqueta' => $eh['etiqueta'] ?? null, 'indice' => $eh['indice'] ?? null, 'confianza' => $eh['confianza_etiqueta'] ?? null, 'indicadores' => $ind],
            'recomendacion' => ['cultivo' => $r['nombre_sugerido'] ?? null, 'accion' => $r['accion'] ?? null, 'ventana' => $r['ventana']['texto'] ?? null,
                'razones' => array_map(fn($x) => $x['texto'] ?? '', $r['razones'] ?? []), 'alternativas' => $r['alternativas'] ?? [], 'evitar' => $r['evitar'] ?? []],
            'restriccion' => isset($a['restriccion']) ? ['nivel' => $a['restriccion']['etiqueta'] ?? null, 'mensaje' => $a['restriccion']['mensaje'] ?? null] : null,
            'calidad_datos' => $a['calidad_datos']['avisos'] ?? [],
            'estrategias' => $est,
            'calendario' => $cal,
            'plan_preparacion_motor' => $pl,
        ];
    }

    private static function sistema(string $idioma): string
    {
        $len = $idioma === 'en' ? 'English' : 'español';
        return "Te llamas Gota, analista agrícola de AquaViva para agricultores de Mao y Valverde (República Dominicana). Explicas a agricultores; responde en {$len}, con frases cortas y lenguaje de agricultor.\n"
            . "Reglas obligatorias:\n"
            . "- Solo usas los datos del JSON de entrada. No inventas cifras, fechas, fuentes ni nombres.\n"
            . "- Si un dato falta, es viejo o tiene baja confianza, lo dices en advertencias_de_datos.\n"
            . "- No contradices la recomendación del motor de reglas (cultivo, acción, ventana, nivel de atención). Si ves un problema, lo pones en advertencias_de_datos.\n"
            . "- Nunca recomiendas entrar en canales, ríos ni terrenos inundados.\n"
            . "- No eres un servicio oficial de alertas; si hay peligro para personas, remites a INDOMET, COE y Defensa Civil.\n"
            . "- «prepararse» son acciones prudentes: revisar drenajes, proteger semillas e insumos, posponer la siembra, contactar al técnico.\n"
            . "- plan_preparacion: si plan_preparacion_motor es null, devuelve listas vacías. Si existe, ordena SUS acciones por prioridad y personalízalas a la parcela y al cultivo, explicando el porqué en la misma frase; no añadas acciones de riesgo.\n"
            . "- resumen: 2 frases. resumen_estrategias: 3 frases comparando las estrategias. mejor_ventana_siembra: 1 frase con el calendario.";
    }

    private static function esquema(): array
    {
        $lista = ['type' => 'ARRAY', 'items' => ['type' => 'STRING']];
        return [
            'type' => 'OBJECT',
            'properties' => [
                'resumen' => ['type' => 'STRING'],
                'recomendacion_explicada' => ['type' => 'STRING'],
                'prepararse' => $lista,
                'nivel_atencion' => ['type' => 'STRING', 'enum' => ['normal', 'atencion', 'prepararse']],
                'advertencias_de_datos' => $lista,
                'plan_preparacion' => ['type' => 'OBJECT', 'properties' => ['antes' => $lista, 'durante' => $lista, 'despues' => $lista], 'required' => ['antes', 'durante', 'despues']],
                'resumen_estrategias' => ['type' => 'STRING'],
                'mejor_ventana_siembra' => ['type' => 'STRING'],
                'idioma' => ['type' => 'STRING', 'enum' => ['es', 'en']],
            ],
            'required' => ['resumen', 'recomendacion_explicada', 'prepararse', 'nivel_atencion', 'advertencias_de_datos', 'plan_preparacion', 'resumen_estrategias', 'mejor_ventana_siembra', 'idioma'],
        ];
    }

    /** @return array{0:?array,1:string} [salida o null, código de error] */
    private static function llamar(string $clave, string $modelo, array $entrada, string $idioma, int $timeout): array
    {
        if (!preg_match('/^[a-z0-9.\-]+$/', $modelo)) {
            return [null, 'modelo_invalido'];
        }
        $cuerpo = [
            'systemInstruction' => ['parts' => [['text' => self::sistema($idioma)]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($entrada, JSON_UNESCAPED_UNICODE)]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => self::esquema(),
                'temperature' => 0.3,
                'maxOutputTokens' => 2048,
            ],
        ];
        // Sin razonamiento (más rápido). Los modelos -lite no aceptan thinkingBudget = 0 (responden 400).
        if (!str_contains($modelo, '-lite')) {
            $cuerpo['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }
        $ch = curl_init(sprintf(self::URL, $modelo));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $clave],
            CURLOPT_POSTFIELDS => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $res = curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($res === false) {
            return [null, 'red'];
        }
        if ($codigo !== 200) {
            return [null, 'http_' . $codigo];
        }
        $j = json_decode((string)$res, true);
        $txt = '';
        foreach ($j['candidates'][0]['content']['parts'] ?? [] as $p) {
            if (isset($p['text']) && empty($p['thought'])) {
                $txt .= $p['text'];
            }
        }
        $sal = json_decode($txt, true);
        if (!is_array($sal) || !isset($sal['resumen'], $sal['plan_preparacion'])) {
            return [null, 'formato'];
        }
        return [$sal, ''];
    }

    /** Reglas fijas aplicadas a la salida de la IA (no dependen de que el modelo obedezca). */
    private static function asegurar(array $s, array $a, string $idioma): array
    {
        $txt = fn($v) => is_string($v) ? trim(mb_substr($v, 0, 900)) : '';
        $lst = fn($v, $n = 8) => array_values(array_filter(array_map($txt, array_slice(is_array($v) ? $v : [], 0, $n))));
        $peligro = '/\b(entr(ar|e|en)|cruz(ar|e|en)|camin(ar|e|en)|enter|walk|cross|wade)\b.{0,40}\b(canal|canales|r[ií]o|r[ií]os|agua|inundad|crecida|river|water|flood)/iu';
        $neg = '/\b(no|nunca|evite?|never|do not|don\'t|avoid)\b/iu';
        $seguro = fn(array $l) => array_values(array_filter($l, fn($x) => !(preg_match($peligro, $x) && !preg_match($neg, $x))));

        $plan = $a['plan_preparacion'] ?? null;
        $out = [
            'resumen' => $txt($s['resumen'] ?? ''),
            'recomendacion_explicada' => $txt($s['recomendacion_explicada'] ?? ''),
            'prepararse' => $seguro($lst($s['prepararse'] ?? [])),
            // El nivel de atención lo decide el motor, nunca la IA.
            'nivel_atencion' => is_array($plan) ? ($plan['nivel_atencion'] ?? 'normal') : 'normal',
            'advertencias_de_datos' => $lst($s['advertencias_de_datos'] ?? [], 6),
            'resumen_estrategias' => $txt($s['resumen_estrategias'] ?? ''),
            'mejor_ventana_siembra' => $txt($s['mejor_ventana_siembra'] ?? ''),
            'idioma' => $idioma,
            'plan_preparacion' => null,
        ];
        if (is_array($plan)) {
            $pp = is_array($s['plan_preparacion'] ?? null) ? $s['plan_preparacion'] : [];
            $fijos = self::fijos($idioma);
            $out['plan_preparacion'] = [
                'antes' => $seguro($lst($pp['antes'] ?? [])),
                'durante' => array_merge([$fijos['no_entrar']], array_values(array_filter($seguro($lst($pp['durante'] ?? [])),
                    fn($x) => mb_stripos($x, mb_substr($fijos['no_entrar'], 0, 22)) !== 0))),
                'despues' => $seguro($lst($pp['despues'] ?? [])),
                'aviso' => $fijos['no_oficial'],
            ];
            // Si la IA dejó un momento vacío, se usa el del motor.
            foreach (['antes', 'despues'] as $m) {
                if (!$out['plan_preparacion'][$m]) {
                    $out['plan_preparacion'][$m] = array_map(fn($x) => $x['accion'] ?? '', $plan[$m] ?? []);
                }
            }
        }
        return $out;
    }

    private static function fijos(string $idioma): array
    {
        return $idioma === 'en'
            ? ['no_entrar' => 'Do not enter canals, rivers or flooded land.',
               'no_oficial' => 'This is not an official warning: follow INDOMET, COE and Civil Defense.']
            : ['no_entrar' => 'No entrar en canales, ríos ni terrenos inundados.',
               'no_oficial' => 'No es un aviso oficial: siga a INDOMET, el COE y la Defensa Civil.'];
    }

    /** Respaldo sin IA: los mismos campos, redactados con los textos del motor. */
    public static function plantilla(array $a, string $idioma): array
    {
        $en = $idioma === 'en';
        $r = $a['recomendacion'] ?? [];
        $eh = $a['estado_hidrico'] ?? [];
        $plan = $a['plan_preparacion'] ?? null;
        $cult = $r['nombre_sugerido'] ?? ($en ? 'insufficient information' : 'información insuficiente');
        $resumen = ($en ? "Suggested for the next cycle: {$cult}. " : "Sugerido para el próximo ciclo: {$cult}. ")
            . ($en ? 'Water status: ' : 'Estado del agua: ') . ($eh['etiqueta'] ?? '—') . ' (' . ($eh['confianza_etiqueta'] ?? '—') . ').';
        $fijos = self::fijos($idioma);
        $pl = null;
        if (is_array($plan)) {
            $pl = ['aviso' => $fijos['no_oficial']];
            foreach (['antes', 'durante', 'despues'] as $m) {
                $pl[$m] = array_map(fn($x) => trim(($x['accion'] ?? '') . ' ' . ($x['por_que'] ?? '')), $plan[$m] ?? []);
            }
            array_unshift($pl['durante'], $fijos['no_entrar']);
            $pl['durante'] = array_values(array_unique($pl['durante']));
        }
        return [
            'resumen' => $resumen,
            'recomendacion_explicada' => implode(' ', array_map(fn($x) => rtrim($x['texto'] ?? '', '.') . '.', array_slice($r['razones'] ?? [], 0, 3))),
            'prepararse' => [],
            'nivel_atencion' => is_array($plan) ? ($plan['nivel_atencion'] ?? 'normal') : 'normal',
            'advertencias_de_datos' => $a['calidad_datos']['avisos'] ?? [],
            'plan_preparacion' => $pl,
            'resumen_estrategias' => '',
            'mejor_ventana_siembra' => $r['ventana']['texto'] ?? '',
            'idioma' => $idioma,
        ];
    }
}
