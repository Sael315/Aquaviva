<?php
/**
 * Sensor de un prototipo: calibración, valores que usa el motor y estado para la interfaz (ficha, panel, prototipos).
 *
 * Calibración (decisión del equipo, 2026-11-15):
 *   - real:        calibracion_tipo = 'real' (ubicacion_verificada = true) → altura y umbral medidos en el sitio.
 *   - maqueta:     calibracion_tipo = 'maqueta' → altura y umbral puestos por el equipo en la maqueta de prueba; el motor la
 *                  trata como la provisional (no sube la confianza ni las zonas de restricción).
 *   Se cambia desde la app (Prototipos o el mapa, equipo con sesión) o con database/calibrar_prototipo.php.
 *   - provisional: «Calibración provisional automática»: altura = distancia máxima válida de las últimas 24 h;
 *                  umbral = la mitad de esa altura. Se recalcula sola con cada lectura nueva.
 *   - sin_datos:   no hay ninguna distancia válida en 24 h → no se puede calibrar.
 * Nivel de agua = altura − distancia. Sin eco (999, distancia vacía) = nivel 0.
 * Valor usado por el motor: MEDIANA de las últimas 5 lecturas (≤ 2 h), para que una lectura sin eco suelta no haga
 * saltar el índice. Velocidad de subida: mediana de la distancia ahora frente a hace ~30 min (solo lecturas con eco).
 * Temperatura y humedad del aire: mediana de las últimas 5 lecturas.
 *
 * Estados: usado · calibracion_pendiente (sin_datos) · sin_conexion (> MINUTOS_SIN_CONEXION sin lecturas).
 */
declare(strict_types=1);

final class SensorEstado
{
    public const HORAS_VALIDEZ = 2;

    private static function cfg(): array
    {
        return RotacionService::config('reglas')['sensor_prototipo'];
    }

    private static function mediana(array $v): ?float
    {
        $v = array_values(array_filter($v, static fn($x) => $x !== null));
        if (!$v) {
            return null;
        }
        sort($v);
        $n = count($v);
        return $n % 2 ? (float) $v[intdiv($n, 2)] : ((float) $v[$n / 2 - 1] + (float) $v[$n / 2]) / 2;
    }

