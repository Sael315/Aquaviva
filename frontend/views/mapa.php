<?php
/**
 * Mapa: ?route=mapa. Leaflet + Alpine (mapa.js). Datos de api/mapa (regiones, sectores, parcelas, prototipos).
 * Capas: Estado hídrico · Cultivos (7B.2) · Limitaciones del terreno (7B.3). Opcional: agua detectada por radar (DSWx-S1).
 * Diseño: el mapa ocupa la ventana (menos la barra superior); controles de vidrio flotan encima; panel de 3 pestañas
 * (Parcela / Leyenda / Lista) a la derecha en escritorio y hoja inferior en móvil.
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'mapa';
$bodyClass = 'vista-app';
$titulo = t('mapa.titulo');
$descripcion = t('mapa.descripcion');
$headExtra = '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css" crossorigin="">'
    . '<script defer src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js" crossorigin=""></script>'
    . '<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>'
    . '<script defer src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.heat/0.2.0/leaflet-heat.js"></script>'
    . '<script defer src="' . e(asset('js/gestion.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/mapa.js')) . '"></script>';

$cfg = [
    'lang' => av_lang(),
    'api' => url('api/mapa', ['lang' => av_lang()]),
    'ficha' => url('parcela'),
    'calendario' => url('calendario'),
    'reglas' => url('api/reglas', ['lang' => av_lang()]),
    'prob' => url('api/probabilidad', ['lang' => av_lang()]),
    'reportes' => url('api/reportes', ['lang' => av_lang()]),
    'reco' => url('api/recomendacion', ['lang' => av_lang()]),
    'prototipos' => url('prototipos'),
    'rios' => asset('geo/rios.geojson'),
    'aguaJson' => asset('geo/dswx_frecuencia.json'),
    'aguaPng' => asset('geo/dswx_frecuencia.png'),
];

$recorrido = [
    ['#mapa-el', 'rec.mapa.1.t', 'rec.mapa.1.x'],
    ['.mp-capas, .mp-ctl-btn', 'rec.mapa.2.t', 'rec.mapa.2.x'],
    ['#mapa-el', 'rec.mapa.3.t', 'rec.mapa.3.x'],
    ['.mp-ley-card, .mp-panel', 'rec.mapa.4.t', 'rec.mapa.4.x'],
];

/** Icono de check (activo) para los botones seleccionables. */
$ck = '<svg class="mp-ck" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>';

/* Leyenda: el mismo bloque va en la pestaña «Leyenda» y en la tarjeta flotante del mapa. */
ob_start();
?>
<ul class="grid gap-2" x-show="capa === 'estado'">
  <template x-for="k in ['seco','optimo','humedo','saturado','insuficiente']" :key="k">
    <li class="flex items-center gap-3">
      <span class="grid h-7 w-7 flex-none place-items-center rounded-full p-[5px] text-white" :style="'background:' + COL_ESTADO[k]" x-html="icono('estado', k)"></span>
      <span x-text="t('mapa.estado_' + k)"></span>
    </li>
  </template>
</ul>
<ul class="grid gap-2" x-show="capa === 'cultivos'" x-cloak>
  <template x-for="c in cultivosPresentes" :key="c">
    <li class="flex items-center gap-3">
      <span class="grid h-7 w-7 flex-none place-items-center rounded-full p-[5px] text-white" :style="'background:' + colorCultivo(c)" x-html="icono('cultivo', c)"></span>
      <span x-text="nombreCultivo(c)"></span>
    </li>
  </template>
</ul>
<ul class="grid gap-2" x-show="capa === 'limites'" x-cloak>
  <template x-for="k in ['sin_restriccion','precaucion','restringida','no_sembrar']" :key="k">
    <li class="flex items-center gap-3">
      <span class="m-sw flex-none" :class="{'m-sw-prec': k==='precaucion','m-sw-rest': k==='restringida','m-sw-nosem': k==='no_sembrar'}" :style="k==='sin_restriccion' ? 'background:#A9B67F' : ''"></span>
      <span class="grid h-7 w-7 flex-none place-items-center rounded-full p-[5px] text-white" :style="'background:' + COL_REST[k]" x-html="icono('rest', k)"></span>
      <span x-text="t('mapa.rest_' + k)"></span>
    </li>
  </template>
</ul>
<ul class="mt-3 grid gap-2 border-t border-arena/30 pt-3">
  <li class="flex items-center gap-3">
    <svg class="m-gota flex-none" width="26" height="32" viewBox="0 0 28 36" aria-hidden="true"><path d="M14 2C14 2 4 14 4 22a10 10 0 0 0 20 0C24 14 14 2 14 2z" fill="#024B75" stroke="#F6F1E4" stroke-width="2"/></svg>
    <span><?= t('mapa.proto_on') ?></span>
  </li>
  <li class="flex items-center gap-3">
    <svg class="m-gota flex-none" width="26" height="32" viewBox="0 0 28 36" aria-hidden="true"><path d="M14 2C14 2 4 14 4 22a10 10 0 0 0 20 0C24 14 14 2 14 2z" fill="#6B7378" stroke="#F6F1E4" stroke-width="2" stroke-dasharray="4 3"/><path d="M9 17l10 10M19 17L9 27" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/></svg>
    <span><?= t('mapa.proto_off') ?></span>
  </li>
</ul>
<div class="mt-3 border-t border-arena/30 pt-3" x-show="agua && aguaMeta" x-cloak>
  <p class="font-medium"><?= t('mapa.agua_radar') ?></p>
  <div class="m-grad mt-2" role="img" aria-label="<?= e(t('mapa.agua_grad')) ?>"></div>
  <div class="mt-1 flex justify-between text-sm"><span><?= t('mapa.agua_poca') ?></span><span><?= t('mapa.agua_mucha') ?></span></div>
  <ul class="mt-2 list-disc pl-5 text-sm" x-show="aguaLeyenda().length"><template x-for="l in aguaLeyenda()" :key="l"><li x-text="l"></li></template></ul>
  <p class="mt-2 text-sm leading-normal"><span x-text="aguaTexto()"></span> <a class="enlace" x-show="aguaMeta && aguaMeta.enlace" :href="aguaMeta ? aguaMeta.enlace : '#'" target="_blank" rel="noopener noreferrer"><?= t('mapa.agua_enlace') ?></a></p>
</div>
<div x-show="capa === 'inundacion'" x-cloak>
  <p class="font-medium"><?= t('pi.ley_t') ?></p>
  <ul class="mt-2 grid gap-2">
    <template x-for="(tr, i) in PROB_TRAMOS" :key="i">
      <li class="flex items-center gap-3"><span class="m-pct flex-none" :style="'background:' + tr[1] + ';color:' + tr[2]" x-text="(i ? PROB_TRAMOS[i - 1][0] : 0) + '–' + Math.min(tr[0], 95) + '%'"></span></li>
    </template>
  </ul>
  <p class="mt-2 text-sm leading-normal"><?= t('pi.ley_nota') ?></p>
  <p class="mt-2 text-sm leading-normal" x-show="probCargando"><?= t('pi.cargando') ?></p>
