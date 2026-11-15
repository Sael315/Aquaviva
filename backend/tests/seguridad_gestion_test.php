<?php
/**
 * Pruebas de seguridad de la gestión (parcelas, cultivos, calibración) EN LA BASE, sin crear cuentas reales:
 * todo ocurre dentro de una transacción que se deshace al final (0 filas de prueba).
 * Casos: visitante (anon), usuario con sesión que NO es del equipo, miembro del equipo (usuario ficticio en la transacción).
 * Uso: C:/xampp/php/php.exe -d extension=pdo_pgsql backend/tests/seguridad_gestion_test.php
 */
declare(strict_types=1);

define('AV_RAIZ', dirname(__DIR__, 2));
require AV_RAIZ . '/backend/config/env.php';
require AV_RAIZ . '/backend/config/constants.php';
require AV_RAIZ . '/backend/config/database.php';

$db = pdo();
$ok = 0;
$mal = 0;
function caso(string $nombre, bool $cumple, string $extra = ''): void
{
    global $ok, $mal;
    $cumple ? $ok++ : $mal++;
    echo ($cumple ? 'OK   ' : 'FALLA') . " $nombre" . ($extra !== '' ? " — $extra" : '') . "\n";
}
/** Ejecuta $sql en un savepoint; devuelve [true, fila] o [false, código SQLSTATE]. */
function intentar(PDO $db, string $sql, array $p = []): array
{
    $db->exec('savepoint s');
    try {
        $st = $db->prepare($sql);
        $st->execute($p);
        $f = $st->fetch();
        $db->exec('release savepoint s');
        return [true, $f];
    } catch (PDOException $e) {
        $db->exec('rollback to savepoint s');
        return [false, $e->getCode()];
    }
}

$poly = json_encode(['type' => 'Polygon', 'coordinates' => [[[-71.05, 19.55], [-71.04, 19.55], [-71.04, 19.56], [-71.05, 19.56], [-71.05, 19.55]]]]);
$sector = (int)$db->query('select id from public.sectores order by id limit 1')->fetchColumn();
$parcela = "select public.guardar_parcela(null, 'Prueba seguridad', :g::jsonb, 1.2, $sector, 'maiz', null, '[\"arroz\",\"maiz\"]'::jsonb, false, '{9,10}'::smallint[], 'ingreso', null, null) as id";
$etapas = json_encode([['etapa' => 'inicio', 'dias_inicio' => 0, 'dias_fin' => 30, 'sens_exceso' => .5, 'sens_deficit' => .5, 'fuente' => ''],
                       ['etapa' => 'final', 'dias_inicio' => 30, 'dias_fin' => 90, 'sens_exceso' => .4, 'sens_deficit' => .3, 'fuente' => 'Prueba']]);
$cultivo = "select public.guardar_cultivo('prueba_seg', 'Prueba', null, 'cultivo', 3::smallint, 3::smallint, 3::smallint, false, 'media', 90::smallint,
            3::smallint, 2::smallint, false, 3::smallint, 3::smallint, 3::smallint, '', '{}'::jsonb, :e::jsonb, '{arroz}') as id";
$calibrar = "select public.calibrar_prototipo('AR-001', 'maqueta', 100, 40, null, null, 1, false) as r";

