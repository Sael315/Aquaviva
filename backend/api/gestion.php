<?php
/**
 * POST /api/gestion?lang=es|en — escrituras (app de un solo usuario: SIN login). POST + JSON + mismo origen + límite
 * por IP y minuto; cada acción llama a una RPC con validación por la conexión del SERVIDOR (el navegador no puede).
 * Cuerpo JSON {accion, ...}:
 *   parcela_guardar {id?, nombre, geojson | punto, cultivo_actual, previos[], fecha_siembra, tiene_riego, meses_inundacion[], prioridad, maquinaria, mercado}
 *   parcela_borrar  {id}
 *   cultivo_guardar {slug, nombre, nombre_en, tipo, agua, encharcamiento, sequia, fija_n, raiz, ciclo, perenne, ..., fuente, fuentes{}, etapas[]}
 *   cultivo_borrar  {slug}
 *   calibrar        {codigo, tipo, altura_cm, umbral_cm, lat, lon, parcela_id, usar_lectura}
 *   papelera_lista {} · papelera_restaurar {id} · restaurar_demo {}
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/utils/sesion.php';
require_once AV_RAIZ . '/backend/services/ParcelaNueva.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';
require_once AV_RAIZ . '/backend/models/CultivosBd.php';

exigirEscritura();
$crudo = file_get_contents('php://input') ?: '';
if (strlen($crudo) > 40000) {
    errorJson('Petición demasiado grande.', 413);
}
$in = json_decode($crudo, true);
if (!is_array($in)) {
    errorJson('JSON no válido.', 400);
}
$idioma = ($_GET['lang'] ?? 'es') === 'en' ? 'en' : 'es';
$int = fn($v) => filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$num = fn($v) => ($v === null || $v === '') ? null : (is_numeric($v) ? (float)$v : throw new GestionError('Número no válido.', 422));

/** Resumen corto del análisis para el «antes / después». */
function resumenAnalisis(array $a): array
{
    $eh = $a['estado_hidrico'] ?? [];
    $r = $a['recomendacion'] ?? [];
    return ['estado' => $eh['estado'] ?? null, 'etiqueta' => $eh['etiqueta'] ?? null, 'indice' => $eh['indice'] ?? null,
            'confianza' => $eh['confianza'] ?? null, 'sugerido' => $r['nombre_sugerido'] ?? null, 'accion' => $r['accion'] ?? null,
            'plan' => $a['plan_preparacion']['nivel_atencion'] ?? null];
}

function analisisGuardada(int $id, string $idioma): ?array
{
    $p = Repositorio::parcela($id);
    return $p ? ParcelaNueva::analizar($p, $idioma) : null;
}

