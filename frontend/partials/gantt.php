<?php
/**
 * Gantt de siembra (52 semanas). Parcial compartido por la ficha y la vista calendario.
 * Requiere que el x-data de la vista incluya AvGantt.mixin() (frontend/assets/js/gantt.js).
 * Variables: $ganttClima (bool) → añade temporada ciclónica y gráfico de lluvia típica alineado.
 */
declare(strict_types=1);
$ganttClima = $ganttClima ?? false;
$col = "grid-template-columns: 7.5rem repeat(' + semanas().length + ', minmax(15px, 1fr))";
?>
          <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm" aria-label="<?= e(t('p2.leyenda')) ?>">
            <li class="inline-flex items-center gap-2"><span class="cal-leg cal-bueno" aria-hidden="true"></span><?= t('p2.nivel_bueno') ?></li>
            <li class="inline-flex items-center gap-2"><span class="cal-leg cal-aceptable" aria-hidden="true"></span><?= t('p2.nivel_aceptable') ?></li>
            <li class="inline-flex items-center gap-2"><span class="cal-leg cal-riesgoso" aria-hidden="true"></span><?= t('p2.nivel_riesgoso') ?></li>
            <li class="inline-flex items-center gap-2"><span class="cal-leg agua-alta" aria-hidden="true"></span><?= t('p2.cal_agua_alta') ?></li>
            <li class="inline-flex items-center gap-2"><span class="cal-leg agua-media" aria-hidden="true"></span><?= t('p2.cal_agua_media') ?></li>
            <li class="inline-flex items-center gap-2"><span class="cal-leg agua-sin" aria-hidden="true"></span><?= t('p2.radar_gap') ?></li>
            <?php if ($ganttClima): ?>
            <li class="inline-flex items-center gap-2"><span class="cal-leg cal-ciclon" aria-hidden="true"></span><?= t('cal.ciclonica') ?></li>
            <?php endif; ?>
            <li class="inline-flex items-center gap-2"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3 7 7 .6-5.300 4.700 1.600 7.200L12 17.800 5.700 21.500l1.600-7.200L2 9.600 9 9z"/></svg><?= t('p2.cal_mejor') ?></li>
            <li class="inline-flex items-center gap-2"><span class="inline-block h-4 border-l-2 border-azul-900" aria-hidden="true"></span><?= t('p2.cal_hoy') ?></li>
          </ul>

          <div class="mt-4 overflow-x-auto rounded-2xl bg-arena-50 p-3 ring-1 ring-azul-900/10" tabindex="0" role="region" aria-label="<?= e(t('p2.cal_titulo')) ?>" data-gantt>
            <div class="cal-grid" :style="'<?= $col ?>'">
              <!-- cabecera de meses -->
              <div class="cal-lab"></div>
              <template x-for="(w, i) in semanas()" :key="'h' + i">
                <div class="cal-mes"><template x-for="m in cabMeses().filter(function(x){return x.i === i})" :key="m.mes"><span x-text="m.et"></span></template></div>
              </template>
              <?php if ($ganttClima): ?>
              <!-- temporada ciclónica (1 jun – 30 nov) -->
              <div class="cal-lab text-xs"><?= t('cal.ciclonica') ?></div>
              <template x-for="(w, i) in semanas()" :key="'c' + i">
                <div class="cal-agua" :class="ciclonica(w) ? 'cal-ciclon' : 'agua-0'" :title="ciclonica(w) ? '<?= e(t('cal.ciclonica_t')) ?>' : ''"></div>
              </template>
              <?php endif; ?>
              <!-- meses con agua detectada por el radar -->
              <div class="cal-lab text-xs"><?= t('p2.cal_agua') ?></div>
              <template x-for="(w, i) in semanas()" :key="'a' + i">
                <div class="cal-agua" :class="claseAgua(w)" :title="tituloAgua(w)"></div>
              </template>
              <!-- una fila por cultivo -->
              <template x-for="c in calLista()" :key="c.slug">
                <div style="display:contents">
                  <div class="cal-lab font-medium" x-text="c.nombre"></div>
                  <template x-for="(w, i) in c.filas" :key="c.slug + i">
                    <button type="button" class="cal-celda" :class="'cal-' + w.nivel + (esMejor(c, w) ? ' cal-mejor' : '')"
                            :title="celda(c, w)" :aria-label="celda(c, w)" @click="elegir(c, w)">
                      <svg x-show="esMejor(c, w)" width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3 7 7 .6-5.300 4.700 1.600 7.200L12 17.800 5.700 21.500l1.600-7.200L2 9.600 9 9z"/></svg>
                    </button>
                  </template>
                </div>
              </template>
              <?php if ($ganttClima): ?>
              <!-- lluvia típica semanal: p50 barras, p90 línea (mismas 52 columnas) -->
              <div class="cal-lab flex-col items-start justify-center text-xs"><span class="font-medium"><?= t('cal.lluvia') ?></span><span x-text="'0–' + climaMax() + ' mm'"></span></div>
              <div class="cal-clima" :style="'grid-column: 2 / span ' + semanas().length">
                <svg class="h-full w-full" viewBox="0 0 52 60" preserveAspectRatio="none" role="img" aria-label="<?= e(t('cal.lluvia_aria')) ?>" x-html="climaSvg()"></svg>
              </div>
              <?php endif; ?>
              <!-- línea de hoy -->
              <div class="cal-hoy" x-show="colHoy() >= 0" :style="'left:calc(7.5rem + (100% - 7.5rem) * ' + colHoy() + ' / ' + semanas().length + ')'"><span><?= t('p2.cal_hoy') ?></span></div>
            </div>
          </div>
          <?php if ($ganttClima): ?>
          <p class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
            <span class="inline-flex items-center gap-2"><span class="cal-leg" style="background:#024B75" aria-hidden="true"></span><?= t('cal.p50') ?></span>
            <span class="inline-flex items-center gap-2"><span class="inline-block h-0 w-6 border-t-2" style="border-color:#6B4C37" aria-hidden="true"></span><?= t('cal.p90') ?></span>
          </p>
          <?php endif; ?>

          <!-- detalle al tocar una celda -->
          <div class="mt-3 rounded-2xl bg-azul-900 p-4 text-arena" x-show="det" x-cloak role="status" style="box-shadow: inset 0 0 0 1px rgba(236,226,204,.4)">
            <template x-if="det">
              <div><p class="font-medium"><span x-text="det.c.nombre"></span> · <span x-text="fmtF(det.w.semana_siembra)"></span> · <span x-text="nivelTxt(det.w.nivel)"></span> (<span x-text="det.w.puntaje"></span>/100)</p>
                <p class="mt-1 text-sm" x-text="det.w.etapa_critica_y_riesgo"></p></div>
            </template>
          </div>
          <p class="mt-2 text-sm" x-show="!det"><?= t('p2.cal_toca') ?></p>

          <!-- mejores fechas -->
          <ul class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <template x-for="c in calLista()" :key="c.slug">
              <li class="rounded-2xl bg-arena-50 p-3 text-sm ring-1 ring-azul-900/10"><span class="font-medium" x-text="c.nombre"></span>
                <span class="block" x-show="c.mejor_fecha"><?= t('p2.cal_mejor') ?>: <strong class="font-medium" x-text="c.mejor_fecha && fmtF(c.mejor_fecha.semana_siembra)"></strong> (<span x-text="c.mejor_fecha && c.mejor_fecha.puntaje"></span>/100)</span>
                <span class="block" x-show="!c.mejor_fecha"><?= t('p2.cal_sin_mejor') ?></span></li>
            </template>
          </ul>

          <!-- comparar con mi plan -->
          <form class="mt-6 grid gap-4 rounded-2xl bg-arena-50 p-4 ring-1 ring-azul-900/10 sm:grid-cols-2 sm:p-6" @submit.prevent data-gantt-cmp>
            <h3 class="font-display text-xl font-medium sm:col-span-2"><?= t('p2.cmp_titulo') ?></h3>
            <label class="grid gap-1.5"><span class="font-medium"><?= t('p2.cmp_cultivo') ?></span>
              <select class="campo" x-model="plan.slug"><template x-for="c in calLista()" :key="c.slug"><option :value="c.slug" x-text="c.nombre"></option></template></select></label>
            <label class="grid gap-1.5"><span class="font-medium"><?= t('p2.cmp_fecha') ?></span>
              <input type="date" class="campo" x-model="plan.fecha" :min="semanas().length ? semanas()[0].semana_siembra : ''" :max="semanas().length ? semanas()[semanas().length-1].semana_siembra : ''"></label>
            <template x-if="cmpPlan()">
              <div class="sm:col-span-2 rounded-2xl bg-arena p-4" role="status">
                <template x-if="cmpPlan().fuera"><p><?= t('p2.cmp_fuera') ?></p></template>
                <template x-if="!cmpPlan().fuera">
                  <div>
                    <p class="font-medium"><?= t('p2.cmp_riesgo') ?>: <span x-text="nivelTxt(cmpPlan().w.nivel)"></span> (<span x-text="cmpPlan().w.puntaje"></span>/100)</p>
                    <p class="mt-1 text-sm" x-text="cmpPlan().w.etapa_critica_y_riesgo"></p>
                    <p class="mt-2" x-show="cmpPlan().igual"><?= t('p2.cmp_ya_mejor') ?></p>
                    <p class="mt-2" x-show="!cmpPlan().igual"><?= t('p2.cmp_mejor_cerca') ?>: <strong class="font-medium" x-text="fmtF(cmpPlan().mejor.semana_siembra)"></strong> (<span x-text="nivelTxt(cmpPlan().mejor.nivel)"></span>, <span x-text="cmpPlan().mejor.puntaje"></span>/100)</p>
                  </div>
                </template>
              </div>
            </template>
          </form>

          <details class="mt-4 rounded-2xl bg-arena-50 p-3 ring-1 ring-azul-900/10"><summary class="min-h-[32px] cursor-pointer font-medium"><?= t('p2.cal_fuentes') ?></summary>
            <ul class="mt-2 grid gap-1 text-sm"><template x-for="(f, i) in ((calDatos() || {}).fuentes || [])" :key="i"><li>
              <template x-if="f.enlace"><a :href="f.enlace" target="_blank" rel="noopener noreferrer" class="enlace" x-text="f.fuente"></a></template>
              <template x-if="!f.enlace"><span x-text="f.fuente"></span></template></li></template></ul>
            <h4 class="mt-3 font-medium"><?= t('p2.limites') ?></h4>
            <ul class="mt-1 list-disc pl-5 text-sm"><template x-for="l in ((calDatos() || {}).limites || [])" :key="l"><li x-text="l"></li></template></ul>
          </details>
