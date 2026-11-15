<?php
/** Calendario inteligente de siembra: ?route=calendario&id=N. Datos de api/calendario (Alpine, calendario.js). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'calendario';
$bodyClass = 'vista-app';
$idParcela = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$idParcela = ($idParcela === false || $idParcela === null) ? 1 : (int)$idParcela;
$titulo = t('cal.titulo');
$descripcion = t('cal.sub');
$headExtra = '<script defer src="' . e(asset('js/gantt.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/calendario.js')) . '"></script>';
$recorrido = [
    ['[data-recorrido="1"]', 'cal.rec.1.t', 'cal.rec.1.x'],
    ['[data-recorrido="2"]', 'cal.rec.2.t', 'cal.rec.2.x'],
    ['[data-recorrido="3"]', 'cal.rec.3.t', 'cal.rec.3.x'],
    ['[data-recorrido="4"]', 'cal.rec.4.t', 'cal.rec.4.x'],
];

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pb-24 pt-28 sm:pt-32"
      x-data="calendarioVista({id: <?= $idParcela ?>, lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>', max: 6})">
  <?php require AV_RAIZ . '/frontend/partials/escenario.php'; ?>

  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="cal-h1" data-recorrido="1">
    <h1 id="cal-h1" class="max-w-3xl font-display text-[clamp(2rem,6vw,3.75rem)] font-light leading-[1.05]"><?= t('cal.titulo') ?></h1>
    <p class="mt-3 max-w-2xl text-lg"><?= t('cal.sub') ?></p>

    <div class="mt-6 grid gap-5 lg:grid-cols-[minmax(0,22rem)_1fr]">
      <label class="grid content-start gap-1.5"><span class="font-medium"><?= t('cal.parcela') ?></span>
        <select class="campo" x-model.number="id" @change="cambiaParcela()" aria-describedby="cal-parcela-nota">
          <template x-for="p in parcelasLista()" :key="p.id"><option :value="p.id" x-text="p.nombre"></option></template>
        </select></label>
      <fieldset>
        <legend class="font-medium"><?= t('cal.cultivos') ?> <span class="text-sm font-normal" x-text="'(' + sel.length + '/' + max + ')'"></span></legend>
        <div class="mt-2 flex flex-wrap gap-2">
          <template x-for="c in elegibles()" :key="c.slug">
            <label class="check-pill" :class="(!sel.includes(c.slug) && sel.length >= max) ? 'opacity-50' : ''">
              <input type="checkbox" class="sr-only peer" :value="c.slug" x-model="sel" :disabled="!sel.includes(c.slug) && sel.length >= max" @change="cambioCultivos()">
              <span class="check-pill-in"><svg class="check-ok" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg><span x-text="nombreCultivo(c.slug)"></span></span></label>
          </template>
        </div>
        <p id="cal-parcela-nota" class="mt-2 text-sm"><?= t('cal.max6') ?></p>
      </fieldset>
    </div>
  </section>

  <!-- Estado de carga / error -->
  <div x-show="cargando" class="tarjeta mt-6 bg-arena-50 p-8 text-center" role="status"><p class="font-display text-xl"><?= t('cal.cargando') ?></p></div>
  <div x-show="!cargando && error && !d" x-cloak class="tarjeta mt-6 border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <h2 class="font-display text-2xl font-medium"><?= t('parcela.sin_info') ?></h2>
    <p class="mt-2"><?= t('cal.error') ?></p>
    <button type="button" class="btn-pill mt-4" @click="cargando = true; cargar()"><?= t('parcela.reintentar') ?></button>
  </div>

  <template x-if="d">
    <div>
      <section class="mt-6" aria-labelledby="cal-gantt-t" data-recorrido="2">
        <h2 id="cal-gantt-t" class="font-display text-[clamp(1.5rem,4vw,2.5rem)] font-light"><?= t('p2.cal_titulo') ?></h2>
        <p class="mt-2 max-w-3xl"><span x-text="d.parcela.nombre"></span> · <?= t('p2.cal_intro') ?></p>
        <p class="mt-2 text-sm" x-show="d.escenario && d.escenario.simulado" x-cloak><strong class="font-medium"><?= t('esc.franja') ?></strong></p>
        <div data-recorrido="3">
          <?php $ganttClima = true; require AV_RAIZ . '/frontend/partials/gantt.php'; ?>
        </div>
      </section>

      <section class="mt-6" aria-labelledby="cal-clima-t">
        <h2 id="cal-clima-t" class="font-display text-[clamp(1.25rem,3vw,1.75rem)] font-light"><?= t('cal.clima_t') ?></h2>
        <div class="tarjeta mt-3 bg-arena-50 p-5 sm:p-6" data-recorrido="4">
          <p><strong class="font-medium"><?= t('cal.nota_clima') ?></strong></p>
          <p class="mt-2 text-sm"><?= t('cal.fuente') ?>: <span x-text="d.climatologia && d.climatologia.fuente"></span></p>
          <p class="mt-1 text-sm"><?= t('cal.periodo') ?>: <span x-text="d.climatologia && d.climatologia.periodo"></span></p>
          <p class="mt-2 text-sm"><?= t('cal.radar_nota') ?></p>
        </div>
      </section>
    </div>
  </template>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
