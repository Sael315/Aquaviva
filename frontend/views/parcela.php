<?php
/** Ficha de parcela: ?route=parcela&id=N. Los datos llegan de api/recomendacion (Alpine, parcela.js). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'dashboard';
$idParcela = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$idParcela = $idParcela === false || $idParcela === null ? 0 : (int)$idParcela;
// «Probar mi parcela»: la parcela vive solo en el navegador (localStorage); la ficha la calcula al abrirla (api/probar)
$prueba = is_string($_GET['prueba'] ?? null) && preg_match('/^l[a-z0-9]{1,20}$/', $_GET['prueba']) ? $_GET['prueba'] : '';
$titulo = t('parcela.titulo_pagina');
$bodyClass = 'vista-app';
$recorrido = [
    ['[data-recorrido="1"]', 'rec.parcela.1.t', 'rec.parcela.1.x'],
    ['[data-recorrido="2"]', 'rec.parcela.2.t', 'rec.parcela.2.x'],
    ['[data-recorrido="3"]', 'rec.parcela.3.t', 'rec.parcela.3.x'],
    ['[data-recorrido="4"]', 'rec.parcela.4.t', 'rec.parcela.4.x'],
];
$descripcion = t('parcela.rec_para');
$headExtra = '<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>'
    . '<script defer src="' . e(asset('js/gantt.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/gestion.js')) . '"></script>'
    . '<script defer src="' . e(asset('js/parcela.js')) . '"></script>';

/** Icono «i» con explicación (glosario). */
function info(string $k): string
{
    return '<span class="relative inline-block align-middle" x-data="{o:false}" @keydown.escape="o=false" @click.outside="o=false">'
        . '<button type="button" class="info-btn" @click="o=!o" :aria-expanded="o" aria-label="' . e(t('gl.abrir')) . ': ' . e(t('gl.' . $k)) . '">'
        . '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg></button>'
        . '<span x-show="o" x-cloak role="note" class="info-pop"><strong class="font-medium">' . e(t('gl.' . $k)) . '.</strong> ' . e(t('gl.' . $k . '_t')) . '</span></span>';
}

// Región de la parcela para pronóstico y POWER (sin BD: Mao).
$regionParcela = 'mao';
if ($idParcela > 0) {
    try {
        require_once AV_RAIZ . '/backend/models/Repositorio.php';
        $pp = Repositorio::parcela($idParcela);
        if ($pp && preg_match('/^[a-z0-9-]+$/', (string)$pp['region'])) {
            $regionParcela = $pp['region'];
        }
    } catch (Throwable $ex) {
        error_log('[AquaViva] parcela región: ' . get_class($ex));
    }
}

