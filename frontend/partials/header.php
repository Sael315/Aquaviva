<?php
/** Barra flotante en píldora (VERDA). Usa $pagina (ruta activa: landing, dashboard, mapa, calendario, fuentes, sobre). */
declare(strict_types=1);
$pagina = $pagina ?? 'landing';
$enlaces = [
    'landing'    => ['', 'nav.inicio'],
    'dashboard'  => ['dashboard', 'nav.panel'],
    'mapa'       => ['mapa', 'nav.mapa'],
    'calendario' => ['calendario', 'nav.calendario'],
    'fuentes'    => ['fuentes', 'nav.fuentes'],
    'sobre'      => ['sobre', 'nav.sobre'],
];
$otro = av_lang() === 'es' ? 'en' : 'es';
?>
<header class="fixed inset-x-0 top-3 z-50 px-3 sm:px-6" x-data="{ abierto: false }" @keydown.escape.window="abierto = false">
  <div class="mx-auto max-w-6xl rounded-[28px] bg-arena/95 backdrop-blur shadow-pill ring-1 ring-azul-900/10">
    <nav class="flex items-center justify-between gap-3 px-3 py-2 lg:px-4" aria-label="<?= e(t('nav.principal')) ?>">
      <a href="<?= e(url()) ?>" class="flex min-h-[44px] items-center rounded-full px-1" aria-label="AquaViva">
        <img src="<?= e(asset('img/logo_aquaviva.png')) ?>" alt="AquaViva" class="h-9 w-auto sm:h-10" width="86" height="38">
      </a>

      <ul class="hidden items-center gap-1 lg:flex">
        <?php foreach ($enlaces as $clave => [$ruta, $txt]): $activo = ($pagina === $clave); ?>
          <li>
            <a href="<?= e(url($ruta)) ?>" <?= $activo ? 'aria-current="page"' : '' ?>
               class="nav-link <?= $activo ? 'nav-link-activo' : '' ?>"><?= t($txt) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>

      <div class="flex items-center gap-2">
        <div class="segmented hidden lg:flex" role="group" aria-label="<?= e(t('nav.idioma')) ?>" style="gap:4px">
          <?php foreach (['es' => 'ES', 'en' => 'EN'] as $cod => $et): ?>
            <a href="<?= e(av_url_idioma($cod)) ?>" hreflang="<?= $cod ?>" lang="<?= $cod ?>"
               <?= av_lang() === $cod ? 'aria-current="true"' : '' ?>
               class="pill-toggle sobre-arena compacto <?= av_lang() === $cod ? 'is-active' : '' ?>"><?= $et ?></a>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($avSesion)): ?>
          <form method="post" action="<?= e(url('login', ['sig' => in_array($pagina, ['mapa', 'dashboard', 'prototipos', 'rotacion'], true) ? $pagina : 'mapa'])) ?>" class="hidden lg:block">
            <input type="hidden" name="accion" value="salir">
            <button type="submit" class="pill-toggle sobre-arena compacto" title="<?= e($avSesion['correo']) ?>"><?= t('eq.salir') ?></button>
          </form>
        <?php endif; ?>
        <a href="<?= e(url('dashboard')) ?>" class="btn-pill hidden sm:inline-flex"><?= t('nav.cta') ?> <span aria-hidden="true">→</span></a>

        <button type="button" class="grid h-11 w-11 place-items-center rounded-full bg-azul-900 text-arena lg:hidden"
                @click="abierto = !abierto" :aria-expanded="abierto" aria-controls="menu-movil"
                :aria-label="abierto ? '<?= e(t('nav.cerrar')) ?>' : '<?= e(t('nav.menu')) ?>'">
          <svg x-show="!abierto" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
          <svg x-show="abierto" x-cloak width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
      </div>
    </nav>

    <div id="menu-movil" x-show="abierto" x-cloak x-transition.opacity.duration.150ms class="border-t border-azul-900/10 px-3 pb-3 pt-2 lg:hidden">
      <ul class="grid gap-1">
        <?php foreach ($enlaces as $clave => [$ruta, $txt]): $activo = ($pagina === $clave); ?>
          <li>
            <a href="<?= e(url($ruta)) ?>" <?= $activo ? 'aria-current="page"' : '' ?>
               class="flex min-h-[44px] items-center rounded-2xl px-4 text-base font-medium <?= $activo ? 'bg-azul-700 text-arena' : 'text-azul-900 hover:bg-azul-900/5' ?>"><?= t($txt) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="mt-3 flex items-center justify-between gap-3">
        <div class="segmented" role="group" aria-label="<?= e(t('nav.idioma')) ?>" style="gap:4px">
          <?php foreach (['es' => 'ES', 'en' => 'EN'] as $cod => $et): ?>
            <a href="<?= e(av_url_idioma($cod)) ?>" hreflang="<?= $cod ?>" lang="<?= $cod ?>"
               <?= av_lang() === $cod ? 'aria-current="true"' : '' ?>
               class="pill-toggle sobre-arena compacto <?= av_lang() === $cod ? 'is-active' : '' ?>"><?= $et ?></a>
          <?php endforeach; ?>
        </div>
        <a href="<?= e(url('dashboard')) ?>" class="btn-pill"><?= t('nav.cta') ?> <span aria-hidden="true">→</span></a>
      </div>
      <?php if (!empty($avSesion)): ?>
        <form method="post" action="<?= e(url('login', ['sig' => 'mapa'])) ?>" class="mt-3 flex items-center justify-between gap-3 text-sm text-azul-900">
          <span class="truncate"><?= t('eq.sesion', ['c' => $avSesion['correo']]) ?></span>
          <input type="hidden" name="accion" value="salir">
          <button type="submit" class="pill-toggle sobre-arena compacto flex-none"><?= t('eq.salir') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</header>
