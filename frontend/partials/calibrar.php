<?php
/**
 * Calibración del sensor (Prototipos y desglose del mapa). Alpine: avCalibrar (gestion.js).
 * Variables antes del require:
 *   $calExpr   expresión JS con el objeto inicial {codigo, tipo, altura, umbral, lat, lon, parcela, distancia}
 *   $histExpr  expresión JS con el historial (lista de {fecha, tipo, altura_cm, umbral_cm, desde_lectura, parcela}) o '' para no mostrarlo
 *   $calMapa   true en el mapa (permite «Marcar en el mapa»)
 * Solo el equipo con sesión ve el formulario; los demás ven el historial y un enlace para iniciar sesión.
 * Fondo claro (tarjeta arena).
 */
declare(strict_types=1);
$calExpr = $calExpr ?? '{}';
$histExpr = $histExpr ?? '';
$calMapa = $calMapa ?? false;
?>
<div class="cal" x-data="avCalibrar(<?= e($calExpr) ?>)">
  <?php if ($histExpr !== ''): ?>
  <details class="text-sm" x-show="(<?= $histExpr ?> || []).length">
    <summary class="min-h-[44px] cursor-pointer py-2 font-medium" x-text="t('cal.historial', {n: (<?= $histExpr ?> || []).length})"></summary>
    <ul class="grid gap-1"><template x-for="h in (<?= $histExpr ?> || [])" :key="h.fecha"><li x-text="avCal.fila(h)"></li></template></ul>
  </details>
  <?php endif; ?>

  <template x-if="!avGestion.equipo()">
    <p class="mt-2 text-sm"><a class="underline underline-offset-4" :href="avGestion.raiz('login') + '?sig=<?= $calMapa ? 'mapa' : 'prototipos' ?>'"><?= t('cal.login') ?></a></p>
  </template>

  <template x-if="avGestion.equipo()">
    <div>
      <button type="button" class="btn-pill mt-2 w-full" @click="abrir()" :aria-expanded="abierto"><?= t('cal.abrir') ?></button>
      <form x-show="abierto" x-cloak class="mt-4 grid gap-4" @submit.prevent="guardar()" novalidate>
        <fieldset>
          <legend class="text-sm font-medium"><?= t('cal.tipo') ?></legend>
          <div class="segmented mt-2 flex flex-wrap gap-2" role="radiogroup">
            <template x-for="k in ['provisional', 'maqueta', 'real']" :key="k">
              <button type="button" role="radio" class="pill-toggle sobre-arena compacto" :aria-checked="tipo === k" :aria-pressed="tipo === k" @click="tipo = k" x-text="avCal.tipo(k)"></button>
            </template>
          </div>
          <p class="mt-2 text-sm" x-text="t('cal.tipo_nota_' + tipo)"></p>
        </fieldset>

        <div class="grid gap-3 sm:grid-cols-2" x-show="tipo !== 'provisional'">
          <label class="grid gap-1 text-sm font-medium"><?= t('cal.altura') ?>
            <input class="campo text-base" type="number" inputmode="decimal" min="5" max="400" step="0.1" x-model="altura" :disabled="usarLectura" @input="escribirAltura()"></label>
          <label class="grid gap-1 text-sm font-medium"><?= t('cal.umbral') ?>
            <input class="campo text-base" type="number" inputmode="decimal" min="1" max="399" step="0.1" x-model="umbral"></label>
        </div>
        <div x-show="tipo !== 'provisional'">
          <button type="button" class="pill-toggle sobre-arena" :aria-pressed="usarLectura" @click="tomarLectura()"><?= t('cal.usar_lectura') ?></button>
          <p class="mt-1 text-sm"><?= t('cal.usar_lectura_nota') ?></p>
        </div>

        <fieldset>
          <legend class="text-sm font-medium"><?= t('cal.ubicacion') ?></legend>
          <div class="mt-2 grid grid-cols-2 gap-3">
            <label class="grid gap-1 text-sm"><?= t('cal.lat') ?><input class="campo text-base" type="number" inputmode="decimal" step="0.000001" x-model="lat"></label>
            <label class="grid gap-1 text-sm"><?= t('cal.lon') ?><input class="campo text-base" type="number" inputmode="decimal" step="0.000001" x-model="lon"></label>
          </div>
          <div class="mt-2 flex flex-wrap gap-2">
            <button type="button" class="pill-toggle sobre-arena compacto" @click="usarGps()"><?= t('ges.usar_gps') ?></button>
            <?php if ($calMapa): ?>
              <button type="button" class="pill-toggle sobre-arena compacto" @click="$dispatch('av:marcar-punto', {cb: (la, lo) => ponerPunto(la, lo)})"><?= t('cal.marcar_mapa') ?></button>
            <?php endif; ?>
          </div>
        </fieldset>

        <label class="grid gap-1 text-sm font-medium"><?= t('cal.parcela') ?>
          <select class="campo text-base" x-model="parcela">
            <option value=""><?= t('cal.sin_parcela') ?></option>
            <template x-for="p in parcelas" :key="p.id"><option :value="String(p.id)" x-text="p.nombre" :selected="String(p.id) === parcela"></option></template>
          </select></label>

        <p class="text-sm" x-show="aviso" x-text="aviso" role="status"></p>
        <p class="rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="error" x-text="error" role="alert"></p>
        <button type="submit" class="btn-pill w-full" :disabled="guardando" x-text="guardando ? t('ges.guardando') : t('cal.guardar')"></button>
      </form>

      <!-- Antes y después en la parcela vinculada -->
      <template x-if="res">
        <div class="mt-4 rounded-2xl bg-arena p-4 text-sm" role="status">
          <p class="font-medium" x-text="t('cal.ok', {t: avCal.tipo(res.calibracion.tipo)}) + (res.calibracion.altura_cm != null ? ' · ' + t('cal.medidas', {a: res.calibracion.altura_cm, u: res.calibracion.umbral_cm}) : '')"></p>
          <template x-if="res.antes && res.despues">
            <table class="mt-2 w-full text-left">
              <thead><tr><th class="py-1 font-medium"></th><th class="py-1 font-medium"><?= t('cal.antes') ?></th><th class="py-1 font-medium"><?= t('cal.despues') ?></th></tr></thead>
              <tbody>
                <tr><th class="py-1 font-normal"><?= t('cal.f_indice') ?></th><td x-text="res.antes.indice"></td><td class="font-medium" x-text="res.despues.indice"></td></tr>
                <tr><th class="py-1 font-normal"><?= t('cal.f_estado') ?></th><td x-text="res.antes.etiqueta"></td><td class="font-medium" x-text="res.despues.etiqueta"></td></tr>
                <tr><th class="py-1 font-normal"><?= t('cal.f_rec') ?></th><td x-text="res.antes.sugerido"></td><td class="font-medium" x-text="res.despues.sugerido"></td></tr>
                <tr><th class="py-1 font-normal"><?= t('cal.f_plan') ?></th><td x-text="res.antes.plan ? t('cal.plan_' + res.antes.plan) : '—'"></td><td class="font-medium" x-text="res.despues.plan ? t('cal.plan_' + res.despues.plan) : '—'"></td></tr>
              </tbody>
            </table>
          </template>
          <p class="mt-2" x-show="!res.parcela_id"><?= t('cal.sin_parcela_nota') ?></p>
        </div>
      </template>
    </div>
  </template>
</div>
