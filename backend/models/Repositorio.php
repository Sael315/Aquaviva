<?php
/**
 * Repositorio de lectura (PDO). Solo SELECT con parámetros: los endpoints públicos no escriben.
 * Arma la entrada del motor según docs/CONTRATO_MOTOR.md §3.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/services/NasaService.php';
require_once AV_RAIZ . '/backend/services/GfsService.php';

final class Repositorio
{
    public static function parcelas(): array
    {
        return pdo()->query(
            'select p.id, p.nombre, p.cultivo_actual, p.area_ha, p.es_demo, p.geojson, s.slug as sector, r.slug as region
               from public.parcelas p join public.sectores s on s.id = p.sector_id join public.regiones r on r.id = s.region_id
              order by p.id'
        )->fetchAll();
    }

    public static function parcela(int $id): ?array
    {
        $st = pdo()->prepare(
            'select p.*, s.slug as sector, s.nombre as sector_nombre, r.slug as region, r.nombre as region_nombre
               from public.parcelas p join public.sectores s on s.id = p.sector_id join public.regiones r on r.id = s.region_id
              where p.id = :id'
        );
        $st->execute([':id' => $id]);
        $f = $st->fetch();
        if (!$f) {
            return null;
        }
        foreach (['geojson', 'rotacion_actual'] as $c) {
            $f[$c] = is_string($f[$c]) ? json_decode($f[$c], true) : $f[$c];
        }
        $f['prioridades'] = self::arregloPg($f['prioridades'] ?? '{}');
        $f['tiene_riego'] = (bool)$f['tiene_riego'];
        $f['es_demo'] = (bool)$f['es_demo'];
        $f['area_ha'] = $f['area_ha'] !== null ? (float)$f['area_ha'] : null;
        $f['ciclos_mismo_cultivo'] = (int)$f['ciclos_mismo_cultivo'];
        return $f;
    }

    /** Serie de un producto por parcela: [fecha => [variable => valor, 'granulo' => …]] en orden ascendente. */
    public static function serieNasa(int $parcelaId, string $producto): array
    {
        $st = pdo()->prepare(
            'select fecha_dato, variable, valor, granulo_origen from public.datos_nasa
              where parcela_id = :p and producto = :prod order by fecha_dato'
        );
        $st->execute([':p' => $parcelaId, ':prod' => $producto]);
        $serie = [];
        foreach ($st->fetchAll() as $f) {
            $serie[$f['fecha_dato']][$f['variable']] = $f['valor'] !== null ? (float)$f['valor'] : null;
            $serie[$f['fecha_dato']]['granulo'] = $f['granulo_origen'];
        }
        return $serie;
    }

    public static function sensor(int $parcelaId): ?array
    {
        $st = pdo()->prepare(
            'select v.codigo, v.nivel_agua_cm, v.umbral_desborde_cm, v.ts, v.fuente, p.ubicacion_verificada, p.activo
               from public.v_ultima_lectura v join public.prototipos p on p.id = v.prototipo_id
              where v.parcela_id = :p order by v.ts desc limit 1'
        );
        $st->execute([':p' => $parcelaId]);
        $f = $st->fetch();
        if (!$f) {
            return null;
        }
        return ['codigo' => $f['codigo'], 'nivel_agua_cm' => (float)$f['nivel_agua_cm'], 'umbral_desborde_cm' => (float)$f['umbral_desborde_cm'],
                'ts' => $f['ts'], 'fuente' => $f['fuente'], 'ubicacion_verificada' => (bool)$f['ubicacion_verificada']];
    }

    public static function restriccion(int $parcelaId): ?array
    {
        $st = pdo()->prepare('select nivel, confianza, razones from public.zonas_restriccion where parcela_id = :p order by calculado_en desc limit 1');
        $st->execute([':p' => $parcelaId]);
        $f = $st->fetch();
        return $f ? ['nivel' => $f['nivel'], 'confianza' => $f['confianza'], 'razones' => json_decode((string)$f['razones'], true)] : null;
    }

    /** Entrada completa del motor (contrato §3). Cualquier bloque puede quedar en null. */
    public static function entradaMotor(array $p, string $hoy): array
    {
        $dswx = [];
        foreach (self::serieNasa((int)$p['id'], 'DSWX_S1') as $fecha => $v) {
            if (isset($v['pct_agua'])) {
                $dswx[] = ['fecha' => $fecha, 'pct_agua' => $v['pct_agua'], 'validos' => (int)($v['pixeles_validos'] ?? 0), 'granulo' => $v['granulo']];
            }
        }
        $dem = self::serieNasa((int)$p['id'], 'NASADEM');
        $nasadem = null;
        if ($dem) {
            $fecha = array_key_first($dem);
            $nasadem = ['elevacion_media_m' => $dem[$fecha]['elevacion_media_m'] ?? null, 'percentil_altura_3km' => $dem[$fecha]['percentil_altura_3km'] ?? null,
                        'pendiente_media_pct' => $dem[$fecha]['pendiente_media_pct'] ?? null, 'fecha_dato' => $fecha];
        }

        $region = resolverRegion((string)$p['region']);
        $power = $lluvia = $pronostico = null;
        $g = [];
        if ($region) {
            $n = NasaService::consultar($region);
            $d = $n['datos'] ?? [];
            $dv = $n['derivados'] ?? [];
            if (isset($d['GWETROOT']['valor'])) {
                $power = ['gwetroot' => $d['GWETROOT']['valor'], 'gwetroot_fecha' => $d['GWETROOT']['fecha_dato'] ?? null,
                          'gwetroot_anomalia' => $dv['gwetroot_anomalia']['valor'] ?? null,
                          't2m_max' => $d['T2M_MAX']['valor'] ?? null, 'evland' => $d['EVLAND']['valor'] ?? null];
            }
            // IMERG cuando esté autorizado GES DISC; mientras tanto POWER, rotulado como POWER.
            if (isset($dv['lluvia_7d']['valor'])) {
                $lluvia = ['fuente' => 'POWER', 'lluvia_7d' => $dv['lluvia_7d']['valor'], 'lluvia_30d' => $dv['lluvia_30d']['valor'] ?? null,
                           'normal_7d' => null, 'normal_30d' => null, 'fecha_dato' => $dv['lluvia_7d']['fecha_dato'] ?? null];
            }
            $g = GfsService::consultar($region);
            if (!empty($g['resumen_7d'])) {
                $r = $g['regla_ventana_siembra'] ?? [];
                $vent = $r['ventanas'] ?? [];
                $pronostico = ['lluvia_7d' => $g['resumen_7d']['lluvia_total_mm'] ?? null, 'prob_max_7d' => $g['resumen_7d']['prob_maxima_pct'] ?? null,
                               'regla_esperar' => (bool)($r['cumplida'] ?? false),
                               'max_3d_mm' => $vent ? max(array_map(fn($w) => (float)($w['lluvia_gfs_3d_mm'] ?? 0), $vent)) : null,
                               'pct_miembros_gt50' => $vent ? max(array_map(fn($w) => (float)($w['miembros_gt50mm_pct'] ?? 0), $vent)) : null,
                               'fecha_corrida' => $g['corrida'] ?? null];
            }
        }

        // Pronóstico de 16 días agrupado en 2 semanas (para las 2 primeras semanas del calendario).
        $pron16 = null;
        if (!empty($g['dias'])) {
            $sem = [];
            foreach (array_slice($g['dias'], 0, 14) as $i => $dia) {
                $k = intdiv($i, 7);
                $sem[$k]['mm'] = ($sem[$k]['mm'] ?? 0) + (float)($dia['lluvia_mm'] ?? 0);
                $sem[$k]['prob'] = max($sem[$k]['prob'] ?? 0, (float)($dia['prob_lluvia_pct'] ?? 0));
            }
            $pron16 = ['semanas' => array_values($sem), 'regla_esperar' => (bool)($pronostico['regla_esperar'] ?? false)];
        }

        return [
            'hoy' => $hoy,
            'climatologia' => self::climatologia((string)$p['region']),
            'pronostico16d' => $pron16,
            'parcela' => [
                'id' => (int)$p['id'], 'nombre' => $p['nombre'], 'cultivo_actual' => $p['cultivo_actual'], 'cultivo_anterior' => $p['cultivo_anterior'],
                'ciclos_mismo_cultivo' => $p['ciclos_mismo_cultivo'], 'fecha_siembra' => $p['fecha_siembra'], 'tipo_suelo' => $p['tipo_suelo'],
                'prioridad' => $p['prioridad'], 'prioridades' => $p['prioridades'], 'tiene_riego' => $p['tiene_riego'],
                'maquinaria' => $p['maquinaria'], 'mercado_preferido' => $p['mercado_preferido'],
                'rotacion_actual' => $p['rotacion_actual'], 'area_ha' => $p['area_ha'], 'es_demo' => $p['es_demo'],
            ],
            'dswx' => $dswx ?: null,
            'nasadem' => $nasadem,
            'power' => $power,
            'lluvia' => $lluvia,
            'pronostico' => $pronostico,
            'sensor' => self::sensor((int)$p['id']),
            'restriccion' => self::restriccion((int)$p['id']),
        ];
    }

    /** Climatología semanal de una región, con la misma forma que backend/tests/fixtures/climatologia.json. */
    public static function climatologia(string $regionSlug): ?array
    {
        $st = pdo()->prepare(
            'select semana_del_anio, lluvia_p50, lluvia_p90, gwet_medio, t2m_max, fuente, periodo
               from public.climatologia c join public.regiones r on r.id = c.region_id
              where r.slug = :s order by semana_del_anio'
        );
        $st->execute([':s' => $regionSlug]);
        $filas = $st->fetchAll();
        if (!$filas) {
            return null;
        }
        $num = fn($v) => $v === null ? null : (float)$v;
        return [
            'fuente' => $filas[0]['fuente'],
            'periodo' => $filas[0]['periodo'],
            'semanas' => array_map(fn($f) => ['semana' => (int)$f['semana_del_anio'], 'lluvia_p50' => $num($f['lluvia_p50']),
                'lluvia_p90' => $num($f['lluvia_p90']), 'gwet_medio' => $num($f['gwet_medio']), 't2m_max' => $num($f['t2m_max'])], $filas),
        ];
    }

    private static function arregloPg(string $s): array
    {
        $s = trim($s, '{}');
        return $s === '' ? [] : array_map(fn($x) => trim($x, '"'), explode(',', $s));
    }
}