</div>
<p class="mt-3 text-sm leading-normal" x-show="capa === 'limites'" x-cloak><?= t('mapa.rest_aviso') ?></p>
<?php
$leyenda = (string)ob_get_clean();

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<style>
  /* ---- Escena: el mapa ocupa la ventana menos la barra superior ---- */
  main.vista-mapa { padding: 0; --mp-top: 88px; }
  body.esc-sim main.vista-mapa { padding-top: 0; --mp-top: 144px; }
  .mp-escena { position: relative; display: flex; margin-top: var(--mp-top); height: calc(100dvh - var(--mp-top)); min-height: 480px; background: #113348; }
  .mp-escena:fullscreen, .mp-escena.mp-sim { position: fixed; inset: 0; z-index: 55; margin: 0; height: 100dvh; width: 100vw; }
  .mp-mapa { position: relative; isolation: isolate; flex: 1 1 auto; min-width: 0; background: #D9D4C5; }
  #mapa-el { position: absolute; inset: 0; }
  #mapa-el.leaflet-container { font-family: 'Inter', system-ui, sans-serif; background: #D9D4C5; }
  #mapa-el .leaflet-control-attribution { font-size: 11px; background: rgba(246,241,228,.92); color: #113348; }
  #mapa-el .leaflet-control-attribution a { color: #024B75; }
  #mapa-el .leaflet-bottom { margin-bottom: 56px; }
  #mapa-el .leaflet-right .leaflet-control { margin-right: 12px; }
  #mapa-el .leaflet-bar a { width: 44px; height: 44px; line-height: 44px; color: #113348; }
  #mapa-el .leaflet-tooltip { border-radius: 14px; border: 0; background: #113348; color: #ECE2CC; padding: 8px 12px; box-shadow: 0 8px 24px -8px rgba(17,51,72,.6); white-space: normal; max-width: 15rem; font-size: 14px; line-height: 1.4; }
  #mapa-el .leaflet-tooltip-top:before { border-top-color: #113348; }
  #mapa-el .leaflet-marker-icon:focus-visible { outline: 3px solid #ECE2CC; outline-offset: 2px; border-radius: 999px; box-shadow: 0 0 0 6px #113348; }
  #mapa-el path.leaflet-interactive:focus { outline: none; }
  #mapa-el path.av-pat-sat  { fill: url(#av-p-sat); }
  #mapa-el path.av-pat-prec { fill: url(#av-p-prec); }
  #mapa-el path.av-pat-rest { fill: url(#av-p-rest); }
  #mapa-el path.av-pat-nosem{ fill: url(#av-p-nosem); }
  .m-pin { display:grid; place-items:center; width:30px; height:30px; border-radius:999px; border:2px solid #F6F1E4; color:#fff; box-shadow:0 2px 8px rgba(17,51,72,.55); transition: transform .15s; }
  .m-pin svg { width:18px; height:18px; }
  .m-pin-sel { transform: scale(1.35); box-shadow: 0 0 0 4px #113348, 0 4px 12px rgba(17,51,72,.6); }
  .m-pin-tenue { opacity: .35; transform: scale(.8); }
  .m-gota { filter: drop-shadow(0 2px 3px rgba(17,51,72,.55)); }
  .m-sw { display:inline-block; width:26px; height:26px; border-radius:6px; border:1.5px solid #ECE2CC; flex:none; }
  .m-sw-prec  { background: radial-gradient(#6B4C37 1.4px, transparent 1.6px) 0 0/6px 6px, #D2B195; }
  .m-sw-rest  { background: repeating-linear-gradient(135deg, #7F5D45 0 4px, #ECE2CC 4px 6px); }
  .m-sw-nosem { background: repeating-linear-gradient(45deg, #ECE2CC 0 1.5px, #113348 1.5px 4px); }
  .m-grad { height:12px; border-radius:999px; background: linear-gradient(90deg, rgba(143,184,209,.15), #8FB8D1 30%, #024B75 70%, #113348); border:1px solid #ECE2CC; }
  .m-barras { display:inline-flex; gap:3px; vertical-align:middle; }
  .m-barras i { width:14px; height:8px; border-radius:2px; background: rgba(236,226,204,.25); }
  .m-barras i.on { background:#ECE2CC; }
  .m-r-sin  { background:#F6F1E4; color:#113348; }
  .m-r-prec { background:#D2B195; color:#113348; }
  .m-r-rest { background:#7F5D45; color:#fff; }
  .m-r-nosem{ background:#113348; color:#ECE2CC; }
  .m-rchip { display:inline-flex; align-items:center; gap:.5rem; min-height:40px; padding:6px 16px; border-radius:999px; border:2px solid #ECE2CC; font-size:.9375rem; }

  /* ---- Controles de vidrio flotantes (VERDA) ---- */
  .mp-ctl { position:absolute; z-index:800; top:12px; left:12px; right:12px; display:flex; justify-content:space-between; align-items:flex-start; gap:12px; pointer-events:none; }
  .mp-ctl > * { pointer-events:auto; }
  .mp-izq, .mp-der { display:flex; flex-wrap:wrap; gap:8px; min-width:0; }
  /* «Capas ▾» agrupa capas, fondo, reportes y escala en un desplegable (escritorio y móvil): como máximo 2 filas de controles */
  .mp-izq { display:none; position:absolute; top:58px; left:0; flex-direction:column; align-items:flex-start; width:max-content; max-width:min(560px, calc(100% - 24px));
    max-height:calc(100vh - 240px); overflow-y:auto; overscroll-behavior:contain; padding:2px; }
  .mp-ctl.abierto .mp-izq { display:flex; }
  .mp-izq .mp-glass { flex-wrap:wrap; border-radius:24px; }
  .mp-grupo-t { font-size:.75rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; padding:0 8px; color:#ECE2CC; }
  .mp-der { justify-content:flex-end; max-width:min(440px, 60%); }
  .mp-glass { display:flex; align-items:center; gap:6px; padding:6px; border-radius:999px; background:rgba(17,51,72,.9); -webkit-backdrop-filter:blur(12px); backdrop-filter:blur(12px); border:1px solid rgba(236,226,204,.35); color:#ECE2CC; box-shadow:0 8px 24px -10px rgba(17,51,72,.7); }
  .mp-tog { display:inline-flex; align-items:center; justify-content:center; gap:.4rem; min-height:44px; padding:0 14px; border-radius:999px; border:2px solid #ECE2CC; background:transparent; color:#ECE2CC; font-size:.875rem; font-weight:600; white-space:nowrap; cursor:pointer; }
  .mp-tog:hover { background:rgba(236,226,204,.16); }
  .mp-tog .mp-ck { display:none; flex:none; }
  .mp-tog[aria-pressed="true"], .mp-tog[aria-selected="true"], .mp-tog[aria-expanded="true"].mp-tog-ex { background:#ECE2CC; color:#113348; }
  .mp-tog[aria-pressed="true"] .mp-ck, .mp-tog[aria-selected="true"] .mp-ck { display:inline; }
  .mp-tog:focus-visible, .mp-asa:focus-visible, .mp-ico:focus-visible { outline:3px solid #A9B67F; outline-offset:2px; }
  .mp-ico { display:inline-grid; place-items:center; width:44px; height:44px; border-radius:999px; border:2px solid #ECE2CC; color:#ECE2CC; background:transparent; cursor:pointer; }
  .mp-ico:hover { background:rgba(236,226,204,.16); }
  .mp-ico[aria-pressed="true"] { background:#ECE2CC; color:#113348; }
  .mp-ctl-btn { display:inline-flex; align-items:center; gap:.5rem; min-height:48px; padding:0 18px 0 14px; border-radius:999px; background:rgba(17,51,72,.92); border:2px solid #ECE2CC; color:#ECE2CC; font-weight:600; font-size:1rem; box-shadow:0 8px 24px -10px rgba(17,51,72,.7); }
  .mp-ctl-btn[aria-expanded="true"] { background:#ECE2CC; color:#113348; }
  .mp-ctl-btn:focus-visible { outline:3px solid #A9B67F; outline-offset:2px; }

  /* ---- Leyenda flotante y aviso de una línea ---- */
  .mp-ley-card { position:absolute; z-index:800; left:12px; bottom:56px; width:min(19rem, calc(100% - 24px)); border-radius:24px; background:rgba(17,51,72,.92); -webkit-backdrop-filter:blur(12px); backdrop-filter:blur(12px); border:1px solid rgba(236,226,204,.35); color:#ECE2CC; font-size:.875rem; }
  .mp-ley-card > button { display:flex; align-items:center; justify-content:space-between; gap:12px; width:100%; min-height:44px; padding:0 16px; font-weight:600; font-size:.875rem; }
  .mp-aviso { position:absolute; z-index:790; left:12px; right:12px; bottom:12px; padding:6px 14px; border-radius:16px; background:rgba(17,51,72,.9); color:#ECE2CC; font-size:.875rem; line-height:1.4; text-align:center; }
  @media (max-width: 1199px) { .mp-ley-card { display:none; } #mapa-el .leaflet-bottom { margin-bottom: 64px; } }

  /* ---- Panel de 3 pestañas ---- */
  .mp-panel { background:#113348; color:#ECE2CC; display:flex; flex-direction:column; min-height:0; }
  .mp-tabs { display:flex; gap:6px; padding:12px 16px 8px; }
  .mp-tabs .mp-tog { flex:1 1 0; padding:0 8px; }
  .mp-cuerpo { flex:1; min-height:0; overflow-y:auto; overscroll-behavior:contain; padding:8px 16px 24px; }
  .mp-asa { display:none; justify-content:center; align-items:center; width:100%; min-height:28px; touch-action:none; cursor:grab; }
  .mp-asa span { width:44px; height:5px; border-radius:999px; background:rgba(236,226,204,.55); }
  .mp-card { border-radius:24px; background:#F6F1E4; color:#113348; padding:16px; }
  .mp-dato { padding:12px 14px; border-radius:20px; }
  .m-pct { display:inline-grid; place-items:center; min-width:46px; height:30px; padding:0 8px; border-radius:999px; font-weight:700; font-size:.875rem;
    border:2px solid #F6F1E4; box-shadow:0 2px 6px rgba(17,51,72,.45); white-space:nowrap; }
  .m-pct-div { min-width:60px; height:32px; font-size:.9375rem; transform:translate(-50%, -50%); }
  .m-pin-pct { position:absolute; left:50%; top:30px; transform:translateX(-50%); padding:0 6px; border-radius:999px; background:#113348; color:#F6F1E4;
    font-size:.75rem; font-weight:700; line-height:18px; white-space:nowrap; border:1.5px solid #F6F1E4; pointer-events:none; }
  .m-pct-grande { min-width:72px; height:44px; font-size:1.25rem; font-family:Manrope, system-ui, sans-serif; }
  .mp-dibujo { position:absolute; left:50%; bottom:88px; transform:translateX(-50%); z-index:700; width:min(92vw, 440px); padding:14px 16px; border-radius:24px;
    background:rgba(17,51,72,.92); color:#ECE2CC; border:1px solid rgba(236,226,204,.35); box-shadow:0 10px 30px -8px rgba(0,0,0,.5); }
  .mp-tog-fuerte:not(:disabled) { background:#ECE2CC; color:#113348; border-color:#ECE2CC; }
  .mp-tog:disabled { opacity:.5; cursor:not-allowed; }
  .mp-mes { justify-content:center; padding:0 6px; text-transform:capitalize; }
  .mp-rotulo { display:inline-block; padding:2px 10px; border-radius:999px; border:1.5px dashed currentColor; font-size:.8125rem; font-weight:600; }
  .mp-form .mp-card .pill-toggle { justify-content:center; }
  @media (max-width:1199px) { .mp-dibujo { top:150px; bottom:auto; } }
  .mp-vivo { display:inline-flex; align-items:center; gap:.4rem; min-height:36px; padding:4px 12px; border-radius:999px; border:1.5px solid #ECE2CC; font-weight:600; font-size:.875rem; }
  .mp-vivo-punto { width:8px; height:8px; border-radius:50%; background:#ECE2CC; }
  .m-gota-sel { transform:scale(1.3); transform-origin:50% 95%; filter:drop-shadow(0 0 0 #113348) drop-shadow(0 4px 8px rgba(17,51,72,.6)); }
  .mp-fila { display:flex; align-items:stretch; gap:4px; border-radius:20px; border:1.5px solid rgba(236,226,204,.35); }
  .mp-fila[data-sel="true"] { border-color:#ECE2CC; background:rgba(236,226,204,.16); }
  .mp-fila-b { flex:1; min-width:0; display:flex; align-items:center; gap:12px; min-height:56px; padding:6px 8px 6px 10px; text-align:left; border-radius:20px; }
  .mp-fila-b:hover { background:rgba(236,226,204,.1); }
  .mp-fila-a { display:inline-flex; align-items:center; padding:0 14px; font-size:.875rem; text-decoration:underline; text-underline-offset:3px; white-space:nowrap; }
  #mapa-el + .mp-carga, .mp-carga { position:absolute; inset:0; z-index:950; display:grid; place-items:center; background:rgba(17,51,72,.88); color:#ECE2CC; text-align:center; padding:24px; }

  @media (min-width: 1200px) {
    .mp-panel { width:380px; flex:none; border-left:1px solid rgba(236,226,204,.3); padding-bottom:72px; }
  }
  /* Móvil y tableta: el panel es una hoja inferior deslizable con las mismas pestañas */
  @media (max-width: 1199px) {
    .mp-escena { flex-direction:column; }
    .mp-ctl { flex-direction:column; align-items:stretch; gap:8px; }
    /* Móvil/tableta: un botón «Capas y escenario» abre los grupos, que se ajustan en filas (nada se sale de la pantalla) */
    .mp-ctl-btn { display:inline-flex; align-self:flex-start; }
    .mp-izq, .mp-der { display:none; flex-wrap:wrap; max-width:none; justify-content:flex-start; position:static; max-height:none; overflow:visible; width:auto; }
    .mp-ctl.abierto .mp-izq { display:flex; }
    /* Móvil: «Reportar» y «Agregar parcela» siempre a la vista (2.ª fila); el escenario va dentro de «Capas ▾» */
    .mp-der { display:flex; order:-1; }
    .mp-der .mp-esc, .mp-der .esc-franja { display:none; }
    .mp-ctl.abierto .mp-der .mp-esc { display:flex; }
    .mp-ctl.abierto .mp-der .esc-franja[style*="display: none"] { display:none; }
    .mp-ctl.abierto .mp-der { order:2; }
    .mp-ctl.abierto { max-height:calc(100% - 7.5rem); overflow-y:auto; overscroll-behavior:contain; }
    .mp-glass { flex-wrap:wrap; border-radius:24px; max-width:100%; }
    .mp-panel { position:fixed; left:0; right:0; bottom:0; z-index:60; border-radius:28px 28px 0 0; box-shadow:0 -12px 36px -10px rgba(0,0,0,.6); border-top:1px solid rgba(236,226,204,.35); padding-bottom:env(safe-area-inset-bottom); transition:height .22s ease; }
    .mp-panel[data-hoja="min"]  { height:6.25rem; }
    .mp-panel[data-hoja="med"]  { height:46dvh; }
    .mp-panel[data-hoja="full"] { height:86dvh; }
    .mp-asa { display:flex; }
    .mp-escena:fullscreen .mp-panel, .mp-escena.mp-sim .mp-panel { z-index:60; }
    .mp-aviso { bottom: calc(6.25rem + 8px); font-size:.875rem; padding:4px 12px; }
    #mapa-el .leaflet-bottom { margin-bottom: calc(6.25rem + 64px); }
    body:has(main.vista-mapa) .rec-fab { top: calc(var(--mp-top, 88px) + 120px); bottom: auto; }
    body.mp-hoja-abierta .rec-fab { display: none; }
    body.vista-app main.vista-mapa + footer { margin-bottom:6.5rem; }
  }
  @media (prefers-reduced-motion: reduce) { .mp-panel, .m-pin { transition:none !important; } }
</style>

<main id="contenido" class="vista-mapa"
      x-data="mapaVista(<?= e(json_encode($cfg, JSON_UNESCAPED_SLASHES)) ?>)">
  <h1 class="sr-only"><?= t('mapa.h1') ?></h1>

  <div class="mp-escena" x-ref="escena" :class="simulada ? 'mp-sim' : ''">
    <div class="mp-mapa">
      <div id="mapa-el" role="application" aria-label="<?= e(t('mapa.mapa_aria')) ?>"></div>

      <!-- Controles flotantes -->
      <div class="mp-ctl" :class="ctlAbierto ? 'abierto' : ''" @click.outside="if (escritorio) { ctlAbierto = false; }" @keydown.escape="ctlAbierto = false">
        <button type="button" class="mp-ctl-btn" @click="ctlAbierto = !ctlAbierto; if (ctlAbierto && !escritorio) { hoja = 'min'; }" :aria-expanded="ctlAbierto ? 'true' : 'false'" aria-controls="mp-opciones">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 3 8l9 5 9-5-9-5zM3 13l9 5 9-5"/></svg>
          <span><?= t('mapa.opciones') ?>:</span> <span class="font-normal" x-text="t('mapa.capa_' + capa)"></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" :style="ctlAbierto ? 'transform:rotate(180deg)' : ''"><path d="M6 9l6 6 6-6"/></svg>
        </button>
        <div class="mp-izq" id="mp-opciones">
          <div class="mp-glass mp-capas" role="group" aria-label="<?= e(t('mapa.selector_capa')) ?>">
            <button type="button" class="mp-tog" :aria-pressed="capa === 'estado'" @click="setCapa('estado')"><?= $ck ?><?= t('mapa.capa_estado') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="capa === 'cultivos'" @click="setCapa('cultivos')"><?= $ck ?><?= t('mapa.capa_cultivos') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="capa === 'limites'" @click="setCapa('limites')"><?= $ck ?><?= t('mapa.capa_limites') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="capa === 'inundacion'" @click="setCapa('inundacion')"><?= $ck ?><?= t('pi.capa') ?></button>
          </div>
          <div class="mp-glass" role="group" aria-label="<?= e(t('mapa.fondo')) ?>">
            <button type="button" class="mp-tog" :aria-pressed="base === 'satelite'" @click="setBase(base === 'satelite' ? 'gris' : 'satelite')"><?= $ck ?><?= t('mapa.satelite') ?></button>
            <button type="button" class="mp-tog" x-show="aguaDisp" x-cloak :aria-pressed="agua" @click="setAgua(!agua)"><?= $ck ?><?= t('mapa.agua_radar_corto') ?></button>
          </div>
          <div class="mp-glass" role="group" aria-label="<?= e(t('rep.capa')) ?>">
            <button type="button" class="mp-tog" :aria-pressed="verReportes" @click="alternarReportes()"><?= $ck ?><?= t('rep.capa') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="calor" @click="alternarCalor()"><?= $ck ?><?= t('rep.calor') ?></button>
          </div>
          <div class="mp-glass" role="group" aria-label="<?= e(t('mapa.selector_escala')) ?>">
            <button type="button" class="mp-tog" :aria-pressed="vista === 'regiones'" @click="setVista('regiones')"><?= $ck ?><?= t('mapa.v_regiones') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="vista === 'sectores'" @click="setVista('sectores')"><?= $ck ?><?= t('mapa.v_sectores') ?></button>
            <button type="button" class="mp-tog" :aria-pressed="vista === 'parcelas'" @click="setVista('parcelas')"><?= $ck ?><?= t('mapa.v_parcelas') ?></button>
          </div>
          <div class="mp-glass" x-show="capa === 'cultivos'" x-cloak role="group" aria-label="<?= e(t('mapa.filtro_cultivo')) ?>">
            <button type="button" class="mp-tog" :aria-pressed="cultivo === ''" @click="setCultivo('')"><?= $ck ?><?= t('mapa.todos') ?></button>
            <template x-for="c in cultivosPresentes" :key="c">
              <button type="button" class="mp-tog" :aria-pressed="cultivo === c" @click="setCultivo(c)"><?= $ck ?><span x-text="nombreCultivo(c)"></span></button>
            </template>
          </div>
        </div>

        <div class="mp-der" x-data="escenarioSel()">
          <div class="esc-franja" x-show="esc !== 'actual'" x-cloak role="status" aria-live="polite">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
            <span><?= t('esc.franja') ?></span>
          </div>
          <div class="mp-glass mp-esc" role="group" aria-label="<?= e(t('esc.titulo')) ?>">
            <?php foreach (['actual', 'lluvias', 'crecida'] as $k): ?>
              <button type="button" class="mp-tog" :aria-pressed="esc === '<?= $k ?>'" @click="poner('<?= $k ?>')"><?= $ck ?><?= t('esc.' . $k) ?></button>
            <?php endforeach; ?>
          </div>
          <div class="mp-glass mp-acc">
            <button type="button" class="mp-tog mp-reportar" @click="abrirReporte(null)" :aria-pressed="!!repForm">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><path d="M12 7v4M12 13.5h.01"/></svg><?= t('rep.reportar') ?></button>
            <button type="button" class="mp-tog mp-agregar" @click="abrirForm(null)" :aria-pressed="!!form && !form.id">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><?= t('pp.agregar') ?></button>
            <button type="button" class="mp-ico" x-show="escritorio" :aria-pressed="panelAbierto" @click="plegarPanel()" aria-label="<?= e(t('mapa.panel_alternar')) ?>" title="<?= e(t('mapa.panel_alternar')) ?>">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M15 4v16"/></svg></button>
            <button type="button" class="mp-ico" :aria-pressed="pantalla || simulada" @click="alternarPantalla()" :aria-label="(pantalla || simulada) ? '<?= e(t('mapa.pantalla_salir')) ?>' : '<?= e(t('mapa.pantalla')) ?>'" :title="(pantalla || simulada) ? '<?= e(t('mapa.pantalla_salir')) ?>' : '<?= e(t('mapa.pantalla')) ?>'">
              <svg x-show="!(pantalla || simulada)" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
              <svg x-show="pantalla || simulada" x-cloak width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg></button>
          </div>
        </div>
      </div>

      <!-- Leyenda flotante plegable (escritorio) -->
      <div class="mp-ley-card" x-data="{ abierta: false }" x-show="!cargando && !error">
        <button type="button" @click="abierta = !abierta" :aria-expanded="abierta">
          <span><?= t('mapa.leyenda') ?></span>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" :class="abierta ? '' : 'rotate-180'"><path d="M6 15l6-6 6 6"/></svg>
        </button>
        <div x-show="abierta" x-cloak class="max-h-[40dvh] overflow-y-auto px-4 pb-4"><?= $leyenda ?></div>
      </div>

      <!-- Dibujo de la parcela / marcar un punto -->
      <div class="mp-dibujo" x-show="dibujo.on || marcando" x-cloak role="status" aria-live="polite">
        <p class="text-sm font-medium" x-text="marcando ? t('cal.marcar_aviso') : t('pp.dibujo_aviso', {n: dibujo.pts.length})"></p>
        <div class="mt-2 flex flex-wrap gap-2" x-show="dibujo.on">
          <button type="button" class="mp-tog" @click="deshacerPunto()" :disabled="!dibujo.pts.length"><?= t('pp.deshacer') ?></button>
          <button type="button" class="mp-tog" @click="cancelarDibujo()"><?= t('pp.cancelar') ?></button>
          <button type="button" class="mp-tog mp-tog-fuerte" @click="terminarDibujo()" :disabled="dibujo.pts.length < 3"><?= t('pp.listo') ?></button>
        </div>
        <div class="mt-2" x-show="marcando"><button type="button" class="mp-tog" @click="marcando = false; _marcarCb = null"><?= t('pp.cancelar') ?></button></div>
      </div>

      <!-- Aviso único -->
      <p class="mp-aviso" role="note"><?= t('mapa.aviso_unico') ?></p>

      <!-- Carga / error -->
      <div class="mp-carga" x-show="cargando" role="status">
        <div>
          <svg class="mx-auto mb-3 animate-spin" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ECE2CC" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>
          <p class="font-display text-lg font-medium"><?= t('mapa.cargando') ?></p>
          <p class="mt-1 text-sm"><?= t('mapa.cargando_t') ?></p>
        </div>
      </div>
      <div class="mp-carga" x-show="!cargando && error" x-cloak role="alert">
        <div class="max-w-sm">
          <svg class="mx-auto mb-3" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
          <p class="font-display text-lg font-medium"><?= t('mapa.error') ?></p>
          <p class="mt-1 text-sm"><?= t('mapa.error_t') ?></p>
          <button type="button" class="btn-pill btn-pill-claro mt-4" @click="cargar()"><?= t('mapa.reintentar') ?></button>
        </div>
      </div>
    </div>

    <!-- PANEL: Parcela / Leyenda / Lista -->
    <aside class="mp-panel" x-show="panelVisible" x-cloak :data-hoja="hoja" aria-label="<?= e(t('mapa.panel_aria')) ?>">
      <button type="button" class="mp-asa" @pointerdown="arrastre($event)" @click="ciclarHoja()" aria-label="<?= e(t('mapa.hoja_cambiar')) ?>"><span></span></button>
      <div class="mp-tabs" role="tablist" aria-label="<?= e(t('mapa.panel_aria')) ?>" @keydown.arrow-right.prevent="moverTab(1)" @keydown.arrow-left.prevent="moverTab(-1)">
        <?php foreach (['parcela', 'leyenda', 'lista'] as $tb): ?>
          <button type="button" role="tab" id="tab-<?= $tb ?>" class="mp-tog" aria-controls="pan-<?= $tb ?>" :aria-selected="tab === '<?= $tb ?>'" :tabindex="tab === '<?= $tb ?>' ? 0 : -1" @click="setTab('<?= $tb ?>')"><?= $ck ?><?= t('mapa.tab_' . $tb) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="mp-cuerpo">
        <!-- PARCELA -->
        <div id="pan-parcela" role="tabpanel" aria-labelledby="tab-parcela" x-show="tab === 'parcela'">
          <div x-show="!form && !localSel && !protoSel && !sel && !divSel && !repForm && !repSel && !zonaRep && !(cultivo && capa === 'cultivos')">
            <h2 class="font-display text-xl font-medium"><?= t('mapa.panel_vacio_t') ?></h2>
            <p class="mt-2 text-base leading-normal"><?= t('mapa.panel_vacio') ?></p>
            <button type="button" class="btn-pill btn-pill-claro mt-6 w-full" @click="abrirForm(null)"><?= t('pp.agregar') ?></button>
            <p class="mt-2 text-sm" x-text="esEquipo ? t('pp.agregar_nota_equipo') : t('pp.agregar_nota_visitante')"></p>
            <button type="button" class="mt-4 inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="abrirReporte(null)"><?= t('rep.reportar_largo') ?></button>

            <!-- Zonas con más reportes de inundación (últimos 30 días) -->
            <div class="mp-card mt-6 text-base leading-normal">
              <p class="font-medium"><?= t('rep.ranking_t') ?></p>
              <p class="mt-1 text-sm" x-show="reportes && !reportes.ranking.length"><?= t('rep.ranking_vacio') ?></p>
              <ol class="mt-2 grid gap-1">
                <template x-for="(z, i) in (reportes ? reportes.ranking.slice(0, 6) : [])" :key="z.sector">
                  <li><button type="button" class="flex min-h-[44px] w-full items-center justify-between gap-3 text-left" @click="verZonaRep(z)">
                    <span><span class="font-medium" x-text="(i + 1) + '. ' + z.nombre"></span>
                      <span class="block text-sm" x-text="t('rep.ranking_fila', {n: z.n, f: z.fuentes})"></span></span>
                    <span class="flex-none text-sm font-medium" x-text="t('rep.tend_' + z.tendencia)"></span></button></li>
                </template>
              </ol>
              <p class="mt-2 text-xs"><?= t('rep.no_verificado_largo') ?></p>
            </div>
          </div>

          <!-- REPORTAR (público, sin login) -->
          <template x-if="repForm">
            <div class="mp-form">
              <div class="flex items-start justify-between gap-3">
                <h2 class="font-display text-2xl font-medium"><?= t('rep.form_t') ?></h2>
                <button type="button" class="mp-ico flex-none" @click="cerrarReporte()" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <template x-if="repOk">
                <div class="mp-card mt-4 text-base leading-normal" role="status">
                  <p class="font-medium"><?= t('rep.ok') ?></p>
                  <p class="mt-1 text-sm" x-text="t('rep.ok_fotos', {n: repOk.fotos}) + (repOk.fallos ? ' ' + t('rep.ok_fallos', {n: repOk.fallos}) : '')"></p>
                  <p class="mt-1 text-sm"><?= t('rep.no_verificado_largo') ?></p>
                  <button type="button" class="btn-pill mt-4 w-full" @click="cerrarReporte()"><?= t('rep.listo') ?></button>
                </div>
              </template>
              <form x-show="!repOk" class="mt-4 grid gap-5" @submit.prevent="enviarReporte()" novalidate>
                <fieldset class="mp-card">
                  <legend class="sr-only"><?= t('rep.lugar') ?></legend>
                  <p class="font-medium"><?= t('rep.lugar') ?></p>
                  <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <button type="button" class="pill-toggle sobre-arena" :aria-pressed="marcando" @click="marcarRep()"><?= t('rep.marcar') ?></button>
                    <button type="button" class="pill-toggle sobre-arena" @click="gpsRep()"><?= t('ges.usar_gps') ?></button>
                  </div>
                  <p class="mt-2 text-sm" x-text="repForm.lat !== null ? t('rep.lugar_ok', {la: repForm.lat, lo: repForm.lon}) : (repEstado === 'gps' ? t('ges.gps_buscando') : t('rep.lugar_falta'))"></p>
                </fieldset>
                <fieldset>
                  <legend class="text-sm font-medium"><?= t('rep.estado') ?></legend>
                  <div class="mt-2 grid grid-cols-2 gap-2">
                    <template x-for="k in ['inundado', 'encharcado', 'humedo', 'seco']" :key="k">
                      <button type="button" class="mp-tog" :aria-pressed="repForm.estado === k" @click="repForm.estado = k"><?= $ck ?><span x-text="t('rep.e.' + k)"></span></button>
                    </template>
                  </div>
                </fieldset>
                <label class="grid gap-1 text-sm font-medium"><?= t('rep.fecha') ?>
                  <input class="campo text-base" type="date" x-model="repForm.fecha"></label>
                <div>
                  <p class="text-sm font-medium"><?= t('rep.fotos') ?></p>
                  <label class="pill-toggle sobre-azul mt-2 cursor-pointer" x-show="repForm.fotos.length < 4">
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="elegirFotos($event)"><?= t('rep.fotos_elegir') ?></label>
                  <ul class="mt-2 flex flex-wrap gap-2">
                    <template x-for="(f, i) in repForm.fotos" :key="f.url">
                      <li class="relative"><img :src="f.url" alt="" class="h-20 w-20 rounded-xl object-cover">
                        <button type="button" class="absolute -right-2 -top-2 grid h-8 w-8 place-items-center rounded-full bg-arena text-azul-900" @click="quitarFoto(i)" :aria-label="t('rep.quitar_foto')">×</button></li>
                    </template>
                  </ul>
                  <p class="mt-1 text-sm"><?= t('rep.fotos_nota') ?></p>
                </div>
                <label class="grid gap-1 text-sm font-medium"><?= t('rep.nota') ?>
                  <textarea class="campo min-h-[88px] py-2 text-base" maxlength="280" x-model="repForm.nota"></textarea></label>
                <details class="text-sm">
                  <summary class="min-h-[44px] cursor-pointer py-2 font-medium"><?= t('rep.contacto_t') ?></summary>
                  <div class="grid gap-3">
                    <label class="grid gap-1"><?= t('rep.nombre') ?><input class="campo text-base" type="text" maxlength="80" x-model="repForm.nombre" autocomplete="name"></label>
                    <label class="grid gap-1"><?= t('rep.contacto') ?><input class="campo text-base" type="text" maxlength="120" x-model="repForm.contacto" autocomplete="tel"></label>
                    <p><?= t('rep.contacto_nota') ?></p>
                  </div>
                </details>
                <p class="text-sm"><?= t('rep.publico_nota') ?></p>
                <p class="rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="repError" x-text="repError" role="alert"></p>
                <button type="submit" class="btn-pill btn-pill-claro w-full" :disabled="repEstado === 'enviando' || repEstado === 'fotos'"
                        x-text="repEstado === 'enviando' ? t('rep.enviando') : (repEstado === 'fotos' ? t('rep.subiendo') : t('rep.enviar'))"></button>
              </form>
            </div>
          </template>

          <!-- UN REPORTE -->
          <template x-if="repSel">
            <div>
              <div class="flex items-start justify-between gap-3">
                <span class="mp-rotulo"><?= t('rep.no_verificado') ?></span>
                <button type="button" class="mp-ico flex-none" @click="repSel = null" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-3 font-display text-2xl font-medium" x-text="t('rep.e.' + repSel.estado)"></h2>
              <p class="mt-1 text-sm" x-text="repSel.fecha + (repSel.sector_nombre ? ' · ' + repSel.sector_nombre : '')"></p>
              <p class="mt-3 text-base leading-normal" x-show="repSel.nota" x-text="repSel.nota"></p>
              <div class="mt-4 grid grid-cols-2 gap-2">
                <template x-for="fid in repSel.fotos" :key="fid">
                  <a :href="avReportes.foto(fid, 'full')" target="_blank" rel="noopener"><img :src="avReportes.foto(fid, 'mini')" alt="" class="aspect-[4/3] w-full rounded-xl object-cover" loading="lazy"></a>
                </template>
              </div>
              <p class="mt-4 text-sm"><?= t('rep.no_verificado_largo') ?></p>
            </div>
          </template>

          <!-- REPORTES DE UNA ZONA -->
          <template x-if="zonaRep">
            <div>
              <div class="flex items-start justify-between gap-3">
                <p class="text-sm"><?= t('rep.ranking_t') ?></p>
                <button type="button" class="mp-ico flex-none" @click="zonaRep = null" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-1 font-display text-2xl font-medium" x-text="zonaRep.nombre"></h2>
              <p class="mt-1 text-sm" x-text="t('rep.ranking_fila', {n: zonaRep.n, f: zonaRep.fuentes}) + ' · ' + t('rep.tend_' + zonaRep.tendencia)"></p>
              <ul class="mt-4 grid gap-3">
                <template x-for="x in repsZona" :key="x.id">
                  <li class="mp-card text-sm leading-normal">
                    <button type="button" class="w-full text-left" @click="verReporte(x)">
                      <span class="font-medium" x-text="t('rep.e.' + x.estado) + ' · ' + x.fecha"></span>
                      <span class="mt-1 block" x-show="x.nota" x-text="x.nota"></span>
                      <span class="mt-2 flex gap-2" x-show="x.fotos.length"><template x-for="fid in x.fotos.slice(0, 3)" :key="fid"><img :src="avReportes.foto(fid, 'mini')" alt="" class="h-16 w-16 rounded-lg object-cover" loading="lazy"></template></span>
                    </button>
                  </li>
                </template>
              </ul>
              <p class="mt-4 text-sm"><?= t('rep.no_verificado_largo') ?></p>
            </div>
          </template>

          <!-- AGREGAR / EDITAR PARCELA -->
          <template x-if="form">
            <div class="mp-form">
              <div class="flex items-start justify-between gap-3">
                <h2 class="font-display text-2xl font-medium" x-text="form.id ? t('pp.editar_t') : (esEquipo ? t('pp.agregar') : t('pp.probar_t'))"></h2>
                <button type="button" class="mp-ico flex-none" @click="cerrarForm()" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <p class="mt-2 text-sm" x-show="formEstado === 'cargando'"><?= t('mapa.sen_cargando') ?></p>

              <!-- Resultado -->
              <template x-if="formRes">
                <div class="mp-card mt-4 text-base leading-normal" role="status">
                  <p class="font-medium" x-text="formRes.tipo === 'guardada' ? t('pp.ok_guardada') : t('pp.ok_prueba')"></p>
                  <template x-if="formRes.tipo === 'guardada' && formRes.resumen">
                    <p class="mt-2 text-sm" x-text="t('pp.resumen', {e: formRes.resumen.etiqueta || '—', i: formRes.resumen.indice, c: formRes.resumen.sugerido || '—'})"></p>
                  </template>
                  <template x-if="formRes.tipo === 'prueba'">
                    <p class="mt-2 text-sm" x-text="t('pp.resumen', {e: formRes.local.resumen.etiqueta || '—', i: formRes.local.resumen.indice, c: formRes.local.resumen.sugerido || '—'})"></p>
                  </template>
                  <p class="mt-2 text-sm" x-show="formRes.zona" x-text="formRes.zona ? t('pp.calculando', {n: formRes.zona.parcelas.length, km: formRes.zona.km}) : ''"></p>
                  <a class="btn-pill mt-4 w-full" :href="formRes.tipo === 'guardada' ? fichaUrl(formRes.id) : fichaPruebaUrl(formRes.local.id)" x-text="t('pp.ver_analisis')"></a>
                </div>
              </template>

              <form x-show="!formRes && formEstado !== 'cargando'" class="mt-4 grid gap-5" @submit.prevent="enviarForm(esEquipo ? 'guardar' : 'probar')" novalidate>
                <!-- Ubicación -->
                <fieldset class="mp-card">
                  <legend class="sr-only"><?= t('pp.ubicacion') ?></legend>
                  <p class="font-medium"><?= t('pp.ubicacion') ?></p>
                  <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <button type="button" class="pill-toggle sobre-arena" :aria-pressed="dibujo.on || (!!form.geojson && !form.punto)" @click="empezarDibujo()"><?= t('pp.dibujar') ?></button>
                    <button type="button" class="pill-toggle sobre-arena" :aria-pressed="!!form.punto" @click="usarGpsParcela()"><?= t('pp.gps') ?></button>
                  </div>
                  <label class="mt-3 grid gap-1 text-sm font-medium" x-show="form.punto"><?= t('pp.radio') ?>
                    <input class="campo text-base" type="number" min="10" max="1500" step="10" x-model.number="form.radio" @change="actualizarRadio()"></label>
                  <p class="mt-2 text-sm" x-show="formEstado === 'gps'"><?= t('ges.gps_buscando') ?></p>
                  <p class="mt-3 text-sm" x-show="form.area !== null" x-text="t('pp.area', {a: form.area})"></p>
                  <p class="mt-1 text-sm"><?= t('pp.sector_auto') ?></p>
                </fieldset>

                <label class="grid gap-1 text-sm font-medium"><?= t('pp.nombre') ?>
                  <input class="campo text-base" type="text" maxlength="80" required x-model="form.nombre" autocomplete="off"></label>
                <label class="grid gap-1 text-sm font-medium"><?= t('pp.cultivo_actual') ?>
                  <select class="campo text-base" x-model="form.cultivo_actual">
                    <option value=""><?= t('pp.sin_cultivo') ?></option>
                    <template x-for="c in cultivosLista" :key="c.slug"><option :value="c.slug" :selected="c.slug === form.cultivo_actual" x-text="c.nombre + (c.nuevo ? ' (' + t('pp.cultivo_nuevo') + ')' : '')"></option></template>
                  </select></label>
                <label class="grid gap-1 text-sm font-medium"><?= t('pp.fecha_siembra') ?>
                  <input class="campo text-base" type="date" x-model="form.fecha_siembra"></label>
                <fieldset>
                  <legend class="text-sm font-medium"><?= t('pp.previos') ?></legend>
                  <div class="mt-1 grid gap-2 sm:grid-cols-3">
                    <template x-for="(v, i) in form.previos" :key="i">
                      <select class="campo text-base" x-model="form.previos[i]" :aria-label="t('pp.ciclo_n', {n: i + 1})">
                        <option value="" x-text="t('pp.ciclo_n', {n: i + 1})"></option>
                        <template x-for="c in cultivosLista" :key="c.slug"><option :value="c.slug" :selected="c.slug === form.previos[i]" x-text="c.nombre"></option></template>
                      </select>
                    </template>
                  </div>
                  <p class="mt-1 text-sm"><?= t('pp.previos_nota') ?></p>
                </fieldset>
                <div>
                  <p class="text-sm font-medium"><?= t('pp.riego') ?></p>
                  <div class="segmented mt-2 flex gap-2" role="group" aria-label="<?= e(t('pp.riego')) ?>">
                    <button type="button" class="mp-tog" :aria-pressed="form.tiene_riego" @click="form.tiene_riego = true"><?= $ck ?><?= t('pp.si') ?></button>
                    <button type="button" class="mp-tog" :aria-pressed="!form.tiene_riego" @click="form.tiene_riego = false"><?= $ck ?><?= t('pp.no') ?></button>
                  </div>
                </div>
                <fieldset>
                  <legend class="text-sm font-medium"><?= t('pp.meses') ?></legend>
                  <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-6">
                    <template x-for="m in MESES" :key="m">
                      <button type="button" class="mp-tog mp-mes" :aria-pressed="form.meses.indexOf(m) >= 0" @click="alternarMes(m)" x-text="nombreMes(m)"></button>
                    </template>
                  </div>
                </fieldset>
                <div>
                  <p class="text-sm font-medium"><?= t('pp.prioridad') ?></p>
                  <div class="segmented mt-2 flex flex-wrap gap-2" role="group" aria-label="<?= e(t('pp.prioridad')) ?>">
                    <?php foreach (['ingreso', 'suelo', 'agua'] as $pr): ?>
                      <button type="button" class="mp-tog" :aria-pressed="form.prioridad === '<?= $pr ?>'" @click="form.prioridad = '<?= $pr ?>'"><?= $ck ?><?= t('pp.prio_' . $pr) ?></button>
                    <?php endforeach; ?>
                  </div>
                </div>
                <label class="grid gap-1 text-sm font-medium"><?= t('pp.maquinaria') ?>
                  <input class="campo text-base" type="text" maxlength="120" x-model="form.maquinaria" :placeholder="t('pp.maquinaria_ej')"></label>
                <label class="grid gap-1 text-sm font-medium"><?= t('pp.mercado') ?>
                  <input class="campo text-base" type="text" maxlength="120" x-model="form.mercado" :placeholder="t('pp.mercado_ej')"></label>

                <p class="rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="formError" x-text="formError" role="alert"></p>
                <button type="submit" class="btn-pill btn-pill-claro w-full" :disabled="formEstado === 'guardando'"
                        x-text="formEstado === 'guardando' ? t('pp.calculando_corto') : (esEquipo ? (form.id ? t('pp.guardar_cambios') : t('pp.guardar')) : t('pp.probar'))"></button>
              </form>
            </div>
          </template>

          <!-- PARCELA DE PRUEBA (solo en este dispositivo) -->
          <template x-if="localSel && !form">
            <div>
              <div class="flex items-start justify-between gap-3">
                <span class="mp-rotulo"><?= t('pp.rotulo') ?></span>
                <button type="button" class="mp-ico flex-none" @click="localSel = null" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-3 font-display text-2xl font-medium" x-text="localSel.nombre"></h2>
              <p class="mt-1 text-sm" x-text="(localSel.resumen.sector || '') + ' · ' + localSel.resumen.area + ' ha'"></p>
              <p class="mt-4 text-base" x-text="t('pp.resumen', {e: localSel.resumen.etiqueta || '—', i: localSel.resumen.indice, c: localSel.resumen.sugerido || '—'})"></p>
              <p class="mt-2 text-sm" x-text="t('pp.calculado', {f: senHora(localSel.creado)})"></p>
              <a class="btn-pill btn-pill-claro mt-6 w-full" :href="fichaPruebaUrl(localSel.id)"><?= t('pp.ver_analisis') ?> <span aria-hidden="true">→</span></a>
              <button type="button" class="mt-3 inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="borrarLocal(localSel.id)"><?= t('pp.borrar_local') ?></button>
            </div>
          </template>

          <!-- SENSOR del prototipo (clic en la gota) -->
          <template x-if="protoSel && !form">
            <div class="mp-sen">
              <div class="flex items-start justify-between gap-3">
                <p class="text-sm" x-text="protoSel.nombre"></p>
                <button type="button" class="mp-ico flex-none" @click="cerrarProto()" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-1 font-display text-2xl font-medium" x-text="t('mapa.sen_titulo', {c: protoSel.codigo})"></h2>

              <template x-if="!protoSel.activo">
                <div>
                  <span class="sen-chip sen-chip-sin_conexion mt-3">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="avSensor.icono('sin_conexion')"></svg>
                    <span><?= t('mapa.sen_sin_conexion') ?></span></span>
                  <div class="mp-card mt-4 text-base leading-normal" role="status"><p class="font-medium"><?= t('mapa.sen_inactivo') ?></p></div>
                </div>
              </template>
              <p class="mt-4 text-base" x-show="senCargando && !sen"><?= t('mapa.sen_cargando') ?></p>
              <p class="mt-4 text-base" x-show="senError && !sen" x-cloak><?= t('mapa.sen_error') ?></p>

              <template x-if="sen">
                <div>
                  <!-- 1. Estado y última lectura -->
                  <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="sen-chip" :class="senEnLinea ? 'sen-chip-usado' : 'sen-chip-sin_conexion'">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="avSensor.icono(senEnLinea ? 'usado' : 'sin_conexion')"></svg>
                      <span x-text="senEnLinea ? t('mapa.sen_en_linea') : t('mapa.sen_sin_conexion')"></span></span>
                    <span class="mp-vivo" x-show="senHayVivo" x-cloak><span class="mp-vivo-punto" aria-hidden="true"></span><?= t('mapa.sen_vivo') ?></span>
                  </div>
                  <p class="mt-2 text-sm" x-show="sen.ultima" x-text="sen.ultima ? t('mapa.sen_ultima', {h: senHora(sen.ultima.ts), m: sen.ultima.edad_min, f: t('sen.f.' + sen.ultima.fuente)}) : ''"></p>

                  <!-- 9. Sin lecturas recientes -->
                  <div class="mp-card mt-4 text-base leading-normal" x-show="!senEnLinea && !sen.en_calculo" role="status">
                    <p class="font-medium" x-text="t('mapa.sen_sin_desde', {h: sen.ultima ? senHora(sen.ultima.ts) : '—'})"></p>
                  </div>

                  <!-- 2. Valores actuales -->
                  <h3 class="mt-6 text-sm font-medium uppercase tracking-wide"><?= t('mapa.sen_valores') ?></h3>
                  <dl class="mt-2 grid grid-cols-2 gap-2">
                    <template x-for="k in ['distancia', 'nivel', 'temperatura', 'humedad']" :key="k">
                      <div class="mp-card mp-dato">
                        <dt class="text-sm" x-text="t('mapa.sen_v_' + k)"></dt>
                        <dd class="mt-1 font-display text-2xl font-medium leading-tight" x-text="senValor(k)"></dd>
                        <dd class="mt-1 text-xs font-semibold" x-show="senEsVivo(k)"><?= t('mapa.sen_vivo') ?></dd>
                      </div>
                    </template>
                  </dl>
                  <p class="mt-2 text-sm" x-text="senHayVivo ? t('mapa.sen_vivo_nota') : (mqEstado === 'conectado' ? t('mapa.sen_vivo_espera') : t('mapa.sen_guardado_nota'))"></p>

                  <!-- 3. Uso en el cálculo -->
                  <h3 class="mt-6 text-sm font-medium uppercase tracking-wide"><?= t('mapa.sen_calculo') ?></h3>
                  <div class="mp-card mt-2 text-base leading-normal">
                    <p class="font-medium" x-text="sen.en_calculo ? t('sen.porque_si') : t('sen.porque_no')"></p>
                    <p class="mt-1 text-sm" x-text="avSensor.detalle(sen)"></p>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                      <div><dt><?= t('mapa.sen_peso') ?></dt><dd class="font-display text-xl font-medium" x-text="(sen.en_calculo ? sen.peso_efectivo_pct : 0) + ' %'"></dd></div>
                      <div><dt><?= t('mapa.sen_puntos') ?></dt><dd class="font-display text-xl font-medium" x-text="(sen.en_calculo ? sen.aporte_puntos : 0) + ' / 100'"></dd></div>
                    </dl>
                    <p class="mt-2 text-sm" x-show="sen.indice_sin_sensor !== undefined && sen.indice_sin_sensor !== null" x-text="t('sen.sin_sensor', {i: sen.indice_sin_sensor})"></p>
                  </div>

                  <!-- 4. Calibración -->
                  <h3 class="mt-6 text-sm font-medium uppercase tracking-wide"><?= t('mapa.sen_calibracion') ?></h3>
                  <div class="mp-card mt-2 text-base leading-normal">
                    <p class="font-medium" x-text="senTipoCalib()"></p>
                    <dl class="mt-2 grid grid-cols-2 gap-2 text-sm" x-show="sen.calibracion && sen.calibracion.altura_cm !== null">
                      <div><dt><?= t('mapa.sen_altura') ?></dt><dd class="font-display text-xl font-medium" x-text="sen.calibracion ? sen.calibracion.altura_cm + ' cm' : ''"></dd></div>
                      <div><dt><?= t('mapa.sen_umbral') ?></dt><dd class="font-display text-xl font-medium" x-text="sen.calibracion ? sen.calibracion.umbral_cm + ' cm' : ''"></dd></div>
                    </dl>
                    <p class="mt-2 text-sm" x-text="t('mapa.sen_cal_nota_' + (sen.calibracion ? sen.calibracion.modo : 'sin_datos'))"></p>
                  </div>

                  <!-- Calibrar (equipo) -->
                  <div class="mp-card mt-2 text-base leading-normal">
                    <?php $calExpr = "{codigo: protoSel.codigo, tipo: protoSel.calibracion_tipo || 'provisional', altura: sen.calibracion && sen.calibracion.modo !== 'provisional' ? sen.calibracion.altura_cm : '', umbral: sen.calibracion && sen.calibracion.modo !== 'provisional' ? sen.calibracion.umbral_cm : '', lat: protoSel._lat, lon: protoSel._lng, parcela: protoSel.parcela_id, distancia: sen.ultima ? sen.ultima.distancia_cm : null}";
                    $histExpr = ''; $calMapa = true;
                    require AV_RAIZ . '/frontend/partials/calibrar.php'; ?>
                  </div>

                  <!-- 6. Últimas 24 h -->
                  <h3 class="mt-6 text-sm font-medium uppercase tracking-wide" x-show="(sen.serie_24h || []).length"><?= t('sen.grafica_t') ?></h3>
                  <div class="mp-card mt-2" x-show="(sen.serie_24h || []).length">
                    <div class="relative h-44"><canvas id="sen-graf-mapa" role="img" aria-label="<?= e(t('sen.grafica_aria')) ?>"></canvas></div>
                    <p class="mt-1 text-sm"><?= t('sen.grafica_nota') ?></p>
                  </div>
                </div>
              </template>

              <!-- 7. Parcela vinculada -->
              <template x-if="senParcela">
                <div>
                  <h3 class="mt-6 text-sm font-medium uppercase tracking-wide"><?= t('mapa.sen_parcela') ?></h3>
                  <p class="mt-2 text-base font-medium" x-text="senParcela.nombre"></p>
                  <div class="mt-2 flex flex-wrap gap-2">
                    <span class="chip" :class="'chip-' + senParcela.estado">
                      <span class="h-4 w-4" x-html="icono('estado', senParcela.estado)"></span>
                      <span x-text="t('mapa.estado_' + senParcela.estado)"></span></span>
                  </div>
                  <p class="mt-3 text-sm"><?= t('mapa.sugerido') ?>: <strong class="font-medium" x-text="senParcela.cultivo_sugerido_nombre || nombreCultivo(senParcela.cultivo_sugerido)"></strong></p>
                  <p class="mt-1 text-sm leading-normal" x-text="senParcela.ventana && senParcela.ventana.texto ? senParcela.ventana.texto : ''"></p>
                  <a :href="fichaUrl(senParcela.id)" class="btn-pill btn-pill-claro mt-4 w-full"><?= t('mapa.sen_ver_ficha') ?> <span aria-hidden="true">→</span></a>
                </div>
              </template>

              <!-- 8. Prototipos -->
              <a :href="protoUrl()" class="mt-3 inline-flex min-h-[44px] items-center gap-1 text-base font-medium underline underline-offset-4"><?= t('mapa.sen_ver_proto') ?> <span aria-hidden="true">→</span></a>
            </div>
          </template>

          <!-- REGIÓN o SECTOR (capa de inundación) -->
          <template x-if="divSel && !sel && !form">
            <div>
              <div class="flex items-start justify-between gap-3">
                <p class="text-sm" x-text="divSel.tipo === 'regiones' ? t('pi.region') : t('pi.sector')"></p>
                <button type="button" class="mp-ico flex-none" @click="selDiv = null" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-1 font-display text-2xl font-medium" x-text="divSel.nombre"></h2>
              <template x-if="divSel.pct === null || divSel.pct === undefined">
                <p class="mt-4 text-base"><?= t('pi.sin_datos') ?></p>
              </template>
              <template x-if="divSel.pct !== null && divSel.pct !== undefined">
                <div class="mp-card mt-4 text-base leading-normal">
                  <div class="flex flex-wrap items-center gap-3">
                    <span class="m-pct m-pct-grande" :style="'background:' + tramo(divSel.pct)[1] + ';color:' + tramo(divSel.pct)[2]" x-text="divSel.pct + '%'"></span>
                    <span><span class="block font-medium" x-text="t('pi.prob_t')"></span><span class="block text-sm" x-text="t('pi.conf_' + divSel.confianza)"></span></span>
                  </div>
                  <p class="mt-3 text-sm" x-text="t('pi.div_metodo', {n: divSel.n_parcelas, ha: divSel.area_ha})"></p>
                  <p class="mt-1 text-sm" x-show="divSel.frecuencia_pct !== null" x-text="t('pi.div_frec', {p: divSel.frecuencia_pct})"></p>
                  <ul class="mt-3 grid gap-1 text-sm">
                    <template x-for="p in divSel.parcelas" :key="p.id">
                      <li class="flex items-center justify-between gap-3"><button type="button" class="min-h-[44px] text-left underline underline-offset-4" @click="seleccionar(p.id, true)" x-text="nombreCorto(p)"></button>
                        <span class="m-pct flex-none" :style="'background:' + tramo(p.prob.pct)[1] + ';color:' + tramo(p.prob.pct)[2]" x-text="p.prob.pct + '%'"></span></li>
                    </template>
                  </ul>
                  <p class="mt-2 text-xs leading-snug" x-text="prob ? prob.aviso : ''"></p>
                </div>
              </template>
              <button type="button" class="btn-pill btn-pill-claro mt-6 w-full" @click="acercarDiv()"><?= t('pi.acercar') ?></button>
            </div>
          </template>

          <template x-if="sel && !form">
            <div>
              <div class="flex items-start justify-between gap-3">
                <p class="text-sm"><span class="mp-rotulo mr-2" x-text="sel.es_demo ? t('pp.rot_ejemplo') : t('pp.rot_equipo')"></span><span x-text="sel.sector_nombre + ' · ' + sel.region_nombre"></span></p>
                <button type="button" class="mp-ico flex-none" @click="cerrarSel()" aria-label="<?= e(t('mapa.cerrar')) ?>">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
              </div>
              <h2 class="mt-1 text-base font-medium" x-text="sel.nombre"></h2>

              <p class="mt-6 text-sm"><?= t('mapa.sugerido') ?></p>
              <p class="mt-1 flex items-center gap-3 font-display text-3xl font-medium leading-tight">
                <span class="grid h-12 w-12 flex-none place-items-center rounded-full text-white" :style="'background:' + colorCultivo(sel.cultivo_sugerido)"><span class="block h-7 w-7" x-html="icono('cultivo', sel.cultivo_sugerido)"></span></span>
                <span x-text="sel.cultivo_sugerido_nombre || nombreCultivo(sel.cultivo_sugerido) || t('mapa.sin_info')"></span>
              </p>
              <p class="mt-3 text-base leading-normal" x-text="sel.ventana && sel.ventana.texto ? sel.ventana.texto : ''"></p>

              <div class="mt-4 flex flex-wrap gap-2">
                <span class="chip" :class="'chip-' + sel.estado">
                  <span class="h-4 w-4" x-html="icono('estado', sel.estado)"></span>
                  <span x-text="t('mapa.estado_' + sel.estado)"></span></span>
                <span class="m-rchip" :class="claseRest(sel)">
                  <span class="h-4 w-4" x-html="icono('rest', nivelRest(sel))"></span>
                  <span x-text="t('mapa.rest_' + nivelRest(sel))"></span></span>
              </div>
              <p class="mt-2 text-sm"><span x-text="t('mapa.confianza_' + sel.confianza)"></span><span x-show="sel.indice !== null && sel.indice !== undefined" x-text="' · ' + sel.indice + '/100'"></span></p>

              <div class="mp-card mt-4 text-base leading-normal">
                <p x-text="sel.restriccion ? sel.restriccion.mensaje : t('mapa.sin_info')"></p>
                <p class="mt-2 text-sm" x-show="sel.restriccion && sel.restriccion.razon"><span class="font-medium"><?= t('mapa.porque') ?></span> <span x-text="sel.restriccion ? sel.restriccion.razon : ''"></span></p>
                <p class="mt-2 text-sm" x-show="sel.alerta_encharcamiento" x-text="sel.alerta_encharcamiento"></p>
              </div>
              <p class="mt-4 text-sm"><?= t('mapa.cultivo_actual') ?>: <strong class="font-medium" x-text="nombreCultivo(sel.cultivo_actual)"></strong> · <span x-text="sel.area_ha + ' ha'"></span></p>

              <!-- Probabilidad de inundación (7 días) y frecuencia histórica del radar -->
              <h3 class="mt-6 text-sm font-medium uppercase tracking-wide"><?= t('pi.titulo') ?></h3>
              <p class="mt-2 text-sm" x-show="probCargando && !selProb"><?= t('pi.cargando') ?></p>
              <template x-if="selProb">
                <div>
                <div class="mp-card mt-2 text-base leading-normal">
                  <div class="flex flex-wrap items-center gap-3">
                    <span class="m-pct m-pct-grande" :style="'background:' + tramo(selProb.pct)[1] + ';color:' + tramo(selProb.pct)[2]" x-text="selProb.pct + '%'"></span>
                    <span><span class="block font-medium" x-text="t('pi.prob_t')"></span><span class="block text-sm" x-text="selProb.banda_texto + ' · ' + selProb.confianza_texto"></span></span>
                  </div>
                  <p class="mt-3 text-sm" x-text="selProb.frecuencia.m ? t('pi.frec', {p: selProb.frecuencia.pct, k: selProb.frecuencia.k, m: selProb.frecuencia.m, d: selProb.frecuencia.desde}) : t('pi.sin_frec')"></p>
                  <template x-for="n in selProb.notas" :key="n"><p class="mt-1 text-sm font-medium" x-text="n"></p></template>
                  <details class="mt-2 text-sm">
                    <summary class="min-h-[44px] cursor-pointer py-2 font-medium"><?= t('pi.desglose') ?></summary>
                    <ul class="grid gap-2">
                      <template x-for="f in selProb.factores" :key="f.clave">
                        <li class="flex items-start justify-between gap-3 border-b border-azul-900/10 pb-1">
                          <span><span class="block" x-text="f.texto"></span><span class="block text-xs" x-text="f.fuente + (f.calibrado ? '' : ' · ' + t('pi.propuesta'))"></span></span>
                          <span class="flex-none font-medium" x-text="probFactor(f)"></span>
                        </li>
                      </template>
                    </ul>
                    <p class="mt-2" x-show="selProb.faltan.length" x-text="t('pi.faltan') + ': ' + selProb.faltan.join(', ')"></p>
                  </details>
                  <p class="mt-2 text-xs leading-snug" x-text="selProb.aviso"></p>
                </div>
                </div>
              </template>

              <a :href="fichaUrl(sel.id)" class="btn-pill btn-pill-claro mt-6 w-full"><?= t('mapa.ver_ficha') ?> <span aria-hidden="true">→</span></a>
              <div class="mt-3 flex flex-wrap gap-x-6">
                <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="abrirForm(sel)"><?= t('pp.editar') ?></button>
                <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="borrarParcela(sel)"><?= t('pp.borrar') ?></button>
              </div>
            </div>
          </template>

          <!-- Panel del cultivo (7B.2) -->
          <div x-show="cultivo && capa === 'cultivos'" x-cloak :class="sel ? 'mt-8 border-t border-arena/30 pt-6' : ''">
            <template x-if="cultivo">
              <div>
                <h2 class="flex items-center gap-3 font-display text-xl font-medium">
                  <span class="grid h-9 w-9 flex-none place-items-center rounded-full p-[6px] text-white" :style="'background:' + colorCultivo(cultivo)" x-html="icono('cultivo', cultivo)"></span>
                  <span x-text="t('mapa.cult_titulo', {c: nombreCultivo(cultivo)})"></span>
                </h2>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                  <div class="mp-card"><dt><?= t('mapa.cult_visibles') ?></dt><dd class="font-display text-2xl font-medium" x-text="infoCultivo.visibles.length"></dd></div>
                  <div class="mp-card"><dt><?= t('mapa.cult_en_restr') ?></dt><dd class="font-display text-2xl font-medium" x-text="infoCultivo.enRestr.length"></dd></div>
                </dl>
                <ul class="mt-3 grid gap-2" x-show="infoCultivo.enRestr.length">
                  <template x-for="p in infoCultivo.enRestr" :key="p.id">
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-arena/40 p-2 pl-3 text-sm">
                      <span x-text="nombreCorto(p) + ' · ' + t('mapa.rest_' + nivelRest(p))"></span>
                      <a class="enlace inline-flex min-h-[44px] items-center" :href="fichaUrl(p.id)"><?= t('mapa.ver_ficha') ?></a>
                    </li>
                  </template>
                </ul>
                <p class="mt-3 text-base" x-show="!infoCultivo.enRestr.length"><?= t('mapa.cult_ninguna') ?></p>

                <h3 class="mt-6 font-display text-base font-medium"><?= t('mapa.cult_sensibilidad') ?></h3>
                <div x-show="SENS[cultivo]" class="mt-2 grid gap-2 text-sm">
                  <p class="flex flex-wrap items-center gap-2"><span class="font-medium"><?= t('mapa.cult_encharca') ?></span>
                    <span class="m-barras" aria-hidden="true"><template x-for="i in 5"><i :class="i <= (SENS[cultivo] ? SENS[cultivo][0] : 0) ? 'on' : ''"></i></template></span>
                    <span x-text="SENS[cultivo] ? t('mapa.sens_' + SENS[cultivo][0]) : ''"></span></p>
                  <p class="flex flex-wrap items-center gap-2"><span class="font-medium"><?= t('mapa.cult_sequia') ?></span>
                    <span class="m-barras" aria-hidden="true"><template x-for="i in 5"><i :class="i <= (SENS[cultivo] ? SENS[cultivo][1] : 0) ? 'on' : ''"></i></template></span>
                    <span x-text="SENS[cultivo] ? t('mapa.sens_' + SENS[cultivo][1]) : ''"></span></p>
                  <p class="leading-normal"><?= t('mapa.cult_sens_fuente') ?></p>
                </div>
                <p class="mt-2 text-base" x-show="!SENS[cultivo]"><?= t('mapa.sin_info') ?></p>

                <h3 class="mt-6 font-display text-base font-medium"><?= t('mapa.cult_medidas') ?></h3>
                <ul class="mt-2 grid list-disc gap-2 pl-5 text-base leading-normal">
                  <template x-for="m in medidas(cultivo)" :key="m"><li x-text="m"></li></template>
                </ul>
                <p class="mt-2 text-sm"><?= t('mapa.cult_avalidar') ?></p>
                <a class="enlace mt-3 inline-flex min-h-[44px] items-center text-base" :href="cfg.calendario"><?= t('mapa.cult_calendario') ?></a>
              </div>
            </template>
          </div>
        </div>

        <!-- LEYENDA -->
        <div id="pan-leyenda" role="tabpanel" aria-labelledby="tab-leyenda" x-show="tab === 'leyenda'" x-cloak class="text-base"><?= $leyenda ?></div>

        <!-- LISTA (alternativa accesible al mapa) -->
        <div id="pan-lista" role="tabpanel" aria-labelledby="tab-lista" x-show="tab === 'lista'" x-cloak>
          <template x-if="locales.length">
            <div class="mb-6">
              <p class="text-sm font-medium"><?= t('pp.mis_pruebas') ?></p>
              <ul class="mt-2 grid gap-2">
                <template x-for="lp in locales" :key="lp.id">
                  <li class="mp-fila"><button type="button" class="mp-fila-b" @click="verLocal(lp.id)">
                    <span class="min-w-0 flex-1"><span class="block text-base leading-snug" x-text="lp.nombre"></span>
                    <span class="block text-sm opacity-90" x-text="t('pp.rotulo')"></span></span></button></li>
                </template>
              </ul>
            </div>
          </template>
          <p class="text-sm leading-normal"><?= t('mapa.lista_d') ?></p>
          <ul class="mt-3 grid gap-2">
            <template x-for="p in parcelasLista" :key="p.id">
              <li class="mp-fila" :data-sel="sel && sel.id === p.id ? 'true' : 'false'">
                <button type="button" class="mp-fila-b" @click="seleccionar(p.id, true)" :aria-current="sel && sel.id === p.id ? 'true' : null">
                  <span class="grid h-8 w-8 flex-none place-items-center rounded-full p-[6px] text-white" :style="'background:' + colorParcela(p)" x-html="icono(capaTipo(), claveCapa(p))"></span>
                  <span class="min-w-0 flex-1">
                    <span class="block text-base leading-snug" x-text="nombreCorto(p)"></span>
                    <span class="block text-sm opacity-90" x-text="etiquetaParcela(p)"></span>
                  </span>
                </button>
                <a class="mp-fila-a" :href="fichaUrl(p.id)"><?= t('mapa.ver_ficha') ?></a>
              </li>
            </template>
          </ul>
        </div>
      </div>
    </aside>
  </div>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
