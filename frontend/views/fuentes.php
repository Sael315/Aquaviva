<?php
/** Fuentes / Data sources: ?route=fuentes. Contenido en i18n (fuentes.es.json / fuentes.en.json, claves fte.*). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'fuentes';
$bodyClass = 'vista-app';
$titulo = t('fte.titulo_pagina');
$descripcion = t('fte.intro');

/** id => [grupo, tipo, ficha, doi, clave de frescura] */
$fuentes = [
    'dswx'    => ['nasa',  'observado',    'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1', '10.5067/OPDSWS1-L3V1', 'DSWX_S1'],
    'imerg'   => ['nasa',  'estimado',     'https://gpm.nasa.gov/data/imerg', null, 'IMERG'],
    'power'   => ['nasa',  'estimado',     'https://power.larc.nasa.gov/', null, 'POWER'],
    'smap'    => ['nasa',  'observado',    'https://nsidc.org/data/spl3smp_e/versions/6', null, 'SMAP'],
    'nasadem' => ['nasa',  'observado',    'https://lpdaac.usgs.gov/products/nasadem_hgtv001/', '10.5067/MEaSUREs/NASADEM/NASADEM_HGT.001', 'NASADEM'],
    'ndvi'    => ['nasa',  'observado',    'https://lpdaac.usgs.gov/products/hlsl30v002/', null, 'NDVI'],
    'gfs'     => ['noaa',  'pronosticado', 'https://open-meteo.com/en/docs/gfs-api', null, 'GFS'],
    'sensor'  => ['local', 'observado',    null, null, 'sensor'],
    'agri'    => ['local', 'calculado',    null, null, 'agri'],
];
$grupos = ['nasa', 'noaa', 'local'];
$tipoIcono = [
    'observado'    => '<circle cx="12" cy="12" r="3"/><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>',
    'estimado'     => '<path d="M4 18c3-8 5-8 8-4s5 2 8-8"/>',
    'pronosticado' => '<path d="M7 18a4 4 0 0 1 0-8 5 5 0 0 1 9.500-1A4.500 4.500 0 0 1 17 18H7Z"/>',
    'calculado'    => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6M9 12h.01M12 12h.01M15 12h.01M9 16h.01M12 16h.01M15 16h.01"/>',
];
$tipoClase = [
    'observado' => 'bg-azul-700 text-arena', 'estimado' => 'bg-oliva-700 text-arena',
    'pronosticado' => 'bg-azul-900 text-arena', 'calculado' => 'bg-tierra-700 text-arena',
];
function fte_tipo(string $tp, array $ic, array $cl): string
{
    return '<span class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full px-3 text-sm font-medium ' . $cl[$tp] . '">'
        . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ic[$tp] . '</svg>'
        . '<span>' . t('fte.tipo.' . $tp) . '</span></span>';
}

// Tamaños de celda (m) para la barra logarítmica. 30 m = ancho mínimo.
$celdas = [
    ['dswx', 30, true, 'sec_res.parcela'], ['nasadem', 30, true, ''], ['ndvi', 30, true, ''],
    ['gfs', 13000, false, ''], ['imerg', 10000, false, ''], ['smap', 9000, false, ''], ['power', 55000, false, ''],
];
$pct = static fn(int $m): float => round(10 + 90 * (log10($m) - log10(30)) / (log10(55000) - log10(30)), 1);
$usoCelda = [
    'dswx' => 'fte.sec_res.parcela', 'nasadem' => 'fte.sec_res.parcela', 'ndvi' => 'fte.sec_res.parcela',
    'gfs' => 'fte.sec_res.regional', 'imerg' => 'fte.sec_res.regional', 'smap' => 'fte.sec_res.regional', 'power' => 'fte.sec_res.regional',
];