try {
    $db = pdo();
    switch ((string)($in['accion'] ?? '')) {
        case 'parcela_guardar':
            $id = isset($in['id']) && $in['id'] !== null ? $int($in['id']) : null;
            if (isset($in['id']) && $in['id'] !== null && $id === null) {
                throw new GestionError('Parcela no válida.', 422);
            }
            $v = ParcelaNueva::validar($in, $db);
            $nuevo = rpcServidor('guardar_parcela', [
                'p_id' => $id, 'p_nombre' => $v['nombre'], 'p_geojson' => $v['geojson'], 'p_area_ha' => $v['area_ha'],
                'p_sector_id' => $v['sector']['id'], 'p_cultivo_actual' => $v['cultivo_actual'], 'p_fecha_siembra' => $v['fecha_siembra'],
                'p_rotacion' => $v['rotacion'], 'p_tiene_riego' => $v['tiene_riego'], 'p_meses_inundacion' => $v['meses_inundacion'],
                'p_prioridad' => $v['prioridad'], 'p_maquinaria' => $v['maquinaria'] ?: null, 'p_mercado' => $v['mercado'] ?: null,
            ], ['p_id' => 'bigint', 'p_geojson' => 'jsonb', 'p_area_ha' => 'numeric', 'p_sector_id' => 'bigint', 'p_fecha_siembra' => 'date',
                'p_rotacion' => 'jsonb', 'p_meses_inundacion' => 'smallint[]', 'p_cultivo_actual' => 'text', 'p_maquinaria' => 'text', 'p_mercado' => 'text']);
            $a = analisisGuardada((int)$nuevo, $idioma);
            responderJson(['ok' => true, 'id' => (int)$nuevo, 'sector' => $v['sector'], 'area_ha' => $v['area_ha'],
                           'resumen' => $a ? resumenAnalisis($a) : null, 'datos_zona' => $a['datos_zona'] ?? null]);
            break;

        case 'parcela_borrar':
            $id = $int($in['id'] ?? null) ?? throw new GestionError('Parcela no válida.', 422);
            rpcServidor('borrar_parcela', ['p_id' => $id], ['p_id' => 'bigint']);
            responderJson(['ok' => true]);
            break;

        case 'cultivo_guardar':
            $base = array_keys(require AV_RAIZ . '/backend/config/cultivos.php');
            $esc = fn($k) => isset($in[$k]) && $in[$k] !== '' && $in[$k] !== null ? (int)$in[$k] : null;
            $etapas = [];
            foreach (is_array($in['etapas'] ?? null) ? $in['etapas'] : [] as $e) {
                if (!is_array($e) || !in_array($e['etapa'] ?? '', CultivosBd::ETAPAS, true)) {
                    throw new GestionError('Etapa no válida.', 422);
                }
                $etapas[] = ['etapa' => $e['etapa'], 'dias_inicio' => (int)($e['dias_inicio'] ?? -1), 'dias_fin' => (int)($e['dias_fin'] ?? -1),
                             'sens_exceso' => (float)($e['sens_exceso'] ?? -1), 'sens_deficit' => (float)($e['sens_deficit'] ?? -1),
                             'fuente' => mb_substr(trim((string)($e['fuente'] ?? '')), 0, 300)];
            }
            $fuentes = [];
            foreach (is_array($in['fuentes'] ?? null) ? $in['fuentes'] : [] as $k => $f) {
                if (is_string($k) && preg_match('/^[a-z_]{2,30}$/', $k) && is_string($f) && trim($f) !== '') {
                    $fuentes[$k] = mb_substr(trim($f), 0, 300);
                }
            }
            $id = rpcServidor('guardar_cultivo', [
                'p_slug' => (string)($in['slug'] ?? ''), 'p_nombre' => mb_substr(trim((string)($in['nombre'] ?? '')), 0, 60),
                'p_nombre_en' => mb_substr(trim((string)($in['nombre_en'] ?? '')), 0, 60), 'p_tipo' => (string)($in['tipo'] ?? 'cultivo'),
                'p_agua' => $esc('agua'), 'p_encharcamiento' => $esc('encharcamiento'), 'p_sequia' => $esc('sequia'),
                'p_fija_n' => !empty($in['fija_n']), 'p_raiz' => (string)($in['raiz'] ?? ''), 'p_ciclo' => $esc('ciclo'),
                'p_cobertura' => $esc('cobertura'), 'p_forraje' => $esc('forraje'), 'p_perenne' => !empty($in['perenne']),
                'p_materia_organica' => $esc('materia_organica'), 'p_ruptura' => $esc('ruptura'), 'p_ingreso' => $esc('ingreso'),
                'p_fuente' => mb_substr(trim((string)($in['fuente'] ?? '')), 0, 300), 'p_fuentes' => (object)$fuentes, 'p_etapas' => $etapas,
                'p_bloqueados' => $base,
            ], ['p_agua' => 'smallint', 'p_encharcamiento' => 'smallint', 'p_sequia' => 'smallint', 'p_ciclo' => 'smallint', 'p_cobertura' => 'smallint',
                'p_forraje' => 'smallint', 'p_materia_organica' => 'smallint', 'p_ruptura' => 'smallint', 'p_ingreso' => 'smallint',
                'p_fuentes' => 'jsonb', 'p_etapas' => 'jsonb', 'p_bloqueados' => 'text[]', 'p_nombre_en' => 'text', 'p_fuente' => 'text']);
            RotacionService::recargar();
            responderJson(['ok' => true, 'id' => (int)$id, 'en_motor' => isset(RotacionService::config('cultivos')[(string)$in['slug']])]);
            break;

        case 'cultivo_borrar':
            rpcServidor('borrar_cultivo', ['p_slug' => (string)($in['slug'] ?? '')]);
            RotacionService::recargar();
            responderJson(['ok' => true]);
            break;

        case 'calibrar':
            $codigo = (string)($in['codigo'] ?? '');
            if (!preg_match('/^AR-\d{3}$/', $codigo)) {
                throw new GestionError('Prototipo no válido.', 422);
            }
            $parcelaId = isset($in['parcela_id']) && $in['parcela_id'] !== '' && $in['parcela_id'] !== null ? $int($in['parcela_id']) : null;
            $st = $db->prepare('select parcela_id from public.prototipos where codigo = :c');
            $st->execute([':c' => $codigo]);
            $antes = null;
            $vieja = $st->fetchColumn();
            $objetivo = $parcelaId ?? ($vieja !== false && $vieja !== null ? (int)$vieja : null);
            if ($objetivo) {
                $a = analisisGuardada($objetivo, $idioma);
                $antes = $a ? resumenAnalisis($a) + ['sensor' => $a['estado_hidrico']['sensor_calibracion'] ?? null] : null;
            }
            $r = rpcServidor('calibrar_prototipo', [
                'p_codigo' => $codigo, 'p_tipo' => (string)($in['tipo'] ?? ''), 'p_altura_cm' => $num($in['altura_cm'] ?? null),
                'p_umbral_cm' => $num($in['umbral_cm'] ?? null), 'p_lat' => $num($in['lat'] ?? null), 'p_lon' => $num($in['lon'] ?? null),
                'p_parcela_id' => $parcelaId, 'p_usar_lectura' => !empty($in['usar_lectura']),
            ], ['p_altura_cm' => 'numeric', 'p_umbral_cm' => 'numeric', 'p_lat' => 'double precision', 'p_lon' => 'double precision', 'p_parcela_id' => 'bigint']);
            $despues = null;
            if ($parcelaId) {
                $a = analisisGuardada($parcelaId, $idioma);
                $despues = $a ? resumenAnalisis($a) + ['sensor' => $a['estado_hidrico']['sensor_calibracion'] ?? null] : null;
            }
            responderJson(['ok' => true, 'calibracion' => $r, 'parcela_id' => $parcelaId, 'antes' => $antes, 'despues' => $despues]);
            break;

        case 'papelera_lista':
            responderJson(['ok' => true, 'papelera' => rpcServidor('papelera_lista', []) ?: []]);
            break;

        case 'papelera_restaurar':
            $id = $int($in['id'] ?? null) ?? throw new GestionError('Elemento no válido.', 422);
            $tipo = rpcServidor('restaurar_papelera', ['p_id' => $id], ['p_id' => 'bigint']);
            RotacionService::recargar();
            responderJson(['ok' => true, 'tipo' => $tipo]);
            break;

        case 'restaurar_demo':
            $r = rpcServidor('restaurar_demo', []);
            RotacionService::recargar();
            responderJson(['ok' => true, 'resultado' => $r]);
            break;

        default:
            errorJson('Acción no válida.', 400);
    }
} catch (GestionError $e) {
    errorJson($e->getMessage(), $e->http, ['codigo' => $e->sqlstate]);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503);
}
