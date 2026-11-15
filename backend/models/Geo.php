<?php
/**
 * Geometría sin PostGIS: validación de polígonos, área (ha), centroide y sector por ubicación.
 * Coordenadas GeoJSON [lon, lat]. Área por proyección equirectangular local (error < 0,5 % a esta escala).
 */
declare(strict_types=1);

final class Geo
{
    /** Recuadro de trabajo (Valverde / Mao), igual que la validación de la base. */
    public const CAJA = ['lon' => [-71.30, -70.80], 'lat' => [19.40, 19.80]];
    public const MAX_VERTICES = 200;
    public const MAX_HA = 500;

    /** Normaliza y valida un polígono. Devuelve el GeoJSON limpio o null. */
    public static function poligono(mixed $g): ?array
    {
        if (!is_array($g) || ($g['type'] ?? '') !== 'Polygon' || !isset($g['coordinates'][0]) || !is_array($g['coordinates'][0])) {
            return null;
        }
        $anillo = [];
        foreach ($g['coordinates'][0] as $pt) {
            if (!is_array($pt) || count($pt) < 2 || !is_numeric($pt[0]) || !is_numeric($pt[1])) {
                return null;
            }
            $lon = round((float)$pt[0], 6);
            $lat = round((float)$pt[1], 6);
            if ($lon < self::CAJA['lon'][0] || $lon > self::CAJA['lon'][1] || $lat < self::CAJA['lat'][0] || $lat > self::CAJA['lat'][1]) {
                return null;
            }
            $anillo[] = [$lon, $lat];
        }
        if (count($anillo) >= 3 && $anillo[0] !== $anillo[count($anillo) - 1]) {
            $anillo[] = $anillo[0];
        }
        if (count($anillo) < 4 || count($anillo) > self::MAX_VERTICES + 1) {
            return null;
        }
        $ha = self::areaHa(['coordinates' => [$anillo]]);
        if ($ha <= 0 || $ha > self::MAX_HA) {
            return null;
        }
        return ['type' => 'Polygon', 'coordinates' => [$anillo]];
    }

    /** Círculo aproximado (24 lados) alrededor de un punto: «marcar un punto con el GPS y un radio». */
    public static function circulo(float $lat, float $lon, float $radioM): array
    {
        $radioM = max(10.0, min(1500.0, $radioM));
        $anillo = [];
        $dLat = $radioM / 111320.0;
        $dLon = $radioM / (111320.0 * cos(deg2rad($lat)));
        for ($i = 0; $i < 24; $i++) {
            $a = 2 * M_PI * $i / 24;
            $anillo[] = [round($lon + $dLon * cos($a), 6), round($lat + $dLat * sin($a), 6)];
        }
        $anillo[] = $anillo[0];
        return ['type' => 'Polygon', 'coordinates' => [$anillo]];
    }

    public static function areaHa(array $g): float
    {
        $r = $g['coordinates'][0];
        $lat0 = deg2rad(array_sum(array_column($r, 1)) / count($r));
        $s = 0.0;
        for ($i = 0, $n = count($r) - 1; $i < $n; $i++) {
            $x1 = $r[$i][0] * 111320.0 * cos($lat0);
            $y1 = $r[$i][1] * 110574.0;
            $x2 = $r[$i + 1][0] * 111320.0 * cos($lat0);
            $y2 = $r[$i + 1][1] * 110574.0;
            $s += $x1 * $y2 - $x2 * $y1;
        }
        return round(abs($s) / 2 / 10000, 2);
    }

    /** Centroide simple de los vértices [lat, lon]. */
    public static function centro(array $g): array
    {
        $r = array_slice($g['coordinates'][0], 0, -1);
        return [array_sum(array_column($r, 1)) / count($r), array_sum(array_column($r, 0)) / count($r)];
    }

    public static function dentro(float $lat, float $lon, array $g): bool
    {
        $r = $g['coordinates'][0] ?? [];
        $in = false;
        for ($i = 0, $j = count($r) - 1; $i < count($r); $j = $i++) {
            [$xi, $yi] = $r[$i];
            [$xj, $yj] = $r[$j];
            if ((($yi > $lat) !== ($yj > $lat)) && ($lon < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $in = !$in;
            }
        }
        return $in;
    }

    /**
     * Sector (y región) por ubicación: el sector que contiene el centroide; si ninguno (los polígonos son aproximados),
     * el de centroide más cercano. @return array{id:int,slug:string,nombre:string,region:string,region_nombre:string,aproximado:bool}
     */
    public static function sector(PDO $db, array $g): ?array
    {
        [$lat, $lon] = self::centro($g);
        $mejor = null;
        $dMin = INF;
        foreach ($db->query('select s.id, s.slug, s.nombre, s.geojson, r.slug as region, r.nombre as region_nombre
                               from public.sectores s join public.regiones r on r.id = s.region_id')->fetchAll() as $s) {
            $sg = is_string($s['geojson']) ? json_decode($s['geojson'], true) : $s['geojson'];
            if (($sg['type'] ?? '') !== 'Polygon') {
                continue;
            }
            $info = ['id' => (int)$s['id'], 'slug' => $s['slug'], 'nombre' => $s['nombre'], 'region' => $s['region'], 'region_nombre' => $s['region_nombre']];
            if (self::dentro($lat, $lon, $sg)) {
                return $info + ['aproximado' => false];
            }
            [$cl, $co] = self::centro(['coordinates' => [$sg['coordinates'][0]]]);
            $d = ($cl - $lat) ** 2 + (($co - $lon) * cos(deg2rad($lat))) ** 2;
            if ($d < $dMin) {
                $dMin = $d;
                $mejor = $info + ['aproximado' => true];
            }
        }
        return $mejor;
    }
}
