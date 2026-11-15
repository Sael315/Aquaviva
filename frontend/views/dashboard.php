<?php
/** Panel: ?route=dashboard. Datos de api/parcelas (Alpine, dashboard.js), se renuevan cada 60 s. */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'dashboard';
$bodyClass = 'vista-app';
$titulo = t('dash.titulo_pagina');
$descripcion = t('dash.sub');
$headExtra = '<script defer src="' . e(asset('js/dashboard.js')) . '"></script>'
    . '<style>'
    . '.dchip{display:inline-flex;align-items:center;gap:.375rem;min-height:32px;padding:3px 12px;border-radius:999px;font-size:.875rem;line-height:1.25;border:1.5px solid transparent;color:#ECE2CC}'
    . '.dchip-seco{background:#6B4C37}.dchip-optimo{background:#4F5936}.dchip-humedo{background:#024B75}'
    . '.dchip-saturado{background:repeating-linear-gradient(135deg,#113348 0 8px,#0A3F5E 8px 16px)}'
    . '.dchip-insuficiente{background:transparent;border-style:dashed;border-color:#113348;color:#113348}'
    . '.dchip-conf{background:transparent;border-color:rgba(17,51,72,.55);color:#113348}'
    . '.dchip-r-ok{background:#D8CBAA;border-color:#4F5936;color:#113348}.dchip-r-prec{background:#D8CBAA;border-color:#6B4C37;color:#113348}'
    . '.dchip-r-rest{background:#6B4C37;color:#ECE2CC}.dchip-r-no{background:#113348;color:#ECE2CC}'
    . '.dchip-ejemplo{background:#ECE2CC;border-color:#113348;color:#113348}'
    . '.dchip-on{background:#4F5936}.dchip-down{background:#6B4C37}.dchip-off{background:transparent;border-style:dashed;border-color:#113348;color:#113348}'
    . '.pila{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border-radius:999px;border:1.5px solid rgba(17,51,72,.4);background:#F6F1E4;color:#113348;font-weight:500;font-size:.9375rem;gap:.4rem}'
    . '.pila[aria-pressed=true]{background:#024B75;border-color:#024B75;color:#ECE2CC}'
    . '.dsk{background:rgba(17,51,72,.12);border-radius:12px}'
    . '</style>';

