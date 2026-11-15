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
        $f['meses_inundacion'] = array_map('intval', self::arregloPg((string)($f['meses_inundacion'] ?? '{}')));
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

    /**
     * Sensor del prototipo de la parcela para el motor: calibración real o provisional automática, nivel = mediana de
     * las últimas 5 lecturas (sin eco = 0), velocidad de subida y aire. null si no hay lecturas de < 2 h.
     */
    public static function sensor(int $parcelaId): ?array
    {
        require_once AV_RAIZ . '/backend/services/RotacionService.php';
        require_once AV_RAIZ . '/backend/models/SensorEstado.php';
        $db = pdo();
        $proto = SensorEstado::protoDeParcela($db, $parcelaId);
        return $proto ? SensorEstado::valores($db, $proto) : null;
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

        // Parcela nueva (sin datos propios todavía): datos precalculados de la zona (parcelas vecinas), rotulados
        $zona = null;
        if ((!$dswx || $nasadem === null) && !empty($p['geojson'])) {
            $zona = self::datosZona($p['geojson'], (int)$p['id']);
            if ($zona) {
                $zona['usa_dswx'] = !$dswx && $zona['dswx'];
                $zona['usa_nasadem'] = $nasadem === null && $zona['nasadem'];
                if ($zona['usa_dswx']) {
                    $dswx = $zona['dswx'];
                }
                if ($zona['usa_nasadem']) {
                    $nasadem = $zona['nasadem'];
                }
            }
        }

        $region = resolverRegion((string)$p['region']);
        $power = $lluvia = $pronostico = null;
        $g = [];
        static $memoRegion = [];
        if ($region) {
            $memoRegion[$region['slug']] ??= ['n' => NasaService::consultar($region), 'g' => GfsService::consultar($region),
                                              'c' => self::climatologia((string)$p['region'])];
            $n = $memoRegion[$region['slug']]['n'];
            $d = $n['datos'] ?? [];
            $dv = $n['derivados'] ?? [];
            if (isset($d['GWETROOT']['valor'])) {
                $power = ['gwetroot' => $d['GWETROOT']['valor'], 'gwetroot_fecha' => $d['GWETROOT']['fecha_dato'] ?? null,
                          'gwetroot_anomalia' => $dv['gwetroot_anomalia']['valor'] ?? null,
                          't2m_max' => $d['T2M_MAX']['valor'] ?? null, 'evland' => $d['EVLAND']['valor'] ?? null];
            }
            // Lluvia: NASA GPM IMERG Late diario (preprocesado en datos_nasa) como fuente principal;
            // NASA POWER solo de respaldo, rotulado como POWER.
            $lluvia = self::lluviaImerg((string)$p['region'], $hoy);
            if ($lluvia === null && isset($dv['lluvia_7d']['valor'])) {
                $lluvia = ['fuente' => 'POWER', 'lluvia_7d' => $dv['lluvia_7d']['valor'], 'lluvia_30d' => $dv['lluvia_30d']['valor'] ?? null,
                           'normal_7d' => null, 'normal_30d' => null, 'fecha_dato' => $dv['lluvia_7d']['fecha_dato'] ?? null];
            }
            $g = $memoRegion[$region['slug']]['g'];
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
            'climatologia' => $region ? $memoRegion[$region['slug']]['c'] : null,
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
            'sensor' => (int)$p['id'] > 0 ? self::sensor((int)$p['id']) : null,
            'datos_zona' => $zona ? ['parcelas' => $zona['parcelas'], 'km' => $zona['km'], 'dswx' => $zona['usa_dswx'], 'nasadem' => $zona['usa_nasadem']] : null,
            'restriccion' => (int)$p['id'] > 0 ? self::restriccion((int)$p['id']) : null,
        ];
    }

    /**
     * Datos «de zona» para una parcela sin datos propios: promedio de las (hasta) 3 parcelas más cercanas con datos
     * NASA ya procesados (≤ 10 km). DSWx-S1: % de agua por pasada (mismas fechas); NASADEM: mediana. Rápido: solo SELECT.
     * Se completa con datos propios en la próxima actualización diaria de datos NASA.
     */
    public static function datosZona(array $geojson, int $excluir = 0): ?array
    {
        require_once AV_RAIZ . '/backend/models/Geo.php';
        static $base = null;
        if ($base === null) {
            $base = [];
            foreach (pdo()->query("select p.id, p.nombre, p.geojson from public.parcelas p
                                    where exists (select 1 from public.datos_nasa d where d.parcela_id = p.id and d.producto = 'DSWX_S1')")->fetchAll() as $f) {
                $g = is_string($f['geojson']) ? json_decode($f['geojson'], true) : $f['geojson'];
                if (isset($g['coordinates'][0][0])) {
                    $base[] = ['id' => (int)$f['id'], 'nombre' => $f['nombre'], 'c' => Geo::centro($g)];
                }
            }
        }
        if (!isset($geojson['coordinates'][0][1])) {
            return null;
        }
        [$lat, $lon] = Geo::centro($geojson);
        $cand = [];
        foreach ($base as $b) {
            if ($b['id'] === $excluir) {
                continue;
            }
            $km = sqrt((($b['c'][0] - $lat) * 110.574) ** 2 + (($b['c'][1] - $lon) * 111.32 * cos(deg2rad($lat))) ** 2);
            if ($km <= 10) {
                $cand[] = $b + ['km' => $km];
            }
        }
        if (!$cand) {
            return null;
        }
        usort($cand, fn($a, $b) => $a['km'] <=> $b['km']);
        $cand = array_slice($cand, 0, 3);
        $porFecha = [];
        $dem = [];
        foreach ($cand as $c) {
            foreach (self::serieNasa($c['id'], 'DSWX_S1') as $fecha => $v) {
                if (isset($v['pct_agua'])) {
                    $porFecha[$fecha][] = [(float)$v['pct_agua'], (int)($v['pixeles_validos'] ?? 0)];
                }
            }
            foreach (self::serieNasa($c['id'], 'NASADEM') as $v) {
                foreach (['elevacion_media_m', 'percentil_altura_3km', 'pendiente_media_pct'] as $k) {
                    if (isset($v[$k])) {
                        $dem[$k][] = (float)$v[$k];
                    }
                }
            }
        }
        ksort($porFecha);
        $dswx = [];
        foreach ($porFecha as $fecha => $vals) {
            $dswx[] = ['fecha' => $fecha, 'pct_agua' => round(array_sum(array_column($vals, 0)) / count($vals), 2),
                       'validos' => (int)round(array_sum(array_column($vals, 1)) / count($vals)), 'granulo' => 'zona'];
        }
        $med = function (array $v): ?float {
            if (!$v) {
                return null;
            }
            sort($v);
            $n = count($v);
            return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
        };
        $nasadem = $dem ? ['elevacion_media_m' => $med($dem['elevacion_media_m'] ?? []), 'percentil_altura_3km' => $med($dem['percentil_altura_3km'] ?? []),
                           'pendiente_media_pct' => $med($dem['pendiente_media_pct'] ?? []), 'fecha_dato' => '2000-02-11'] : null;
        return ['dswx' => $dswx, 'nasadem' => $nasadem, 'parcelas' => array_column($cand, 'nombre'),
                'km' => round(max(array_column($cand, 'km')), 1)];
    }

    /**
     * Resumen de la recomendación de cada parcela (panel y mapa). Caché en la tabla recomendaciones durante 1 h:
     * así el panel no recalcula 9 análisis en cada visita.
     */
    public static function resumenes(string $idioma, string $hoy, string $escenario = 'actual'): array
    {
        require_once AV_RAIZ . '/backend/services/RotacionService.php';
        $db = pdo();
        $cache = [];
        $st = $db->prepare("select distinct on (parcela_id) parcela_id, resumen, creado_en from public.recomendaciones
                             where idioma = :i and resumen is not null and creado_en > now() - interval '3 hours'
                             order by parcela_id, creado_en desc");
        $st->execute([':i' => $idioma]);
        // Los escenarios simulados nunca se leen ni se guardan en caché.
        foreach ($escenario === 'actual' ? $st->fetchAll() : [] as $f) {
            $cache[(int)$f['parcela_id']] = json_decode((string)$f['resumen'], true);
        }
        // Parcelas con sensor calibrado y lecturas recientes: se recalculan siempre (el índice debe reflejar el
        // nivel de agua en < 2 min) y no se guardan en caché (evita una fila por minuto).
        $conSensor = array_map('intval', $db->query("select distinct p.parcela_id from public.prototipos p
                where p.activo and p.parcela_id is not null
                  and p.ultima_conexion > now() - make_interval(hours => 2)")->fetchAll(PDO::FETCH_COLUMN));
        foreach ($conSensor as $sid) {
            unset($cache[$sid]);
        }
        $out = [];
        $ins = $db->prepare('insert into public.recomendaciones (parcela_id, estado_hidrico, indice, confianza, cultivo_sugerido, alternativas, evitar, ventana, razones, idioma, resumen)
                             values (:p, :e, :i, :c, :s, :a, :v, :w, :r, :l, :res)');
        foreach (self::parcelas() as $fila) {
            $id = (int)$fila['id'];
            if (isset($cache[$id])) {
                $out[] = $cache[$id];
                continue;
            }
            $p = self::parcela($id);
            $ent = self::entradaMotor($p, $hoy);
            if ($escenario !== 'actual' && method_exists('RotacionService', 'aplicarEscenario')) {
                $ent = RotacionService::aplicarEscenario($ent, $escenario, $idioma);
            }
            $a = RotacionService::analizar($ent, $idioma);
            $eh = $a['estado_hidrico'] ?? [];
            $r = $a['recomendacion'] ?? [];
            $res = [
                'id' => $id, 'nombre' => $p['nombre'], 'es_demo' => $p['es_demo'], 'region' => $p['region'], 'region_nombre' => $p['region_nombre'],
                'sector' => $p['sector'], 'sector_nombre' => $p['sector_nombre'], 'cultivo_actual' => $p['cultivo_actual'], 'area_ha' => $p['area_ha'],
                'geojson' => $p['geojson'],
                'estado' => $eh['estado'] ?? 'insuficiente', 'indice' => $eh['indice'] ?? null, 'confianza' => $eh['confianza'] ?? 'baja',
                'alerta_encharcamiento' => $eh['alerta_encharcamiento'] ?? null,
                'cultivo_sugerido' => $r['cultivo_sugerido'] ?? null, 'cultivo_sugerido_nombre' => $r['nombre_sugerido'] ?? null,
                'accion' => $r['accion'] ?? null, 'ventana' => $r['ventana'] ?? null, 'alternativas' => $r['alternativas'] ?? [],
                'razon_principal' => $r['razones'][0]['texto'] ?? null,
                'restriccion' => isset($a['restriccion']) ? ['nivel' => $a['restriccion']['nivel'] ?? null, 'etiqueta' => $a['restriccion']['etiqueta'] ?? null,
                    'confianza' => $a['restriccion']['confianza'] ?? null, 'mensaje' => $a['restriccion']['mensaje'] ?? null,
                    'razon' => $a['restriccion']['razones'][0]['texto'] ?? null] : null,
                'calculado_en' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            if ($escenario !== 'actual' || in_array($id, $conSensor, true)) {
                if ($escenario !== 'actual') {
                    $res['escenario'] = $escenario;
                }
                $out[] = $res;
                continue;
            }
            try {
                $ins->execute([':p' => $id, ':e' => $res['estado'], ':i' => $res['indice'], ':c' => $res['confianza'], ':s' => $res['cultivo_sugerido'],
                    ':a' => json_encode($r['alternativas'] ?? []), ':v' => json_encode($r['evitar'] ?? []), ':w' => json_encode($r['ventana'] ?? null),
                    ':r' => json_encode($r['razones'] ?? [], JSON_UNESCAPED_UNICODE), ':l' => $idioma, ':res' => json_encode($res, JSON_UNESCAPED_UNICODE)]);
            } catch (Throwable $ex) {
                error_log('[AquaViva] caché recomendaciones: ' . get_class($ex));
            }
            $out[] = $res;
        }
        return $out;
    }

    /** Lluvia de 7 y 30 días de IMERG Late para la región, o null si no hay datos recientes (≤ 5 días) y suficientes. */
    public static function lluviaImerg(string $regionSlug, string $hoy): ?array
    {
        static $memo = [];
        if (array_key_exists($regionSlug, $memo)) {
            return $memo[$regionSlug];
        }
        $st = pdo()->prepare(
            "select d.fecha_dato, d.valor from public.datos_nasa d join public.regiones r on r.id = d.region_id
              where r.slug = :s and d.producto = 'IMERG' and d.variable = 'precip_diaria_mm'
                and d.fecha_dato > (:hoy::date - 35) order by d.fecha_dato desc"
        );
        $st->execute([':s' => $regionSlug, ':hoy' => $hoy]);
        $filas = $st->fetchAll();
        if (!$filas || (strtotime($hoy) - strtotime($filas[0]['fecha_dato'])) > 5 * 86400) {
            return $memo[$regionSlug] = null;
        }
        $ultimo = strtotime($filas[0]['fecha_dato']);
        $suma = function (int $dias) use ($filas, $ultimo): ?float {
            $vals = array_filter($filas, fn($f) => strtotime($f['fecha_dato']) > $ultimo - $dias * 86400);
            return count($vals) >= (int)floor($dias * 0.8) ? round(array_sum(array_map(fn($f) => (float)$f['valor'], $vals)), 1) : null;
        };
        $l7 = $suma(7);
        $l30 = $suma(30);
        if ($l7 === null) {
            return $memo[$regionSlug] = null;
        }
        return $memo[$regionSlug] = ['fuente' => 'IMERG', 'lluvia_7d' => $l7, 'lluvia_30d' => $l30, 'normal_7d' => null, 'normal_30d' => null,
                                     'fecha_dato' => $filas[0]['fecha_dato']];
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