$headExtra = '<style>.fte-dl dt{font-weight:500;font-size:.875rem;color:#6B4C37}.fte-dl dd{margin:2px 0 14px;line-height:1.6}.fte-dl dd:last-child{margin-bottom:0}'
    . '.fte-barra{height:14px;border-radius:7px}'
    . '.fte-ancla{scroll-margin-top:110px}'
    . 'body.vista-app main.contenedor{max-width:1200px;padding-bottom:96px}'
    . 'body.vista-app main.contenedor section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section){background:transparent;padding:0;border-radius:0;margin-top:64px}'
    . '@media(min-width:1024px){body.vista-app main.contenedor section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section){margin-top:96px}}'
    . '.fte-mas>summary{list-style:none;cursor:pointer;min-height:44px;display:inline-flex;align-items:center;gap:8px;font-weight:500;text-decoration:underline;text-underline-offset:4px}.fte-mas>summary::-webkit-details-marker{display:none}'
    . '.fte-mas>summary::after{content:"+";font-size:1.25rem;line-height:1}.fte-mas[open]>summary::after{content:"\2212"}</style>';

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pt-28 sm:pt-32" x-data="fuentesVista({raiz: '<?= e(url()) ?>', lang: '<?= e(av_lang()) ?>'})">

  <!-- Encabezado -->
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-12" aria-labelledby="fte-h1">
    <h1 id="fte-h1" class="max-w-3xl font-display text-[clamp(2.25rem,6vw,4rem)] font-light leading-[1.05]"><?= t('fte.h1') ?></h1>
    <p class="lectura mt-5 text-lg leading-relaxed"><?= t('fte.intro') ?></p>
    <p class="mt-6 flex max-w-2xl items-start gap-2 text-base">
      <svg class="mt-1 shrink-0" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/></svg>
      <span><?= t('fte.aviso_noaa') ?></span></p>
    <details class="fte-mas mt-6">
      <summary><?= t('fte.tipos_titulo') ?></summary>
      <ul class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <?php foreach (array_keys($tipoIcono) as $tp): ?>
          <li class="rounded-2xl bg-azul-700/60 p-6 ring-1 ring-arena/25">
            <?= fte_tipo($tp, $tipoIcono, $tipoClase) ?>
            <p class="mt-3 text-base leading-normal"><?= t('fte.tipo.' . $tp . '_t') ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    </details>
  </section>

  <!-- Fuentes por grupo -->
  <?php foreach ($grupos as $g): ?>
    <section aria-labelledby="g-<?= $g ?>">
      <h2 id="g-<?= $g ?>" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('fte.g.' . $g) ?></h2>
      <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <?php foreach ($fuentes as $id => [$grupo, $tipo, $ficha, $doi, $clave]): if ($grupo !== $g) { continue; } ?>
          <article id="<?= $id ?>" class="fte-ancla tarjeta flex min-w-0 flex-col [overflow-wrap:anywhere] bg-arena-50 p-6 ring-1 ring-azul-900/10">
            <div class="flex flex-wrap items-center gap-2"><?= fte_tipo($tipo, $tipoIcono, $tipoClase) ?></div>
            <h3 class="mt-3 font-display text-xl font-medium leading-snug"><?= t('fte.' . $id . '.n') ?></h3>
            <p class="mt-3 text-base leading-normal"><?= t('fte.' . $id . '.que') ?></p>
            <p class="mt-4 rounded-2xl bg-arena px-4 py-3 text-sm" role="status">
              <span class="font-medium"><?= t('fte.l.ultimo') ?>:</span>
              <span x-text="ultimo('<?= e($clave) ?>')"><?= t('fte.ult.cargando') ?></span>
            </p>
            <div class="mt-auto pt-4">
              <details class="fte-mas">
                <summary><?= t('fte.ver_mas') ?></summary>
                <dl class="fte-dl mt-3">
                  <dt><?= t('fte.l.org') ?></dt><dd><?= t('fte.' . $id . '.org') ?></dd>
                  <dt><?= t('fte.l.res') ?></dt><dd><?= t('fte.' . $id . '.res') ?></dd>
                  <dt><?= t('fte.l.frec') ?></dt><dd><?= t('fte.' . $id . '.frec') ?></dd>
                  <dt><?= t('fte.l.uso') ?></dt><dd><?= t('fte.' . $id . '.uso') ?></dd>
                  <dt><?= t('fte.l.lim') ?></dt><dd><?= t('fte.' . $id . '.lim') ?></dd>
                </dl>
                <?php if ($doi): ?><p class="text-sm"><a class="enlace inline-flex min-h-[32px] items-center" href="https://doi.org/<?= e($doi) ?>" target="_blank" rel="noopener noreferrer"><?= t('fte.l.doi') ?>: <?= e($doi) ?></a></p><?php endif; ?>
                <p class="mt-3 text-sm leading-relaxed"><span class="font-medium"><?= t('fte.l.cita') ?>:</span> <?= t('fte.' . $id . '.cita') ?></p>
              </details>
              <?php if ($ficha): ?><p class="mt-1 text-base"><a class="enlace inline-flex min-h-[44px] items-center" href="<?= e($ficha) ?>" target="_blank" rel="noopener noreferrer"><?= t('fte.l.ficha') ?>&nbsp;<span aria-hidden="true">↗</span></a></p><?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <!-- Satélite vs tierra -->
  <section aria-labelledby="s-tierra">
    <h2 id="s-tierra" class="max-w-3xl font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light leading-tight"><?= t('fte.sec_tierra.t') ?></h2>
    <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_1.1fr]">
      <div class="lectura space-y-4 text-lg leading-relaxed">
        <p><?= t('fte.sec_tierra.a') ?></p>
        <details class="fte-mas">
          <summary><?= t('fte.ver_mas') ?></summary>
          <div class="mt-2 space-y-4 text-base">
            <p><?= t('fte.sec_tierra.b') ?></p>
            <p class="font-medium"><?= t('fte.sec_tierra.c') ?></p>
          </div>
        </details>
      </div>
      <div class="tarjeta overflow-hidden bg-arena-50 ring-1 ring-azul-900/10">
        <table class="w-full text-left text-base">
          <thead><tr class="bg-azul-700 text-arena">
            <th scope="col" class="p-3 font-medium"><span class="sr-only"><?= t('fte.l.nivel_estado') ?></span></th>
            <th scope="col" class="p-3 font-medium"><?= t('fte.col_sat') ?></th>
            <th scope="col" class="p-3 font-medium"><?= t('fte.col_tierra') ?></th></tr></thead>
          <tbody>
            <?php foreach (['cobertura', 'tiempo', 'precision', 'dice'] as $f): ?>
              <tr class="border-t border-azul-900/15 align-top">
                <th scope="row" class="p-3 font-medium"><?= t('fte.f.' . $f) ?></th>
                <td class="p-3"><?= t('fte.f.' . $f . '_s') ?></td>
                <td class="p-3"><?= t('fte.f.' . $f . '_t') ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- Resoluciones -->
  <section aria-labelledby="s-res">
    <h2 id="s-res" class="max-w-3xl font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light leading-tight"><?= t('fte.sec_res.t') ?></h2>
    <p class="lectura mt-4 text-lg leading-relaxed"><?= t('fte.sec_res.a') ?></p>
    <details class="fte-mas mt-2">
      <summary><?= t('fte.ver_mas') ?></summary>
      <ul class="lectura mt-2 list-disc space-y-2 pl-5 leading-relaxed">
        <li><?= t('fte.sec_res.b1') ?></li><li><?= t('fte.sec_res.b2') ?></li>
      </ul>
    </details>
    <div class="tarjeta mt-8 bg-arena-50 p-6 ring-1 ring-azul-900/10">
      <ul class="grid gap-4">
        <?php foreach ($celdas as [$id, $m, $porParcela]): ?>
          <li class="grid items-center gap-x-4 gap-y-1 sm:grid-cols-[11rem_1fr_9rem]">
            <span class="font-medium"><?= t('fte.nom.' . $id) ?></span>
            <span class="flex items-center gap-3" aria-hidden="true">
              <span class="fte-barra <?= $porParcela ? 'bg-azul-700' : 'bg-tierra' ?>" style="width:<?= $pct($m) ?>%"></span>
              <span class="whitespace-nowrap text-sm"><?= t('fte.celda.' . $id) ?></span>
            </span>
            <span class="sr-only"><?= t('fte.sec_res.col_celda') ?>: <?= t('fte.celda.' . $id) ?></span>
            <span class="inline-flex items-center gap-1.5 text-sm">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $porParcela ? '<rect x="4" y="4" width="16" height="16" rx="2"/>' : '<rect x="3" y="3" width="18" height="18" rx="2" stroke-dasharray="3 3"/>' ?></svg>
              <?= t($usoCelda[$id]) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="mt-6 text-sm"><?= t('fte.sec_res.escala') ?></p>
    </div>
  </section>

  <!-- Incertidumbre y límites -->
  <div class="mt-16 grid gap-6 lg:mt-24 lg:grid-cols-2">
    <section class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10" aria-labelledby="s-inc">
      <h2 id="s-inc" class="font-display text-2xl font-light leading-tight"><?= t('fte.sec_inc.t') ?></h2>
      <ul class="mt-4 list-disc space-y-3 pl-5 leading-relaxed">
        <?php foreach (['i1', 'i2'] as $k): ?><li><?= t('fte.sec_inc.' . $k) ?></li><?php endforeach; ?>
      </ul>
      <details class="fte-mas mt-2">
        <summary><?= t('fte.ver_mas') ?></summary>
        <ul class="mt-2 list-disc space-y-3 pl-5 leading-relaxed">
          <?php foreach (['i3', 'i4', 'i5'] as $k): ?><li><?= t('fte.sec_inc.' . $k) ?></li><?php endforeach; ?>
        </ul>
      </details>
    </section>
    <section class="on-dark tarjeta bg-azul-900 p-6 text-arena" aria-labelledby="s-no">
      <h2 id="s-no" class="font-display text-2xl font-light leading-tight"><?= t('fte.sec_no.t') ?></h2>
      <ul class="mt-4 space-y-3 leading-relaxed">
        <?php foreach (['n1', 'n2', 'n3', 'n4'] as $j => $k): if ($j === 2): ?>
      </ul>
      <details class="fte-mas mt-2">
        <summary><?= t('fte.ver_mas') ?></summary>
        <ul class="mt-2 space-y-3 leading-relaxed">
        <?php endif; ?>
          <li class="flex items-start gap-3">
            <svg class="mt-1 shrink-0" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 8l8 8"/></svg>
            <span><?= t('fte.sec_no.' . $k) ?></span></li>
        <?php endforeach; ?>
        </ul>
        <p class="mt-4 leading-relaxed"><?= t('fte.sec_no.cierre') ?></p>
      </details>
    </section>
  </div>

  <!-- IA -->
  <!-- Probabilidad de inundación: método, pesos y qué está calibrado (lee reglas.php y probabilidad_calibracion.json) -->
  <?php
  require_once AV_RAIZ . '/backend/services/RotacionService.php';
  $PP = RotacionService::config('reglas')['probabilidad'];
  $calF = AV_RAIZ . '/backend/config/probabilidad_calibracion.json';
  $CAL = is_file($calF) ? json_decode((string)file_get_contents($calF), true) : null;
  $filasP = [
      ['base', 'DSWx-S1', '—', true],
      ['pronostico', 'NOAA GFS / GEFS', $PP['coef']['gefs_miembros'] . ' · ' . $PP['coef']['gfs_lluvia'] . ' (' . implode(' / ', $PP['topes']['pronostico']) . ')', false],
      ['lluvia_suelo', 'IMERG · POWER / SMAP', $PP['coef']['lluvia_anomalia'] . ' · ' . $PP['coef']['suelo'] . ' (' . implode(' / ', $PP['topes']['lluvia_suelo']) . ')', 'probado'],
      ['sensor', 'AR-001', $PP['coef']['sensor'] . ' (' . implode(' / ', $PP['topes']['sensor_real']) . ')', false],
      ['reportes', 'Reportes', $PP['coef']['reporte'] . ' (0 / ' . $PP['topes']['reportes'][1] . ')', false],
      ['zona_baja', 'NASADEM', '—', 'incluido'],
  ];
  ?>
  <section aria-labelledby="s-prob" id="probabilidad">
    <h2 id="s-prob" class="font-display text-3xl font-light"><?= t('fpi.h') ?></h2>
    <p class="mt-3 max-w-[65ch] text-base leading-normal"><?= t('fpi.evento') ?></p>
    <ol class="mt-4 grid max-w-[70ch] list-decimal gap-2 pl-5 text-base leading-normal">
      <li><?= t('fpi.paso1') ?></li><li><?= t('fpi.paso2') ?></li><li><?= t('fpi.paso3') ?></li><li><?= t('fpi.paso4') ?></li>
    </ol>
    <div class="mt-6 overflow-x-auto">
      <table class="w-full min-w-[560px] text-left text-sm">
        <thead><tr class="border-b border-arena/30"><th class="py-2 pr-3 font-medium"><?= t('fpi.t_factor') ?></th><th class="py-2 pr-3 font-medium"><?= t('fpi.t_fuente') ?></th>
          <th class="py-2 pr-3 font-medium"><?= t('fpi.t_peso') ?></th><th class="py-2 font-medium"><?= t('fpi.t_cal') ?></th></tr></thead>
        <tbody>
          <?php foreach ($filasP as [$k, $f, $w, $c]): ?>
            <tr class="border-b border-arena/15"><td class="py-2 pr-3"><?= t('fpi.f_' . $k) ?></td><td class="py-2 pr-3"><?= e($f) ?></td><td class="py-2 pr-3"><?= e((string)$w) ?></td>
              <td class="py-2"><?= $c === true ? t('fpi.c_medido') : ($c === 'probado' ? t('fpi.c_probado') : ($c === 'incluido' ? t('fpi.c_incluido') : t('fpi.c_propuesta'))) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($CAL): ?>
      <p class="mt-4 max-w-[70ch] text-sm leading-normal"><?= t('fpi.cal', ['n' => $CAL['n'] ?? '—', 'e' => $CAL['eventos'] ?? '—', 'np' => $CAL['n_prueba'] ?? '—',
          'a' => $CAL['periodo_ajuste'][0] ?? '', 'b' => $CAL['periodo_prueba'][1] ?? '', 'lb' => $CAL['logloss_prueba']['solo_base'] ?? '—',
          'lm' => $CAL['logloss_prueba']['modelo'] ?? '—', 'lp' => $CAL['logloss_prueba']['propuesta'] ?? '—']) ?></p>
    <?php endif; ?>
    <p class="mt-3 max-w-[70ch] text-sm leading-normal"><?= t('fpi.limites') ?></p>
    <p class="mt-3 max-w-[70ch] text-sm font-medium leading-normal"><?= t('pi.ley_nota') ?></p>
  </section>

  <section aria-labelledby="s-ia">
    <h2 id="s-ia" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('fte.sec_ia.t') ?></h2>
    <div class="lectura mt-4 space-y-4 text-lg leading-relaxed">
      <p><?= t('fte.sec_ia.a') ?> <span class="ia-etiqueta"><?= t('fte.sec_ia.etq') ?></span></p>
      <details class="fte-mas">
        <summary><?= t('fte.ver_mas') ?></summary>
        <div class="mt-2 space-y-4 text-base"><p><?= t('fte.sec_ia.b') ?></p><p><?= t('fte.sec_ia.c') ?></p></div>
      </details>
    </div>
  </section>

  <!-- Próxima versión -->
  <section class="prox" aria-labelledby="s-prox">
    <span class="prox-et"><?= t('fte.sec_prox.t') ?></span>
    <h2 id="s-prox" class="sr-only"><?= t('fte.sec_prox.t') ?></h2>
    <ul class="grid gap-6 leading-relaxed md:grid-cols-2">
      <?php foreach (['p2', 'p3', 'p4'] as $k): ?><li class="rounded-2xl bg-arena-50 p-6 ring-1 ring-azul-900/10"><?= t('fte.sec_prox.' . $k) ?></li><?php endforeach; ?>
    </ul>
  </section>

  <!-- Atribuciones -->
  <section aria-labelledby="s-atr">
    <h2 id="s-atr" class="font-display text-xl font-medium"><?= t('fte.sec_atr.t') ?></h2>
    <ul class="lectura mt-3 list-disc space-y-2 pl-5 text-base leading-relaxed">
      <li><a class="enlace" href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer"><?= t('fte.sec_atr.a') ?></a></li>
      <?php foreach (['b', 'c', 'd'] as $k): ?><li><?= t('fte.sec_atr.' . $k) ?></li><?php endforeach; ?>
    </ul>
  </section>