$ico = static fn(string $p, int $s = 16, string $sw = '2'): string =>
    '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pb-20 pt-28 sm:pt-32"
      x-data="dashboardVista({lang: '<?= e(av_lang()) ?>', raiz: '<?= e(url()) ?>'})">
  <?php require AV_RAIZ . '/frontend/partials/escenario.php'; ?>

  <!-- Encabezado: la pregunta -->
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-12" aria-labelledby="dash-h1">
    <p class="text-sm text-arena/90" x-text="fechaHoy()"><?= t('dash.titulo_pagina') ?></p>
    <h1 id="dash-h1" class="mt-3 max-w-3xl font-display text-[clamp(2.25rem,6.5vw,4.25rem)] font-light leading-[1.05]"><?= t('dash.pregunta') ?></h1>
    <p class="mt-5 max-w-2xl text-lg leading-relaxed"><?= t('dash.sub') ?></p>
    <p class="mt-6 flex max-w-2xl items-start gap-2 rounded-2xl bg-arena px-4 py-3 text-azul-900">
      <?= str_replace('<svg ', '<svg class="mt-0.5 shrink-0 text-tierra-700" ', $ico('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>', 20)) ?>
      <span><?= t('dash.ejemplo_aviso') ?></span></p>
  </section>

  <!-- Cargando: esqueleto -->
  <div x-show="cargando" role="status" aria-live="polite">
    <p class="mt-8 font-display text-lg"><?= t('dash.cargando') ?></p>
    <div class="mt-4 grid gap-5 md:grid-cols-2 lg:grid-cols-3" aria-hidden="true">
      <?php for ($i = 0; $i < 6; $i++): ?>
        <div class="tarjeta animate-pulse bg-arena-50 p-6 ring-1 ring-azul-900/10 motion-reduce:animate-none">
          <div class="dsk h-5 w-1/3"></div><div class="dsk mt-4 h-4 w-2/3"></div><div class="dsk mt-6 h-9 w-4/5"></div>
          <div class="dsk mt-4 h-4 w-full"></div><div class="mt-5 flex gap-2"><div class="dsk h-8 w-24"></div><div class="dsk h-8 w-20"></div></div>
        </div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- Error sin datos -->
  <div x-show="error && !d" x-cloak class="tarjeta mt-8 border-2 border-tierra-700 bg-arena-50 p-8" role="alert">
    <div class="flex items-start gap-3">
      <?= str_replace('<svg ', '<svg class="mt-1 shrink-0 text-tierra-700" ', $ico('<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>', 28, '1.7')) ?>
      <div>
        <h2 class="font-display text-2xl font-medium"><?= t('dash.sin_info') ?></h2>
        <p class="mt-2 max-w-xl leading-relaxed"><?= t('dash.error') ?></p>
        <button type="button" class="btn-pill mt-4" @click="reintentar()"><?= t('dash.reintentar') ?></button>
      </div>
    </div>
  </div>

  <template x-if="d">
    <div>
      <!-- Estado de actualización -->
      <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm" role="status">
        <p x-text="textoActualizado()"></p>
        <p x-show="errorViejo" x-cloak class="flex items-center gap-2 rounded-full bg-arena-300 px-3 py-1">
          <?= $ico('<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>', 16) ?>
          <span><?= t('dash.error_viejo') ?></span>
          <button type="button" class="enlace min-h-[32px] font-medium" @click="reintentar()"><?= t('dash.reintentar') ?></button></p>
      </div>

      <!-- Regiones -->
      <section class="mt-6" aria-labelledby="dash-reg">
        <h2 id="dash-reg" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.regiones') ?></h2>
        <div class="mt-4 grid gap-5 md:grid-cols-3">
          <template x-for="r in regiones()" :key="r.slug">
            <article class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10" :class="region === r.slug ? 'ring-2 ring-azul-700' : ''">
              <div class="flex items-baseline justify-between gap-3">
                <h3 class="font-display text-2xl font-medium" x-text="r.nombre"></h3>
                <p class="text-sm" x-text="nParcelas(r.parcelas)"></p>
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
              <button type="button" class="btn-pill mt-5 w-full" :class="region === r.slug ? '' : 'btn-pill-claro ring-1 ring-azul-900/30'" :aria-pressed="region === r.slug"
                      @click="alternarRegion(r.slug); $nextTick(() => document.getElementById('dash-parcelas').scrollIntoView({behavior: 'smooth', block: 'start'}))">
                <?= t('dash.parcelas') ?>: <span x-text="r.nombre"></span></button>
            </article>
          </template>
        </div>
      </section>

      <!-- Parcelas -->
      <section id="dash-parcelas" class="mt-14 scroll-mt-28" aria-labelledby="dash-par">
        <h2 id="dash-par" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.parcelas') ?></h2>

        <div class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-4">
          <div role="group" aria-label="<?= e(t('dash.filtro_region')) ?>">
            <p class="mb-1.5 text-sm font-medium"><?= t('dash.filtro_region') ?></p>
            <div class="flex flex-wrap gap-2">
              <button type="button" class="pila" :aria-pressed="region === ''" @click="region = ''"><?= t('dash.todas') ?></button>
              <template x-for="r in regiones()" :key="r.slug">
                <button type="button" class="pila" :aria-pressed="region === r.slug" @click="region = r.slug" x-text="r.nombre"></button>
              </template>
            </div>
          </div>
          <label class="grid gap-1.5 text-sm font-medium"><?= t('dash.filtro_cultivo') ?>
            <select class="campo min-w-[12rem] font-normal" x-model="cultivo">
              <option value=""><?= t('dash.todos') ?></option>
              <template x-for="c in cultivosActuales()" :key="c"><option :value="c" x-text="nCultivo(c)"></option></template>
            </select></label>
          <button type="button" class="btn-pill btn-pill-claro ring-1 ring-azul-900/30" x-show="hayFiltro()" x-cloak @click="limpiar()"><?= t('dash.quitar_filtro') ?></button>
        </div>
        <p class="mt-4 text-sm" role="status" x-text="mostrando()"></p>

        <p x-show="!filtradas().length" x-cloak class="tarjeta mt-4 bg-arena-50 p-6 ring-1 ring-azul-900/10"><?= t('dash.sin_resultados') ?></p>

        <ul class="mt-4 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
          <template x-for="p in filtradas()" :key="p.id">
            <li class="tarjeta tarjeta-oscura flex flex-col p-6">
              <div class="flex flex-wrap items-center gap-2">
                <span x-show="p.es_demo" class="dchip dchip-ejemplo">
                  <?= $ico('<path d="M4 20V10l8-6 8 6v10zM9 20v-6h6v6"/>', 14) ?>
                  <span><?= t('dash.parcela_ejemplo') ?></span></span>
                <span class="text-sm" x-text="p.region_nombre + (p.sector_nombre ? ' · ' + p.sector_nombre : '')"></span>
              </div>
              <h3 class="mt-3 text-sm font-medium" x-text="nombreCorto(p)"></h3>

              <p class="mt-4 text-sm"><?= t('dash.hoy_tiene') ?> <strong class="font-medium" x-text="nCultivo(p.cultivo_actual)"></strong></p>
              <p class="mt-1 text-sm"><?= t('dash.sugerido') ?></p>
              <p class="mt-0.5 flex items-center gap-2.5 font-display text-[1.75rem] font-medium leading-tight sm:text-3xl">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-azul-900 text-arena">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoAccion(p.accion)"></svg></span>
                <span x-text="p.cultivo_sugerido_nombre || '<?= e(t('dash.sin_info')) ?>'"></span>
              </p>
              <p class="mt-2 text-sm"><strong class="font-medium" x-text="nAccion(p.accion)"></strong></p>

              <p class="mt-3 text-sm leading-relaxed" x-show="p.ventana && p.ventana.texto">
                <span class="font-medium"><?= t('dash.ventana') ?>:</span> <span x-text="p.ventana && p.ventana.texto"></span></p>

              <ul class="mt-4 flex flex-wrap gap-2">
                <li class="dchip" :class="'dchip-' + p.estado">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoEstado(p.estado)"></svg>
                  <span><span x-text="nEstado(p.estado)"></span><span x-show="p.indice !== null && p.indice !== undefined" class="opacity-90"> (<span x-text="p.indice"></span>)</span></span></li>
                <li class="dchip dchip-conf">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" x-html="icoConf(p.confianza)"></svg>
                  <span><?= t('dash.confianza') ?>: <span x-text="nConf(p.confianza)"></span></span></li>
                <li class="dchip" :class="'dchip-' + claseRest(p)">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="icoRest(p)"></svg>
                  <span><?= t('dash.restriccion') ?>: <span x-text="nRest(p)"></span></span></li>
              </ul>

              <a :href="urlFicha(p.id)" class="btn-pill mt-auto w-full" style="margin-top:1.25rem">
                <?= t('dash.ver_ficha') ?> <span aria-hidden="true">→</span><span class="sr-only" x-text="nombreCorto(p)"></span></a>
            </li>
          </template>
        </ul>
      </section>

      <!-- Prototipos -->
      <section class="mt-14" aria-labelledby="dash-proto">
        <h2 id="dash-proto" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.proto') ?></h2>
        <p class="mt-2 max-w-2xl"><?= t('dash.proto_intro') ?></p>
        <ul class="mt-4 grid gap-5 md:grid-cols-3">
          <template x-for="x in prototipos()" :key="x.codigo">
            <li class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10">
              <div class="flex items-center justify-between gap-2">
                <p class="font-display text-xl font-medium"><span x-text="x.codigo"></span></p>
                <span class="dchip" :class="'dchip-' + claveProto(x)">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path x-show="claveProto(x) === 'on'" d="M5 13l4 4L19 7"/>
                    <path x-show="claveProto(x) === 'down'" d="M3 3l18 18M8.500 8.500a5 5 0 0 0 0 7M5 5a9 9 0 0 0 0 14"/>
                    <path x-show="claveProto(x) === 'off'" d="M6 12h12"/></svg>
                  <span x-text="nProto(x)"></span></span>
              </div>
              <p class="mt-1 text-sm" x-text="x.nombre"></p>
              <dl class="mt-4 grid gap-2 text-sm">
                <div><dt class="font-medium"><?= t('dash.p.ultima') ?></dt><dd x-text="lecturaProto(x)"></dd></div>
                <div x-show="nivelProto(x)"><dt class="font-medium"><?= t('dash.p.nivel') ?></dt><dd x-text="nivelProto(x)"></dd></div>
                <div x-show="parcelaDe(x.parcela_id)"><dt class="font-medium"><?= t('dash.p.parcela') ?></dt><dd x-text="parcelaDe(x.parcela_id)"></dd></div>
              </dl>
              <ul class="mt-4 flex flex-wrap gap-2">
                <li class="dchip dchip-r-prec">
                  <?= $ico('<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>', 14) ?>
                  <span x-text="x.ubicacion_verificada ? '<?= e(t('dash.p.ubic_si')) ?>' : '<?= e(t('dash.p.ubic_no')) ?>'"></span></li>
                <li class="dchip dchip-conf">
                  <?= $ico('<path d="M10 3h4M12 3v6l-5 9a2 2 0 0 0 2 3h6a2 2 0 0 0 2-3l-5-9"/>', 14) ?>
                  <span><?= t('dash.proto_prueba') ?></span></li>
              </ul>
            </li>
          </template>
        </ul>
      </section>

      <!-- Frescura de las fuentes -->
      <section class="mt-14" aria-labelledby="dash-fr">
        <h2 id="dash-fr" class="font-display text-[clamp(1.5rem,3.5vw,2.25rem)] font-light"><?= t('dash.frescura') ?></h2>
        <p class="mt-2 max-w-2xl"><?= t('dash.frescura_intro') ?></p>
        <div class="mt-4 grid gap-5 lg:grid-cols-[1.5fr_1fr]">
          <div class="tarjeta overflow-hidden bg-arena-50 ring-1 ring-azul-900/10">
            <h3 class="bg-azul-700 px-5 py-3 font-display text-lg font-medium text-arena"><?= t('dash.f.nasa') ?></h3>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[34rem] text-left text-sm">
                <thead><tr class="border-b border-azul-900/20">
                  <th scope="col" class="p-3 font-medium"><?= t('dash.f.producto') ?></th>
                  <th scope="col" class="p-3 font-medium"><?= t('dash.f.dato') ?></th>
                  <th scope="col" class="p-3 font-medium"><?= t('dash.f.obtenido') ?></th>
                  <th scope="col" class="p-3 font-medium"><?= t('dash.f.tipo') ?></th></tr></thead>
                <tbody>
                  <template x-for="f in nasa()" :key="f.producto">
                    <tr class="border-t border-azul-900/10 align-top">
                      <th scope="row" class="p-3 font-medium" x-text="nProducto(f.producto)"></th>
                      <td class="p-3"><span x-text="fechaCorta(f.ultimo_dato)"></span><span x-show="f.producto === 'NASADEM'" class="block text-xs"><?= t('dash.f.estatico') ?></span></td>
                      <td class="p-3" x-text="fechaHora(f.obtenido_en)"></td>
                      <td class="p-3" x-text="tipoProducto(f.producto)"></td></tr>
                  </template>
                  <tr x-show="!nasa().length"><td colspan="4" class="p-3"><?= t('dash.f.sin') ?></td></tr>
                </tbody>
              </table>
            </div>
          </div>
          <div class="tarjeta overflow-hidden bg-arena-50 ring-1 ring-azul-900/10">
            <h3 class="bg-azul-900 px-5 py-3 font-display text-lg font-medium text-arena"><?= t('dash.f.noaa') ?></h3>
            <ul class="grid gap-3 p-5 text-sm">
              <template x-for="m in pronostico()" :key="m.modelo">
                <li><p class="font-medium" x-text="nProducto(m.modelo)"></p>
                  <p><?= t('dash.f.obtenido') ?>: <span x-text="fechaHora(m.obtenido_en)"></span></p>
                  <p><?= t('dash.f.hasta') ?>: <span x-text="fechaCorta(m.hasta)"></span> · <?= t('dash.ft.pronosticado') ?></p></li>
              </template>
              <li x-show="!pronostico().length"><?= t('dash.f.sin') ?></li>
            </ul>
          </div>
        </div>
        <p class="mt-4 text-sm"><a class="enlace" href="<?= e(url('fuentes')) ?>"><?= t('dash.f.ver') ?></a></p>
      </section>

      <p class="mt-10 max-w-2xl rounded-2xl bg-oliva-700 px-5 py-3 text-arena"><?= t('dash.nosustituye') ?></p>
    </div>
  </template>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
