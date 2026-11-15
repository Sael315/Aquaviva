<?php
/**
 * Prototipos: ?route=prototipos. Estado de cada sensor, lecturas GUARDADAS (api/prototipos) y panel EN VIVO por MQTT (sin guardar).
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'prototipos';
$bodyClass = 'vista-app';
$titulo = t('proto.titulo');
$descripcion = t('proto.descripcion');
$headExtra = '<script src="https://unpkg.com/mqtt@5.10.1/dist/mqtt.min.js"></script>'
    . '<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>'
    . '<script defer src="' . e(asset('js/gestion.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/prototipos.js')) . '"></script>';

$cfg = ['lang' => av_lang(), 'api' => url('api/prototipos', ['lang' => av_lang()]), 'ficha' => url('parcela')];

$recorrido = [
    ['#proto-h1', 'proto.rec1_t', 'proto.rec1_x'],
    ['#proto-lista', 'proto.rec2_t', 'proto.rec2_x'],
    ['#proto-vivo', 'proto.rec3_t', 'proto.rec3_x'],
    ['#proto-sat', 'proto.rec4_t', 'proto.rec4_x'],
];

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<style>
  .p-chip { display:inline-flex; align-items:center; gap:.4rem; min-height:32px; padding:2px 12px; border-radius:999px; font-size:.875rem; font-weight:500; border:1.5px solid rgba(17,51,72,.55); background:#F6F1E4; color:#113348; }
  .p-on   { background:#4F5936; color:#ECE2CC; border-color:#4F5936; }
  .p-off  { background:#6B4C37; color:#ECE2CC; border-color:#6B4C37; }
  .p-ina  { background:transparent; border-style:dashed; }
  .p-dato { border-radius:24px; background:#F6F1E4; color:#113348; padding:24px; }
  .p-dato-mal { outline:3px solid #6B4C37; outline-offset:-3px; background:repeating-linear-gradient(135deg,#F6F1E4 0 10px,#EADFC4 10px 20px); }
  .p-punto { display:inline-block; width:12px; height:12px; border-radius:999px; background:#6B7378; }
  .p-punto-ok { background:#657046; box-shadow:0 0 0 4px rgba(101,112,70,.35); }
  @media (prefers-reduced-motion: no-preference) { .p-punto-ok { animation: p-pulso 2s ease-in-out infinite; } }
  @keyframes p-pulso { 50% { box-shadow:0 0 0 7px rgba(101,112,70,.12); } }
</style>

<main id="contenido" class="contenedor pb-16 pt-24 sm:pt-28"
      x-data="protoVista(<?= e(json_encode($cfg, JSON_UNESCAPED_SLASHES)) ?>)">

  <section class="on-dark rounded-[28px] bg-azul-900 p-6 sm:rounded-[32px] sm:p-10" aria-labelledby="proto-h1">
    <h1 id="proto-h1" class="font-display text-3xl font-light sm:text-4xl"><?= t('proto.h1') ?></h1>
    <p class="lectura mt-3 text-lg leading-relaxed"><?= t('proto.intro') ?></p>
  </section>

  <!-- Carga / error -->
  <div x-show="cargando" class="tarjeta mt-6 bg-arena-50 p-8 text-center" role="status"><p class="font-display text-lg"><?= t('proto.cargando') ?></p></div>
  <div x-show="!cargando && error" x-cloak class="tarjeta mt-6 border-2 border-tierra-700 bg-arena-50 p-6" role="alert">
    <p class="font-display text-lg font-medium"><?= t('proto.error') ?></p>
    <p class="mt-1 text-sm"><?= t('proto.error_t') ?></p>
    <button type="button" class="btn-pill mt-3" @click="cargar()"><?= t('proto.reintentar') ?></button>
  </div>

  <!-- EN VIVO (MQTT): lo primero que se ve -->
  <section class="mt-6" id="proto-vivo" aria-labelledby="proto-vivo-h">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h2 id="proto-vivo-h" class="font-display text-2xl font-light"><?= t('proto.vivo_t') ?></h2>
      <span class="inline-flex items-center gap-2 rounded-full bg-arena px-4 py-2 text-base font-medium text-azul-900" role="status">
        <span class="p-punto" :class="mq.estado === 'conectado' && mq.ultimo ? 'p-punto-ok' : ''" aria-hidden="true"></span>
        <span x-text="mq.estado === 'conectado' && !mq.ultimo ? t('proto.mq_espera') : t('proto.mq_' + mq.estado)"></span>
      </span>
    </div>
    <p class="lectura mt-2"><?= t('proto.vivo_rotulo') ?> <?= t('proto.vivo_para') ?></p>

    <div class="mt-4 rounded-2xl bg-arena px-4 py-3 text-sm text-azul-900" x-show="mq.estado === 'error'" x-cloak role="alert">
      <p class="font-medium"><?= t('proto.mq_fallo') ?></p>
      <p><?= t('proto.mq_fallo_t') ?></p>
      <button type="button" class="btn-pill mt-2" @click="conectar()"><?= t('proto.reintentar') ?></button>
    </div>

    <div class="mt-6 grid gap-6 sm:grid-cols-3">
      <template x-for="k in ['humedad','temperatura','distancia']" :key="k">
        <div class="p-dato" :class="vivo[k].fuera ? 'p-dato-mal' : ''">
          <p class="text-base font-medium" x-text="t('proto.' + k)"></p>
          <p class="font-display text-4xl font-medium"><span x-text="vivo[k].valor === null ? '--' : vivo[k].valor"></span> <span class="text-lg" x-text="UNIDAD[k]"></span></p>
          <p class="mt-1 flex items-center gap-1.5 text-sm font-medium" x-show="vivo[k].fuera">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 4l9 16H3zM12 10v4M12 17h.01"/></svg>
            <span x-text="t('proto.fuera_rango', {a: RANGO[k][0], b: RANGO[k][1], u: UNIDAD[k]})"></span></p>
          <p class="mt-1 text-sm" x-text="vivo[k].hora ? t('proto.ultimo_msg') + ' ' + vivo[k].hora : t('proto.sin_msg')"></p>
        </div>
      </template>
    </div>

    <!-- Un solo aviso discreto por vista -->
    <p class="mt-6 flex items-start gap-2 text-sm leading-relaxed" role="note">
      <svg class="mt-0.5 flex-none" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
      <span class="lectura"><?= t('proto.prueba_aviso') ?></span></p>

    <details class="mt-4">
      <summary class="min-h-[44px] cursor-pointer py-2 font-medium"><?= t('proto.ver_mas') ?></summary>
      <div class="lectura grid gap-3 text-sm leading-relaxed">
        <p><strong class="font-medium"><?= t('proto.publico_t') ?></strong> <span x-text="avisoPublico || t('proto.publico_def')"></span> <span x-show="!avisoPublico"><?= t('proto.solo_guardadas') ?></span></p>
        <p><?= t('proto.asignado') ?> <strong class="font-medium">AR-001</strong>. <?= t('proto.temas') ?>
          <code class="rounded bg-arena px-1.5 py-0.5 text-azul-900">aquaviva/Humedad</code>
          <code class="rounded bg-arena px-1.5 py-0.5 text-azul-900">aquaviva/Temperatura</code>
          <code class="rounded bg-arena px-1.5 py-0.5 text-azul-900">aquaviva/Distancia</code></p>
        <p><?= t('proto.rangos_nota') ?></p>
        <p x-show="mq.ultimo"><?= t('proto.ultimo_msg') ?>: <span x-text="mq.ultimo"></span></p>
      </div>
    </details>
  </section>

  <!-- Lista de prototipos -->
  <section class="mt-16" id="proto-lista" aria-labelledby="proto-lista-h" x-show="datos" x-cloak>
    <h2 id="proto-lista-h" class="font-display text-2xl font-light"><?= t('proto.lista_t') ?></h2>
    <ul class="mt-6 grid gap-6 lg:grid-cols-3">
      <template x-for="p in prototipos" :key="p.codigo">
        <li class="tarjeta flex flex-col bg-arena-50 p-6">
          <div class="flex items-start justify-between gap-2">
            <div>
              <p class="font-display text-2xl font-medium" x-text="p.codigo"></p>
              <p class="text-sm" x-text="p.nombre"></p>
            </div>
            <span class="p-chip" :class="claseEstado(p)">
              <span class="h-4 w-4" x-html="iconoEstado(p)"></span><span x-text="textoEstado(p)"></span></span>
          </div>
          <dl class="mt-4 grid gap-1 text-sm">
            <div><dt class="inline font-medium"><?= t('proto.parcela') ?>:</dt>
              <dd class="inline"><a class="enlace" :href="fichaUrl(p.parcela_id)" x-show="p.parcela_id" x-text="p.parcela"></a><span x-show="!p.parcela_id"><?= t('proto.sin_parcela') ?></span></dd></div>
            <div><dt class="inline font-medium"><?= t('proto.sector') ?>:</dt> <dd class="inline" x-text="p.sector || '—'"></dd></div>
            <div><dt class="inline font-medium"><?= t('proto.ultima_conexion') ?>:</dt> <dd class="inline" x-text="fecha(p.ultima_conexion)"></dd></div>
          </dl>
          <div class="mt-4 flex flex-wrap gap-2" x-show="!p.ubicacion_verificada">
            <span class="p-chip">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11zM12 7v4M12 13.500h.01"/></svg>
              <?= t('proto.sin_verificar') ?></span>
          </div>

          <!-- Transparencia del sensor: estado, hora y fuente, últimas 24 h -->
          <div class="mt-4" x-show="p.estado_sensor">
            <?php $sensorExpr = 'p.estado_sensor'; $serieExpr = 'p.serie_24h'; $canvasId = "'sen-graf-' + p.codigo"; $compacto = false;
            require AV_RAIZ . '/frontend/partials/sensor_estado.php'; ?>
          </div>

          <!-- Calibración: tipo, medidas, historial y formulario (equipo) -->
          <div class="mt-6 border-t border-azul-900/15 pt-4" :id="'cal-' + p.codigo">
            <h3 class="font-display text-lg font-medium"><?= t('cal.titulo') ?></h3>
            <p class="mt-1 text-sm" x-text="avCal.tipo(p.calibracion_tipo) + (p.calibracion_tipo !== 'provisional' ? ' · ' + t('cal.medidas', {a: p.altura_montaje_cm, u: p.umbral_desborde_cm}) : '')"></p>
            <?php $calExpr = "{codigo: p.codigo, tipo: p.calibracion_tipo, altura: p.calibracion_tipo !== 'provisional' ? p.altura_montaje_cm : '', umbral: p.calibracion_tipo !== 'provisional' ? p.umbral_desborde_cm : '', lat: p.lat, lon: p.lon, parcela: p.parcela_id, distancia: ultima(p) ? ultima(p).distancia_cm : null}";
            $histExpr = 'p.calibraciones'; $calMapa = false;
            require AV_RAIZ . '/frontend/partials/calibrar.php'; ?>
          </div>

          <!-- Última lectura guardada -->
          <template x-if="ultima(p)">
            <div class="mt-4 rounded-2xl bg-arena p-4">
              <p class="text-sm"><?= t('proto.ultima_guardada') ?> · <span x-text="fecha(ultima(p).ts)"></span></p>
              <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                <div><dt><?= t('proto.distancia') ?></dt><dd class="font-display font-medium" :class="ultima(p).distancia_cm === null ? 'text-base leading-snug' : 'text-lg'" x-text="ultima(p).distancia_cm === null ? t('proto.sin_eco') : ultima(p).distancia_cm + ' cm'"></dd></div>
                <div><dt><?= t('proto.temperatura') ?></dt><dd class="font-display text-lg font-medium" x-text="ultima(p).temperatura_c === null ? '—' : ultima(p).temperatura_c + ' °C'"></dd></div>
                <div><dt><?= t('proto.humedad') ?></dt><dd class="font-display text-lg font-medium" x-text="ultima(p).humedad_rel === null ? '—' : ultima(p).humedad_rel + ' %'"></dd></div>
              </dl>
              <p class="mt-2 text-sm" x-show="p.estado_sensor && p.estado_sensor.nivel_usado_cm !== null"><strong class="font-medium"><?= t('proto.nivel') ?>:</strong>
                <span x-text="p.estado_sensor ? p.estado_sensor.nivel_usado_cm + ' cm · ' + avSensor.calibracion(p.estado_sensor) : ''"></span></p>
            </div>
          </template>

          <h3 class="mt-6 font-display text-lg font-medium"><?= t('proto.guardadas') ?></h3>
          <template x-if="!lecturas(p).length">
            <p class="mt-1 rounded-2xl border border-dashed border-azul-900/40 p-3 text-sm"><strong class="font-medium"><?= t('proto.vacio') ?></strong> <?= t('proto.vacio_t') ?></p>
          </template>
          <template x-if="lecturas(p).length">
            <div class="mt-1">
              <div class="relative h-44"><canvas :id="'graf-' + p.codigo" role="img" :aria-label="t('proto.graf_aria', {c: p.codigo})"></canvas></div>
              <p class="mt-2 text-sm leading-snug" x-show="!p.ubicacion_verificada"><?= t('proto.nivel_oculto') ?></p>
              <details class="mt-2 text-sm">
                <summary class="min-h-[44px] cursor-pointer py-2"><?= t('proto.tabla') ?></summary>
                <ul class="grid gap-1">
                  <template x-for="l in lecturas(p).slice(0, 10)" :key="l.ts"><li x-text="fecha(l.ts) + ' · ' + t('proto.distancia') + ' ' + (l.distancia_cm === null ? t('proto.sin_eco') : l.distancia_cm + ' cm') + (l.temperatura_c !== null ? ' · ' + l.temperatura_c + ' °C' : '') + (l.humedad_rel !== null ? ' · ' + l.humedad_rel + ' %' : '')"></li></template>
                </ul>
              </details>
            </div>
          </template>
        </li>
      </template>
    </ul>
    <ul class="lectura mt-6 grid list-disc gap-1 pl-5 text-sm leading-relaxed" x-show="notas.length">
      <template x-for="n in notas" :key="n"><li x-text="n"></li></template>
    </ul>
  </section>

  <!-- Satélite vs tierra -->
  <section class="mt-16" id="proto-sat" aria-labelledby="proto-sat-h">
    <h2 id="proto-sat-h" class="font-display text-2xl font-light"><?= t('proto.sat_t') ?></h2>
    <p class="lectura mt-2"><?= t('proto.sat_c') ?></p>
    <details class="mt-4">
      <summary class="min-h-[44px] cursor-pointer py-2 font-medium"><?= t('proto.ver_mas') ?></summary>
      <div class="mt-2 grid gap-6 md:grid-cols-2">
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="flex items-center gap-2 font-display text-lg font-medium">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M4 12a8 8 0 0 1 16 0M1 12C1 6 6 2 12 2s11 4 11 10"/></svg>
            <?= t('proto.sat_a_t') ?></h3>
          <p class="mt-2 text-base leading-relaxed"><?= t('proto.sat_a') ?></p>
        </div>
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="flex items-center gap-2 font-display text-lg font-medium">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/></svg>
            <?= t('proto.sat_b_t') ?></h3>
          <p class="mt-2 text-base leading-relaxed"><?= t('proto.sat_b') ?></p>
        </div>
      </div>
    </details>
  </section>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