$estados = ['seco', 'optimo', 'humedo', 'saturado', 'insuficiente'];

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<style>
  /* Ficha: ritmo de 8 px (secciones 64-96 px, tarjetas gap-6, relleno p-6) */
  body.vista-app main section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section) { margin-top: 64px; padding: 24px; }
  @media (min-width: 640px) { body.vista-app main section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section) { margin-top: 80px; padding: 40px; } }
  .vermas > summary { display:flex; align-items:center; gap:.5rem; min-height:44px; cursor:pointer; font-weight:500; list-style:none; }
  .vermas > summary::-webkit-details-marker { display:none; }
  .vermas > summary::after { content:""; width:.6rem; height:.6rem; margin-left:.25rem; border-right:2px solid currentColor; border-bottom:2px solid currentColor; transform:rotate(45deg) translateY(-2px); transition:transform .15s; }
  .vermas[open] > summary::after { transform:rotate(-135deg); }
  .vermas > summary:focus-visible { outline:2px solid #A9B67F; outline-offset:2px; border-radius:8px; }
  .tarjeta .vermas > summary:focus-visible { outline-color:#024B75; }
  .ia-sello { display:inline-flex; align-items:center; gap:.4rem; min-height:32px; padding:2px 12px; border-radius:999px; background:#113348; color:#ECE2CC; font-size:.875rem; font-weight:600; }
  .tarjeta-oscura .ia-sello { background:#ECE2CC; color:#113348; }
  .ia-sello-no { background:transparent; color:inherit; border:1.5px dashed currentColor; font-weight:500; }
  .tarjeta-oscura .ia-sello-no { background:transparent; color:#ECE2CC; }
  .aviso1 > summary { display:flex; align-items:center; gap:.5rem; min-height:44px; cursor:pointer; list-style:none; }
  .aviso1 > summary::-webkit-details-marker { display:none; }
  .aviso1-txt { min-width:0; flex:1 1 auto; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
  .aviso1-mas { flex:none; text-decoration:underline; text-underline-offset:3px; font-weight:500; }
  .aviso1[open] .aviso1-mas { display:none; }
  .aviso1 > summary:focus-visible { outline:2px solid #A9B67F; outline-offset:2px; border-radius:8px; }
</style>
<main id="contenido" class="contenedor pb-24 pt-28 sm:pt-32"
      x-data="parcelaVista({id: <?= $idParcela ?>, prueba: '<?= e($prueba) ?>', lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>', region: '<?= e($regionParcela) ?>'})">
  <?php if ($prueba === '') { require AV_RAIZ . '/frontend/partials/escenario.php'; } /* en la parcela de prueba el escenario no aplica */ ?>

  <!-- Estado de carga / error -->
  <div x-show="cargando" class="tarjeta bg-arena-50 p-8 text-center ring-1 ring-azul-900/10" role="status">
    <p class="font-display text-xl"><?= t('parcela.cargando') ?></p>
  </div>

  <div x-show="!cargando && error && !d" x-cloak class="tarjeta border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <div class="flex items-start gap-3">
      <svg class="mt-1 shrink-0 text-tierra-700" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
      <div>
        <h1 class="font-display text-2xl font-medium"><?= t('parcela.sin_info') ?></h1>
        <p class="mt-2 max-w-xl leading-relaxed" x-text="pruebaFalta ? t('pp.no_en_dispositivo') : t('parcela.error_api')"></p>
        <div class="mt-4 flex flex-wrap gap-3">
          <button type="button" class="btn-pill" @click="cargando = true; cargar()"><?= t('parcela.reintentar') ?></button>
          <a href="<?= e(url('dashboard')) ?>" class="btn-pill btn-pill-claro ring-1 ring-azul-900/30"><?= t('parcela.volver') ?></a>
        </div>
      </div>
    </div>
  </div>

  <div x-show="d" x-cloak>
    <template x-if="d">
    <div>
      <!-- Banner de simulación -->
      <div x-show="d.simulacion" x-cloak class="mb-4 flex items-center gap-3 rounded-2xl bg-tierra-700 px-5 py-3 text-arena" role="status">
        <svg class="shrink-0" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
        <p class="flex-1"><strong class="font-medium"><?= t('sim.banner') ?></strong> <?= t('sim.banner_t') ?></p>
        <button type="button" class="min-h-[44px] rounded-full px-3 underline underline-offset-4" @click="limpiar()"><?= t('sim.limpiar') ?></button>
      </div>

      <!-- Parcela de prueba (solo en este dispositivo) / datos de la zona mientras se calculan los propios -->
      <div x-show="prueba" x-cloak class="mb-4 rounded-2xl border-2 border-dashed border-arena px-5 py-3" role="status">
        <p><strong class="font-medium"><?= t('pp.rotulo') ?>.</strong> <?= t('pp.ficha_nota') ?></p>
      </div>
      <div x-show="d.datos_zona" x-cloak class="mb-4 flex items-start gap-3 rounded-2xl bg-azul-800 px-5 py-3 text-arena" role="status">
        <svg class="mt-0.5 shrink-0 animate-spin" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>
        <p x-text="d.datos_zona ? t('pp.calculando', {n: d.datos_zona.parcelas.length, km: d.datos_zona.km}) : ''"></p>
      </div>

      <!-- 1. RESUMEN EN 5 SEGUNDOS -->
      <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="rec-titulo" data-recorrido="1">
        <div class="flex flex-wrap items-center gap-2">
          <span x-show="d.parcela.es_demo" class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full bg-arena px-3 text-sm font-medium text-azul-900">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 20V10l8-6 8 6v10zM9 20v-6h6v6"/></svg>
            <span><?= t('parcela.demo') ?></span></span>
          <p class="text-sm text-arena/90" x-text="d.parcela.nombre"></p>
        </div>

        <p class="mt-6 font-display text-base text-arena/90 sm:text-lg"><?= t('parcela.rec_para') ?></p>
        <h1 id="rec-titulo" class="mt-1 flex items-center gap-4 font-display text-[clamp(2.25rem,7vw,4.25rem)] font-light leading-[1.05]">
          <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-arena text-oliva-700 sm:h-20 sm:w-20" aria-hidden="true">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21v-9M12 12c0-4 3-6.500 7.500-6.500 0 4.500-3 6.500-7.500 6.500ZM12 15.500c0-3-2-5-6-5 0 3 2 5 6 5Z"/></svg>
          </span>
          <span x-text="d.recomendacion.nombre_sugerido || '<?= e(t('parcela.sin_info')) ?>'"></span>
        </h1>

        <p class="mt-5 max-w-2xl text-lg leading-relaxed" x-show="d.recomendacion.ventana">
          <span class="font-medium"><?= t('parcela.ventana') ?>:</span>
          <span x-text="d.recomendacion.ventana && d.recomendacion.ventana.texto"></span>
        </p>

        <!-- Dato NASA clave que respalda la recomendación -->
        <p class="mt-5 flex max-w-2xl items-start gap-2 text-base leading-normal" x-show="datoNasa()" x-cloak>
          <svg class="mt-0.5 shrink-0" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10a8 8 0 0 1 16 0M7 10a5 5 0 0 1 10 0M10 10a2 2 0 0 1 4 0M12 12v9"/></svg>
          <span><strong class="font-medium" x-text="datoNasa() && datoNasa().texto"></strong>
            · <a class="underline decoration-arena/50 underline-offset-4 hover:decoration-arena" :href="datoNasa() ? datoNasa().enlace : '#'" target="_blank" rel="noopener noreferrer" x-text="datoNasa() && datoNasa().fuente"></a>,
            <span x-text="datoNasa() && datoNasa().fecha"></span></span>
        </p>

        <div class="mt-6 flex flex-wrap gap-2">
          <!-- máx. 2 chips: estado del agua (con la confianza dentro) y restricción -->
          <span class="chip" :class="'chip-' + estado()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="iconoEstado()"></svg>
            <span><?= t('parcela.estado') ?>: <strong class="font-medium" x-text="d.estado_hidrico.etiqueta"></strong> · <span x-text="d.estado_hidrico.confianza_etiqueta"></span></span>
          </span>
          <span class="chip" x-show="d.restriccion" :class="d.restriccion ? 'nivel-' + d.restriccion.nivel : ''">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="d.restriccion ? iconoNivel(d.restriccion.nivel) : ''"></svg>
            <strong class="font-medium" x-text="d.restriccion && d.restriccion.etiqueta"></strong>
          </span>
        </div>

        <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
          <a :href="urlWhatsapp()" target="_blank" rel="noopener noreferrer" class="btn-pill btn-pill-claro">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1.300-4.200A8 8 0 1 1 8.200 18.800L4 20Z"/></svg>
            <?= t('parcela.whatsapp') ?><span x-show="esSim()" x-cloak> · <?= t('p2.sim_corto') ?></span></a>
          <p class="text-sm text-arena/90"><?= t('parcela.whatsapp_nota') ?></p>
          <a x-show="!prueba" :href="raiz + '?route=mapa&reportar=1&p=' + id" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4"><?= t('rep.reportar_aqui') ?></a>
        </div>

        <details class="vermas mt-6" x-show="d.recomendacion.alternativas && d.recomendacion.alternativas.length || d.recomendacion.evitar && d.recomendacion.evitar.length">
          <summary><?= t('ver.mas') ?>: <?= t('parcela.alternativas') ?> / <?= t('parcela.evitar') ?></summary>
          <dl class="mt-3 grid gap-4 sm:grid-cols-2">
            <div x-show="d.recomendacion.alternativas && d.recomendacion.alternativas.length">
              <dt class="text-arena/90"><?= t('parcela.alternativas') ?></dt>
              <dd class="font-medium" x-text="(d.recomendacion.alternativas||[]).map(nombreCultivo).join(', ')"></dd>
            </div>
            <div x-show="d.recomendacion.evitar && d.recomendacion.evitar.length">
              <dt class="text-arena/90"><?= t('parcela.evitar') ?></dt>
              <dd class="font-medium" x-text="(d.recomendacion.evitar||[]).map(nombreCultivo).join(', ')"></dd>
            </div>
          </dl>
        </details>

        <!-- Una sola línea de aviso discreta -->
        <details class="aviso1 mt-6 text-sm text-arena/90" role="note">
          <summary>
            <svg class="shrink-0" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
            <span class="aviso1-txt"><?= t('ver.aviso_corto') ?></span>
            <span class="aviso1-mas"><?= t('ver.mas') ?></span>
          </summary>
          <ul class="mt-2 grid list-disc gap-1 pl-8 leading-normal">
            <template x-for="a in avisosLista()" :key="a"><li x-text="a"></li></template>
            <li><?= t('equipo.apoyo') ?></li>
          </ul>
        </details>
      </section>

      <!-- ¿Y SI…? (plegado: una idea, un botón principal) -->
      <section class="tarjeta mt-16 bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:mt-20 sm:p-8" aria-labelledby="sim-t" x-show="!prueba">
        <details class="vermas" :open="hayCambios()">
          <summary><h2 id="sim-t" class="font-display text-2xl font-light sm:text-3xl"><?= t('sim.titulo') ?></h2></summary>
          <p class="mt-2 lectura"><?= t('sim.intro') ?></p>
          <form class="mt-6 grid gap-6 md:grid-cols-2" @submit.prevent="cargar()" @change="cambio()">
            <label class="grid gap-2"><span class="font-medium"><?= t('sim.cultivo') ?></span>
              <select class="campo" x-model="f.cultivo_actual">
                <template x-for="c in cultivos" :key="c"><option :value="c" x-text="nombreCultivo(c)"></option></template>
              </select></label>
            <label class="grid gap-2"><span class="font-medium"><?= t('sim.ciclos') ?></span>
              <input class="campo" type="number" min="0" max="20" inputmode="numeric" x-model="f.ciclos"></label>
            <div class="grid gap-2" role="group" aria-labelledby="sim-prio-l">
              <span id="sim-prio-l" class="font-medium"><?= t('sim.prioridad') ?></span>
              <div class="segmented">
                <?php foreach (['suelo', 'agua', 'ingreso'] as $k): ?>
                  <button type="button" class="pill-toggle" :aria-pressed="f.prioridad === '<?= $k ?>' ? 'true' : 'false'" @click="f.prioridad = '<?= $k ?>'; cambio()"><?= t('prio.' . $k) ?></button>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="grid gap-2" role="group" aria-labelledby="sim-riego-l">
              <span id="sim-riego-l" class="font-medium"><?= t('sim.riego') ?></span>
              <div class="segmented">
                <button type="button" class="pill-toggle" :aria-pressed="f.riego === '1' ? 'true' : 'false'" @click="f.riego = '1'; cambio()"><?= t('sim.si') ?></button>
                <button type="button" class="pill-toggle" :aria-pressed="f.riego === '0' ? 'true' : 'false'" @click="f.riego = '0'; cambio()"><?= t('sim.no') ?></button>
              </div>
            </div>
            <div class="grid gap-2 md:col-span-2" role="group" aria-labelledby="sim-prios-l">
              <span id="sim-prios-l" class="font-medium"><?= t('sim.prioridades') ?></span>
              <div class="segmented">
                <template x-for="p in prios" :key="p">
                  <button type="button" class="pill-toggle" :aria-pressed="prioActiva(p) ? 'true' : 'false'" @click="togglePrio(p)" x-text="nombrePrio(p)"></button>
                </template>
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3 md:col-span-2">
              <button type="submit" class="btn-pill"><?= t('sim.calcular') ?></button>
              <button type="button" class="min-h-[44px] underline underline-offset-4" x-show="hayCambios()" @click="limpiar()"><?= t('sim.limpiar') ?></button>
              <span x-show="calculando" class="text-sm" role="status"><?= t('sim.calculando') ?></span>
            </div>
          </form>
        </details>
      </section>

      <!-- EN PALABRAS SIMPLES: análisis redactado por Gemini (o plantilla sin IA) -->
      <section aria-labelledby="ia-t" x-show="!d.simulacion">
        <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-8">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="ia-t" class="flex items-center gap-3 font-display text-2xl font-light sm:text-3xl"><img src="<?= e(asset('img/gota.png')) ?>" alt="" width="32" height="32" class="h-8 w-8 flex-none"><?= t('ia.titulo') ?></h2>
            <span class="ia-sello" :class="esIa() ? '' : 'ia-sello-no'" x-show="ia"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.7 4.7 1.8-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.8zM19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/></svg>
              <span x-text="esIa() ? t('ia.sello') : t('ia.sello_no')"></span></span>
          </div>
          <p class="mt-2 text-sm leading-normal"><?= t('ia.transparencia') ?></p>
          <div x-show="iaCargando" role="status" aria-live="polite" class="mt-4">
            <p class="text-base"><?= t('ia.cargando') ?></p>
            <div class="mt-3 grid gap-2" aria-hidden="true"><div class="h-4 w-4/5 animate-pulse rounded bg-azul-900/10 motion-reduce:animate-none"></div><div class="h-4 w-3/5 animate-pulse rounded bg-azul-900/10 motion-reduce:animate-none"></div></div>
          </div>
          <p x-show="!iaCargando && iaError" x-cloak class="mt-4 text-base"><?= t('ia.error') ?></p>
          <template x-if="!iaCargando && ia">
            <div class="mt-4">
              <p class="lectura text-lg leading-relaxed" x-text="ia.analisis.resumen"></p>
              <p class="lectura mt-3 text-base leading-relaxed" x-show="ia.analisis.recomendacion_explicada" x-text="ia.analisis.recomendacion_explicada"></p>
              <div class="mt-5" x-show="ia.analisis.prepararse && ia.analisis.prepararse.length">
                <h3 class="font-display text-lg font-medium"><?= t('ia.prepararse') ?></h3>
                <ul class="lectura mt-2 grid list-disc gap-1 pl-5 text-base leading-normal"><template x-for="x in ia.analisis.prepararse" :key="x"><li x-text="x"></li></template></ul>
              </div>
              <details class="vermas mt-4" x-show="ia.analisis.resumen_estrategias || ia.analisis.mejor_ventana_siembra || (ia.analisis.advertencias_de_datos || []).length">
                <summary><?= t('ver.mas') ?>: <?= t('ia.mas') ?></summary>
                <div class="lectura mt-2 grid gap-3 text-base leading-normal">
                  <p x-show="ia.analisis.mejor_ventana_siembra"><span class="font-medium"><?= t('ia.ventana') ?>:</span> <span x-text="ia.analisis.mejor_ventana_siembra"></span></p>
                  <p x-show="ia.analisis.resumen_estrategias"><span class="font-medium"><?= t('ia.estrategias') ?>:</span> <span x-text="ia.analisis.resumen_estrategias"></span></p>
                  <div x-show="(ia.analisis.advertencias_de_datos || []).length"><p class="font-medium"><?= t('ia.advertencias') ?></p>
                    <ul class="mt-1 list-disc pl-5"><template x-for="x in (ia.analisis.advertencias_de_datos || [])" :key="x"><li x-text="x"></li></template></ul></div>
                </div>
              </details>
              <p class="mt-4 text-sm leading-normal"><span x-text="ia.etiqueta"></span><span x-show="ia.modelo" x-text="' · ' + ia.modelo"></span></p>
              <p class="mt-1 text-sm leading-normal" x-show="!esIa()"><?= t('ia.no_disponible') ?></p>
            </div>
          </template>
        </div>
      </section>

      <!-- 2. ¿POR QUÉ? -->
      <section aria-labelledby="porque-t" data-recorrido="2">
        <h2 id="porque-t" class="font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light"><?= t('parcela.porque') ?></h2>
        <p class="mt-2 lectura"><?= t('parcela.porque_intro') ?></p>

        <div class="mt-8 grid gap-6 lg:grid-cols-[1.1fr_1fr]">
          <ol class="grid gap-6">
            <template x-for="(r, i) in d.recomendacion.razones" :key="i">
              <li class="tarjeta tarjeta-oscura p-6">
                <p class="font-medium leading-snug" x-text="r.texto"></p>
                <p class="mt-2 text-sm leading-relaxed text-azul-900/90">
                  <template x-if="r.enlace"><a :href="r.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="r.fuente"></a></template>
                  <template x-if="!r.enlace"><span x-text="r.fuente"></span></template>
                  <span x-show="r.fecha"> · <?= t('parcela.fecha') ?> <span x-text="r.fecha"></span></span>
                  <span x-show="tipoDe(r.fuente)"> · <?= t('parcela.tipo') ?>: <span x-text="tipoDe(r.fuente)"></span></span>
                </p>
              </li>
            </template>
            <!-- Línea del sensor: valor, hora, fuente y si entró o no en el cálculo -->
            <li class="tarjeta tarjeta-oscura p-6" x-show="d.sensor" x-cloak>
              <p class="font-medium leading-snug">
                <span x-text="d.sensor ? t('sen.porque', {c: d.sensor.codigo}) : ''"></span>:
                <span x-text="d.sensor ? (d.sensor.valor_en_calculo || (d.sensor.ultima ? (d.sensor.ultima.distancia_cm === null ? t('sen.sin_eco_corto') : d.sensor.ultima.distancia_cm + ' cm') : '—')) : ''"></span></p>
              <p class="mt-2 text-sm leading-relaxed">
                <span x-text="d.sensor && d.sensor.ultima ? avSensor.hora(d.sensor.ultima.ts) + ' · ' + t('sen.f.' + d.sensor.ultima.fuente) : ''"></span>
                · <strong class="font-medium" x-text="d.sensor ? (d.sensor.en_calculo ? t('sen.porque_si') : t('sen.porque_no') + ': ' + t('sen.e.' + d.sensor.estado).replace(/^.*: /, '')) : ''"></strong></p>
            </li>
          </ol>

          <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-6">
            <h3 class="font-display text-xl font-medium"><?= t('parcela.indice') ?>
              <?= info('balance') ?> <?= info('sar') ?></h3>
            <p class="mt-2 flex items-baseline gap-2"><span class="font-display text-5xl font-medium" x-text="d.estado_hidrico.indice"></span><span><?= t('parcela.de100') ?></span></p>
            <p class="mt-1 text-sm"><?= t('parcela.cobertura') ?>: <span x-text="pct(d.estado_hidrico.cobertura) + ' %'"></span></p>
            <!-- Transparencia del sensor de esta parcela (si tiene prototipo) -->
            <div class="mt-4" x-show="d.sensor" x-cloak>
              <?php $sensorExpr = 'd.sensor'; $serieExpr = 'd.sensor ? d.sensor.serie_24h : []'; $canvasId = "'sen-graf-ficha'"; $compacto = false;
              require AV_RAIZ . '/frontend/partials/sensor_estado.php'; ?>
            </div>
            <ul class="mt-3 flex flex-wrap gap-2" x-show="banderas().length">
              <template x-for="b in banderas()" :key="b"><li class="rounded-full bg-azul-900 px-3 py-1 text-sm text-arena" x-text="t('bandera.' + b)"></li></template>
            </ul>
            <p class="mt-4 rounded-2xl bg-oliva-700 p-3 text-sm leading-relaxed text-arena" x-show="d.estado_hidrico.regla_arroz_aplicada"><?= t('parcela.regla_arroz') ?></p>

            <details class="vermas mt-4"><summary><?= t('ver.mas') ?>: <?= t('ver.indicadores') ?></summary>
            <ul class="mt-2 grid gap-4">
              <template x-for="(ind, i) in d.estado_hidrico.indicadores" :key="ind.clave">
                <li class="border-t border-azul-900/15 pt-4">
                  <div class="flex items-baseline justify-between gap-3"><h4 class="font-medium" x-text="nombreInd(ind.clave)"></h4>
                    <span class="shrink-0 text-sm"><?= t('parcela.peso') ?> <strong class="font-medium" x-text="pct(ind.peso) + ' %'"></strong></span></div>
                  <p class="mt-1 text-sm" x-text="ind.valor"></p>
                  <div class="mt-2 h-2 overflow-hidden rounded-full bg-azul-900/15" role="img" :aria-label="nombreInd(ind.clave) + ': ' + pct(ind.subindice) + ' / 100'">
                    <div class="h-full rounded-full bg-azul-700" :style="'width:' + pct(ind.subindice) + '%'"></div></div>
                  <p class="mt-2 text-sm">
                    <a :href="ind.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ind.fuente"></a>
                    · <span x-text="ind.fecha"></span> · <span x-text="ind.tipo"></span></p>
                  <p class="mt-1 text-sm italic" x-show="ind.nota" x-text="ind.nota"></p>
                </li>
              </template>
            </ul>
            <div class="mt-4 border-t border-azul-900/15 pt-4" x-show="d.recomendacion.reglas_aplicadas && d.recomendacion.reglas_aplicadas.length">
              <h4 class="font-medium"><?= t('parcela.reglas') ?></h4>
              <template x-for="rg in (d.recomendacion.reglas_aplicadas || [])" :key="rg.id">
                <p class="mt-1 text-sm"><span class="font-medium" x-text="rg.id"></span>: <span x-text="rg.condicion"></span> <span>(<span x-text="rg.fuente_agronomica"></span>)</span></p>
              </template>
            </div>
            </details>
          </div>
        </div>
      </section>


      <!-- RADAR DSWx-S1: protagonista -->
      <section aria-labelledby="radar-t" data-recorrido="3">
        <div class="pb-5">
          <h2 id="radar-t" class="font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light leading-tight"><?= t('p2.radar_titulo') ?> <?= info('sar') ?></h2>
          <p class="mt-2 max-w-2xl text-arena/90"><?= t('p2.radar_intro') ?></p>
          <template x-if="resumenRadar()">
            <div class="mt-8 grid gap-6 sm:grid-cols-3">
              <p><span class="font-display text-5xl font-light" x-text="resumenRadar().ult.pct_agua + ' %'"></span>
                <span class="block text-sm text-arena/90"><?= t('p2.radar_ultima') ?> <span x-text="fmtF(resumenRadar().ult.fecha)"></span></span></p>
              <p><span class="font-display text-5xl font-light" x-text="resumenRadar().con + ' / ' + resumenRadar().n"></span>
                <span class="block text-sm text-arena/90"><?= t('p2.radar_con') ?></span></p>
              <p x-show="resumenRadar().banda"><span class="font-display text-5xl font-light" x-text="resumenRadar().dentroCon + ' / ' + resumenRadar().dentro"></span>
                <span class="block text-sm text-arena/90"><?= t('p2.radar_dentro') ?></span></p>
            </div>
          </template>
        </div>
        <div class="tarjeta bg-arena-50 p-4 sm:p-8">
          <p x-show="!ser && !errSer" class="p-6 text-center" role="status"><?= t('parcela.cargando') ?></p>
          <p x-show="errSer" x-cloak class="p-6 font-medium"><?= t('parcela.sin_info') ?>. <span class="font-normal"><?= t('p2.serie_error') ?></span></p>
          <template x-if="ser">
            <div>
              <div class="relative h-[22rem] sm:h-[28rem]"><canvas id="graf-radar" role="img" aria-label="<?= e(t('p2.radar_aria')) ?>"></canvas></div>
              <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm" aria-label="<?= e(t('p2.leyenda')) ?>">
                <li class="inline-flex items-center gap-2"><span class="inline-block h-3.5 w-3.5 rounded bg-azul-700" aria-hidden="true"></span><?= t('p2.radar_agua') ?></li>
                <li class="inline-flex items-center gap-2"><span class="inline-block h-3.5 w-3.5 rounded border border-azul-900 bg-azul-300" aria-hidden="true"></span><?= t('p2.radar_sin') ?></li>
                <li class="inline-flex items-center gap-2"><span class="inline-block h-0 w-6 border-t-2 border-dashed border-azul-900" aria-hidden="true"></span><?= t('p2.radar_umbral') ?></li>
                <li class="inline-flex items-center gap-2" x-show="resumenRadar() && resumenRadar().banda"><span class="inline-block h-3.5 w-5 rounded leyenda-lamina" aria-hidden="true"></span><?= t('p2.radar_lamina') ?>: <?= t('p2.radar_lamina_t') ?></li>
                <li class="inline-flex items-center gap-2" x-show="gapsRadar().length"><span class="inline-block h-3.5 w-5 rounded leyenda-gap" aria-hidden="true"></span><?= t('p2.radar_gap_leg') ?></li>
              </ul>
              <p class="mt-3 text-sm font-medium" x-show="resumenRadar() && resumenRadar().banda && d.parcela.es_demo"><?= t('p2.radar_siembra') ?></p>
              <details class="vermas mt-4"><summary><?= t('ver.mas') ?>: <?= t('ver.fuente_limites') ?></summary>
                <p class="mt-2 text-sm" x-show="d.parcela.cultivo_actual !== 'arroz'"><?= t('p2.radar_noarroz') ?></p>
                <p class="mt-2 text-sm italic" x-text="ser.dswx.nota"></p>
                <p class="mt-3 text-sm">
                  <a :href="ser.dswx.fuente.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ser.dswx.fuente.nombre"></a>
                  · DOI <a :href="'https://doi.org/' + ser.dswx.fuente.doi" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ser.dswx.fuente.doi"></a>
                  · <span x-text="ser.dswx.tipo"></span> · <span x-text="ser.dswx.resolucion"></span></p>
                <p class="mt-3 font-medium"><?= t('p2.limites') ?></p>
                <ul class="mt-1 list-disc pl-5 text-sm"><template x-for="l in ser.dswx.limites" :key="l"><li x-text="l"></li></template></ul></details>
            </div>
          </template>
        </div>
      </section>

      <!-- ZONA DE RESTRICCIÓN -->
      <template x-if="d.restriccion">
        <section aria-labelledby="restr-t">
          <div class="tarjeta tarjeta-oscura p-6 sm:p-8">
            <h2 id="restr-t" class="font-display text-2xl font-light sm:text-3xl"><?= t('p2.restr_titulo') ?></h2>
            <div class="mt-4 flex flex-wrap items-center gap-3">
              <span class="chip" :class="'nivel-' + d.restriccion.nivel">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="iconoNivel(d.restriccion.nivel)"></svg>
                <strong class="font-medium" x-text="d.restriccion.etiqueta"></strong></span>
              <span class="text-sm"><?= t('parcela.confianza') ?>: <strong class="font-medium" x-text="d.restriccion.confianza_etiqueta"></strong></span>
            </div>
            <p class="mt-4 max-w-3xl text-lg" x-text="d.restriccion.mensaje"></p>
            <details class="vermas mt-4"><summary><?= t('ver.mas') ?>: <?= t('p2.restr_razones') ?></summary>
            <div class="mt-3 grid gap-6 lg:grid-cols-2">
              <div>
                <h3 class="font-medium"><?= t('p2.restr_razones') ?></h3>
                <ul class="mt-2 grid gap-2">
                  <template x-for="(r, i) in (d.restriccion.razones || [])" :key="i">
                    <li class="rounded-2xl bg-arena p-3 text-sm"><span x-text="r.texto"></span>
                      <span class="mt-1 block">
                        <template x-if="r.enlace"><a :href="r.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="r.fuente"></a></template>
                        <template x-if="!r.enlace"><span x-text="r.fuente"></span></template>
                        <span x-show="r.fecha"> · <span x-text="r.fecha"></span></span></span></li>
                  </template>
                </ul>
              </div>
              <div x-show="d.restriccion.datos_faltantes && d.restriccion.datos_faltantes.length">
                <h3 class="font-medium"><?= t('parcela.vacios') ?></h3>
                <ul class="mt-2 list-disc pl-5 text-sm"><template x-for="v in (d.restriccion.datos_faltantes || [])" :key="v"><li x-text="v"></li></template></ul>
              </div>
            </div>
            </details>
            <p class="mt-5 flex items-start gap-2 text-sm">
              <svg class="mt-0.5 shrink-0" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
              <span x-text="d.restriccion.aviso || '<?= e(t('p2.restr_aviso')) ?>'"></span></p>
          </div>
        </section>
      </template>

      <!-- PLAN DE PREPARACIÓN (solo si la API lo trae) -->
      <template x-if="d.plan_preparacion">
        <section aria-labelledby="plan-t">
          <div class="tarjeta tarjeta-oscura p-6 sm:p-8">
            <h2 id="plan-t" class="font-display text-2xl font-light sm:text-3xl"><?= t('p2.plan_titulo') ?></h2>
            <p class="mt-3"><span class="ia-sello" :class="planIa() ? '' : 'ia-sello-no'"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.7 4.7 1.8-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.8zM19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/></svg>
              <span x-text="planIa() ? t('ia.sello') : t('ia.sello_no')"></span></span>
              <span class="ml-2 text-sm" x-show="planIa()"><?= t('ia.plan_gota') ?></span></p>
            <p class="mt-2 text-sm leading-normal"><?= t('ia.transparencia') ?></p>
            <p class="mt-4"><span class="chip" :class="'atencion-' + d.plan_preparacion.nivel_atencion">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/></svg>
              <span><?= t('p2.plan_nivel') ?>: <strong class="font-medium" x-text="d.plan_preparacion.nivel_texto || d.plan_preparacion.nivel_atencion"></strong></span></span></p>
            <div class="mt-8 grid gap-6 lg:grid-cols-3">
              <template x-for="col in ['antes','durante','despues']" :key="col">
                <div class="rounded-2xl bg-arena p-6">
                  <h3 class="font-display text-lg font-medium" x-text="t('p2.plan_' + col)"></h3>
                  <ul class="mt-3 grid gap-3">
                    <template x-for="(a, i) in planCol(col)" :key="i">
                      <li class="text-sm"><span class="font-medium" x-text="a.accion || a"></span>
                        <span class="block" x-show="a.por_que" x-text="a.por_que"></span>
                        <span class="mt-1 inline-block rounded-full border border-azul-900/40 px-2 py-0.5 text-sm" x-show="a.prioridad"><?= t('p2.plan_prioridad') ?>: <span x-text="a.prioridad"></span></span></li>
                    </template>
                  </ul>
                </div>
              </template>
            </div>
            <details class="vermas mt-4"><summary><?= t('ver.mas') ?>: <?= t('ver.reglas_plan') ?></summary>
              <ul class="mt-2 list-disc pl-5 text-sm" x-show="d.plan_preparacion.reglas_fijas && d.plan_preparacion.reglas_fijas.length">
                <template x-for="r in (d.plan_preparacion.reglas_fijas || [])" :key="r"><li x-text="r"></li></template></ul>
              <p class="mt-3 text-sm" x-show="d.plan_preparacion.aviso" x-text="d.plan_preparacion.aviso"></p>
              <p class="mt-3 text-sm" x-show="d.plan_preparacion.generado_por"><?= t('p2.plan_generado') ?>: <span x-text="d.plan_preparacion.generado_por"></span></p>
            </details>
            <a :href="urlWhatsappPlan()" target="_blank" rel="noopener noreferrer" class="btn-pill mt-6"><?= t('p2.plan_wa') ?></a>
          </div>
        </section>
      </template>

      <!-- 3. ESTRATEGIAS -->
      <section aria-labelledby="est-t" data-recorrido="4">
        <h2 id="est-t" class="font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light"><?= t('parcela.estrategias') ?></h2>
        <p class="mt-2 lectura"><?= t('parcela.estrategias_intro') ?></p>

        <div class="mt-8 grid gap-6 lg:grid-cols-2">
          <template x-for="(e, i) in d.estrategias" :key="i">
            <article class="tarjeta tarjeta-oscura flex flex-col p-6" :class="e.mejor_encaje ? 'ring-2 ring-oliva-300' : ''">
              <header>
                <p class="flex flex-wrap items-center gap-2 text-sm">
                  <span class="inline-block h-3.5 w-3.5 rounded" :style="'background:' + colorEst(e)" aria-hidden="true"></span>
                  <span class="font-medium" x-text="etiquetaEst(e)"></span>
                  <span x-show="e.mejor_encaje" class="rounded-full bg-oliva-700 px-2.5 py-0.5 text-arena"><?= t('parcela.mejor_encaje') ?></span>
                </p>
                <h3 class="mt-1 font-display text-lg font-medium leading-snug" x-text="e.nombre"></h3>
                <ol class="mt-3 flex flex-wrap gap-2" :aria-label="e.nombre">
                  <template x-for="s in e.secuencia" :key="s.ciclo">
                    <li class="rounded-xl border px-3 py-1.5 text-sm" :class="s.suelo_desnudo ? 'border-dashed border-tierra-700' : 'border-oliva-700 bg-oliva-700/10'">
                      <span class="font-medium" x-text="s.nombre"></span>
                      <span class="block text-sm" x-text="s.suelo_desnudo ? '<?= e(t('parcela.suelo_desnudo')) ?>' : '<?= e(t('parcela.con_cobertura')) ?>'"></span>
                    </li>
                  </template>
                </ol>
              </header>
              <p class="mt-4" x-text="e.por_que"></p>

              <p class="mt-4 text-sm"><span class="font-medium"><?= t('parcela.encaje') ?>:</span> <span x-text="pct(e.encaje_prioridades) + ' %'"></span>
                <span class="block h-2 overflow-hidden rounded-full bg-azul-900/15 mt-1"><span class="block h-full rounded-full bg-oliva-700" :style="'width:' + pct(e.encaje_prioridades) + '%'"></span></span></p>

              <details class="vermas mt-4"><summary><?= t('ver.mas') ?></summary>
              <h4 class="mt-2 font-medium"><?= t('parcela.beneficios') ?> <?= info('nitrogeno') ?> <?= info('cobertura') ?></h4>
              <ul class="mt-2 grid gap-2">
                <template x-for="m in ['agua','nitrogeno','materia_organica','erosion','plagas','ingreso','forraje','encaje_hidrico']" :key="m">
                  <li class="grid grid-cols-[minmax(0,9rem)_1fr_2rem] items-center gap-2 text-sm">
                    <span x-text="nombreBen(m)"></span>
                    <span class="h-2 overflow-hidden rounded-full bg-azul-900/15"><span class="block h-full rounded-full" :style="'width:' + (e.beneficios[m]*20) + '%;background:#024B75'"></span></span>
                    <span class="text-right font-medium" x-text="e.beneficios[m] + '/5'"></span>
                  </li>
                </template>
              </ul>
              <details class="mt-4 rounded-2xl bg-arena p-3">
                <summary class="min-h-[44px] cursor-pointer font-medium"><?= t('parcela.evidencia') ?></summary>
                <ul class="mt-2 grid gap-2 text-sm">
                  <template x-for="(ev, j) in e.evidencia" :key="j">
                    <li><span x-text="ev.texto"></span>
                      <span class="block opacity-90">
                        <template x-if="ev.enlace"><a :href="ev.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ev.fuente"></a></template>
                        <template x-if="!ev.enlace"><span x-text="ev.fuente"></span></template>
                        <span x-show="ev.fecha"> · <span x-text="ev.fecha"></span></span></span></li>
                  </template>
                </ul>
              </details>
              <details class="mt-2 rounded-2xl bg-arena p-3">
                <summary class="min-h-[44px] cursor-pointer font-medium"><?= t('parcela.vacios') ?></summary>
                <ul class="mt-2 list-disc pl-5 text-sm"><template x-for="v in e.vacios" :key="v"><li x-text="v"></li></template></ul>
              </details>
              <details class="mt-2 rounded-2xl bg-arena p-3">
                <summary class="min-h-[44px] cursor-pointer font-medium"><?= t('parcela.riesgos') ?></summary>
                <ul class="mt-2 list-disc pl-5 text-sm"><template x-for="v in e.riesgos" :key="v"><li x-text="v"></li></template></ul>
              </details>
              </details>
            </article>
          </template>
        </div>

        <!-- Comparación (tabla y gráfico) plegada -->
        <details class="vermas mt-8" @toggle="$nextTick(function(){ dibujarBarras(); })"><summary><?= t('ver.mas') ?>: <?= t('ver.comparacion') ?></summary>
        <h3 class="mt-4 font-display text-xl font-medium"><?= t('parcela.tabla') ?></h3>
        <div class="mt-3 overflow-x-auto rounded-2xl ring-1 ring-azul-900/15" tabindex="0" role="region" aria-label="<?= e(t('parcela.tabla')) ?>">
          <table class="w-full min-w-[34rem] border-collapse bg-arena-50 text-left text-sm">
            <caption class="sr-only"><?= t('parcela.tabla_desc') ?></caption>
            <thead><tr class="bg-azul-900 text-arena">
              <th scope="col" class="px-3 py-3 font-medium"><?= t('parcela.criterio') ?></th>
              <template x-for="(e, i) in d.estrategias" :key="i"><th scope="col" class="px-3 py-3 font-medium" x-text="etiquetaEst(e)"></th></template>
            </tr></thead>
            <tbody>
              <tr class="border-t border-azul-900/15"><th scope="row" class="px-3 py-2 font-medium"><?= t('parcela.secuencia') ?></th>
                <template x-for="(e, i) in d.estrategias" :key="i"><td class="px-3 py-2" x-text="e.secuencia.map(function(s){return s.nombre}).join(' → ')"></td></template></tr>
              <template x-for="m in ['agua','nitrogeno','materia_organica','erosion','plagas','ingreso','forraje','encaje_hidrico']" :key="m">
                <tr class="border-t border-azul-900/15"><th scope="row" class="px-3 py-2 font-medium" x-text="nombreBen(m)"></th>
                  <template x-for="(e, i) in d.estrategias" :key="i"><td class="px-3 py-2"><span x-text="e.beneficios[m] + '/5'"></span></td></template></tr>
              </template>
              <tr class="border-t border-azul-900/15"><th scope="row" class="px-3 py-2 font-medium"><?= t('parcela.encaje') ?></th>
                <template x-for="(e, i) in d.estrategias" :key="i"><td class="px-3 py-2 font-medium" x-text="pct(e.encaje_prioridades) + ' %'"></td></template></tr>
            </tbody>
          </table>
        </div>

        <!-- Gráfico -->
        <h3 class="mt-8 font-display text-xl font-medium"><?= t('parcela.grafico') ?></h3>
        <p class="mt-1 text-sm"><?= t('parcela.grafico_desc') ?></p>
        <div class="mt-3 rounded-2xl bg-arena-50 p-3 ring-1 ring-azul-900/10 sm:p-5">
          <div class="relative h-[34rem] sm:h-[32rem]"><canvas id="graf-estrategias" role="img" aria-label="<?= e(t('parcela.grafico_desc')) ?>"></canvas></div>
        </div>
        </details>
      </section>


      <!-- CALENDARIO DE SIEMBRA (52 semanas) -->
      <template x-if="cal()">
        <section aria-labelledby="cal-t">
          <h2 id="cal-t" class="font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light"><?= t('p2.cal_titulo') ?></h2>
          <p class="mt-2 lectura"><?= t('p2.cal_intro') ?></p>

          <?php $ganttClima = false; require AV_RAIZ . '/frontend/partials/gantt.php'; ?>
          <p class="mt-6" x-show="!prueba"><a class="btn-pill" href="<?= e(url('', ['route' => 'calendario', 'id' => $idParcela])) ?>"><?= t('p2.cal_completo') ?> <span aria-hidden="true">→</span></a></p>
        </section>
      </template>

      <!-- 4. PRONÓSTICO + HUMEDAD DEL SUELO -->
      <section aria-labelledby="pron-t">
        <h2 id="pron-t" class="font-display text-[clamp(1.75rem,4vw,2.75rem)] font-light"><?= t('parcela.pron_titulo') ?></h2>
        <div class="mt-8 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
          <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-6">
            <p x-show="errPron" x-cloak class="font-medium"><?= t('parcela.sin_info') ?>. <span class="font-normal"><?= t('pron.sin') ?></span></p>
            <template x-if="pron"><div>
              <p class="text-sm"><strong class="font-medium"><?= t('pron.fuente') ?></strong></p>
              <h3 class="mt-3 text-sm font-medium"><?= t('pron.mm') ?></h3>
              <div class="relative mt-1 h-48"><canvas id="graf-pron-mm" role="img" aria-label="<?= e(t('pron.mm')) ?>"></canvas></div>
              <h3 class="mt-4 text-sm font-medium"><?= t('pron.prob') ?></h3>
              <div class="relative mt-1 h-40"><canvas id="graf-pron-prob" role="img" aria-label="<?= e(t('pron.prob')) ?>"></canvas></div>
              <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded bg-azul-700" aria-hidden="true"></span><?= t('pron.dia7') ?></span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded bg-azul-300" aria-hidden="true"></span><?= t('pron.dia8') ?></span></p>
              <p class="mt-2 text-sm"><?= t('pron.nota') ?></p>
              <p class="mt-2 text-sm"><a class="enlace" target="_blank" rel="noopener noreferrer" :href="pron.fuente.enlace">Open-Meteo</a> · <span x-text="pron.atribucion"></span></p>
              <details class="vermas"><summary><?= t('ver.mas') ?>: <?= t('p2.limites') ?></summary><ul class="list-disc pl-5 text-sm"><template x-for="l in (pron.limites||[])" :key="l"><li x-text="l"></li></template></ul></details>
            </div></template>
          </div>

          <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-6">
            <h3 class="font-display text-xl font-medium"><?= t('power.titulo') ?> <?= info('raiz') ?> <?= info('et') ?></h3>
            <p x-show="errNasa" x-cloak class="mt-3 font-medium"><?= t('parcela.sin_info') ?></p>
            <template x-if="nasa"><div>
              <template x-for="k in ['GWETROOT','GWETTOP']" :key="k">
                <div class="mt-4" x-show="srcPower(k)">
                  <p class="flex items-baseline justify-between gap-3"><span class="font-medium" x-text="k === 'GWETROOT' ? '<?= e(t('power.raiz')) ?>' : '<?= e(t('power.sup')) ?>'"></span>
                    <span class="font-display text-2xl font-medium" x-text="srcPower(k) && srcPower(k).valor"></span></p>
                  <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-azul-900/15" role="img" :aria-label="'<?= e(t('power.escala')) ?>: ' + (srcPower(k) && srcPower(k).valor)">
                    <div class="h-full rounded-full bg-azul-700" :style="'width:' + (srcPower(k) ? srcPower(k).valor*100 : 0) + '%'"></div></div>
                  <p class="mt-1 text-sm"><?= t('power.escala') ?></p>
                </div>
              </template>
              <p class="mt-4 text-sm"><?= t('power.regional') ?></p>
              <p class="mt-1 text-sm" x-show="srcPower('GWETROOT')" x-cloak>
                <a class="enlace" target="_blank" rel="noopener noreferrer" :href="srcPower('GWETROOT').fuente.enlace">NASA POWER</a> ·
                <?= t('parcela.fecha') ?> <span x-text="srcPower('GWETROOT').fecha_dato"></span> · <span x-text="srcPower('GWETROOT').tipo"></span></p>
            </div></template>
          </div>
        </div>

        <!-- Huecos para fases siguientes (no se inventan datos) -->
        <!-- NDVI (HLS) + lluvia IMERG -->
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
          <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-6">
            <h3 class="font-display text-xl font-medium"><?= t('p2.ndvi_titulo') ?> <?= info('ndvi') ?></h3>
            <p x-show="!ser && !errSer" class="mt-3" role="status"><?= t('parcela.cargando') ?></p>
            <p x-show="errSer" x-cloak class="mt-3 font-medium"><?= t('parcela.sin_info') ?></p>
            <template x-if="ser">
              <div>
                <div class="relative mt-3 h-64"><canvas id="graf-ndvi" role="img" aria-label="<?= e(t('p2.ndvi_aria')) ?>"></canvas></div>
                <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                  <span class="inline-flex items-center gap-1.5"><svg width="14" height="14" viewBox="0 0 24 24" fill="#7F5D45" aria-hidden="true"><path d="M12 3l10 18H2z"/></svg><?= t('p2.ndvi_caida') ?></span>
                  <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3.5 w-5 rounded leyenda-suelo" aria-hidden="true"></span><?= t('p2.ndvi_suelo_leg') ?></span></p>
                <p class="mt-2 text-sm" x-show="caidasNdvi().length"><?= t('p2.ndvi_meses') ?>: <strong class="font-medium" x-text="caidasNdvi().map(function(i){return fmtMes(Date.parse(ser.ndvi.serie[i].fecha))}).join(', ')"></strong></p>
                <p class="mt-1 text-sm"><?= t('p2.ndvi_criterio') ?></p>
                <p class="mt-3 text-sm"><a :href="ser.ndvi.fuente.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ser.ndvi.fuente.nombre"></a>
                  · <span x-text="ser.ndvi.tipo"></span> · <span x-text="ser.ndvi.resolucion"></span></p>
                <details class="vermas"><summary><?= t('ver.mas') ?>: <?= t('p2.limites') ?></summary><ul class="list-disc pl-5 text-sm"><template x-for="l in ser.ndvi.limites" :key="l"><li x-text="l"></li></template></ul></details>
              </div>
            </template>
          </div>
          <div class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10 sm:p-6">
            <h3 class="font-display text-xl font-medium"><?= t('p2.imerg_titulo') ?></h3>
            <template x-if="ser && imergOk()">
              <div>
                <div class="relative mt-3 h-64"><canvas id="graf-imerg" role="img" aria-label="<?= e(t('p2.imerg_titulo')) ?>"></canvas></div>
                <p class="mt-3 text-sm"><a :href="ser.lluvia_imerg.fuente.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="ser.lluvia_imerg.fuente.nombre"></a>
                  · <span x-text="ser.lluvia_imerg.tipo"></span> · <span x-text="ser.lluvia_imerg.resolucion"></span></p>
              </div>
            </template>
            <p class="mt-3 text-sm" x-show="ser && !imergOk()" x-cloak><?= t('p2.imerg_proceso') ?></p>
          </div>
        </div>


      </section>

      <!-- 7. GLOSARIO -->
      <section aria-labelledby="gl-t">
        <h2 id="gl-t" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('gl.titulo') ?></h2>
        <details class="vermas mt-4"><summary><?= t('ver.mas') ?>: <?= t('ver.glosario') ?></summary>
        <dl class="mt-4 grid gap-6 md:grid-cols-2">
          <?php foreach (['sar', 'ndvi', 'raiz', 'nitrogeno', 'cobertura', 'balance', 'et', 'helada'] as $g): ?>
            <div class="tarjeta tarjeta-oscura p-6">
              <dt class="font-medium"><?= t('gl.' . $g) ?></dt>
              <dd class="mt-1 text-sm leading-relaxed"><?= t('gl.' . $g . '_t') ?></dd>
            </div>
          <?php endforeach; ?>
        </dl>
        </details>
        <p class="mt-8 text-center"><a class="enlace" href="<?= e(url('dashboard')) ?>">← <?= t('parcela.volver') ?></a></p>
      </section>
    </div>
    </template>
  </div>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
