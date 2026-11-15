<?php
/**
 * Indicador de transparencia del sensor (ficha, panel y prototipos). Alpine.
 * Variables antes del require:
 *   $sensorExpr  expresión JS con el objeto de estado (api: sensor / estado_sensor), p. ej. 'd.sensor'
 *   $serieExpr   expresión JS con la serie de 24 h o '' para no dibujar la gráfica
 *   $canvasId    expresión JS del id del canvas (si hay gráfica)
 *   $compacto    true en el panel (sin gráfica ni explicación larga)
 * Estados: usado · calibracion_pendiente · sin_eco · sin_conexion (ver backend/models/SensorEstado.php).
 */
declare(strict_types=1);
$sensorExpr = $sensorExpr ?? 'd.sensor';
$serieExpr = $serieExpr ?? '';
$canvasId = $canvasId ?? "'sen-graf'";
$compacto = $compacto ?? false;
$S = $sensorExpr;
?>
<template x-if="<?= $S ?>">
  <div class="sen-caja" :class="'sen-' + <?= $S ?>.estado">
    <div class="flex flex-wrap items-center gap-3">
      <span class="sen-chip" :class="'sen-chip-' + <?= $S ?>.estado">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="avSensor.icono(<?= $S ?>.estado)"></svg>
        <span x-text="avSensor.titulo(<?= $S ?>)"></span>
      </span>
      <span class="text-sm" x-text="<?= $S ?>.codigo"></span>
    </div>
    <p class="mt-2 text-sm leading-normal" x-text="avSensor.detalle(<?= $S ?>)"></p>
    <p class="mt-1 text-sm leading-normal" x-show="<?= $S ?>.ultima" x-text="avSensor.ultima(<?= $S ?>)"></p>
    <p class="mt-1 text-sm leading-normal" x-show="avSensor.calibracion(<?= $S ?>)">
      <span class="sen-prov" x-show="<?= $S ?>.calibracion && <?= $S ?>.calibracion.modo === 'provisional'" x-text="t('sen.prov_etq')"></span>
      <span x-text="avSensor.calibracion(<?= $S ?>)"></span></p>
    <p class="mt-1 text-sm font-medium" x-show="<?= $S ?>.indice_sin_sensor !== undefined && <?= $S ?>.indice_sin_sensor !== null"
       x-text="t('sen.sin_sensor', {i: <?= $S ?>.indice_sin_sensor})"></p>
    <?php if (!$compacto): ?>
    <details class="mt-2 text-sm" x-show="(<?= $S ?>.lecturas_usadas || []).length">
      <summary class="min-h-[44px] cursor-pointer py-2 font-medium" x-text="t('sen.usadas_t', {n: (<?= $S ?>.lecturas_usadas || []).length})"></summary>
      <ul class="grid gap-1"><template x-for="l in (<?= $S ?>.lecturas_usadas || [])" :key="l.ts"><li x-text="avSensor.lectura(l)"></li></template></ul>
      <p class="mt-1" x-text="t('sen.usadas_nota')"></p>
    </details>
    <?php endif; ?>
    <?php if (!$compacto && $serieExpr !== ''): ?>
      <div class="mt-4" x-show="(<?= $serieExpr ?> || []).length" x-init="$nextTick(() => avSensor.dibujar(<?= $canvasId ?>, <?= $serieExpr ?>, <?= $S ?>))">
        <p class="text-sm font-medium" x-text="t('sen.grafica_t')"></p>
        <div class="relative mt-2 h-48 sm:h-40"><canvas :id="<?= $canvasId ?>" role="img" :aria-label="t('sen.grafica_aria')"></canvas></div>
        <p class="mt-1 text-sm" x-text="t('sen.grafica_nota')"></p>
      </div>
    <?php endif; ?>
  </div>
</template>
