<?php
/**
 * GET /api/prototipos?lang=es|en — prototipos AR-00x, sus últimas lecturas GUARDADAS en Supabase y la
 * configuración del visor en vivo por MQTT (solo lectura; el token nunca sale).
 */
declare(strict_types=1);

require_once AV_RAIZ . '/backend/config/database.php';
require_once AV_RAIZ . '/backend/services/RotacionService.php';
require_once AV_RAIZ . '/backend/models/SensorEstado.php';

exigirMetodo('GET');
$en = ($_GET['lang'] ?? 'es') === 'en';
$min = (int)env('MINUTOS_SIN_CONEXION', '5');
try {
    $db = pdo();
    $protos = $db->query(
        'select p.id, p.codigo, p.nombre, p.activo, p.ultima_conexion, p.ubicacion_verificada, p.altura_montaje_cm, p.umbral_desborde_cm,
                p.lat, p.lon, pa.id as parcela_id, pa.nombre as parcela, s.nombre as sector
           from public.prototipos p left join public.parcelas pa on pa.id = p.parcela_id left join public.sectores s on s.id = p.sector_id
          order by p.codigo'
    )->fetchAll();
    $st = $db->prepare('select ts, distancia_cm, nivel_agua_cm, temperatura_c, humedad_rel, fuente from public.lecturas
                         where prototipo_id = :id order by ts desc limit 200');
    $lecturas = [];
    foreach ($protos as &$p) {
        $st->execute([':id' => $p['id']]);
        $lecturas[$p['codigo']] = array_map(fn($l) => [
            'ts' => $l['ts'], 'distancia_cm' => $l['distancia_cm'] !== null ? (float)$l['distancia_cm'] : null,
            'nivel_agua_cm' => $l['nivel_agua_cm'] !== null ? (float)$l['nivel_agua_cm'] : null,
            'temperatura_c' => $l['temperatura_c'] !== null ? (float)$l['temperatura_c'] : null,
            'humedad_rel' => $l['humedad_rel'] !== null ? (float)$l['humedad_rel'] : null, 'fuente' => $l['fuente']], array_reverse($st->fetchAll()));
        $p['activo'] = (bool)$p['activo'];
        $p['ubicacion_verificada'] = (bool)$p['ubicacion_verificada'];
        $p['en_linea'] = $p['ultima_conexion'] !== null && strtotime((string)$p['ultima_conexion']) > time() - $min * 60;
        $p['altura_montaje_cm'] = (float)$p['altura_montaje_cm'];
        $p['umbral_desborde_cm'] = (float)$p['umbral_desborde_cm'];
        // Transparencia: estado del sensor (usado / calibración pendiente / sin eco / sin conexión) y últimas 24 h
        $p['estado_sensor'] = SensorEstado::deProto($db, ['id' => $p['id'], 'codigo' => $p['codigo'], 'ubicacion_verificada' => $p['ubicacion_verificada'], 'umbral_desborde_cm' => $p['umbral_desborde_cm']]);
        $p['serie_24h'] = SensorEstado::serie24h($db, ['id' => $p['id'], 'ubicacion_verificada' => $p['ubicacion_verificada']]);
        unset($p['id']);
    }
    unset($p);
} catch (BaseDatosError $e) {
    errorJson('Información insuficiente: la base de datos no está disponible.', 503, ['tipo_error' => $e->tipo]);
}

responderJson([
    'ok' => true,
    'generado_en' => ahoraIso(),
    'minutos_sin_conexion' => $min,
    'prototipos' => $protos,
    'lecturas' => $lecturas,
    'mqtt' => [
        'broker_wss' => 'wss://broker.hivemq.com:8884/mqtt',
        'temas' => ['aquaviva/Humedad', 'aquaviva/Temperatura', 'aquaviva/Distancia'],
        'prototipo_asignado' => 'AR-001',
        'aviso_publico' => $en
            ? 'Public test broker: anyone can publish on these topics. Live values are shown without being saved; only readings stored through the validated function count for the recommendation.'
            : 'Broker público de prueba: cualquiera puede publicar en estos temas. Los valores en vivo se muestran sin guardar; para la recomendación solo cuentan las lecturas guardadas por la función validada.',
    ],
    'notas' => $en
        ? ['Water level = mounting height minus distance. Mounting height, overflow threshold and GPS have not been measured on site yet: only the distance is reliable.',
           'The ESP-01 publishes on aquaviva/Humedad, aquaviva/Temperatura and aquaviva/Distancia; the bridge assigns them to AR-001.']
        : ['Nivel de agua = altura de montaje menos distancia. La altura de montaje, el umbral de desborde y el GPS aún no se han medido en el sitio: solo la distancia es fiable.',
           'El ESP-01 publica en aquaviva/Humedad, aquaviva/Temperatura y aquaviva/Distancia; el puente los asigna a AR-001.'],
]);
