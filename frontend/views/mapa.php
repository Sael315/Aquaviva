<?php
/**
 * Mapa: ?route=mapa. Leaflet + Alpine (mapa.js). Datos de api/mapa (regiones, sectores, parcelas, prototipos).
 * Capas: Estado hídrico · Cultivos (7B.2) · Limitaciones del terreno (7B.3). Opcional: agua detectada por radar (DSWx-S1).
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'mapa';
$bodyClass = 'vista-app';
$titulo = t('mapa.titulo');
$descripcion = t('mapa.descripcion');
$headExtra = '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css" crossorigin="">'
    . '<script defer src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js" crossorigin=""></script>'
    . '<script defer src="' . e(asset('js/mapa.js')) . '"></script>';

$cfg = [
    'lang' => av_lang(),
    'api' => url('api/mapa', ['lang' => av_lang()]),
    'ficha' => url('parcela'),
    'calendario' => url('calendario'),
    'reglas' => url('api/reglas', ['lang' => av_lang()]),
    'rios' => asset('geo/rios.geojson'),
    'aguaJson' => asset('geo/dswx_frecuencia.json'),
    'aguaPng' => asset('geo/dswx_frecuencia.png'),
];

$recorrido = [
    ['main h1', 'rec.mapa.1.t', 'rec.mapa.1.x'],
    ['section[aria-label] .m-seg', 'rec.mapa.2.t', 'rec.mapa.2.x'],
    ['#mapa-el', 'rec.mapa.3.t', 'rec.mapa.3.x'],
    ['.m-leyenda', 'rec.mapa.4.t', 'rec.mapa.4.x'],
];

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<style>
  /* Mapa AquaViva: tokens de la paleta; estados siempre con icono + texto, no solo color */
  .m-caja { position: relative; isolation: isolate; border-radius: 28px; overflow: hidden; background: #D9D4C5; min-height: 440px; }
  .m-mapa { position: absolute; inset: 0; }
  .m-mapa .leaflet-container { font-family: 'Inter', system-ui, sans-serif; background: #D9D4C5; }
  .m-mapa .leaflet-control-attribution { font-size: 11px; background: rgba(246,241,228,.92); color: #113348; }
  .m-mapa .leaflet-control-attribution a { color: #024B75; }
  .m-mapa .leaflet-bar a { width: 40px; height: 40px; line-height: 40px; color: #113348; }
  .m-mapa .leaflet-tooltip { border-radius: 14px; border: 0; background: #113348; color: #ECE2CC; padding: 8px 12px; box-shadow: 0 8px 24px -8px rgba(17,51,72,.6); white-space: normal; max-width: 15rem; font-size: 13px; line-height: 1.4; }
  .m-mapa .leaflet-tooltip-top:before { border-top-color: #113348; }
  .m-mapa .leaflet-marker-icon:focus-visible { outline: 3px solid #ECE2CC; outline-offset: 2px; border-radius: 999px; box-shadow: 0 0 0 6px #113348; }
  .m-mapa path.leaflet-interactive:focus { outline: none; }
  .m-mapa path.av-pat-sat  { fill: url(#av-p-sat); }
  .m-mapa path.av-pat-prec { fill: url(#av-p-prec); }
  .m-mapa path.av-pat-rest { fill: url(#av-p-rest); }
  .m-mapa path.av-pat-nosem{ fill: url(#av-p-nosem); }
  .m-pin { display:grid; place-items:center; width:30px; height:30px; border-radius:999px; border:2px solid #F6F1E4; color:#fff; box-shadow:0 2px 8px rgba(17,51,72,.55); transition: transform .15s; }
  .m-pin svg { width:18px; height:18px; }
  .m-pin-sel { transform: scale(1.35); box-shadow: 0 0 0 4px #113348, 0 4px 12px rgba(17,51,72,.6); }
  .m-pin-tenue { opacity: .35; transform: scale(.8); }
  .m-gota { filter: drop-shadow(0 2px 3px rgba(17,51,72,.55)); }
  .m-seg { display:inline-flex; flex-wrap:wrap; gap:2px; padding:4px; border-radius:26px; max-width:100%; background: rgba(17,51,72,.08); }
  .m-seg button { display:inline-flex; align-items:center; gap:.45rem; min-height:44px; padding:0 14px; border-radius:999px; font-size:.9375rem; font-weight:500; color:#113348; white-space:nowrap; }
  .m-seg button:hover { background: rgba(17,51,72,.08); }
  .m-seg button[aria-pressed="true"] { background:#024B75; color:#ECE2CC; }
  .m-pill { display:inline-flex; align-items:center; gap:.4rem; min-height:44px; padding:0 14px; border-radius:999px; border:1.5px solid rgba(17,51,72,.35); font-size:.9375rem; font-weight:500; color:#113348; background:#F6F1E4; cursor:pointer; }
  .m-pill[aria-pressed="true"] { background:#113348; color:#ECE2CC; border-color:#113348; }
  .m-chipc { display:inline-flex; align-items:center; gap:.45rem; min-height:36px; padding:0 12px; border-radius:999px; font-size:.8125rem; font-weight:500; }
  .m-sw { display:inline-block; width:22px; height:22px; border-radius:6px; border:1.5px solid rgba(17,51,72,.55); flex:none; }
  .m-sw-sat   { background: repeating-linear-gradient(135deg, #113348 0 4px, #8FB8D1 4px 6px); }
  .m-sw-prec  { background: radial-gradient(#6B4C37 1.4px, transparent 1.6px) 0 0/6px 6px, #D2B195; }
  .m-sw-rest  { background: repeating-linear-gradient(135deg, #7F5D45 0 4px, #ECE2CC 4px 6px); }
  .m-sw-nosem { background: repeating-linear-gradient(45deg, #113348 0 3px, #ECE2CC 3px 4px), #113348; }
  .m-leyenda { border-radius:24px; background:#F6F1E4; border:1px solid rgba(17,51,72,.15); font-size:.875rem; }
  .m-carga { position:absolute; inset:0; z-index:950; display:grid; place-items:center; background: rgba(236,226,204,.85); text-align:center; padding:24px; }
  .m-barras { display:inline-flex; gap:3px; vertical-align:middle; }
  .m-barras i { width:14px; height:8px; border-radius:2px; background: rgba(17,51,72,.18); }
  .m-barras i.on { background:#024B75; }
  .m-grad { height:12px; border-radius:999px; background: linear-gradient(90deg, rgba(143,184,209,.15), #8FB8D1 30%, #024B75 70%, #113348); border:1px solid rgba(17,51,72,.4); }
  .m-r-sin  { background:#F6F1E4; color:#113348; border:1.5px solid #657046; }
  .m-r-prec { background:#D2B195; color:#113348; border:1.5px solid #6B4C37; }
  .m-r-rest { background:#7F5D45; color:#fff; border:1.5px solid #113348; }
  .m-r-nosem{ background:#113348; color:#ECE2CC; border:1.5px solid #113348; }

  /* Panel: columna en escritorio, hoja inferior deslizable en móvil */
  .m-panel { background:#F6F1E4; border-radius:28px; }
  @media (max-width: 1023px) {
    .m-panel { position:fixed; left:0; right:0; bottom:0; z-index:40; border-radius:28px 28px 0 0; box-shadow:0 -12px 36px -10px rgba(17,51,72,.55); display:flex; flex-direction:column; transition: height .22s ease; padding-bottom: env(safe-area-inset-bottom); }
    .m-panel[data-hoja="min"]  { height:6.5rem; }
    .m-panel[data-hoja="med"]  { height:46vh; }
    .m-panel[data-hoja="full"] { height:86vh; }
    .m-panel-cuerpo { flex:1; min-height:0; overflow-y:auto; overscroll-behavior:contain; }
  }
  .m-asa { display:flex; justify-content:center; align-items:center; width:100%; min-height:44px; touch-action:none; cursor:grab; }
  .m-asa span { width:44px; height:5px; border-radius:999px; background: rgba(17,51,72,.4); }
  @media (min-width: 1024px) { .m-asa { display:none; } }
  @media (prefers-reduced-motion: reduce) { .m-panel, .m-pin { transition: none !important; } }
</style>

<main id="contenido" class="contenedor pb-16 pt-24 sm:pt-28"
      x-data="mapaVista(<?= e(json_encode($cfg, JSON_UNESCAPED_SLASHES)) ?>)">
  <?php require AV_RAIZ . '/frontend/partials/escenario.php'; ?>

  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-3xl font-light sm:text-4xl"><?= t('mapa.h1') ?></h1>
      <p class="mt-1 max-w-2xl text-base leading-relaxed text-azul-900/90" x-text="t('mapa.capa_' + capa + '_desc')"></p>
    </div>
    <div class="flex flex-wrap gap-2" aria-label="<?= e(t('mapa.avisos')) ?>">
      <span class="m-chipc bg-tierra-700 text-arena">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
        <?= t('mapa.aviso_demo') ?></span>
      <span class="m-chipc border border-azul-900/40 text-azul-900">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7l5-2 6 2 5-2v12l-5 2-6-2-5 2z"/></svg>
        <?= t('mapa.aviso_aprox') ?></span>
    </div>
  </div>

  <!-- Controles -->
  <section class="mb-3 flex flex-col gap-3" aria-label="<?= e(t('mapa.controles')) ?>">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
      <div class="m-seg" role="group" aria-label="<?= e(t('mapa.selector_capa')) ?>">
        <button type="button" :aria-pressed="capa === 'estado'" @click="setCapa('estado')">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 3.5c3 4 5.5 6.6 5.5 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/></svg>
          <?= t('mapa.capa_estado') ?></button>
        <button type="button" :aria-pressed="capa === 'cultivos'" @click="setCapa('cultivos')">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 19c0-8 5-13 14-14 0 9-5 14-13 14M5 19l8-8"/></svg>
          <?= t('mapa.capa_cultivos') ?></button>
        <button type="button" :aria-pressed="capa === 'limites'" @click="setCapa('limites')">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l9 16H3zM12 10v4M12 17h.01"/></svg>
          <?= t('mapa.capa_limites') ?></button>
      </div>

      <div class="m-seg" role="group" aria-label="<?= e(t('mapa.selector_escala')) ?>">
        <button type="button" :aria-pressed="vista === 'regiones'" @click="setVista('regiones')"><?= t('mapa.v_regiones') ?></button>
        <button type="button" :aria-pressed="vista === 'sectores'" @click="setVista('sectores')"><?= t('mapa.v_sectores') ?></button>
        <button type="button" :aria-pressed="vista === 'parcelas'" @click="setVista('parcelas')"><?= t('mapa.v_parcelas') ?></button>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="m-pill" :aria-pressed="base === 'satelite'" @click="setBase(base === 'satelite' ? 'gris' : 'satelite')">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>
          <?= t('mapa.satelite') ?></button>
        <button type="button" class="m-pill" x-show="aguaDisp" x-cloak :aria-pressed="agua" @click="setAgua(!agua)">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/></svg>
          <?= t('mapa.agua_radar') ?></button>
      </div>
    </div>

    <!-- Filtro por cultivo (7B.2) -->
    <div x-show="capa === 'cultivos'" x-cloak>
      <p class="mb-2 text-sm font-medium"><?= t('mapa.filtro_cultivo') ?></p>
      <div class="flex flex-wrap gap-2" role="group" aria-label="<?= e(t('mapa.filtro_cultivo')) ?>">
        <button type="button" class="m-pill" :aria-pressed="cultivo === ''" @click="setCultivo('')"><?= t('mapa.todos') ?></button>
        <template x-for="c in cultivosPresentes" :key="c">
          <button type="button" class="m-pill" :aria-pressed="cultivo === c" @click="setCultivo(c)">
            <span class="grid h-6 w-6 place-items-center rounded-full p-[4px] text-white" :style="'background:' + colorCultivo(c)" x-html="icono('cultivo', c)"></span>
            <span x-text="nombreCultivo(c)"></span>
            <span class="text-xs opacity-80" x-text="'(' + contarCultivo(c) + ')'"></span>
          </button>
        </template>
      </div>
    </div>
  </section>

  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
    <!-- MAPA -->
    <div class="min-w-0">
    <div class="m-caja ring-1 ring-azul-900/15" style="height: clamp(440px, 64vh, 720px);">
      <div class="m-mapa" id="mapa-el" role="application" aria-label="<?= e(t('mapa.mapa_aria')) ?>"></div>

      <div class="m-carga" x-show="cargando" role="status">
        <div>
          <svg class="mx-auto mb-3 animate-spin" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#024B75" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9" /></svg>
          <p class="font-display text-lg font-medium"><?= t('mapa.cargando') ?></p>
          <p class="mt-1 text-sm"><?= t('mapa.cargando_t') ?></p>
        </div>
      </div>

      <div class="m-carga" x-show="!cargando && error" x-cloak role="alert">
        <div class="max-w-sm">
          <svg class="mx-auto mb-3 text-tierra-700" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
          <p class="font-display text-lg font-medium"><?= t('mapa.error') ?></p>
          <p class="mt-1 text-sm"><?= t('mapa.error_t') ?></p>
          <button type="button" class="btn-pill mt-4" @click="cargar()"><?= t('mapa.reintentar') ?></button>
        </div>
      </div>

    </div>

      
      <section class="m-leyenda mt-3" x-show="!cargando && !error" x-data="{ abierta: true }" aria-label="<?= e(t('mapa.leyenda')) ?>">
        <button type="button" class="flex min-h-[44px] w-full items-center justify-between gap-3 px-4 font-medium" @click="abierta = !abierta" :aria-expanded="abierta">
          <span><?= t('mapa.leyenda') ?></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" :class="abierta ? '' : 'rotate-180'"><path d="M6 15l6-6 6 6"/></svg>
        </button>
        <div x-show="abierta" class="px-4 pb-3">
          <ul class="flex flex-wrap gap-x-5 gap-y-2" x-show="capa === 'estado'">
            <template x-for="k in ['seco','optimo','humedo','saturado','insuficiente']" :key="k">
              <li class="flex items-center gap-2">
                <span class="grid h-[26px] w-[26px] flex-none place-items-center rounded-full p-[4px] text-white" :style="'background:' + COL_ESTADO[k]" x-html="icono('estado', k)"></span>
                <span x-text="t('mapa.estado_' + k)"></span>
              </li>
            </template>
          </ul>
          <ul class="flex flex-wrap gap-x-5 gap-y-2" x-show="capa === 'cultivos'" x-cloak>
            <template x-for="c in cultivosPresentes" :key="c">
              <li class="flex items-center gap-2">
                <span class="grid h-[26px] w-[26px] flex-none place-items-center rounded-full p-[4px] text-white" :style="'background:' + colorCultivo(c)" x-html="icono('cultivo', c)"></span>
                <span x-text="nombreCultivo(c)"></span>
              </li>
            </template>
          </ul>
          <ul class="flex flex-wrap gap-x-5 gap-y-2" x-show="capa === 'limites'" x-cloak>
            <template x-for="k in ['sin_restriccion','precaucion','restringida','no_sembrar']" :key="k">
              <li class="flex items-center gap-2">
                <span class="m-sw flex-none" :class="{'m-sw-prec': k==='precaucion','m-sw-rest': k==='restringida','m-sw-nosem': k==='no_sembrar'}" :style="k==='sin_restriccion' ? 'background:#A9B67F' : ''"></span>
                <span class="grid h-[26px] w-[26px] flex-none place-items-center rounded-full p-[4px] text-white" :style="'background:' + COL_REST[k]" x-html="icono('rest', k)"></span>
                <span x-text="t('mapa.rest_' + k)"></span>
              </li>
            </template>
            <li class="w-full text-xs leading-snug" x-text="t('mapa.rest_aviso')"></li>
          </ul>
          <ul class="mt-2 flex flex-wrap gap-x-5 gap-y-2 border-t border-azul-900/15 pt-2">
            <li class="flex items-center gap-2">
              <svg class="m-gota flex-none" width="22" height="28" viewBox="0 0 28 36" aria-hidden="true"><path d="M14 2C14 2 4 14 4 22a10 10 0 0 0 20 0C24 14 14 2 14 2z" fill="#024B75" stroke="#F6F1E4" stroke-width="2"/></svg>
              <span><?= t('mapa.proto_on') ?></span>
            </li>
            <li class="flex items-center gap-2">
              <svg class="m-gota flex-none" width="22" height="28" viewBox="0 0 28 36" aria-hidden="true"><path d="M14 2C14 2 4 14 4 22a10 10 0 0 0 20 0C24 14 14 2 14 2z" fill="#6B7378" stroke="#F6F1E4" stroke-width="2" stroke-dasharray="4 3"/><path d="M9 17l10 10M19 17L9 27" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/></svg>
              <span><?= t('mapa.proto_off') ?></span>
            </li>
          </ul>
          <div class="mt-2 border-t border-azul-900/15 pt-2" x-show="agua && aguaMeta" x-cloak>
            <p class="font-medium"><?= t('mapa.agua_radar') ?></p>
            <div class="m-grad mt-1" role="img" aria-label="<?= e(t('mapa.agua_grad')) ?>"></div>
            <div class="mt-1 flex justify-between text-xs"><span><?= t('mapa.agua_poca') ?></span><span><?= t('mapa.agua_mucha') ?></span></div>
            <ul class="mt-1 list-disc pl-5 text-xs" x-show="aguaLeyenda().length"><template x-for="l in aguaLeyenda()" :key="l"><li x-text="l"></li></template></ul>
            <p class="mt-1 text-xs leading-snug"><span x-text="aguaTexto()"></span> <a class="enlace" x-show="aguaMeta && aguaMeta.enlace" :href="aguaMeta ? aguaMeta.enlace : '#'" target="_blank" rel="noopener noreferrer"><?= t('mapa.agua_enlace') ?></a></p>
          </div>
        </div>
      </section>
    </div>

    <!-- PANEL / HOJA INFERIOR -->
    <aside class="m-panel ring-1 ring-azul-900/10 lg:sticky lg:top-24 lg:self-start" x-show="panelVisible" x-cloak
           :data-hoja="hoja" aria-label="<?= e(t('mapa.panel_aria')) ?>" x-ref="panel">
      <button type="button" class="m-asa" @pointerdown="arrastre($event)" @click="ciclarHoja()" aria-label="<?= e(t('mapa.hoja_cambiar')) ?>"><span></span></button>
      <div class="m-panel-cuerpo p-5 pt-1 lg:p-6 lg:max-h-[clamp(440px,64vh,720px)] lg:overflow-y-auto">

        <!-- Sin selección -->
        <div x-show="!sel && !cultivo">
          <h2 class="font-display text-xl font-medium"><?= t('mapa.panel_vacio_t') ?></h2>
          <p class="mt-2 leading-relaxed"><?= t('mapa.panel_vacio') ?></p>
          <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-2xl bg-arena p-3"><dt><?= t('mapa.n_parcelas') ?></dt><dd class="font-display text-2xl font-medium" x-text="parcelas.length"></dd></div>
            <div class="rounded-2xl bg-arena p-3"><dt><?= t('mapa.n_restr') ?></dt><dd class="font-display text-2xl font-medium" x-text="parcelas.filter(p => p.restriccion && p.restriccion.nivel !== 'sin_restriccion').length"></dd></div>
          </dl>
        </div>

        <!-- Parcela seleccionada -->
        <div x-show="sel" x-cloak>
          <template x-if="sel">
            <div>
              <div class="flex items-start justify-between gap-3">
                <p class="text-sm text-azul-900/90" x-text="sel.sector_nombre + ' · ' + sel.region_nombre"></p>
                <button type="button" class="grid h-11 w-11 flex-none place-items-center rounded-full hover:bg-azul-900/10" @click="cerrarSel()" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="text-base font-medium" x-text="sel.nombre"></h2>
              <span x-show="sel.es_demo" class="m-chipc mt-1 bg-tierra-700 text-arena"><?= t('mapa.demo') ?></span>

              <p class="mt-4 text-sm font-medium text-azul-900/90"><?= t('mapa.sugerido') ?></p>
              <p class="mt-1 flex items-center gap-3 font-display text-3xl font-medium leading-tight">
                <span class="grid h-12 w-12 flex-none place-items-center rounded-full p-[4px] text-white" :style="'background:' + colorCultivo(sel.cultivo_sugerido)"><span class="block h-7 w-7" x-html="icono('cultivo', sel.cultivo_sugerido)"></span></span>
                <span x-text="sel.cultivo_sugerido_nombre || nombreCultivo(sel.cultivo_sugerido) || t('mapa.sin_info')"></span>
              </p>
              <p class="mt-2 text-sm leading-relaxed" x-text="sel.ventana && sel.ventana.texto ? sel.ventana.texto : ''"></p>

              <div class="mt-4 flex flex-wrap gap-2">
                <span class="chip text-sm" :class="'chip-' + sel.estado" style="min-height:36px">
                  <span class="h-4 w-4" x-html="icono('estado', sel.estado)"></span>
                  <span x-text="t('mapa.estado_' + sel.estado) + (sel.indice !== null && sel.indice !== undefined ? ' · ' + sel.indice + '/100' : '')"></span>
                </span>
                <span class="m-chipc border border-azul-900/50 bg-arena text-azul-900">
                  <span class="h-4 w-4" x-html="icono('conf', sel.confianza)"></span>
                  <span x-text="t('mapa.confianza_' + sel.confianza)"></span>
                </span>
              </div>

              <div class="mt-4 rounded-2xl p-3 text-sm leading-relaxed" :class="claseRest(sel)">
                <p class="flex items-center gap-2 font-medium">
                  <span class="h-5 w-5 flex-none" x-html="icono('rest', nivelRest(sel))"></span>
                  <span x-text="t('mapa.rest_' + nivelRest(sel))"></span>
                  <span class="font-normal opacity-90" x-show="sel.restriccion" x-text="'· ' + t('mapa.confianza_' + (sel.restriccion.confianza || 'baja'))"></span>
                </p>
                <p class="mt-1" x-text="sel.restriccion ? sel.restriccion.mensaje : t('mapa.sin_info')"></p>
                <p class="mt-1 text-[13px] opacity-90" x-show="sel.restriccion && sel.restriccion.razon"><span class="font-medium"><?= t('mapa.porque') ?></span> <span x-text="sel.restriccion ? sel.restriccion.razon : ''"></span></p>
                <p class="mt-2 text-[13px] opacity-90"><?= t('mapa.rest_aviso') ?></p>
              </div>

              <p class="mt-3 flex items-start gap-2 text-sm" x-show="sel.alerta_encharcamiento">
                <svg class="mt-0.5 flex-none text-tierra-700" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/></svg>
                <span x-text="sel.alerta_encharcamiento"></span></p>

              <p class="mt-3 text-sm"><?= t('mapa.cultivo_actual') ?>: <strong class="font-medium" x-text="nombreCultivo(sel.cultivo_actual)"></strong> · <span x-text="sel.area_ha + ' ha'"></span></p>

              <a :href="fichaUrl(sel.id)" class="btn-pill mt-5 w-full"><?= t('mapa.ver_ficha') ?> <span aria-hidden="true">→</span></a>
            </div>
          </template>
        </div>

        <!-- Panel del cultivo (7B.2) -->
        <div x-show="cultivo && capa === 'cultivos'" x-cloak :class="sel ? 'mt-6 border-t border-azul-900/20 pt-5' : ''">
          <template x-if="cultivo">
            <div>
              <h2 class="flex items-center gap-3 font-display text-xl font-medium">
                <span class="grid h-9 w-9 flex-none place-items-center rounded-full p-[4px] text-white" :style="'background:' + colorCultivo(cultivo)" x-html="icono('cultivo', cultivo)"></span>
                <span x-text="t('mapa.cult_titulo', {c: nombreCultivo(cultivo)})"></span>
              </h2>
              <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-2xl bg-arena p-3"><dt><?= t('mapa.cult_visibles') ?></dt><dd class="font-display text-2xl font-medium" x-text="infoCultivo.visibles.length"></dd></div>
                <div class="rounded-2xl bg-arena p-3"><dt><?= t('mapa.cult_en_restr') ?></dt><dd class="font-display text-2xl font-medium" x-text="infoCultivo.enRestr.length"></dd></div>
              </dl>
              <ul class="mt-3 grid gap-2" x-show="infoCultivo.enRestr.length">
                <template x-for="p in infoCultivo.enRestr" :key="p.id">
                  <li class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-azul-900/25 p-2 pl-3 text-sm">
                    <span><span x-text="p.nombre"></span> <span class="m-chipc ml-1" style="min-height:28px" :class="claseRest(p)"><span class="h-4 w-4" x-html="icono('rest', nivelRest(p))"></span><span x-text="t('mapa.rest_' + nivelRest(p))"></span></span></span>
                    <a class="enlace min-h-[44px] py-2" :href="fichaUrl(p.id)"><?= t('mapa.ver_ficha') ?></a>
                  </li>
                </template>
              </ul>
              <p class="mt-2 text-sm" x-show="!infoCultivo.enRestr.length"><?= t('mapa.cult_ninguna') ?></p>

              <h3 class="mt-5 font-display text-base font-medium"><?= t('mapa.cult_sensibilidad') ?></h3>
              <div x-show="SENS[cultivo]" class="mt-2 grid gap-2 text-sm">
                <p class="flex flex-wrap items-center gap-2"><span class="font-medium"><?= t('mapa.cult_encharca') ?></span>
                  <span class="m-barras" aria-hidden="true"><template x-for="i in 5"><i :class="i <= (SENS[cultivo] ? SENS[cultivo][0] : 0) ? 'on' : ''"></i></template></span>
                  <span x-text="SENS[cultivo] ? t('mapa.sens_' + SENS[cultivo][0]) : ''"></span></p>
                <p class="flex flex-wrap items-center gap-2"><span class="font-medium"><?= t('mapa.cult_sequia') ?></span>
                  <span class="m-barras" aria-hidden="true"><template x-for="i in 5"><i :class="i <= (SENS[cultivo] ? SENS[cultivo][1] : 0) ? 'on' : ''"></i></template></span>
                  <span x-text="SENS[cultivo] ? t('mapa.sens_' + SENS[cultivo][1]) : ''"></span></p>
                <p class="text-xs leading-snug opacity-90"><?= t('mapa.cult_sens_fuente') ?></p>
              </div>
              <p class="mt-2 text-sm" x-show="!SENS[cultivo]"><?= t('mapa.sin_info') ?></p>

              <h3 class="mt-5 font-display text-base font-medium"><?= t('mapa.cult_medidas') ?></h3>
              <ul class="mt-2 grid list-disc gap-1.5 pl-5 text-sm leading-relaxed">
                <template x-for="m in medidas(cultivo)" :key="m"><li x-text="m"></li></template>
              </ul>
              <p class="mt-2 inline-block rounded-full border border-azul-900/40 px-3 py-1 text-xs"><?= t('mapa.cult_avalidar') ?></p>

              <div class="mt-4 flex flex-wrap gap-2">
                <a class="btn-pill btn-pill-claro ring-1 ring-azul-900/30" :href="cfg.calendario"><?= t('mapa.cult_calendario') ?></a>
              </div>
              <p class="mt-3 text-sm font-medium" x-show="infoCultivo.visibles.length"><?= t('mapa.cult_fichas') ?></p>
              <ul class="mt-1 flex flex-wrap gap-2">
                <template x-for="p in infoCultivo.visibles" :key="p.id">
                  <li><a class="enlace inline-flex min-h-[44px] items-center" :href="fichaUrl(p.id)" x-text="p.nombre.replace(/^Parcela de ejemplo /, '#')"></a></li>
                </template>
              </ul>
            </div>
          </template>
        </div>
      </div>
    </aside>
  </div>

  <!-- Prototipos -->
  <p class="mt-3 text-sm leading-relaxed"><?= t('mapa.proto_nota') ?></p>

  <!-- Lista alternativa al mapa (teclado / lector de pantalla) -->
  <section class="mt-10" aria-labelledby="lista-h">
    <h2 id="lista-h" class="font-display text-2xl font-light"><?= t('mapa.lista_t') ?></h2>
    <p class="mt-1 max-w-2xl text-sm"><?= t('mapa.lista_d') ?></p>
    <ul class="mt-4 grid gap-3 md:grid-cols-2 lg:grid-cols-3">
      <template x-for="p in parcelasLista" :key="p.id">
        <li class="rounded-3xl bg-arena-50 p-4 ring-1 ring-azul-900/15" :class="sel && sel.id === p.id ? 'ring-2 ring-azul-700' : ''">
          <h3 class="text-base font-medium" x-text="p.nombre"></h3>
          <p class="mt-1 text-sm"><?= t('mapa.cultivo_actual') ?>: <span x-text="nombreCultivo(p.cultivo_actual)"></span> · <?= t('mapa.sugerido_corto') ?>: <strong class="font-medium" x-text="p.cultivo_sugerido_nombre || nombreCultivo(p.cultivo_sugerido)"></strong></p>
          <div class="mt-2 flex flex-wrap gap-2">
            <span class="chip text-sm" :class="'chip-' + p.estado" style="min-height:32px;padding:2px 12px"><span class="h-4 w-4" x-html="icono('estado', p.estado)"></span><span x-text="t('mapa.estado_' + p.estado)"></span></span>
            <span class="m-chipc" style="min-height:32px" :class="claseRest(p)"><span class="h-4 w-4" x-html="icono('rest', nivelRest(p))"></span><span x-text="t('mapa.rest_' + nivelRest(p))"></span></span>
          </div>
          <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" class="btn-pill btn-pill-claro ring-1 ring-azul-900/30" @click="seleccionar(p.id, true)"><?= t('mapa.ver_en_mapa') ?></button>
            <a :href="fichaUrl(p.id)" class="btn-pill"><?= t('mapa.ver_ficha') ?></a>
          </div>
        </li>
      </template>
    </ul>
  </section>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
