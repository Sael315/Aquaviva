<?php
/** Cómo decide AquaViva: ?route=rotacion. Datos de api/reglas y api/parcelas (rotacion.js); textos en rotacion.es.json / rotacion.en.json (claves rot.*). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'rotacion';
$titulo = t('rot.titulo_pagina');
$descripcion = t('rot.intro');
$bodyClass = 'vista-app';
$headExtra = '<script defer src="' . e(asset('js/gestion.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/rotacion.js')) . '"></script>';

$recorrido = [
    ['[data-recorrido="1"]', 'rot.rec.1.t', 'rot.rec.1.x'],
    ['[data-recorrido="2"]', 'rot.rec.2.t', 'rot.rec.2.x'],
    ['[data-recorrido="3"]', 'rot.rec.3.t', 'rot.rec.3.x'],
    ['[data-recorrido="4"]', 'rot.rec.4.t', 'rot.rec.4.x'],
];

/** Icono «i» con explicación del glosario (gl.*). */
function rot_info(string $k): string
{
    return '<span class="relative inline-block align-middle" x-data="{o:false}" @keydown.escape="o=false" @click.outside="o=false">'
        . '<button type="button" class="info-btn" @click="o=!o" :aria-expanded="o" aria-label="' . e(t('gl.abrir')) . ': ' . e(t('gl.' . $k)) . '">'
        . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg></button>'
        . '<span x-show="o" x-cloak role="note" class="info-pop"><strong class="font-medium">' . e(t('gl.' . $k)) . '.</strong> ' . e(t('gl.' . $k . '_t')) . '</span></span>';
}

