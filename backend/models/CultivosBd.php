<?php
/**
 * Cultivos agregados por el equipo desde la app (tabla public.cultivos con personalizado = true).
 * Los de base viven en backend/config/cultivos.php y etapas.php (con su fuente) y NO se pueden sobrescribir.
 * RotacionService fusiona estos con los de base al cargar la configuración: entran en el motor, las estrategias y el
 * calendario sin tocar código. Si la base no responde, el motor sigue solo con los de base.
 *
 * Campos que el formulario no pide (cobertura, forraje, materia orgánica, ruptura de plagas del arroz, ingreso) toman
 * un valor por defecto rotulado «valor por defecto, sin fuente».
 */
declare(strict_types=1);

final class CultivosBd
{
    public const DEFECTOS = ['cobertura_suelo' => 3, 'valor_forraje' => 1, 'materia_organica' => 2, 'ruptura_plagas_arroz' => 3, 'ingreso' => 2];
    public const ETAPAS = ['establecimiento', 'crecimiento', 'floracion_llenado', 'cosecha'];

    /** @return array{cultivos: array<string,array>, etapas: array<string,array>} en la misma forma que config/cultivos.php y etapas.php['cultivos'] */
    public static function leer(PDO $db): array
    {
        $filas = $db->query('select c.*, coalesce((select json_agg(json_build_object(\'clave\', e.etapa, \'dias_inicio\', e.dias_inicio, \'dias_fin\', e.dias_fin,
                                       \'sensibilidad_exceso\', e.sensibilidad_exceso, \'sensibilidad_deficit\', e.sensibilidad_deficit, \'fuente\', e.fuente) order by e.orden)
                                       from public.etapas_cultivo e where e.cultivo_id = c.id), \'[]\') as etapas_json
                               from public.cultivos c where c.personalizado order by c.nombre')->fetchAll();
        $cult = [];
        $etap = [];
        foreach ($filas as $f) {
            $slug = (string)$f['slug'];
            $fuentes = json_decode((string)$f['fuentes'], true) ?: [];
            $fuente = trim((string)($f['fuente'] ?? ''));
            $c = [
                'nombre_es' => $f['nombre'], 'nombre_en' => $f['nombre_en'] ?: $f['nombre'], 'tipo' => $f['tipo'],
                'agua_necesaria' => (int)$f['agua_necesaria'], 'fija_nitrogeno' => (bool)$f['fija_nitrogeno'], 'raiz' => $f['raiz'],
                'tolera_encharcamiento' => (int)$f['tolera_encharcamiento'], 'tolera_sequia' => (int)$f['tolera_sequia'],
                'ciclo_dias' => (int)$f['ciclo_dias'], 'perenne' => (bool)$f['perenne'],
                'fuente' => $fuente !== '' ? $fuente : null,
                'personalizado' => true,
                'fuentes' => $fuentes,
                'sin_fuente' => [],
                'por_defecto' => [],
            ];
            foreach (self::DEFECTOS as $k => $v) {
                $c[$k] = $f[$k] !== null ? (int)$f[$k] : $v;
                if ($f[$k] === null) {
                    $c['por_defecto'][] = $k;
                }
            }
            // «sin fuente»: el campo no tiene fuente propia ni hay fuente general del cultivo
            foreach (['agua_necesaria', 'tolera_encharcamiento', 'tolera_sequia', 'fija_nitrogeno', 'raiz', 'ciclo_dias'] as $k) {
                if (trim((string)($fuentes[$k] ?? '')) === '' && $fuente === '') {
                    $c['sin_fuente'][] = $k;
                }
            }
            $cult[$slug] = $c;
            $es = [];
            foreach (json_decode((string)$f['etapas_json'], true) ?: [] as $e) {
                // En la tabla la primera etapa empieza en 0; en el motor los días son 1..ciclo, contiguos
                $es[] = ['clave' => $e['clave'], 'dias_inicio' => (int)$e['dias_inicio'] + 1, 'dias_fin' => (int)$e['dias_fin'],
                         'sensibilidad_exceso' => (float)$e['sensibilidad_exceso'], 'sensibilidad_deficit' => (float)$e['sensibilidad_deficit'],
                         'fuente' => trim((string)($e['fuente'] ?? '')) !== '' ? $e['fuente'] : null];
            }
            if ($es) {
                $etap[$slug] = ['ciclo_dias' => (int)$f['ciclo_dias'], 'ciclo_representativo' => (bool)$f['perenne'], 'etapas' => $es];
            }
        }
        return ['cultivos' => $cult, 'etapas' => $etap];
    }
}
