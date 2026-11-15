<?php
/**
 * Botón fijo «¿Cómo leer esto?» con un recorrido de 4 pasos. Lo incluye footer.php.
 * Cada vista puede definir, antes de incluir el footer:
 *   $recorrido = [[selector, 'clave_titulo', 'clave_texto'], … 4 pasos];
 * y marcar los elementos con data-recorrido="1..4" (o usar cualquier selector CSS).
 * Si no define nada, se usan los pasos por defecto de la página ($pagina) de comun.*.json (rec.<pagina>.<n>.t / .x).
 * Si un selector no existe o está oculto, el paso se muestra sin resaltar nada.
 */
declare(strict_types=1);

$defectos = [
    'landing'    => ['[data-recorrido="1"]', '#como-funciona', '#fuentes', '[data-recorrido="4"]'],
    'dashboard'  => ['#dash-h1', '#dash-reg', '#dash-parcelas', '#dash-fr'],
    'mapa'       => ['main h1', 'section.mb-3', '#mapa-el', '.m-leyenda'],
    'fuentes'    => ['#fte-h1', 'main section:nth-of-type(2)', '#s-tierra', '#s-res'],
    'parcela'    => ['[data-recorrido="1"]', '[data-recorrido="2"]', '[data-recorrido="3"]', '[data-recorrido="4"]'],
];
$clavePag = isset($pagina) && isset($defectos[$pagina]) ? $pagina : null;
if (isset($recorrido) && is_array($recorrido) && count($recorrido) > 0) {
    $pasosRec = array_map(static fn(array $p): array => ['s' => (string)$p[0], 't' => t((string)$p[1]), 'x' => t((string)$p[2])], array_slice($recorrido, 0, 4));
} elseif ($clavePag !== null) {
    $pasosRec = [];
    foreach ($defectos[$clavePag] as $n => $sel) {
        $pasosRec[] = ['s' => $sel, 't' => t('rec.' . $clavePag . '.' . ($n + 1) . '.t'), 'x' => t('rec.' . $clavePag . '.' . ($n + 1) . '.x')];
    }
} else {
    $pasosRec = [];
}
if (!$pasosRec) {
    return;
}
$jsonRec = json_encode($pasosRec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div x-data="recorrido(<?= e($jsonRec) ?>)" @keydown.window="teclas($event)">
  <button type="button" class="rec-fab" x-ref="fab" aria-label="<?= e(t('rec.boton')) ?>" @click="abrir()" aria-haspopup="dialog" :aria-expanded="on ? 'true' : 'false'">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.500 9.500a2.500 2.500 0 1 1 3.500 2.300c-.7.400-1 .9-1 1.700M12 17h.01"/></svg>
    <span class="rec-fab-txt"><?= t('rec.boton') ?></span></button>
  <template x-if="on">
    <div>
      <div class="rec-velo" @click="cerrar()" aria-hidden="true"></div>
      <div class="rec-caja" x-ref="caja" role="dialog" aria-modal="true" aria-labelledby="rec-t">
        <p class="text-sm" x-text="t('rec.paso', {n: i + 1, total: pasos.length})"></p>
        <h2 id="rec-t" class="mt-1 font-display text-xl font-medium" x-text="pasos[i].t" aria-live="polite"></h2>
        <p class="mt-2 leading-relaxed" x-text="pasos[i].x"></p>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
          <button type="button" class="btn-pill btn-pill-claro ring-1 ring-azul-900/40" @click="ant()" :disabled="i === 0" :class="i === 0 ? 'opacity-50' : ''"><?= t('rec.ant') ?></button>
          <button type="button" class="btn-pill" x-ref="sig" @click="sig()" x-text="i === pasos.length - 1 ? t('rec.fin') : t('rec.sig')"></button>
          <button type="button" class="min-h-[44px] rounded-full px-3 underline underline-offset-4" @click="cerrar()"><?= t('rec.cerrar') ?></button>
        </div>
      </div>
    </div>
  </template>
</div>
