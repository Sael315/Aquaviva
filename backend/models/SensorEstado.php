<?php
/**
 * Estado del sensor de un prototipo, igual en la ficha, el panel y la vista de prototipos.
 *
 * Estados (en orden de prioridad):
 *   sin_conexion           — más de MINUTOS_SIN_CONEXION (5) sin lecturas. Si su última lectura válida tiene < 2 h,
 *                            el motor aún la usa: se avisa con en_calculo = true.
 *   calibracion_pendiente  — llegan lecturas, pero la ubicación/altura/umbral no están verificados.
 *   sin_eco                — llegan lecturas, pero la última no tiene distancia (999 o fuera de 2–400 cm).
 *   usado                  — calibrado, última lectura con distancia y de menos de 2 h: entra en el cálculo.
 * Regla del motor (Repositorio::sensor): prototipo verificado y su ÚLTIMA lectura con nivel y de menos de 2 h.
 */
declare(strict_types=1);

final class SensorEstado
{
    public const HORAS_VALIDEZ = 2;

    /** Estado de un prototipo a partir de su fila (id, codigo, ubicacion_verificada, umbral_desborde_cm). */
    public static function deProto(PDO $db, array $proto): array
    {
        $st = $db->prepare('select ts, distancia_cm, nivel_agua_cm, temperatura_c, humedad_rel, fuente,
                                   extract(epoch from now() - ts)::float as edad_s
                              from public.lecturas where prototipo_id = :i order by ts desc limit 1');
        $st->execute([':i' => $proto['id']]);
        $u = $st->fetch() ?: null;

        $minSin = (int)env('MINUTOS_SIN_CONEXION', '5');
        $verif = (bool)$proto['ubicacion_verificada'];
        $conectado = $u !== null && (float)$u['edad_s'] <= $minSin * 60;
        $conNivel = $u !== null && $u['nivel_agua_cm'] !== null;
        $reciente = $u !== null && (float)$u['edad_s'] <= self::HORAS_VALIDEZ * 3600;
        $enCalculo = $verif && $conNivel && $reciente;

        if (!$conectado) {
            $estado = 'sin_conexion';
        } elseif (!$verif) {
            $estado = 'calibracion_pendiente';
        } elseif (!$conNivel) {
            $estado = 'sin_eco';
        } else {
            $estado = 'usado';
        }
        $pesos = RotacionService::config('reglas')['pesos'];
        return [
            'codigo' => $proto['codigo'],
            'estado' => $estado,
            'en_calculo' => $enCalculo,
            'peso_pct' => (int)round(100 * (float)$pesos['sensor']),
            'umbral_desborde_cm' => $verif ? (float)$proto['umbral_desborde_cm'] : null,
            'ultima' => $u ? [
                'ts' => $u['ts'],
                'edad_min' => (int)floor((float)$u['edad_s'] / 60),
                'distancia_cm' => $u['distancia_cm'] !== null ? (float)$u['distancia_cm'] : null,
                // Sin calibrar, el nivel sale de valores de ejemplo: no se muestra
                'nivel_agua_cm' => ($verif && $u['nivel_agua_cm'] !== null) ? (float)$u['nivel_agua_cm'] : null,
                'temperatura_c' => $u['temperatura_c'] !== null ? (float)$u['temperatura_c'] : null,
                'humedad_rel' => $u['humedad_rel'] !== null ? (float)$u['humedad_rel'] : null,
                'fuente' => $u['fuente'],
            ] : null,
        ];
    }

    /** Lecturas de las últimas 24 h agrupadas cada 15 min (media de distancia y nivel; cuántas sin eco). */
    public static function serie24h(PDO $db, array $proto): array
    {
        $st = $db->prepare("select date_bin('15 minutes', ts, timestamptz '2000-01-01') as t,
                                   round(avg(distancia_cm), 1) as distancia, round(avg(nivel_agua_cm), 1) as nivel,
                                   count(*) filter (where distancia_cm is null) as sin_eco, count(*) as n
                              from public.lecturas
                             where prototipo_id = :i and ts > now() - interval '24 hours'
                             group by 1 order by 1");
        $st->execute([':i' => $proto['id']]);
        $verif = (bool)$proto['ubicacion_verificada'];
        return array_map(fn($f) => [
            't' => $f['t'],
            'distancia_cm' => $f['distancia'] !== null ? (float)$f['distancia'] : null,
            'nivel_agua_cm' => ($verif && $f['nivel'] !== null) ? (float)$f['nivel'] : null,
            'sin_eco' => (int)$f['sin_eco'],
            'n' => (int)$f['n'],
        ], $st->fetchAll());
    }

    /** Estado + serie del prototipo de una parcela, o null si la parcela no tiene prototipo activo. */
    public static function deParcela(int $parcelaId, bool $conSerie = true): ?array
    {
        $db = pdo();
        $st = $db->prepare('select id, codigo, ubicacion_verificada, umbral_desborde_cm from public.prototipos
                             where parcela_id = :p and activo order by codigo limit 1');
        $st->execute([':p' => $parcelaId]);
        $proto = $st->fetch();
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