$db->beginTransaction();
try {
    // Tablas: nadie (anon/authenticated) escribe directo
    foreach (['anon', 'authenticated'] as $rol) {
        $db->exec("set local role $rol");
        [$hecho, $c] = intentar($db, "insert into public.parcelas (sector_id, nombre, geojson) values ($sector, 'x', '{}'::jsonb) returning id");
        caso("$rol no inserta directo en parcelas", !$hecho, (string)$c);
        [$hecho, $c] = intentar($db, "update public.prototipos set altura_montaje_cm = 1 where codigo = 'AR-001' returning id");
        caso("$rol no actualiza directo prototipos", !$hecho, (string)$c);
        [$hecho, $c] = intentar($db, 'select * from public.calibraciones limit 1');
        caso("$rol no lee el historial (autor) directo", !$hecho, (string)$c);
        [$hecho, $c] = intentar($db, 'select * from public.equipo limit 1');
        caso("$rol no lee la tabla equipo", !$hecho, (string)$c);
        $db->exec('reset role');
    }

    // Visitante sin sesión: ni siquiera puede ejecutar las RPC
    $db->exec('set local role anon');
    foreach (['guardar_parcela' => [$parcela, [':g' => $poly]], 'guardar_cultivo' => [$cultivo, [':e' => $etapas]], 'calibrar_prototipo' => [$calibrar, []],
              'borrar_parcela' => ['select public.borrar_parcela(1)', []], 'borrar_cultivo' => ["select public.borrar_cultivo('x')", []]] as $n => [$sql, $p]) {
        [$hecho, $c] = intentar($db, $sql, $p);
        caso("visitante no ejecuta $n", !$hecho && $c === '42501', (string)$c);
    }
    $db->exec('reset role');

    // Con sesión pero fuera del equipo
    $uidFuera = '00000000-0000-4000-8000-0000000000f1';
    $uidEquipo = '00000000-0000-4000-8000-0000000000e1';
    $db->exec("insert into auth.users (id, instance_id, aud, role, email) values
               ('$uidFuera', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'fuera@prueba.invalid'),
               ('$uidEquipo', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'equipo@prueba.invalid')");
    $db->exec("insert into public.equipo (user_id, nombre) values ('$uidEquipo', 'Prueba')");
    $como = function (string $uid) use ($db) {
        $db->exec('set local role authenticated');
        $db->exec("select set_config('request.jwt.claims', '{\"sub\":\"$uid\",\"role\":\"authenticated\"}', true)");
    };
    $como($uidFuera);
    foreach (['guardar_parcela' => [$parcela, [':g' => $poly]], 'guardar_cultivo' => [$cultivo, [':e' => $etapas]], 'calibrar_prototipo' => [$calibrar, []],
              'borrar_parcela' => ['select public.borrar_parcela(1)', []]] as $n => [$sql, $p]) {
        [$hecho, $c] = intentar($db, $sql, $p);
        caso("sesión fuera del equipo no puede $n", !$hecho && $c === '42501', (string)$c);
    }
    $db->exec('reset role');

    // Miembro del equipo
    $como($uidEquipo);
    [$hecho, $f] = intentar($db, $parcela, [':g' => $poly]);
    caso('equipo crea parcela', $hecho, $hecho ? 'id ' . $f['id'] : (string)$f);
    $nueva = $hecho ? (int)$f['id'] : 0;
    [$hecho, $c] = intentar($db, "select public.guardar_parcela(1, 'Editar demo', :g::jsonb, 1, $sector, 'maiz', null, '[]'::jsonb, false, '{}', 'ingreso', null, null)", [':g' => $poly]);
    caso('equipo NO edita una parcela de ejemplo', !$hecho && $c === '42501', (string)$c);
    [$hecho, $c] = intentar($db, 'select public.borrar_parcela(1)');
    caso('equipo NO borra una parcela de ejemplo', !$hecho && $c === '42501', (string)$c);
    $fuera = json_encode(['type' => 'Polygon', 'coordinates' => [[[-70.0, 19.55], [-70.01, 19.55], [-70.01, 19.56], [-70.0, 19.55]]]]);
    [$hecho, $c] = intentar($db, $parcela, [':g' => $fuera]);
    caso('polígono fuera de Valverde rechazado', !$hecho && $c === '22023', (string)$c);
    [$hecho, $c] = intentar($db, str_replace("'Prueba seguridad'", "'<script>'||repeat('x',90)", $parcela), [':g' => $poly]);
    caso('nombre demasiado largo rechazado', !$hecho && $c === '22023', (string)$c);
    [$hecho, $f] = intentar($db, $cultivo, [':e' => $etapas]);
    caso('equipo crea cultivo con etapas contiguas', $hecho, $hecho ? '' : (string)$f);
    [$hecho, $c] = intentar($db, str_replace("'prueba_seg'", "'arroz'", $cultivo), [':e' => $etapas]);
    caso('cultivo de base (arroz) reservado', !$hecho && $c === '22023', (string)$c);
    $hueco = json_encode([['etapa' => 'a', 'dias_inicio' => 0, 'dias_fin' => 30, 'sens_exceso' => .5, 'sens_deficit' => .5],
                          ['etapa' => 'bb', 'dias_inicio' => 40, 'dias_fin' => 90, 'sens_exceso' => .5, 'sens_deficit' => .5]]);
    [$hecho, $c] = intentar($db, str_replace("'prueba_seg'", "'prueba_hueco'", $cultivo), [':e' => $hueco]);
    caso('etapas con hueco rechazadas', !$hecho && $c === '22023', (string)$c);
    [$hecho, $f] = intentar($db, $calibrar);
    caso('equipo calibra (maqueta 100/40)', $hecho, $hecho ? (string)$f['r'] : (string)$f);
    $db->exec('reset role');
    $h = $db->query("select count(*) from public.calibraciones c join public.prototipos p on p.id = c.prototipo_id where p.codigo = 'AR-001' and c.creado_por = '$uidEquipo'")->fetchColumn();
    caso('la calibración queda en el historial', (int)$h === 1);
    $como($uidEquipo);
    [$hecho, $c] = intentar($db, "select public.calibrar_prototipo('AR-001', 'real', 100, 150, null, null, 1, false)");
    caso('umbral mayor que la altura rechazado', !$hecho && $c === '22023', (string)$c);
    [$hecho, $c] = intentar($db, "select public.calibrar_prototipo('AR-001', 'maqueta', null, 40, null, null, 1, true)");
    caso('«usar la lectura actual» sin lecturas recientes da error claro', !$hecho && $c === 'P0002', (string)$c);
    if ($nueva) {
        [$hecho, $c] = intentar($db, "select public.borrar_parcela($nueva)");
        caso('equipo borra su parcela', $hecho, $hecho ? '' : (string)$c);
    }
    $db->exec('reset role');
} finally {
    $db->rollBack();   // nada de esto queda en la base
}
$resto = $db->query("select (select count(*) from public.parcelas where nombre = 'Prueba seguridad') + (select count(*) from public.cultivos where slug like 'prueba_%')
                          + (select count(*) from auth.users where email like '%@prueba.invalid')
                          + (select count(*) from public.calibraciones where creado_por in ('00000000-0000-4000-8000-0000000000e1', '00000000-0000-4000-8000-0000000000f1'))")->fetchColumn();
caso('0 filas de prueba tras deshacer', (int)$resto === 0);
echo "\n$ok OK, $mal fallas\n";
exit($mal ? 1 : 0);