$aviso = '<svg class="mt-0.5 shrink-0" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/></svg>';
$grupos = [
    ['fija', 'M12 21v-9M12 12c0-4 3-6.500 7.500-6.500 0 4.500-3 6.500-7.500 6.500ZM12 15.500c0-3-2-5-6-5 0 3 2 5 6 5Z'],
    ['cobertura', 'M3 17h18M6 17c0-4 2-6 6-6s6 2 6 6M12 11V6'],
    ['profunda', 'M12 3v18M12 9l-4 4M12 13l4 4M12 17l-3 3'],
    ['sequia', 'M12 3v3M5.600 5.600l2.100 2.100M3 12h3M12 21a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z'],
];
$criterios = ['agua', 'nitrogeno', 'materia_organica', 'erosion', 'plagas', 'ingreso', 'forraje', 'encaje_hidrico'];

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<style>
  /* Respaldo local de .pill-toggle (mismos colores de docs/DISENO.md) y ritmo de 8 px entre bloques. */
  .rot-pt { display:inline-flex; align-items:center; gap:.5rem; min-height:44px; padding:0 18px; border-radius:999px; border:2px solid #ECE2CC;
    color:#ECE2CC; background:transparent; font-weight:500; font-size:1rem; }
  .rot-pt:hover { background:rgba(236,226,204,.12); }
  .rot-pt[aria-pressed="true"] { background:#ECE2CC; color:#113348; }
  .rot-pt:focus-visible { outline:2px solid #A9B67F; outline-offset:3px; }
  .rot-pt-claro { border-color:#113348; color:#113348; }
  .rot-pt-claro:hover { background:rgba(17,51,72,.08); }
  .rot-pt-claro[aria-pressed="true"] { background:#113348; color:#ECE2CC; }
  body.vista-app main section.rot-sec { margin-top:64px !important; padding:24px !important; }
  @media (min-width:640px) { body.vista-app main section.rot-sec { padding:40px !important; margin-top:80px !important; } }
  .cul-rot { display:inline-block; padding:1px 10px; border-radius:999px; border:1.5px solid #113348; font-size:.8125rem; font-weight:600; }
  .cul-rot-sin { border-style:dashed; color:#6B4C37; border-color:#6B4C37; }
  details.rot-mas > summary { cursor:pointer; list-style:none; display:flex; align-items:center; gap:.5rem; min-height:44px; font-weight:500; }
  details.rot-mas > summary::-webkit-details-marker { display:none; }
  details.rot-mas[open] .rot-chev { transform:rotate(180deg); }
  .rot-chev { transition: transform .15s; }
</style>
<main id="contenido" class="mx-auto w-full max-w-[1200px] px-4 pb-24 pt-28 sm:px-6 sm:pt-32"
      x-data="rotacionVista({lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>'})">

  <!-- Encabezado: la pregunta y el camino de tres pasos -->
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="rot-h1" data-recorrido="1">
    <h1 id="rot-h1" class="max-w-3xl font-display text-[clamp(2.25rem,6vw,3.75rem)] font-light leading-[1.1] texto-balance"><?= t('rot.h1') ?></h1>
    <p class="mt-4 max-w-[65ch] text-lg leading-normal"><?= t('rot.intro') ?></p>
    <ol class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center" role="list">
      <?php foreach ([['rot-p1', 'agua'], ['rot-p2', 'reglas'], ['rot-p3', 'estr']] as $n => [$id, $k]): ?>
        <li class="flex items-center gap-3">
          <a href="#<?= $id ?>" class="rot-pt"><span class="grid h-6 w-6 place-items-center rounded-full bg-arena text-sm font-semibold text-azul-900" aria-hidden="true"><?= $n + 1 ?></span><?= t('rot.paso.' . $k) ?></a>
          <?php if ($n < 2): ?><svg class="hidden shrink-0 text-arena sm:block" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
    <p class="mt-6 flex max-w-[65ch] items-start gap-2 text-base leading-normal"><span class="mt-0.5 text-arena"><?= $aviso ?></span>
      <span><strong class="font-medium"><?= t('rot.validar_t') ?></strong> <?= t('rot.validar') ?></span></p>
  </section>

  <div x-show="cargando" class="tarjeta mt-8 bg-arena-50 p-8 text-center" role="status"><p class="font-display text-xl"><?= t('rot.cargando') ?></p></div>

  <div x-show="error && !r" x-cloak class="tarjeta mt-8 border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <div class="flex items-start gap-3"><span class="text-tierra-700"><?= $aviso ?></span>
      <div><h2 class="font-display text-2xl font-medium"><?= t('rot.sin_info') ?></h2>
        <p class="mt-2 max-w-[65ch] text-base leading-normal"><?= t('rot.error_api') ?></p>
        <button type="button" class="btn-pill mt-4" @click="cargar()"><?= t('rot.reintentar') ?></button></div></div>
  </div>

  <template x-if="r">
  <div>
    <!-- PASO 1: agua -->
    <section class="rot-sec" aria-labelledby="rot-p1" data-recorrido="2">
      <h2 id="rot-p1" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p1.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.p1.frase') ?></p>

      <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.pesos') ?></h3>
          <ul class="mt-5 space-y-4" role="list">
            <template x-for="k in ordenPesos" :key="k">
              <li>
                <div class="flex items-baseline justify-between gap-3">
                  <span class="text-base font-medium" x-text="window.t('rot.ind.' + k)"></span>
                  <span class="font-display text-lg font-medium" x-text="pesoPct(k) + ' %'"></span>
                </div>
                <div class="mt-1 h-3 rounded-full bg-azul-900/10" role="img" :aria-label="window.t('rot.ind.' + k) + ': ' + pesoPct(k) + ' %'">
                  <div class="h-3 rounded-full bg-azul-700" :style="'width:' + pesoAncho(k) + '%'"></div>
                </div>
                <p class="mt-1 text-sm leading-normal" x-text="window.t('rot.fte.' + k)"></p>
              </li>
            </template>
          </ul>
        </div>

        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.umbrales') ?></h3>
          <div class="mt-5 flex h-12 overflow-hidden rounded-2xl" role="img" :aria-label="window.t('rot.p1.umbrales')">
            <template x-for="s in tramos()" :key="s.k">
              <div class="flex items-center justify-center text-arena" :class="s.cls" :style="s.estilo + 'width:' + s.ancho + '%'">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="s.icono"></svg>
              </div>
            </template>
          </div>
          <ul class="mt-5 space-y-3" role="list">
            <template x-for="s in tramos()" :key="s.k">
              <li class="flex items-start gap-3 text-base leading-normal">
                <span class="mt-1 inline-block h-4 w-4 shrink-0 rounded" :class="s.cls" :style="s.estilo" aria-hidden="true"></span>
                <span><strong class="font-medium" x-text="window.t('rot.est.' + s.k)"></strong>: <span x-text="s.desde + '–' + s.hasta"></span> <span class="text-sm">(<span x-text="window.t('rot.est.' + s.k + '_t')"></span>)</span></span>
              </li>
            </template>
          </ul>
        </div>
      </div>

      <details class="rot-mas mt-6">
        <summary><svg class="rot-chev" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg><?= t('rot.mas') ?>: <?= t('rot.p1.mas') ?></summary>
        <div class="mt-4 grid gap-6 md:grid-cols-3">
          <div class="tarjeta bg-arena-50 p-6">
            <h3 class="font-display text-lg font-medium"><?= t('rot.p1.conf') ?></h3>
            <p class="mt-2 text-base leading-normal"><?= t('rot.p1.cobertura') ?> <strong class="font-medium" x-text="pct(r.cobertura_minima) + ' %'"></strong> <?= t('rot.p1.cobertura_t') ?></p>
            <p class="mt-3 text-base leading-normal"><strong class="font-medium"><?= t('rot.conf.alta') ?>:</strong> <span x-text="'≥ ' + pct(r.confianza.alta_cobertura) + ' %'"></span> <?= t('rot.p1.y_datos') ?> <span x-text="r.confianza.frescura_dias"></span> <?= t('rot.p1.dias') ?>
              <strong class="font-medium"><?= t('rot.conf.media') ?>:</strong> <span x-text="'≥ ' + pct(r.confianza.media_cobertura) + ' %'"></span>.</p>
            <p class="mt-3 text-base leading-normal"><?= t('rot.p1.insuf') ?></p>
          </div>
          <div class="tarjeta bg-arena-50 p-6">
            <h3 class="font-display text-lg font-medium"><?= t('rot.p1.arroz') ?> <?= rot_info('sar') ?></h3>
            <p class="mt-2 text-base leading-normal"><?= t('rot.p1.arroz_t') ?></p>
            <p class="mt-3 text-base leading-normal"><?= t('rot.p1.arroz_salvo') ?></p>
          </div>
          <div class="tarjeta bg-arena-50 p-6">
            <h3 class="font-display text-lg font-medium"><?= t('rot.p1.sensor') ?></h3>
            <p class="mt-2 text-base leading-normal"><?= t('rot.p1.sensor_t') ?></p>
            <p class="mt-3 text-sm leading-normal"><?= t('rot.p1.suma') ?> <span x-text="sumaPesos() + ' %'"></span>. <?= t('rot.p1.calibrar') ?></p>
          </div>
        </div>
      </details>
    </section>

    <!-- PASO 2: reglas -->
    <section class="rot-sec" aria-labelledby="rot-p2" data-recorrido="3">
      <h2 id="rot-p2" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p2.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.p2.frase') ?></p>

      <div class="tarjeta mt-8 hidden bg-arena-50 p-2 md:block">
        <table class="w-full border-collapse text-left text-base leading-normal">
          <caption class="sr-only"><?= t('rot.p2.h') ?></caption>
          <thead><tr class="border-b border-azul-900/20">
            <th scope="col" class="px-4 py-3 text-sm font-medium"><?= t('rot.p2.cond') ?></th>
            <th scope="col" class="px-4 py-3 text-sm font-medium"><?= t('rot.p2.sug') ?></th>
            <th scope="col" class="px-4 py-3 text-sm font-medium"><?= t('rot.p2.porque') ?></th>
          </tr></thead>
          <tbody>
            <template x-for="x in r.reglas_rotacion" :key="x.id">
              <tr class="border-b border-azul-900/10 align-top last:border-0">
                <td class="px-4 py-3" x-text="x.condicion"></td>
                <td class="px-4 py-3 font-medium" x-text="sugerencia(x)"></td>
                <td class="px-4 py-3" x-text="x.porque"></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <ul class="mt-8 space-y-4 md:hidden" role="list">
        <template x-for="x in r.reglas_rotacion" :key="x.id">
          <li class="tarjeta bg-arena-50 p-6">
            <p class="text-base leading-normal" x-text="x.condicion"></p>
            <p class="mt-3 text-base font-medium leading-normal" x-text="'→ ' + sugerencia(x)"></p>
            <p class="mt-2 text-base leading-normal" x-text="x.porque"></p>
          </li>
        </template>
      </ul>
      <p class="mt-4 text-sm leading-normal" x-show="hayCondicional()"><?= t('rot.p2.nota_cond') ?></p>

      <details class="rot-mas mt-6">
        <summary><svg class="rot-chev" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg><?= t('rot.mas') ?>: <?= t('rot.p2.fuente') ?></summary>
        <div class="tarjeta mt-4 bg-arena-50 p-6">
          <ul class="space-y-2" role="list">
            <template x-for="f in fuentesReglas()" :key="f">
              <li class="flex flex-wrap items-center gap-2 text-base leading-normal"><span x-text="f"></span>
                <span class="inline-flex min-h-[28px] items-center rounded-full bg-tierra-700 px-3 text-sm text-arena"><?= t('rot.a_validar') ?></span></li>
            </template>
          </ul>
          <p class="mt-3 text-base leading-normal" x-text="r.aviso"></p>
        </div>
      </details>
    </section>

    <!-- PASO 3: estrategias -->
    <section class="rot-sec" aria-labelledby="rot-p3">
      <h2 id="rot-p3" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p3.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.p3.frase') ?></p>

      <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p3.criterios') ?> <?= rot_info('nitrogeno') ?></h3>
          <p class="mt-1 text-sm leading-normal"><?= t('rot.p3.escala') ?></p>
          <ul class="mt-4 flex flex-wrap gap-2" role="list">
            <?php foreach ($criterios as $c): ?>
              <li class="inline-flex min-h-[36px] items-center rounded-full border-2 border-azul-900 px-4 text-base"><?= t('rot.crit.' . $c) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p3.puntaje') ?></h3>
          <ul class="mt-5 space-y-4" role="list">
            <template x-for="k in ['hidrico','rotacion','prioridades','restricciones']" :key="k">
              <li>
                <div class="flex items-baseline justify-between gap-3">
                  <span class="text-base font-medium" x-text="window.t('rot.pun.' + k)"></span>
                  <span class="font-display text-lg font-medium" x-text="pct(r.puntaje_candidato[k]) + ' %'"></span>
                </div>
                <div class="mt-1 h-3 rounded-full bg-azul-900/10" role="img" :aria-label="window.t('rot.pun.' + k) + ': ' + pct(r.puntaje_candidato[k]) + ' %'">
                  <div class="h-3 rounded-full bg-azul-700" :style="'width:' + (r.puntaje_candidato[k] / 0.4 * 100) + '%'"></div>
                </div>
              </li>
            </template>
          </ul>
        </div>
      </div>

      <details class="rot-mas mt-6">
        <summary><svg class="rot-chev" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg><?= t('rot.mas') ?>: <?= t('rot.p3.mas') ?></summary>
        <div class="tarjeta mt-4 bg-arena-50 p-6">
          <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2">
            <?php foreach ($criterios as $c): ?>
              <div><dt class="text-base font-medium"><?= t('rot.crit.' . $c) ?></dt><dd class="text-base leading-normal"><?= t('rot.crit.' . $c . '_t') ?></dd></div>
            <?php endforeach; ?>
          </dl>
          <p class="mt-4 text-sm leading-normal"><?= t('rot.p3.plagas') ?> <?= t('rot.p3.ver_ficha') ?></p>
        </div>
      </details>
    </section>

    <!-- Salud del suelo -->
    <section class="rot-sec" aria-labelledby="rot-suelo">
      <h2 id="rot-suelo" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.suelo.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.suelo.frase') ?></p>
      <div class="mt-8 grid gap-6 md:grid-cols-2">
        <?php foreach ($grupos as [$g, $path]): ?>
          <details class="rot-mas tarjeta bg-arena-50 px-6 py-2">
            <summary class="!min-h-[56px] font-display text-lg">
              <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-tierra-700 text-arena" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $path ?>"/></svg></span>
              <span class="flex-1"><?= t('rot.suelo.' . $g) ?></span>
              <svg class="rot-chev shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </summary>
            <div class="pb-4">
              <p class="max-w-[65ch] text-base leading-normal"><?= t('rot.suelo.' . $g . '_t') ?></p>
              <ul class="mt-3 flex flex-wrap gap-2" role="list">
                <template x-for="c in grupo('<?= $g ?>')" :key="c.slug">
                  <li class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full border border-azul-900/40 px-3 text-sm"><span class="font-medium" x-text="c.nombre"></span><span x-text="'· ' + c.dato"></span></li>
                </template>
              </ul>
              <p class="mt-2 text-sm" x-show="grupo('<?= $g ?>').length === 0"><?= t('rot.suelo.ninguno') ?></p>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
      <p class="mt-4 max-w-[65ch] text-sm leading-normal"><?= t('rot.suelo.fuente') ?></p>
    </section>

    <!-- Cultivos: tabla de base + los agregados por el equipo (entran en el motor sin tocar código) -->
    <section class="rot-sec" aria-labelledby="rot-cult" id="cultivos" x-data="avCultivos()">
      <h2 id="rot-cult" class="font-display text-3xl font-light sm:text-4xl"><?= t('cul.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('cul.frase') ?></p>
      <p class="mt-4 rounded-2xl bg-oliva-700 px-4 py-3 text-sm text-arena" x-show="cfOk" x-text="cfOk" role="status"></p>
      <p class="mt-4 rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="cfError && !cf" x-text="cfError" role="alert"></p>

      <details class="rot-mas mt-6">
      <summary class="font-display text-lg" x-text="t('cul.ver_tabla', {n: lista().length})"></summary>
      <ul class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-3" role="list">
        <template x-for="c in lista()" :key="c.slug">
          <li class="tarjeta flex flex-col bg-arena-50 p-6">
            <div class="flex flex-wrap items-center gap-2">
              <p class="font-display text-xl font-medium" x-text="c.nombre"></p>
              <span class="cul-rot" x-show="c.personalizado"><?= t('cul.del_equipo') ?></span>
              <span class="cul-rot cul-rot-sin" x-show="sinFuente(c)"><?= t('cul.sin_fuente') ?></span>
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
              <dt><?= t('cul.agua') ?></dt><dd class="font-medium" x-text="c.agua_necesaria + '/5'"></dd>
              <dt><?= t('cul.encharcamiento') ?></dt><dd class="font-medium" x-text="c.tolera_encharcamiento + '/5'"></dd>
              <dt><?= t('cul.sequia') ?></dt><dd class="font-medium" x-text="c.tolera_sequia + '/5'"></dd>
              <dt><?= t('cul.fija_n') ?></dt><dd class="font-medium" x-text="c.fija_nitrogeno ? t('pp.si') : t('pp.no')"></dd>
              <dt><?= t('cul.raiz') ?></dt><dd class="font-medium" x-text="t('cul.raiz_' + c.raiz)"></dd>
              <dt><?= t('cul.ciclo') ?></dt><dd class="font-medium" x-text="c.ciclo_dias + ' ' + t('cul.dias')"></dd>
            </dl>
            <p class="mt-3 text-sm leading-snug" x-text="c.fuente ? t('cul.fuente') + ': ' + c.fuente : t('cul.sin_fuente_t')"></p>
            <p class="mt-1 text-sm" x-show="c.personalizado && (c.sin_fuente || []).length" x-text="t('cul.campos_sin_fuente', {c: (c.sin_fuente || []).map(function (k) { return t('cul.k.' + k); }).join(', ')})"></p>
            <p class="mt-1 text-sm" x-show="c.personalizado && (c.por_defecto || []).length" x-text="t('cul.por_defecto', {c: (c.por_defecto || []).map(function (k) { return t('cul.k.' + k); }).join(', ')})"></p>
            <div class="mt-auto flex flex-wrap gap-x-6 pt-3" x-show="c.personalizado && avGestion.equipo()">
              <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="editar(c)"><?= t('pp.editar') ?></button>
              <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="borrarCultivo(c)"><?= t('pp.borrar') ?></button>
            </div>
          </li>
        </template>
      </ul>
      </details>

      <div class="mt-8">
        <template x-if="!avGestion.equipo()">
          <p class="text-base"><a class="underline underline-offset-4" :href="avGestion.raiz('login') + '?sig=rotacion'"><?= t('cul.login') ?></a></p>
        </template>
        <button type="button" class="btn-pill" x-show="avGestion.equipo() && !cf" @click="nuevo()"><?= t('cul.agregar') ?> <span aria-hidden="true">+</span></button>
      </div>

      <!-- Formulario (equipo) -->
      <template x-if="cf">
        <form id="cult-form" class="tarjeta mt-8 grid gap-6 bg-arena-50 p-6 sm:p-8" @submit.prevent="guardarCultivo()" novalidate>
          <h3 class="font-display text-2xl font-medium" x-text="cf.editar ? t('cul.editar_t', {n: cf.nombre}) : t('cul.agregar')"></h3>
          <div class="grid gap-4 sm:grid-cols-2">
            <label class="grid gap-1 text-sm font-medium"><?= t('cul.nombre') ?><input class="campo text-base" type="text" maxlength="60" x-model="cf.nombre" required></label>
            <label class="grid gap-1 text-sm font-medium"><?= t('cul.nombre_en') ?><input class="campo text-base" type="text" maxlength="60" x-model="cf.nombre_en"></label>
            <label class="grid gap-1 text-sm font-medium"><?= t('cul.tipo') ?>
              <select class="campo text-base" x-model="cf.tipo">
                <?php foreach (['cultivo', 'cobertura', 'barbecho'] as $tp): ?><option value="<?= $tp ?>"><?= t('cul.tipo_' . $tp) ?></option><?php endforeach; ?>
              </select></label>
            <label class="grid gap-1 text-sm font-medium"><?= t('cul.raiz') ?>
              <select class="campo text-base" x-model="cf.raiz">
                <?php foreach (['superficial', 'media', 'profunda'] as $rz): ?><option value="<?= $rz ?>"><?= t('cul.raiz_' . $rz) ?></option><?php endforeach; ?>
              </select></label>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <?php foreach (['agua' => 'agua_necesaria', 'encharcamiento' => 'tolera_encharcamiento', 'sequia' => 'tolera_sequia'] as $k => $kf): ?>
              <label class="grid gap-1 text-sm font-medium"><?= t('cul.' . $k) ?> (1–5)
                <input class="campo text-base" type="number" min="1" max="5" step="1" x-model.number="cf.<?= $k ?>">
                <input class="campo text-sm" type="text" maxlength="300" x-model="cf.fuentes['<?= $kf ?>']" placeholder="<?= e(t('cul.fuente_dato')) ?>" aria-label="<?= e(t('cul.fuente_dato')) ?>: <?= e(t('cul.' . $k)) ?>"></label>
            <?php endforeach; ?>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <div>
              <p class="text-sm font-medium"><?= t('cul.fija_n') ?></p>
              <div class="mt-1 flex gap-2"><button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="cf.fija_n" @click="cf.fija_n = true"><?= t('pp.si') ?></button>
                <button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="!cf.fija_n" @click="cf.fija_n = false"><?= t('pp.no') ?></button></div>
            </div>
            <label class="grid gap-1 text-sm font-medium"><?= t('cul.ciclo') ?> (<?= t('cul.dias') ?>)
              <input class="campo text-base" type="number" min="20" max="730" step="1" x-model.number="cf.ciclo" @change="cambiarCiclo()"></label>
            <div>
              <p class="text-sm font-medium"><?= t('cul.perenne') ?></p>
              <div class="mt-1 flex gap-2"><button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="cf.perenne" @click="cf.perenne = true"><?= t('pp.si') ?></button>
                <button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="!cf.perenne" @click="cf.perenne = false"><?= t('pp.no') ?></button></div>
            </div>
          </div>

          <!-- Etapas -->
          <fieldset>
            <legend class="font-display text-lg font-medium"><?= t('cul.etapas') ?></legend>
            <p class="mt-1 text-sm"><?= t('cul.etapas_nota') ?></p>
            <ol class="mt-3 grid gap-3">
              <template x-for="(e, i) in cf.etapas" :key="i">
                <li class="grid gap-2 rounded-2xl border border-azul-900/20 p-3 sm:grid-cols-[1.3fr_.8fr_.8fr_.8fr_1.4fr_auto] sm:items-end">
                  <label class="grid gap-1 text-sm"><?= t('cul.etapa') ?>
                    <select class="campo text-base" x-model="e.etapa"><template x-for="k in ETAPAS" :key="k"><option :value="k" :selected="k === e.etapa" x-text="t('cul.et.' + k)"></option></template></select></label>
                  <label class="grid gap-1 text-sm"><span x-text="t('cul.hasta_dia', {d: e.dias_inicio})"></span>
                    <input class="campo text-base" type="number" min="1" :max="cf.ciclo" x-model.number="e.dias_fin" :disabled="i === cf.etapas.length - 1" @change="ajustarEtapas()"></label>
                  <label class="grid gap-1 text-sm"><?= t('cul.sens_exceso') ?><input class="campo text-base" type="number" min="0" max="1" step="0.1" x-model.number="e.sens_exceso"></label>
                  <label class="grid gap-1 text-sm"><?= t('cul.sens_deficit') ?><input class="campo text-base" type="number" min="0" max="1" step="0.1" x-model.number="e.sens_deficit"></label>
                  <label class="grid gap-1 text-sm"><?= t('cul.fuente') ?><input class="campo text-base" type="text" maxlength="300" x-model="e.fuente" :placeholder="t('cul.sin_fuente')"></label>
                  <button type="button" class="inline-flex min-h-[44px] items-center text-sm underline underline-offset-4" x-show="cf.etapas.length > 2" @click="quitarEtapa(i)"><?= t('cul.quitar') ?></button>
                </li>
              </template>
            </ol>
            <button type="button" class="mt-3 inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" x-show="cf.etapas.length < 8" @click="agregarEtapa()"><?= t('cul.agregar_etapa') ?></button>
          </fieldset>

          <details class="rot-mas">
            <summary class="text-base"><?= t('cul.avanzado') ?></summary>
            <p class="text-sm"><?= t('cul.avanzado_nota') ?></p>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
              <?php foreach (['cobertura', 'forraje', 'materia_organica', 'ruptura', 'ingreso'] as $k): ?>
                <label class="grid gap-1 text-sm font-medium"><?= t('cul.a.' . $k) ?> (1–5)<input class="campo text-base" type="number" min="1" max="5" step="1" x-model="cf.<?= $k ?>" placeholder="<?= e(t('cul.por_defecto_corto')) ?>"></label>
              <?php endforeach; ?>
            </div>
          </details>

          <label class="grid gap-1 text-sm font-medium"><?= t('cul.fuente_general') ?>
            <input class="campo text-base" type="text" maxlength="300" x-model="cf.fuente" :placeholder="t('cul.fuente_ej')"></label>
          <p class="text-sm"><?= t('cul.fuente_nota') ?></p>
          <p class="rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="cfError" x-text="cfError" role="alert"></p>
          <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
            <button type="submit" class="btn-pill" :disabled="cfGuardando" x-text="cfGuardando ? t('ges.guardando') : t('cul.guardar')"></button>
            <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" @click="cf = null"><?= t('pp.cancelar') ?></button>
          </div>
        </form>
      </template>
    </section>

    <!-- Límites -->
    <section class="rot-sec" aria-labelledby="rot-lim">
      <h2 id="rot-lim" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.lim.h') ?></h2>
      <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.lim.frase') ?></p>
      <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <details class="rot-mas tarjeta bg-arena-50 px-6 py-2">
          <summary class="font-display text-lg"><span class="flex-1"><?= t('rot.lim.limites') ?></span><svg class="rot-chev shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
          <ul class="space-y-3 pb-4" role="list">
            <?php foreach (['dswx', 'retraso', 'power', 'imerg', 'gfs', 'reglas'] as $l): ?>
              <li class="flex items-start gap-2 text-base leading-normal"><svg class="mt-1 shrink-0 text-tierra-700" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 8v5M12 16h.01"/><circle cx="12" cy="12" r="9"/></svg><span><?= t('rot.lim.' . $l) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </details>
        <details class="rot-mas tarjeta bg-arena-50 px-6 py-2">
          <summary class="font-display text-lg"><span class="flex-1"><?= t('rot.lim.no_reemplaza') ?></span><svg class="rot-chev shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
          <ul class="space-y-3 pb-4" role="list">
            <template x-for="(x, i) in (r.que_no_reemplaza || [])" :key="i">
              <li class="flex items-start gap-2 text-base leading-normal"><svg class="mt-1 shrink-0 text-azul-700" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/></svg><span x-text="x"></span></li>
            </template>
          </ul>
        </details>
      </div>
    </section>
  </div>
  </template>

  <!-- PLANIFICADOR: el bloque destacado -->
  <section class="on-dark rot-plan rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="rot-plan" data-recorrido="4" style="margin-top:64px">
    <h2 id="rot-plan" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.plan.h') ?></h2>
    <p class="mt-3 max-w-[65ch] text-base leading-normal sm:text-lg"><?= t('rot.plan.frase') ?></p>

    <form class="mt-8 grid gap-6" @submit.prevent="planificar()">
      <div class="max-w-xl">
        <label for="rot-parcela" class="text-base font-medium"><?= t('rot.plan.parcela') ?></label>
        <select id="rot-parcela" class="campo mt-2" x-model="sel.id" :disabled="!parcelas.length">
          <template x-for="p in parcelas" :key="p.id"><option :value="String(p.id)" x-text="p.nombre"></option></template>
        </select>
      </div>
      <fieldset>
        <legend class="text-base font-medium"><?= t('rot.plan.prioridad') ?></legend>
        <div class="mt-2 flex flex-wrap gap-3" role="group">
          <button type="button" class="rot-pt pill-toggle" :aria-pressed="sel.prioridad === '' ? 'true' : 'false'" @click="sel.prioridad = ''">
            <?= t('rot.plan.prio_parcela') ?></button>
          <template x-for="k in prioridades" :key="k">
            <button type="button" class="rot-pt pill-toggle" :aria-pressed="sel.prioridad === k ? 'true' : 'false'" @click="sel.prioridad = k">
              
              <span x-text="window.t('rot.prio.' + k)"></span></button>
          </template>
        </div>
      </fieldset>
      <div><button type="submit" class="btn-pill btn-pill-claro" :disabled="calc || !sel.id" :class="(calc || !sel.id) ? 'opacity-60' : ''"><span x-text="calc ? window.t('rot.plan.calculando') : window.t('rot.plan.ver')"></span></button></div>
    </form>
    <p class="mt-4 text-base" x-show="errParcelas" x-cloak><?= t('rot.plan.sin_parcelas') ?></p>
    <p class="mt-4 flex items-start gap-2 text-base" x-show="errCalc" x-cloak role="alert"><?= $aviso ?> <?= t('rot.plan.error') ?></p>

    <template x-if="res">
      <div class="mt-10">
        <div class="flex items-center gap-3 rounded-2xl bg-tierra-700 px-5 py-3 text-arena" role="status">
          <svg class="shrink-0" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
          <p class="text-base leading-normal"><strong class="font-medium"><?= t('sim.banner') ?></strong> <?= t('rot.plan.banner_t') ?></p>
        </div>
        <p class="mt-6 font-display text-xl" x-text="res.parcela.nombre"></p>
        <p class="mt-1 max-w-[65ch] text-base leading-normal" x-show="res.recomendacion.nombre_sugerido"><?= t('rot.plan.sugiere') ?> <strong class="font-medium" x-text="res.recomendacion.nombre_sugerido"></strong> · <span x-text="res.estado_hidrico.etiqueta"></span></p>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
          <template x-for="(e, i) in res.estrategias" :key="i">
            <article class="tarjeta bg-arena-50 p-6">
              <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex min-h-[32px] items-center rounded-full bg-azul-700 px-3 text-sm font-medium text-arena" x-text="tipoTxt(e)"></span>
                <span x-show="e.mejor_encaje" class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full bg-oliva-700 px-3 text-sm font-medium text-arena">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg><?= t('rot.plan.mejor') ?></span>
              </div>
              <h3 class="mt-3 font-display text-lg font-medium leading-snug" x-text="e.nombre"></h3>
              <ol class="mt-4 space-y-3" role="list">
                <template x-for="c in ciclosTop(e)" :key="c.n">
                  <li class="rounded-2xl border border-azul-900/25 px-4 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <p class="text-base font-medium"><?= t('rot.plan.ciclo') ?> <span x-text="c.n"></span>: <span x-text="c.nombre"></span></p>
                      <span x-show="c.nivel" class="inline-flex min-h-[28px] items-center gap-1 rounded-full px-2.5 text-sm font-medium" :class="nivelClase(c.nivel)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="nivelIcono(c.nivel)"></svg>
                        <span x-text="nivelTxt(c.nivel)"></span></span>
                    </div>
                    <p class="mt-1 text-base leading-normal" x-show="c.siembra"><?= t('rot.plan.siembra') ?> <strong class="font-medium" x-text="fecha(c.siembra)"></strong> · <?= t('rot.plan.cosecha') ?> <span x-text="fecha(c.cosecha)"></span></p>
                    <p class="mt-1 text-sm leading-normal" x-show="!c.siembra && !sinFechas(e)"><?= t('rot.plan.fuera') ?></p>
                    <p class="mt-1 text-sm leading-normal" x-show="sinFechas(e)"><?= t('rot.plan.sin_fechas') ?></p>
                  </li>
                </template>
              </ol>
              <p class="mt-3 text-base"><?= t('rot.plan.encaje') ?>: <strong class="font-medium" x-text="encajePct(e) + ' %'"></strong></p>
            </article>
          </template>
        </div>
        <p class="mt-6"><a :href="fichaUrl()" class="enlace text-base"><?= t('rot.plan.ficha') ?> →</a></p>
      </div>
    </template>
  </section>

</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
