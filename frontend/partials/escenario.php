<?php
/**
 * Selector de escenario (Actual / Temporada de lluvias / Crecida) + franja fija de «Escenario simulado».
 * Cambia ?escenario= en la URL y lanza window 'av:escenario' ({detail:{escenario}}); la vista recarga sus datos.
 * Uso: <?php require AV_RAIZ . '/frontend/partials/escenario.php'; ?> dentro de <main>. Lee la URL con window.avEscenario().
 */
declare(strict_types=1);
?>
<div x-data="escenarioSel()" class="mb-4">
  <!-- Franja fija, muy visible, cuando no son datos actuales -->
  <div class="esc-franja" x-show="esc !== 'actual'" x-cloak role="status" aria-live="polite">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/></svg>
    <span><?= t('esc.franja') ?></span>
  </div>
  <div role="group" aria-label="<?= e(t('esc.titulo')) ?>" class="flex flex-wrap items-center gap-2" data-escenario-sel>
    <span class="mr-1 text-sm font-medium"><?= t('esc.titulo') ?></span>
    <?php foreach (['actual', 'lluvias', 'crecida'] as $k): ?>
      <button type="button" class="esc-pila" :aria-pressed="esc === '<?= $k ?>' ? 'true' : 'false'" @click="poner('<?= $k ?>')">
        <svg x-show="esc === '<?= $k ?>'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
        <?= t('esc.' . $k) ?></button>
    <?php endforeach; ?>
  </div>
</div>