</main>

<script>
document.addEventListener('alpine:init', function () {
  Alpine.data('fuentesVista', function (cfg) {
    return {
      est: 'cargando', nasa: {}, pron: {},
      init: function () {
        var self = this;
        fetch(cfg.raiz + '?route=api/parcelas&lang=' + cfg.lang, { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok || !j.frescura) throw new Error('api');
            (j.frescura.nasa || []).forEach(function (x) { self.nasa[x.producto] = x; });
            (j.frescura.pronostico || []).forEach(function (x) { self.pron[x.modelo] = x; });
            self.est = 'ok';
          })
          .catch(function () { self.est = 'error'; });
      },
      fecha: function (s) {
        if (!s) return '';
        var d = new Date(String(s).replace(' ', 'T').replace(/\+00$/, '+00:00'));
        if (isNaN(d)) return String(s);
        return d.toLocaleDateString(cfg.lang === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
      },
      ultimo: function (c) {
        if (c === 'SMAP' && !this.nasa.SMAP) return window.t('fte.ult.smap');
        if (c === 'sensor') return window.t('fte.ult.sensor');
        if (c === 'agri') return window.t('fte.ult.agricultor');
        if (this.est === 'cargando') return window.t('fte.ult.cargando');
        if (this.est === 'error') return window.t('fte.ult.sin');
        if (c === 'GFS') {
          var g = this.pron.GFS || this.pron.GEFS;
          if (!g) return window.t('fte.ult.sin');
          return window.t('fte.l.obtenido') + ' ' + this.fecha(g.obtenido_en) + ', ' + window.t('fte.ult.hasta') + ' ' + this.fecha(g.hasta);
        }
        var x = this.nasa[c];
        if (!x) return c === 'IMERG' ? window.t('fte.ult.imerg') : window.t('fte.ult.sin');
        if (c === 'NASADEM') return window.t('fte.ult.estatico') + ' (' + window.t('fte.l.obtenido') + ' ' + this.fecha(x.obtenido_en) + ')';
        return window.t('fte.ult.ref') + ' ' + this.fecha(x.ultimo_dato) + ' (' + window.t('fte.l.obtenido') + ' ' + this.fecha(x.obtenido_en) + ')';
      }
    };
  });
});
</script>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
