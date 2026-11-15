<?php
/** Panel: ?route=dashboard. Datos de api/parcelas (Alpine, dashboard.js), se renuevan cada 60 s. */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'dashboard';
$bodyClass = 'vista-app';
$titulo = t('dash.titulo_pagina');
$descripcion = t('dash.sub');
$headExtra = '<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script><script defer src="' . e(asset('js/gestion.js')) . '"></script><script defer src="' . e(asset('js/dashboard.js')) . '"></script>'
    . '<style>'
    . '.dchip{display:inline-flex;align-items:center;gap:.375rem;min-height:32px;padding:4px 12px;border-radius:999px;font-size:.875rem;line-height:1.25;border:1.5px solid transparent;color:#ECE2CC}'
    . '.dchip-seco{background:#6B4C37}.dchip-optimo{background:#4F5936}.dchip-humedo{background:#024B75}'
    . '.dchip-saturado{background:repeating-linear-gradient(135deg,#113348 0 8px,#0A3F5E 8px 16px)}'
    . '.dchip-insuficiente{background:transparent;border-style:dashed;border-color:#113348;color:#113348}'
    . '.dchip-r-ok{background:#D8CBAA;border-color:#4F5936;color:#113348}.dchip-r-prec{background:#D8CBAA;border-color:#6B4C37;color:#113348}'
    . '.dchip-r-rest{background:#6B4C37;color:#ECE2CC}.dchip-r-no{background:#113348;color:#ECE2CC}'
    . '.dchip-on{background:#4F5936}.dchip-down{background:#6B4C37}.dchip-off{background:transparent;border-style:dashed;border-color:#113348;color:#113348}'
    . '.dsk{background:rgba(17,51,72,.12);border-radius:12px}'
    . '.dash-tabla th,.dash-tabla td{padding:12px 16px;text-align:left;vertical-align:top}'
    . '</style>';

$ico = static fn(string $p, int $s = 16, string $sw = '2'): string =>
    '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
