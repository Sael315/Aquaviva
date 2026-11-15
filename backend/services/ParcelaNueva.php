<?php
/**
 * Parcela creada desde la app (equipo: se guarda; visitante: «Probar mi parcela», solo en su navegador).
 * Un solo camino de código: validar el formulario → ubicar (sector y región por ubicación, área calculada) →
 * entrada del motor con datos reales (regionales al momento; por parcela, los propios o los de la zona) → análisis.
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/models/Geo.php';
require_once AV_RAIZ . '/backend/models/Repositorio.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';

final class ParcelaNueva
{
    /** Valida y normaliza. Lanza GestionError(422) con el campo. @return array campos listos para la RPC y el motor */
    public static function validar(array $in, PDO $db): array
    {
        $err = fn(string $campo) => throw new GestionError('Campo no válido: ' . $campo, 422, $campo);
        $C = RotacionService::config('cultivos');

        $nombre = trim(preg_replace('/\s+/u', ' ', (string)($in['nombre'] ?? '')));
        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 80) {
            $err('nombre');
        }
        if (isset($in['punto']) && is_array($in['punto'])) {
            $lat = filter_var($in['punto']['lat'] ?? null, FILTER_VALIDATE_FLOAT);
            $lon = filter_var($in['punto']['lon'] ?? null, FILTER_VALIDATE_FLOAT);
            $radio = filter_var($in['punto']['radio'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($lat === false || $lon === false || $radio === false || $radio < 10 || $radio > 1500) {
                $err('punto');
            }
            $g = Geo::poligono(Geo::circulo((float)$lat, (float)$lon, (float)$radio));
        } else {
            $g = Geo::poligono($in['geojson'] ?? null);
        }
        if ($g === null) {
            $err('geojson');
        }
        $sector = Geo::sector($db, $g);
        if ($sector === null) {
            $err('ubicacion');
        }
        $cult = (string)($in['cultivo_actual'] ?? '');
        if ($cult !== '' && !isset($C[$cult])) {
            $err('cultivo_actual');
        }
        $previos = [];
        foreach (array_slice(is_array($in['previos'] ?? null) ? $in['previos'] : [], 0, 3) as $x) {
            if (!is_string($x) || !isset($C[$x])) {
                $err('previos');
            }
            $previos[] = $x;
        }
        $fecha = (string)($in['fecha_siembra'] ?? '');
        if ($fecha !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha || $fecha < '2000-01-01' || $d > new DateTimeImmutable('+366 days')) {
                $err('fecha_siembra');
            }
        }
        $meses = [];
        foreach (is_array($in['meses_inundacion'] ?? null) ? $in['meses_inundacion'] : [] as $m) {
            $m = filter_var($m, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
            if ($m === false) {
                $err('meses_inundacion');
            }
            $meses[$m] = $m;
        }
        ksort($meses);
        $prio = (string)($in['prioridad'] ?? 'ingreso');
        if (!in_array($prio, ['ingreso', 'suelo', 'agua'], true)) {
            $err('prioridad');
        }
        $txt = fn($v) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)$v)), 0, 120);
        // Rotación = ciclos anteriores (más antiguo primero) + el actual
        $rot = $previos;
        if ($cult !== '') {
            $rot[] = $cult;
        }
        return [
            'nombre' => $nombre, 'geojson' => $g, 'area_ha' => Geo::areaHa($g), 'sector' => $sector,
            'cultivo_actual' => $cult !== '' ? $cult : null, 'previos' => $previos, 'rotacion' => $rot,
            'fecha_siembra' => $fecha !== '' ? $fecha : null, 'tiene_riego' => !empty($in['tiene_riego']),
            'meses_inundacion' => array_values($meses), 'prioridad' => $prio,
            'maquinaria' => $txt($in['maquinaria'] ?? ''), 'mercado' => $txt($in['mercado'] ?? ''),
        ];
    }

    /** Fila de parcela con la forma de Repositorio::parcela() (id 0 = de prueba, no guardada). */
    public static function fila(array $v, int $id = 0): array
    {
        $rot = $v['rotacion'];
        $ant = count($rot) >= 2 ? $rot[count($rot) - 2] : null;
        $ciclos = 0;
        for ($i = count($rot) - 2; $i >= 0 && $rot[$i] === $v['cultivo_actual']; $i--) {
            $ciclos++;
        }
        return [
            'id' => $id, 'nombre' => $v['nombre'], 'geojson' => $v['geojson'], 'area_ha' => $v['area_ha'],
            'sector_id' => $v['sector']['id'], 'sector' => $v['sector']['slug'], 'sector_nombre' => $v['sector']['nombre'],
            'region' => $v['sector']['region'], 'region_nombre' => $v['sector']['region_nombre'],
            'cultivo_actual' => $v['cultivo_actual'], 'cultivo_anterior' => $ant, 'ciclos_mismo_cultivo' => $ciclos,
            'fecha_siembra' => $v['fecha_siembra'], 'tipo_suelo' => null, 'prioridad' => $v['prioridad'], 'prioridades' => [],
            'tiene_riego' => $v['tiene_riego'], 'maquinaria' => $v['maquinaria'] ?: null, 'mercado_preferido' => $v['mercado'] ?: null,
            'rotacion_actual' => $rot, 'meses_inundacion' => $v['meses_inundacion'], 'es_demo' => false,
        ];
    }

    /** Análisis completo (misma forma que api/recomendacion) + qué datos son de la zona. */
    public static function analizar(array $p, string $idioma): array
    {
        $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santo_Domingo')))->format('Y-m-d');
        $entrada = Repositorio::entradaMotor($p, $hoy);
        $a = RotacionService::analizar($entrada, $idioma);
        $a['datos_zona'] = $entrada['datos_zona'] ?? null;
        $a['parcela'] = ($a['parcela'] ?? []) + [
            'id' => $p['id'], 'nombre' => $p['nombre'], 'region_slug' => $p['region'], 'region_nombre' => $p['region_nombre'],
            'sector_nombre' => $p['sector_nombre'], 'cultivo_actual' => $p['cultivo_actual'], 'ciclos_mismo_cultivo' => $p['ciclos_mismo_cultivo'],
            'prioridad' => $p['prioridad'], 'prioridades' => $p['prioridades'], 'tiene_riego' => $p['tiene_riego'],
            'fecha_siembra' => $p['fecha_siembra'], 'rotacion_actual' => $p['rotacion_actual'], 'geojson' => $p['geojson'],
            'area_ha' => $p['area_ha'], 'meses_inundacion' => $p['meses_inundacion'] ?? [], 'es_demo' => false,
        ];
        return $a;
    }
}
