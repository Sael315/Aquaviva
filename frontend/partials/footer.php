<?php
/** Pie de página común. Cierra <body> y <html> (los abre head.php). */
declare(strict_types=1);
$fuentesPie = [
    ['NASA OPERA DSWx-S1', 'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1'],
    ['NASA GPM IMERG', 'https://gpm.nasa.gov/data/imerg'],
    ['NASA POWER', 'https://power.larc.nasa.gov'],
    ['NASADEM', 'https://lpdaac.usgs.gov/products/nasadem_hgtv001/'],
    [t('footer.noaa'), 'https://open-meteo.com/en/docs/gfs-api'],
];
?>
<footer class="mt-0 bg-azul-900 text-arena">
  <div class="mx-auto max-w-6xl px-5 py-12 sm:px-8">
    <nav class="pie-nav mb-10 border-b border-arena/20 pb-6" aria-label="<?= e(t('footer.nav')) ?>">
      <ul class="flex flex-wrap gap-x-6 gap-y-1 text-base">
        <?php foreach (['' => 'nav.inicio', 'dashboard' => 'nav.panel', 'mapa' => 'nav.mapa', 'calendario' => 'nav.calendario', 'rotacion' => 'nav.rotacion', 'prototipos' => 'nav.prototipos', 'fuentes' => 'nav.fuentes', 'sobre' => 'nav.sobre'] as $r => $k): ?>
          <li><a href="<?= e(url($r)) ?>"><?= t($k) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <div class="grid gap-10 lg:grid-cols-[1.2fr_1fr]">
      <div>
        <h2 class="font-display text-sm font-medium text-arena/80"><?= t('footer.datos') ?></h2>
        <ul class="mt-3 flex flex-wrap gap-x-2 gap-y-2 text-sm leading-relaxed">
          <?php foreach ($fuentesPie as $i => [$nombre, $href]): ?>
            <li class="flex items-center gap-2">
              <a href="<?= e($href) ?>" target="_blank" rel="noopener noreferrer" class="min-h-[24px] underline decoration-arena/40 underline-offset-4 hover:decoration-arena"><?= e($nombre) ?></a>
              <?php if ($i < count($fuentesPie) - 1): ?><span aria-hidden="true" class="text-arena/50">·</span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-4 text-sm">
          <a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer" class="underline decoration-arena/40 underline-offset-4 hover:decoration-arena"><?= e(t('footer.openmeteo')) ?></a>
        </p>
        <?php if (empty($avSesion)): ?>
          <p class="mt-4 text-sm"><a href="<?= e(url('login')) ?>" rel="nofollow" class="text-arena/80 underline decoration-arena/30 underline-offset-4 hover:decoration-arena"><?= t('eq.acceso') ?></a></p>
        <?php else: ?>
          <form method="post" action="<?= e(url('login', ['sig' => in_array($pagina ?? '', ['mapa', 'dashboard', 'prototipos', 'rotacion'], true) ? $pagina : 'mapa'])) ?>" class="mt-4 flex flex-wrap items-center gap-3 text-sm">
            <span><?= t('eq.sesion', ['c' => $avSesion['correo']]) ?></span>
            <a href="<?= e(url('moderacion')) ?>" class="min-h-[44px] underline underline-offset-4"><?= t('mod.enlace') ?></a>
            <input type="hidden" name="accion" value="salir">
            <button type="submit" class="min-h-[44px] underline underline-offset-4"><?= t('eq.salir') ?></button>
          </form>
        <?php endif; ?>
      </div>
      <div class="flex flex-col gap-4 lg:items-end">
        <img src="<?= e(asset('img/logo_agrobyterd.png')) ?>" alt="AgroByteRD" class="h-14 w-auto" width="150" height="60" loading="lazy">
        <p class="text-sm lg:text-right"><?= t('footer.desarrollado') ?></p>
      </div>
    </div>
    <div class="mt-10 flex flex-col gap-4 border-t border-arena/20 pt-6 sm:flex-row sm:items-center sm:justify-between">
      <p class="max-w-2xl text-sm leading-relaxed text-arena/90"><?= t('aviso.no_afiliacion') ?></p>
      <div class="flex items-center gap-3">
        <img src="<?= e(asset('img/logo_aquaviva_crema.png')) ?>" alt="AquaViva" class="h-8 w-auto" width="72" height="32" loading="lazy">
        <span class="ia-etiqueta ia-etiqueta-oscura"><?= t('footer.logo_ia') ?></span>
      </div>
    </div>
  </div>
</footer>
<?php require __DIR__ . '/recorrido.php'; ?>
</body>
</html>