$check = $ico('<path d="M5 13l4 4L19 7"/>', 16, '2.4');

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor contenido pb-24 pt-28 sm:pt-32"
      x-data="dashboardVista({lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>'})">
  <?php require AV_RAIZ . '/frontend/partials/escenario.php'; ?>

  <!-- Encabezado: la pregunta -->
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-8" aria-labelledby="dash-h1">
    <p class="text-base text-arena/90" x-text="fechaHoy()"><?= t('dash.titulo_pagina') ?></p>
    <h1 id="dash-h1" class="mt-3 max-w-3xl font-display text-[clamp(2rem,5vw,3.25rem)] font-light leading-[1.05]"><?= t('dash.pregunta') ?></h1>
    <p class="mt-4 max-w-[65ch] text-lg leading-normal"><?= t('dash.sub') ?></p>
    <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3">
      <a href="<?= e(url('mapa', ['nueva' => '1'])) ?>" class="btn-pill btn-pill-claro"><?= t('pp.agregar') ?> <span aria-hidden="true">+</span></a>
      <a href="<?= e(url('mapa', ['reportar' => '1'])) ?>" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4"><?= t('rep.reportar_largo') ?></a>
    </div>
  </section>

  <!-- Un solo aviso discreto -->
  <p class="mt-6 flex max-w-[75ch] items-start gap-2 text-sm leading-normal text-arena/90" role="status">
    <?= str_replace('<svg ', '<svg class="mt-0.5 shrink-0" ', $ico('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>', 16)) ?>
    <span><?= t('dash.ejemplo_aviso') ?> <span x-show="d" x-cloak x-text="textoActualizado()"></span></span></p>

  <!-- Cargando: esqueleto -->
  <div x-show="cargando" role="status" aria-live="polite">
    <p class="mt-10 font-display text-lg"><?= t('dash.cargando') ?></p>
    <div class="mt-4 grid gap-6 md:grid-cols-2 lg:grid-cols-3" aria-hidden="true">
      <?php for ($i = 0; $i < 6; $i++): ?>
        <div class="tarjeta animate-pulse bg-arena-50 p-6 ring-1 ring-azul-900/10 motion-reduce:animate-none">
          <div class="dsk h-5 w-1/3"></div><div class="dsk mt-4 h-4 w-2/3"></div><div class="dsk mt-6 h-9 w-4/5"></div>
          <div class="dsk mt-4 h-4 w-full"></div><div class="mt-5 flex gap-2"><div class="dsk h-8 w-24"></div><div class="dsk h-8 w-20"></div></div>
        </div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- Error sin datos -->
  <div x-show="error && !d" x-cloak class="tarjeta mt-10 border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <div class="flex items-start gap-3">
      <?= str_replace('<svg ', '<svg class="mt-1 shrink-0 text-tierra-700" ', $ico('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>', 28, '1.7')) ?>
      <div>
        <h2 class="font-display text-2xl font-medium"><?= t('dash.sin_info') ?></h2>
        <p class="mt-2 max-w-[65ch] text-base leading-normal"><?= t('dash.error') ?></p>
        <button type="button" class="btn-pill mt-4" @click="reintentar()"><?= t('dash.reintentar') ?></button>
      </div>
    </div>
  </div>

  <template x-if="d">
    <div>
      <p x-show="errorViejo" x-cloak class="mt-4 flex flex-wrap items-center gap-2 text-sm" role="status">
        <?= $ico('<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>', 16) ?>
        <span><?= t('dash.error_viejo') ?></span>
        <button type="button" class="enlace min-h-[44px] font-medium" @click="reintentar()"><?= t('dash.reintentar') ?></button></p>

      <!-- Parcelas -->
      <section id="dash-parcelas" class="mt-10 scroll-mt-28" aria-labelledby="dash-par">
        <h2 id="dash-par" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.parcelas') ?></h2>

        <div class="mt-6 flex flex-wrap items-end gap-x-8 gap-y-6">
          <div role="group" aria-label="<?= e(t('dash.filtro_region')) ?>">
            <p class="mb-2 text-sm font-medium"><?= t('dash.filtro_region') ?></p>
            <div class="flex flex-wrap gap-2">
              <button type="button" class="pill-toggle" :aria-pressed="region === ''" @click="region = ''">
                <?= t('dash.todas') ?></button>
              <template x-for="r in regiones()" :key="r.slug">
                <button type="button" class="pill-toggle" :aria-pressed="region === r.slug" @click="region = r.slug">
                  <span x-text="r.nombre"></span></button>
              </template>
            </div>
          </div>
          <label class="grid gap-2 text-sm font-medium"><?= t('dash.filtro_cultivo') ?>
            <select class="campo min-w-[12rem] text-base font-normal" x-model="cultivo">
              <option value=""><?= t('dash.todos') ?></option>
              <template x-for="c in cultivosActuales()" :key="c"><option :value="c" x-text="nCultivo(c)"></option></template>
            </select></label>
          <button type="button" class="enlace min-h-[44px] text-base" x-show="hayFiltro()" x-cloak @click="limpiar()"><?= t('dash.quitar_filtro') ?></button>
        </div>
        <p class="mt-6 text-sm" role="status" x-text="mostrando()"></p>

        <p x-show="!filtradas().length" x-cloak class="tarjeta mt-4 bg-arena-50 p-6 text-base"><?= t('dash.sin_resultados') ?></p>

        <ul class="mt-4 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
          <template x-for="p in filtradas()" :key="p.id">
            <li class="tarjeta flex flex-col bg-arena-50 p-6 ring-1 ring-azul-900/10">
              <p class="text-sm leading-normal">
                <span x-show="p.es_demo"><?= t('dash.parcela_ejemplo') ?> · </span><span x-text="nombreCorto(p)"></span></p>
              <p class="text-sm leading-normal" x-text="p.region_nombre + (p.sector_nombre ? ' · ' + p.sector_nombre : '')"></p>

              <p class="mt-6 text-sm"><?= t('dash.sugerido') ?></p>
              <p class="mt-1 flex items-center gap-3 font-display text-[1.75rem] font-medium leading-tight sm:text-3xl">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-azul-900 text-arena">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoAccion(p.accion)"></svg></span>
                <span x-text="p.cultivo_sugerido_nombre || '<?= e(t('dash.sin_info')) ?>'"></span>
              </p>
              <p class="mt-2 text-base leading-normal"><strong class="font-medium" x-text="nAccion(p.accion)"></strong>
                <span x-show="p.cultivo_actual"> · <?= t('dash.hoy_tiene') ?> <span x-text="nCultivo(p.cultivo_actual)"></span></span></p>
              <p class="mt-2 text-base leading-normal" x-show="fraseVentana(p)" x-text="fraseVentana(p)"></p>

              <ul class="mt-4 flex flex-wrap gap-2">
                <li class="dchip" :class="'dchip-' + p.estado">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoEstado(p.estado)"></svg>
                  <span x-text="nEstado(p.estado)"></span></li>
                <li class="dchip" :class="'dchip-' + claseRest(p)">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoRest(p)"></svg>
                  <span x-text="nRest(p)"></span></li>
              </ul>
              <p class="mt-3 text-sm"><?= t('dash.confianza') ?>: <span x-text="nConf(p.confianza)"></span></p>
              <p class="mt-2 text-sm leading-normal" x-show="avisoCalidad(p)" x-text="avisoCalidad(p)"></p>

              <a :href="urlFicha(p.id)" class="btn-pill mt-auto w-full" style="margin-top:1.5rem">
                <?= t('dash.ver_ficha') ?><span class="sr-only" x-text="': ' + nombreCorto(p)"></span></a>
            </li>
          </template>
        </ul>
      </section>

      <!-- Regiones -->
      <section class="mt-16" aria-labelledby="dash-reg">
        <h2 id="dash-reg" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.regiones') ?></h2>
        <div class="mt-6 grid gap-6 md:grid-cols-3">
          <template x-for="r in regiones()" :key="r.slug">
            <article class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10">
              <div class="flex items-baseline justify-between gap-3">
                <h3 class="font-display text-2xl font-medium" x-text="r.nombre"></h3>
                <p class="text-base" x-text="nParcelas(r.parcelas)"></p>
              </div>
              <ul class="mt-4 flex flex-wrap gap-2" aria-label="<?= e(t('dash.estado')) ?>">
                <template x-for="s in estadosDe(r)" :key="s.k">
                  <li class="dchip" :class="'dchip-' + s.k">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoEstado(s.k)"></svg>
                    <span><strong class="font-medium" x-text="s.n"></strong> <span x-text="nEstado(s.k)"></span></span>
                  </li>
                </template>
                <li x-show="!estadosDe(r).length" class="dchip dchip-insuficiente"><?= t('dash.sin_info') ?></li>
              </ul>
            </article>
          </template>
        </div>
      </section>

      <!-- Prototipos -->
      <section class="mt-16" aria-labelledby="dash-proto">
        <h2 id="dash-proto" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.proto') ?></h2>
        <p class="mt-2 max-w-[65ch] text-base leading-normal"><?= t('dash.proto_intro') ?></p>
        <ul class="tarjeta mt-6 divide-y divide-azul-900/15 bg-arena-50 px-6">
          <template x-for="x in prototipos().filter(function (q) { return q.activo; })" :key="x.codigo">
            <li class="py-4" x-data="{
                abierto: false, vivo: { distancia: undefined, temperatura: null, humedad: null }, hora: null, mq: 'apagado', cerrar: null, ahora: Date.now(),
                init() { setInterval(() => { this.ahora = Date.now(); }, 5000); },
                alternar() {
                  this.abierto = !this.abierto;
                  if (this.abierto && !this.cerrar) {
                    this.cerrar = avVivo.conectar((k, v) => { this.vivo[k] = v; this.hora = new Date(); this.ahora = Date.now(); }, (e) => { this.mq = e; });
                    this.$nextTick(() => { if (window.avSensor && x.serie_24h) { avSensor.dibujar('dash-graf-' + x.codigo, x.serie_24h, x.estado_sensor); } });
                  }
                },
                get hayVivo() { return !!this.hora && (this.ahora - this.hora.getTime()) < 300000; },
                nivelVivo() { const c = x.estado_sensor && x.estado_sensor.calibracion; if (this.vivo.distancia === undefined || !c || c.altura_cm == null) return null;
                  return this.vivo.distancia === null ? 0 : Math.max(0, Math.round((c.altura_cm - this.vivo.distancia) * 10) / 10); }
              }">
              <button type="button" class="flex w-full min-h-[44px] items-center justify-between gap-4 text-left" @click="alternar()" :aria-expanded="abierto">
                <span><span class="mr-2 inline-block w-4" aria-hidden="true" x-text="abierto ? '▾' : '▸'"></span><strong class="font-display text-lg font-medium" x-text="x.codigo"></strong> · <span x-text="x.nombre"></span>
                  <span class="block pl-6 text-sm" x-text="'<?= e(t('dash.p.ultima')) ?>: ' + lecturaProto(x)"></span></span>
                <span class="dchip w-fit flex-none" :class="'dchip-' + claveProto(x)"><span x-text="nProto(x)"></span></span>
              </button>
              <div :style="abierto ? '' : 'display:none'" style="display:none" class="mt-4 grid min-w-0 grid-cols-1 gap-5 pl-0 sm:pl-6">
                <!-- EN VIVO -->
                <div>
                  <p class="flex items-center gap-2 text-sm font-medium"><span class="dp-punto" :class="hayVivo ? 'dp-punto-on' : ''" aria-hidden="true"></span>
                    <span x-text="hayVivo ? t('dp.vivo', { h: hora.toLocaleTimeString(lang === 'en' ? 'en-US' : 'es-DO') }) : t('dp.sin_vivo', { h: lecturaProto(x) })"></span></p>
                  <dl class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4" x-show="hayVivo">
                    <div class="dp-dato"><dt><?= t('mapa.sen_v_distancia') ?></dt><dd x-text="vivo.distancia === undefined ? '—' : (vivo.distancia === null ? t('sen.sin_eco_corto') : vivo.distancia + ' cm')"></dd></div>
                    <div class="dp-dato"><dt><?= t('mapa.sen_v_nivel') ?></dt><dd x-text="nivelVivo() === null ? '—' : nivelVivo() + ' cm'"></dd></div>
                    <div class="dp-dato"><dt><?= t('mapa.sen_v_temperatura') ?></dt><dd x-text="vivo.temperatura === null ? '—' : vivo.temperatura + ' °C'"></dd></div>
                    <div class="dp-dato"><dt><?= t('mapa.sen_v_humedad') ?></dt><dd x-text="vivo.humedad === null ? '—' : vivo.humedad + ' %'"></dd></div>
                  </dl>
                </div>
                <!-- ÚLTIMA LECTURA GUARDADA -->
                <template x-if="x.estado_sensor && x.estado_sensor.ultima">
                  <div>
                    <p class="text-sm font-medium" x-text="t('dp.guardada', { f: fechaExacta(x.estado_sensor.ultima.ts) })"></p>
                    <dl class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                      <div class="dp-dato"><dt><?= t('mapa.sen_v_distancia') ?></dt><dd x-text="x.estado_sensor.ultima.distancia_cm === null ? t('sen.sin_eco_corto') : x.estado_sensor.ultima.distancia_cm + ' cm'"></dd></div>
                      <div class="dp-dato"><dt><?= t('mapa.sen_v_nivel') ?></dt><dd x-text="x.estado_sensor.ultima.nivel_agua_cm == null ? '—' : x.estado_sensor.ultima.nivel_agua_cm + ' cm'"></dd></div>
                      <div class="dp-dato"><dt><?= t('mapa.sen_v_temperatura') ?></dt><dd x-text="x.estado_sensor.ultima.temperatura_c == null ? '—' : x.estado_sensor.ultima.temperatura_c + ' °C'"></dd></div>
                      <div class="dp-dato"><dt><?= t('mapa.sen_v_humedad') ?></dt><dd x-text="x.estado_sensor.ultima.humedad_rel == null ? '—' : x.estado_sensor.ultima.humedad_rel + ' %'"></dd></div>
                    </dl>
                    <p class="mt-2 text-sm" x-text="x.estado_sensor.en_calculo ? t('dp.usada_si') : t('dp.usada_no')"></p>
                  </div>
                </template>
                <p class="text-sm" x-show="x.estado_sensor"><span class="font-medium"><?= t('mapa.sen_calibracion') ?>:</span> <span x-text="x.estado_sensor ? avSensor.calibracion(x.estado_sensor) || t('mapa.sen_cal_sin_datos') : ''"></span></p>
                <p class="text-sm" x-show="x.parcela_id"><span class="font-medium"><?= t('mapa.sen_parcela') ?>:</span> <span x-text="parcelaDe(x.parcela_id)"></span></p>
                <div x-show="(x.serie_24h || []).length">
                  <p class="text-sm font-medium"><?= t('sen.grafica_t') ?></p>
                  <div class="relative mt-2 h-40"><canvas :id="'dash-graf-' + x.codigo" role="img" aria-label="<?= e(t('sen.grafica_aria')) ?>"></canvas></div>
                </div>
                <div class="flex flex-wrap gap-x-6 gap-y-2">
                  <a class="btn-pill" x-show="x.parcela_id" :href="urlFicha(x.parcela_id)"><?= t('dp.ver_ficha') ?> <span aria-hidden="true">→</span></a>
                  <a class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" :href="raiz + '?route=mapa&lang=' + lang"><?= t('dp.ver_mapa') ?></a>
                </div>
              </div>
            </li>
          </template>
        </ul>
      </section>

      <!-- Frescura de las fuentes -->
      <section class="mt-16" aria-labelledby="dash-fr" id="dash-fr">
        <h2 id="dash-fr-t" class="sr-only"><?= t('dash.frescura') ?></h2>
        <h2 aria-hidden="true" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.frescura') ?></h2>
        <p class="mt-2 max-w-[65ch] text-base leading-normal"><?= t('dash.frescura_intro') ?></p>
        <ul class="tarjeta mt-6 divide-y divide-azul-900/15 bg-arena-50 px-6">
          <template x-for="f in fuentesDetalle()" :key="f.clave">
            <li class="py-3">
              <details class="df">
                <summary class="flex min-h-[44px] cursor-pointer flex-wrap items-center justify-between gap-x-4 gap-y-1">
                  <span><span class="df-flecha mr-2 inline-block w-4" aria-hidden="true"></span><strong class="font-medium" x-text="f.nombre"></strong>
                    <span class="block pl-6 text-sm" x-text="f.frescura === 'estatico' ? t('df.estatico') : t('df.dato', { f: fechaCorta(f.ultimo_dato) })"></span></span>
                  <span class="df-chip" :class="'df-' + f.frescura" x-text="t('df.fr_' + f.frescura)"></span>
                </summary>
                <div class="mt-3 grid gap-3 pl-0 text-sm leading-normal sm:pl-6">
                  <ul class="grid gap-1" x-show="f.valores.length">
                    <template x-for="v in f.valores" :key="v.donde"><li><span class="font-medium" x-text="v.donde"></span>: <span x-text="v.valor"></span></li></template>
                  </ul>
                  <p x-show="f.historial" x-text="f.historial ? t('df.historial', { d: f.historial.desde, n: f.historial.pasadas }) : ''"></p>
                  <dl class="grid gap-x-6 gap-y-1 sm:grid-cols-2">
                    <div><dt class="inline font-medium"><?= t('df.fecha_dato') ?>:</dt> <dd class="inline" x-text="fechaCorta(f.ultimo_dato) || '—'"></dd></div>
                    <div><dt class="inline font-medium"><?= t('df.obtenido') ?>:</dt> <dd class="inline" x-text="fechaHora(f.obtenido_en) || '—'"></dd></div>
                    <div><dt class="inline font-medium"><?= t('df.resolucion') ?>:</dt> <dd class="inline" x-text="f.resolucion"></dd></div>
                    <div><dt class="inline font-medium"><?= t('df.frecuencia') ?>:</dt> <dd class="inline" x-text="f.frecuencia"></dd></div>
                  </dl>
                  <a class="enlace w-fit" :href="f.enlace" target="_blank" rel="noopener noreferrer"><?= t('df.enlace') ?></a>
                </div>
              </details>
            </li>
          </template>
          <li class="py-3" x-show="!fuentesDetalle().length"><?= t('dash.f.sin') ?></li>
        </ul>
        <p class="mt-4 text-base"><a class="enlace inline-flex min-h-[44px] items-center" href="<?= e(url('fuentes')) ?>"><?= t('dash.f.ver') ?></a></p>
      </section>

      <!-- Papelera (30 días) y restaurar la demo -->
      <section class="mt-16" aria-labelledby="dash-pap" x-data="{
          lista: [], msg: '', err: '', ocupado: false,
          init() { this.cargarP(); },
          cargarP() { avGestion.enviar('api/gestion', { accion: 'papelera_lista' }).then(r => { if (r.ok) { this.lista = r.j.papelera || []; } }); },
          restaurar(x) { this.err = ''; avGestion.enviar('api/gestion', { accion: 'papelera_restaurar', id: x.id }).then(r => {
            if (!r.ok) { this.err = avGestion.mensajeError(r); return; } this.msg = t('pap.restaurado', { n: x.nombre }); this.cargarP(); reintentar(); }); },
          demo() {
            if (!window.confirm(t('pap.demo_confirmar'))) { return; }
            this.ocupado = true; this.err = '';
            avGestion.enviar('api/gestion', { accion: 'restaurar_demo' }).then(r => { this.ocupado = false;
              if (!r.ok) { this.err = avGestion.mensajeError(r); return; } this.msg = t('pap.demo_ok'); this.cargarP(); reintentar(); });
          } }">
        <h2 id="dash-pap" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('pap.h') ?></h2>
        <p class="mt-2 max-w-[65ch] text-base leading-normal"><?= t('pap.intro') ?></p>
        <p class="mt-4 rounded-2xl bg-oliva-700 px-4 py-3 text-sm text-arena" x-show="msg" x-text="msg" role="status"></p>
        <p class="mt-4 rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="err" x-text="err" role="alert"></p>
        <div class="tarjeta mt-6 bg-arena-50 p-6">
          <p class="font-medium" x-text="t('pap.n', { n: lista.length })"></p>
          <ul class="mt-2 divide-y divide-azul-900/15">
            <template x-for="x in lista" :key="x.id">
              <li class="flex flex-wrap items-center justify-between gap-3 py-2">
                <span><span class="font-medium" x-text="x.nombre"></span> <span class="text-sm" x-text="'· ' + t('pap.t_' + x.tipo) + ' · ' + t('pap.caduca', { f: String(x.caduca).slice(0, 10) })"></span></span>
                <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="restaurar(x)"><?= t('pap.restaurar') ?></button>
              </li>
            </template>
          </ul>
          <button type="button" class="btn-pill mt-6" :disabled="ocupado" @click="demo()" x-text="ocupado ? t('ges.guardando') : t('pap.demo')"></button>
          <p class="mt-2 text-sm"><?= t('pap.demo_nota') ?></p>
        </div>
      </section>

      <p class="mt-12 max-w-[65ch] text-sm leading-normal text-arena/90"><?= t('dash.nosustituye') ?></p>
    </div>
  </template>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
