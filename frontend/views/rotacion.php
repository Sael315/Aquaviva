<?php
/** Cómo decide AquaViva: ?route=rotacion. Datos de api/reglas y api/parcelas (rotacion.js); textos en rotacion.es.json / rotacion.en.json (claves rot.*). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'rotacion';
$titulo = t('rot.titulo_pagina');
$descripcion = t('rot.intro');
$bodyClass = 'vista-app';
$headExtra = '<script defer src="' . e(asset('js/rotacion.js')) . '"></script>';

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
<main id="contenido" class="contenedor pb-24 pt-28 sm:pt-32"
      x-data="rotacionVista({lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>'})">
  <!-- Encabezado -->
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="rot-h1" data-recorrido="1">
    <h1 id="rot-h1" class="max-w-3xl font-display text-[clamp(2.25rem,6vw,3.75rem)] font-light leading-[1.05] texto-balance"><?= t('rot.h1') ?></h1>
    <p class="mt-5 max-w-2xl text-lg leading-relaxed"><?= t('rot.intro') ?></p>
    <p class="mt-6 flex max-w-2xl items-start gap-3 rounded-2xl bg-arena px-4 py-3 text-azul-900"><span class="text-tierra-700"><?= $aviso ?></span>
      <span><strong class="font-medium"><?= t('rot.validar_t') ?></strong> <?= t('rot.validar') ?></span></p>
    <p class="mt-4 max-w-2xl text-sm text-arena/90"><?= t('rot.decide_ia') ?></p>
  </section>

  <div x-show="cargando" class="tarjeta mt-6 bg-arena-50 p-8 text-center" role="status"><p class="font-display text-xl"><?= t('rot.cargando') ?></p></div>

  <div x-show="error && !r" x-cloak class="tarjeta mt-6 border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <div class="flex items-start gap-3"><span class="text-tierra-700"><?= $aviso ?></span>
      <div><h2 class="font-display text-2xl font-medium"><?= t('rot.sin_info') ?></h2>
        <p class="mt-2 max-w-xl leading-relaxed"><?= t('rot.error_api') ?></p>
        <button type="button" class="btn-pill mt-4" @click="cargar()"><?= t('rot.reintentar') ?></button></div></div>
  </div>

  <template x-if="r">
  <div>
    <!-- PASO 1: estado hídrico -->
    <section aria-labelledby="rot-p1" data-recorrido="2">
      <h2 id="rot-p1" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p1.h') ?></h2>
      <p class="mt-3 max-w-2xl leading-relaxed"><?= t('rot.p1.intro') ?></p>

      <div class="mt-6 grid gap-5 lg:grid-cols-2">
        <!-- Pesos: barras de una sola magnitud, ordenadas, con valor escrito -->
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.pesos') ?></h3>
          <p class="mt-1 text-sm"><?= t('rot.p1.pesos_t') ?></p>
          <ul class="mt-5 space-y-4" role="list">
            <template x-for="k in ordenPesos" :key="k">
              <li>
                <div class="flex items-baseline justify-between gap-3">
                  <span class="text-sm font-medium" x-text="window.t('rot.ind.' + k)"></span>
                  <span class="font-display text-lg font-medium" x-text="pesoPct(k) + ' %'"></span>
                </div>
                <div class="mt-1 h-3 rounded-full bg-azul-900/10" role="img" :aria-label="window.t('rot.ind.' + k) + ': ' + pesoPct(k) + ' %'">
                  <div class="h-3 rounded-full bg-azul-700" :style="'width:' + pesoAncho(k) + '%'"></div>
                </div>
                <p class="mt-1 text-xs" x-text="window.t('rot.fte.' + k)"></p>
              </li>
            </template>
          </ul>
          <p class="mt-5 text-xs"><?= t('rot.p1.suma') ?> <span x-text="sumaPesos() + ' %'"></span>. <?= t('rot.p1.calibrar') ?></p>
        </div>

        <!-- Umbrales -->
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.umbrales') ?> <?= rot_info('balance') ?></h3>
          <p class="mt-1 text-sm"><?= t('rot.p1.umbrales_t') ?></p>
          <div class="mt-5 flex h-12 overflow-hidden rounded-2xl" role="img" :aria-label="window.t('rot.p1.umbrales')">
            <template x-for="s in tramos()" :key="s.k">
              <div class="flex items-center justify-center gap-1 text-arena" :class="s.cls" :style="s.estilo + 'width:' + s.ancho + '%'">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="s.icono"></svg>
              </div>
            </template>
          </div>
          <ul class="mt-4 space-y-2" role="list">
            <template x-for="s in tramos()" :key="s.k">
              <li class="flex items-start gap-3 text-sm">
                <span class="mt-0.5 inline-block h-4 w-4 shrink-0 rounded" :class="s.cls" :style="s.estilo" aria-hidden="true"></span>
                <span><strong class="font-medium" x-text="window.t('rot.est.' + s.k)"></strong>: <span x-text="s.desde + '–' + s.hasta"></span> <span class="opacity-80">(<span x-text="window.t('rot.est.' + s.k + '_t')"></span>)</span></span>
              </li>
            </template>
          </ul>
          <p class="mt-3 text-xs"><?= t('rot.p1.indice') ?></p>
        </div>

        <!-- Cobertura y confianza -->
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.conf') ?></h3>
          <p class="mt-2 text-sm leading-relaxed"><?= t('rot.p1.cobertura') ?>
            <strong class="font-medium" x-text="pct(r.cobertura_minima) + ' %'"></strong>. <?= t('rot.p1.cobertura_t') ?></p>
          <dl class="mt-4 space-y-2 text-sm">
            <div class="flex items-start gap-3"><dt class="min-w-[5.5rem] font-medium"><?= t('rot.conf.alta') ?></dt>
              <dd><?= t('rot.p1.alta') ?> <strong class="font-medium" x-text="'≥ ' + pct(r.confianza.alta_cobertura) + ' %'"></strong> <?= t('rot.p1.y_datos') ?> <strong class="font-medium" x-text="r.confianza.frescura_dias"></strong> <?= t('rot.p1.dias') ?></dd></div>
            <div class="flex items-start gap-3"><dt class="min-w-[5.5rem] font-medium"><?= t('rot.conf.media') ?></dt>
              <dd><?= t('rot.p1.media') ?> <strong class="font-medium" x-text="'≥ ' + pct(r.confianza.media_cobertura) + ' %'"></strong></dd></div>
            <div class="flex items-start gap-3"><dt class="min-w-[5.5rem] font-medium"><?= t('rot.conf.baja') ?></dt>
              <dd><?= t('rot.p1.baja') ?></dd></div>
          </dl>
          <p class="mt-4 rounded-2xl bg-azul-900/10 px-4 py-3 text-sm"><?= t('rot.p1.insuf') ?></p>
        </div>

        <!-- Regla del arroz y sensor -->
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p1.arroz') ?> <?= rot_info('sar') ?></h3>
          <p class="mt-2 text-sm leading-relaxed"><?= t('rot.p1.arroz_t') ?></p>
          <p class="mt-3 text-sm leading-relaxed"><?= t('rot.p1.arroz_salvo') ?></p>
          <h3 class="mt-6 font-display text-xl font-medium"><?= t('rot.p1.sensor') ?></h3>
          <p class="mt-2 text-sm leading-relaxed"><?= t('rot.p1.sensor_t') ?></p>
        </div>
      </div>
    </section>

    <!-- PASO 2: reglas de rotación -->
    <section aria-labelledby="rot-p2" data-recorrido="3">
      <h2 id="rot-p2" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p2.h') ?></h2>
      <p class="mt-3 max-w-2xl leading-relaxed"><?= t('rot.p2.intro') ?></p>

      <div class="tarjeta mt-6 hidden overflow-hidden bg-arena-50 p-2 md:block">
        <table class="w-full border-collapse text-left text-sm">
          <caption class="sr-only"><?= t('rot.p2.h') ?></caption>
          <thead><tr class="border-b border-azul-900/20">
            <th scope="col" class="px-4 py-3 font-medium"><?= t('rot.p2.cond') ?></th>
            <th scope="col" class="px-4 py-3 font-medium"><?= t('rot.p2.sug') ?></th>
            <th scope="col" class="px-4 py-3 font-medium"><?= t('rot.p2.porque') ?></th>
            <th scope="col" class="px-4 py-3 font-medium"><?= t('rot.p2.fuente') ?></th>
          </tr></thead>
          <tbody>
            <template x-for="x in r.reglas_rotacion" :key="x.id">
              <tr class="border-b border-azul-900/10 align-top last:border-0">
                <td class="px-4 py-3 leading-relaxed" x-text="x.condicion"></td>
                <td class="px-4 py-3 font-medium" x-text="sugerencia(x)"></td>
                <td class="px-4 py-3 leading-relaxed" x-text="x.porque"></td>
                <td class="px-4 py-3 text-xs leading-relaxed"><span x-text="x.fuente_agronomica"></span> <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-tierra-700 px-2 py-0.5 text-arena"><?= t('rot.a_validar') ?></span></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <ul class="mt-6 space-y-4 md:hidden" role="list">
        <template x-for="x in r.reglas_rotacion" :key="x.id">
          <li class="tarjeta bg-arena-50 p-5">
            <p class="text-sm font-medium"><?= t('rot.p2.cond') ?></p>
            <p class="leading-relaxed" x-text="x.condicion"></p>
            <p class="mt-3 text-sm font-medium"><?= t('rot.p2.sug') ?></p>
            <p class="font-medium" x-text="sugerencia(x)"></p>
            <p class="mt-3 text-sm font-medium"><?= t('rot.p2.porque') ?></p>
            <p class="text-sm leading-relaxed" x-text="x.porque"></p>
            <p class="mt-3 text-xs leading-relaxed"><span x-text="x.fuente_agronomica"></span> <span class="inline-flex items-center gap-1 rounded-full bg-tierra-700 px-2 py-0.5 text-arena"><?= t('rot.a_validar') ?></span></p>
          </li>
        </template>
      </ul>
      <p class="mt-3 text-sm" x-show="hayCondicional()"><?= t('rot.p2.nota_cond') ?></p>
      <p class="mt-4 max-w-2xl rounded-2xl bg-oliva-700 px-5 py-3 text-arena" x-text="r.aviso"></p>
    </section>

    <!-- PASO 3: comparación de estrategias -->
    <section aria-labelledby="rot-p3">
      <h2 id="rot-p3" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.p3.h') ?></h2>
      <p class="mt-3 max-w-2xl leading-relaxed"><?= t('rot.p3.intro') ?></p>
      <div class="mt-6 grid gap-5 lg:grid-cols-[1.3fr_1fr]">
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p3.criterios') ?> <?= rot_info('nitrogeno') ?></h3>
          <p class="mt-1 text-sm"><?= t('rot.p3.escala') ?></p>
          <dl class="mt-4 grid gap-x-6 gap-y-3 sm:grid-cols-2">
            <?php foreach ($criterios as $c): ?>
              <div><dt class="font-medium"><?= t('rot.crit.' . $c) ?></dt><dd class="text-sm leading-relaxed"><?= t('rot.crit.' . $c . '_t') ?></dd></div>
            <?php endforeach; ?>
          </dl>
          <p class="mt-4 text-xs"><?= t('rot.p3.plagas') ?></p>
        </div>
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.p3.puntaje') ?></h3>
          <p class="mt-1 text-sm"><?= t('rot.p3.puntaje_t') ?></p>
          <ul class="mt-5 space-y-4" role="list">
            <template x-for="k in ['hidrico','rotacion','prioridades','restricciones']" :key="k">
              <li>
                <div class="flex items-baseline justify-between gap-3">
                  <span class="text-sm font-medium" x-text="window.t('rot.pun.' + k)"></span>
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
      <p class="mt-4 max-w-2xl text-sm"><?= t('rot.p3.ver_ficha') ?></p>
    </section>

    <!-- Salud del suelo: cuatro tipos de cultivo -->
    <section aria-labelledby="rot-suelo">
      <h2 id="rot-suelo" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.suelo.h') ?></h2>
      <p class="mt-3 max-w-2xl leading-relaxed"><?= t('rot.suelo.intro') ?></p>
      <div class="mt-6 grid gap-5 md:grid-cols-2">
        <?php foreach ($grupos as [$g, $path]): ?>
          <article class="tarjeta bg-arena-50 p-6">
            <div class="flex items-center gap-3">
              <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-tierra-700 text-arena" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $path ?>"/></svg></span>
              <h3 class="font-display text-xl font-medium"><?= t('rot.suelo.' . $g) ?></h3>
            </div>
            <p class="mt-3 leading-relaxed"><?= t('rot.suelo.' . $g . '_t') ?></p>
            <p class="mt-4 text-sm font-medium"><?= t('rot.suelo.ejemplos') ?></p>
            <ul class="mt-2 flex flex-wrap gap-2" role="list">
              <template x-for="c in grupo('<?= $g ?>')" :key="c.slug">
                <li class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full border border-azul-900/30 px-3 text-sm"><span class="font-medium" x-text="c.nombre"></span><span class="opacity-80" x-text="'· ' + c.dato"></span></li>
              </template>
            </ul>
            <p class="mt-2 text-sm" x-show="grupo('<?= $g ?>').length === 0"><?= t('rot.suelo.ninguno') ?></p>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="mt-4 max-w-2xl text-sm"><?= t('rot.suelo.fuente') ?></p>
    </section>

    <!-- Límites y qué NO reemplaza -->
    <section aria-labelledby="rot-lim">
      <h2 id="rot-lim" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.lim.h') ?></h2>
      <div class="mt-6 grid gap-5 lg:grid-cols-2">
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.lim.limites') ?></h3>
          <ul class="mt-3 space-y-3" role="list">
            <?php foreach (['dswx', 'retraso', 'power', 'imerg', 'gfs', 'reglas'] as $l): ?>
              <li class="flex items-start gap-2 leading-relaxed"><svg class="mt-1 shrink-0 text-tierra-700" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 8v5M12 16h.01"/><circle cx="12" cy="12" r="9"/></svg><span><?= t('rot.lim.' . $l) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="tarjeta bg-arena-50 p-6">
          <h3 class="font-display text-xl font-medium"><?= t('rot.lim.no_reemplaza') ?></h3>
          <ul class="mt-3 space-y-3" role="list">
            <template x-for="(x, i) in (r.que_no_reemplaza || [])" :key="i">
              <li class="flex items-start gap-2 leading-relaxed"><svg class="mt-1 shrink-0 text-azul-700" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/></svg><span x-text="x"></span></li>
            </template>
          </ul>
        </div>
      </div>
    </section>
  </div>
  </template>

  <!-- PLANIFICADOR -->
  <section aria-labelledby="rot-plan" data-recorrido="4">
    <h2 id="rot-plan" class="font-display text-3xl font-light sm:text-4xl"><?= t('rot.plan.h') ?></h2>
    <p class="mt-3 max-w-2xl leading-relaxed"><?= t('rot.plan.intro') ?></p>

    <form class="tarjeta mt-6 grid gap-4 bg-arena-50 p-6 sm:grid-cols-[1fr_1fr_auto] sm:items-end" @submit.prevent="planificar()">
      <div>
        <label for="rot-parcela" class="text-sm font-medium"><?= t('rot.plan.parcela') ?></label>
        <select id="rot-parcela" class="campo mt-1" x-model="sel.id" :disabled="!parcelas.length">
          <template x-for="p in parcelas" :key="p.id"><option :value="String(p.id)" x-text="p.nombre"></option></template>
        </select>
      </div>
      <div>
        <label for="rot-prio" class="text-sm font-medium"><?= t('rot.plan.prioridad') ?></label>
        <select id="rot-prio" class="campo mt-1" x-model="sel.prioridad">
          <option value=""><?= t('rot.plan.prio_parcela') ?></option>
          <template x-for="k in prioridades" :key="k"><option :value="k" x-text="window.t('rot.prio.' + k)"></option></template>
        </select>
      </div>
      <button type="submit" class="btn-pill" :disabled="calc || !sel.id" :class="(calc || !sel.id) ? 'opacity-60' : ''"><span x-text="calc ? window.t('rot.plan.calculando') : window.t('rot.plan.ver')"></span></button>
    </form>
    <p class="mt-3 text-sm" x-show="errParcelas" x-cloak><?= t('rot.plan.sin_parcelas') ?></p>
    <p class="mt-3 flex items-start gap-2 text-sm" x-show="errCalc" x-cloak role="alert"><?= $aviso ?> <?= t('rot.plan.error') ?></p>

    <template x-if="res">
      <div class="mt-6">
        <div class="flex items-center gap-3 rounded-2xl bg-tierra-700 px-5 py-3 text-arena" role="status">
          <svg class="shrink-0" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
          <p><strong class="font-medium"><?= t('sim.banner') ?></strong> <?= t('rot.plan.banner_t') ?></p>
        </div>
        <p class="mt-4 font-display text-xl"><span x-text="res.parcela.nombre"></span></p>
        <p class="mt-1 max-w-2xl" x-show="res.recomendacion.nombre_sugerido"><?= t('rot.plan.sugiere') ?> <strong class="font-medium" x-text="res.recomendacion.nombre_sugerido"></strong> · <span x-text="res.estado_hidrico.etiqueta"></span></p>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
          <template x-for="(e, i) in res.estrategias" :key="i">
            <article class="tarjeta bg-arena-50 p-6">
              <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full bg-azul-700 px-3 text-sm font-medium text-arena" x-text="tipoTxt(e)"></span>
                <span x-show="e.mejor_encaje" class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full bg-oliva-700 px-3 text-sm font-medium text-arena">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg><?= t('rot.plan.mejor') ?></span>
              </div>
              <h3 class="mt-3 font-display text-lg font-medium leading-snug" x-text="e.nombre"></h3>
              <p class="mt-1 text-sm" x-text="e.por_que"></p>
              <ol class="mt-4 space-y-3" role="list">
                <template x-for="c in ciclosTop(e)" :key="c.n">
                  <li class="rounded-2xl border border-azul-900/20 px-4 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <p class="font-medium"><?= t('rot.plan.ciclo') ?> <span x-text="c.n"></span>: <span x-text="c.nombre"></span></p>
                      <span x-show="c.nivel" class="inline-flex min-h-[28px] items-center gap-1 rounded-full px-2.5 text-xs font-medium" :class="nivelClase(c.nivel)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="nivelIcono(c.nivel)"></svg>
                        <span x-text="nivelTxt(c.nivel)"></span></span>
                    </div>
                    <p class="mt-1 text-sm" x-show="c.siembra"><?= t('rot.plan.siembra') ?> <strong class="font-medium" x-text="fecha(c.siembra)"></strong> · <?= t('rot.plan.cosecha') ?> <span x-text="fecha(c.cosecha)"></span></p>
                    <p class="mt-1 text-sm" x-show="!c.siembra && !sinFechas(e)"><?= t('rot.plan.fuera') ?></p>
                    <p class="mt-1 text-sm" x-show="sinFechas(e)"><?= t('rot.plan.sin_fechas') ?></p>
                  </li>
                </template>
              </ol>
              <p class="mt-3 text-sm"><?= t('rot.plan.encaje') ?>: <strong class="font-medium" x-text="encajePct(e) + ' %'"></strong></p>
            </article>
          </template>
        </div>

        <p class="mt-5 text-sm" x-show="res.recomendacion.aviso" x-text="res.recomendacion.aviso"></p>
        <p class="mt-4"><a :href="fichaUrl()" class="btn-pill btn-pill-claro"><?= t('rot.plan.ficha') ?> →</a></p>
      </div>
    </template>
  </section>

  <p class="mt-10 max-w-2xl rounded-2xl bg-oliva-700 px-5 py-3 text-arena"><?= t('rot.validar_t') ?> <?= t('rot.validar') ?></p>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