    /** Calibración vigente del prototipo (fila con id, ubicacion_verificada, altura_montaje_cm, umbral_desborde_cm). */
    public static function calibracion(PDO $db, array $proto): array
    {
        $tipo = (string) ($proto['calibracion_tipo'] ?? (!empty($proto['ubicacion_verificada']) ? 'real' : 'provisional'));
        if ($tipo === 'real' || $tipo === 'maqueta') {
            return ['modo' => $tipo, 'altura_cm' => (float) $proto['altura_montaje_cm'], 'umbral_cm' => (float) $proto['umbral_desborde_cm']];
        }
        $st = $db->prepare("select max(distancia_cm) as maximo, count(distancia_cm) as n from public.lecturas
                             where prototipo_id = :i and ts > now() - make_interval(hours => :h)");
        $st->execute([':i' => $proto['id'], ':h' => 24]);
        $f = $st->fetch();
        // Sin distancias válidas en 24 h (p. ej. solo lecturas sin eco): se mantiene la provisional con la máxima de 30 días
        if (!$f || $f['maximo'] === null) {
            $st->execute([':i' => $proto['id'], ':h' => 24 * 30]);
            $f = $st->fetch();
        }
        if (!$f || $f['maximo'] === null) {
            return ['modo' => 'sin_datos', 'altura_cm' => null, 'umbral_cm' => null, 'lecturas_24h' => 0];
        }
        $alt = (float) $f['maximo'];
        return ['modo' => 'provisional', 'altura_cm' => $alt, 'umbral_cm' => round($alt / 2, 1), 'lecturas_24h' => (int) $f['n']];
    }

    /** Nivel de agua de una lectura con la calibración dada (sin eco = 0). */
    public static function nivel(?float $distancia, array $cal): ?float
    {
        if ($cal['altura_cm'] === null) {
            return null;
        }
        return $distancia === null ? 0.0 : max(0.0, round($cal['altura_cm'] - $distancia, 1));
    }

    /**
     * Valores que usa el motor: nivel (mediana de las últimas N), umbral, subida (cm/h), aire y las lecturas usadas.
     * Devuelve null si no hay calibración posible o la última lectura tiene más de 2 h.
     */
    public static function valores(PDO $db, array $proto, ?array $cal = null): ?array
    {
        $cal ??= self::calibracion($db, $proto);
        $C = self::cfg();
        $st = $db->prepare("select ts, distancia_cm, temperatura_c, humedad_rel, fuente,
                                   extract(epoch from now() - ts)::float as edad_s
                              from public.lecturas where prototipo_id = :i and ts > now() - make_interval(hours => :h)
                             order by ts desc limit :n");
        $st->bindValue(':i', $proto['id'], PDO::PARAM_INT);
        $st->bindValue(':h', self::HORAS_VALIDEZ, PDO::PARAM_INT);
        $st->bindValue(':n', (int) $C['mediana_n'], PDO::PARAM_INT);
        $st->execute();
        $ls = $st->fetchAll();
        if (!$ls || $cal['modo'] === 'sin_datos') {
            return null;
        }
        $usadas = array_map(fn($l) => [
            'ts' => $l['ts'],
            'distancia_cm' => $l['distancia_cm'] !== null ? (float) $l['distancia_cm'] : null,
            'nivel_agua_cm' => self::nivel($l['distancia_cm'] !== null ? (float) $l['distancia_cm'] : null, $cal),
            'temperatura_c' => $l['temperatura_c'] !== null ? (float) $l['temperatura_c'] : null,
            'humedad_rel' => $l['humedad_rel'] !== null ? (float) $l['humedad_rel'] : null,
            'fuente' => $l['fuente'],
        ], $ls);

        // Subida: mediana de la distancia (con eco) ahora vs. en la ventana de hace ~30 min
        $v = (int) $C['ventana_subida_min'];
        $sp = $db->prepare("select percentile_cont(0.5) within group (order by distancia_cm) as d, count(distancia_cm) as n
                              from public.lecturas where prototipo_id = :i and distancia_cm is not null
                               and ts between now() - make_interval(mins => :a) and now() - make_interval(mins => :b)");
        $sp->execute([':i' => $proto['id'], ':a' => $v + 5, ':b' => $v - 5]);
        $prev = $sp->fetch();
        $conEco = array_values(array_filter(array_column($usadas, 'distancia_cm'), fn($x) => $x !== null));
        $minL = (int) ($C['subida_min_lecturas'] ?? 3);
        $dAhora = count($conEco) >= $minL ? self::mediana($conEco) : null;
        $subida = ($prev && $prev['d'] !== null && (int) $prev['n'] >= $minL && $dAhora !== null)
            ? round(((float) $prev['d'] - $dAhora) * 60 / $v, 1) : null;

        return [
            'codigo' => $proto['codigo'],
            'nivel_agua_cm' => self::mediana(array_column($usadas, 'nivel_agua_cm')),
            'umbral_desborde_cm' => (float) $cal['umbral_cm'],
            'altura_cm' => (float) $cal['altura_cm'],
            'calibracion' => $cal['modo'],
            'ubicacion_verificada' => $cal['modo'] === 'real',
            'subida_cm_h' => $subida,
            'temperatura_c' => self::mediana(array_column($usadas, 'temperatura_c')),
            'humedad_rel' => self::mediana(array_column($usadas, 'humedad_rel')),
            'ts' => $usadas[0]['ts'],
            'fuente' => $usadas[0]['fuente'],
            'lecturas_usadas' => $usadas,
        ];
    }

    /** Estado para la interfaz (sin el aporte al índice, que lo añade api/recomendacion). */
    public static function deProto(PDO $db, array $proto): array
    {
        $cal = self::calibracion($db, $proto);
        $st = $db->prepare('select ts, distancia_cm, temperatura_c, humedad_rel, fuente, extract(epoch from now() - ts)::float as edad_s
                              from public.lecturas where prototipo_id = :i order by ts desc limit 1');
        $st->execute([':i' => $proto['id']]);
        $u = $st->fetch() ?: null;
        $val = $u ? self::valores($db, $proto, $cal) : null;

        $minSin = (int) env('MINUTOS_SIN_CONEXION', '5');
        $conectado = $u !== null && (float) $u['edad_s'] <= $minSin * 60;
        $estado = !$conectado ? 'sin_conexion' : ($cal['modo'] === 'sin_datos' ? 'calibracion_pendiente' : 'usado');
        $pesos = RotacionService::config('reglas')['pesos'];
        $C = self::cfg();
        return [
            'codigo' => $proto['codigo'],
            'estado' => $estado,
            'en_calculo' => $val !== null,
            'peso_pct' => (int) round(100 * (float) $pesos['sensor']),
            'calibracion' => $cal,
            'nivel_usado_cm' => $val['nivel_agua_cm'] ?? null,
            'subida_cm_h' => $val['subida_cm_h'] ?? null,
            'subida_rapida' => isset($val['subida_cm_h']) && $val['subida_cm_h'] !== null && $val['subida_cm_h'] >= (float) $C['subida_rapida_cm_h'],
            'umbral_desborde_cm' => $cal['umbral_cm'],
            'lecturas_usadas' => $val['lecturas_usadas'] ?? [],
            'ultima' => $u ? [
                'ts' => $u['ts'],
                'edad_min' => (int) floor((float) $u['edad_s'] / 60),
                'distancia_cm' => $u['distancia_cm'] !== null ? (float) $u['distancia_cm'] : null,
                'nivel_agua_cm' => self::nivel($u['distancia_cm'] !== null ? (float) $u['distancia_cm'] : null, $cal),
                'temperatura_c' => $u['temperatura_c'] !== null ? (float) $u['temperatura_c'] : null,
                'humedad_rel' => $u['humedad_rel'] !== null ? (float) $u['humedad_rel'] : null,
                'fuente' => $u['fuente'],
            ] : null,
        ];
    }

    /** Lecturas de las últimas 24 h cada 15 min: distancia media, nivel (con la calibración vigente; sin eco = 0) y cuántas sin eco. */
    public static function serie24h(PDO $db, array $proto): array
    {
        $cal = self::calibracion($db, $proto);
        $st = $db->prepare("select date_bin('15 minutes', ts, timestamptz '2000-01-01') as t,
                                   round(avg(distancia_cm), 1) as distancia,
                                   count(*) filter (where distancia_cm is null) as sin_eco, count(*) as n,
                                   array_agg(distancia_cm) as ds
                              from public.lecturas
                             where prototipo_id = :i and ts > now() - interval '24 hours'
                             group by 1 order by 1");
        $st->execute([':i' => $proto['id']]);
        return array_map(function ($f) use ($cal) {
            $ds = array_map(fn($x) => $x === 'NULL' || $x === '' ? null : (float) $x, explode(',', trim((string) $f['ds'], '{}')));
            $niveles = array_map(fn($d) => self::nivel($d, $cal), $ds);
            return [
                't' => $f['t'],
                'distancia_cm' => $f['distancia'] !== null ? (float) $f['distancia'] : null,
                'nivel_agua_cm' => self::mediana($niveles),
                'sin_eco' => (int) $f['sin_eco'],
                'n' => (int) $f['n'],
            ];
        }, $st->fetchAll());
    }

    /** Prototipo activo de la parcela (fila completa) o null. */
    public static function protoDeParcela(PDO $db, int $parcelaId): ?array
    {
        $st = $db->prepare('select id, codigo, ubicacion_verificada, calibracion_tipo, altura_montaje_cm, umbral_desborde_cm from public.prototipos
                             where parcela_id = :p and activo order by codigo limit 1');
        $st->execute([':p' => $parcelaId]);
        return $st->fetch() ?: null;
    }

    /** Estado + serie del prototipo de una parcela, o null si no tiene prototipo activo. */
    public static function deParcela(int $parcelaId, bool $conSerie = true): ?array
    {
        $db = pdo();
        $proto = self::protoDeParcela($db, $parcelaId);
        if (!$proto) {
            return null;
        }
        $e = self::deProto($db, $proto);
        if ($conSerie) {
            $e['serie_24h'] = self::serie24h($db, $proto);
        }
        return $e;
    }
}
