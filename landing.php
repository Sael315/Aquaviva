<?php
/** Landing de AquaViva (Fase 5, estilo VERDA). Se carga desde index.php (url(), asset(), e() ya existen). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';
$pagina = 'landing';
$titulo = t('app.nombre');
$descripcion = t('app.lema');

$fotoAutor = 'Eyestetix Studio';

$fuentes = [
    ['fuentes.dswx', 'fuentes.dswx_t', 'https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1', 'fuentes.nasa'],
    ['fuentes.imerg', 'fuentes.imerg_t', 'https://gpm.nasa.gov/data/imerg', 'fuentes.nasa'],
    ['fuentes.power', 'fuentes.power_t', 'https://power.larc.nasa.gov', 'fuentes.nasa'],
    ['fuentes.nasadem', 'fuentes.nasadem_t', 'https://lpdaac.usgs.gov/products/nasadem_hgtv001/', 'fuentes.nasa'],
    ['fuentes.gfs', 'fuentes.gfs_t', 'https://open-meteo.com/en/docs/gfs-api', 'fuentes.noaa'],
];

$headExtra = '<style>main .seccion{padding-block:64px}@media(min-width:1024px){main .seccion{padding-block:96px}}main .contenedor{max-width:1200px}.lectura{max-width:65ch}</style>';

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido">

  <!-- HERO: foto dentro de marco redondeado. REEMPLAZAR por foto propia de Mao -->
  <!-- REEMPLAZAR por foto propia de Mao (public/images/hero.jpg; créditos en docs/REFERENCIAS.md) -->
  <section class="hero p-3 sm:p-4" data-recorrido="1">
    <div class="relative isolate flex min-h-[calc(100svh-24px)] flex-col justify-between overflow-hidden rounded-[28px] bg-azul-900 text-arena sm:rounded-[32px] lg:min-h-[calc(100svh-32px)]">
      <img src="<?= e(asset('public/images/hero.jpg')) ?>" alt="<?= e(t('hero.foto_alt')) ?>"
           class="absolute inset-0 -z-20 h-full w-full object-cover" width="2000" height="1125" fetchpriority="high">
      <div class="absolute inset-0 -z-10 bg-gradient-to-b from-azul-900/80 via-azul-900/35 to-azul-900/90" aria-hidden="true"></div>

      <div class="px-5 pt-28 sm:px-10 sm:pt-32 lg:px-14">
        <p class="pildora-vidrio hero-entra"><?= e(t('hero.eyebrow')) ?></p>
        <h1 class="hero-entra hero-entra-2 mt-5 max-w-4xl font-display font-light leading-[1.05] tracking-tight text-[clamp(2.5rem,7vw,4.5rem)]">
          <?= t('hero.l1') ?><br><?= t('hero.l2') ?>
        </h1>
      </div>

      <div class="grid gap-6 px-5 pb-5 pt-12 sm:px-10 sm:pb-8 lg:grid-cols-[minmax(0,22rem)_minmax(0,26rem)] lg:items-end lg:justify-between lg:px-14 lg:pb-10">
        <div class="vidrio flex items-center gap-4 rounded-3xl p-4 sm:p-5">
          <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-arena/15" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"><path d="M12 3.5c3 4 5.5 6.6 5.5 9.8a5.5 5.5 0 0 1-11 0C6.5 10.100 9 7.500 12 3.500Z"/><path d="M9.5 14.500c1 1 4 1 5 0"/></svg>
          </span>
          <p class="text-base leading-snug"><span class="font-display text-3xl font-medium sm:text-4xl">9</span> <?= t('hero.dato') ?></p>
        </div>
        <div class="lg:justify-self-end">
          <p class="max-w-md text-base leading-relaxed text-arena"><?= t('hero.parrafo') ?></p>
          <a href="<?= e(url('', ['route' => 'dashboard'])) ?>" class="btn-pill mt-4 w-full sm:w-auto" data-recorrido="4"><?= t('hero.cta') ?> <span aria-hidden="true">→</span></a>
        </div>
        <p class="text-sm text-arena/90 lg:col-span-2"><?= t('hero.foto_credito', ['autor' => $fotoAutor]) ?></p>
      </div>
    </div>
  </section>

  <!-- SOBRE AQUAVIVA (editorial): logo y texto a la izquierda, video a la derecha (una columna en el celular) -->
  <?php
  // ID del video de YouTube (youtube.com/watch?v=ID, youtu.be/ID o youtube.com/shorts/ID). Vacío = marcador «Video próximamente».
  $avVideos = ['es' => 'rJRto91pBjk', 'en' => '9FFlu_jPYh4'];   // ES: youtube.com/watch?v=rJRto91pBjk · EN: youtube.com/watch?v=9FFlu_jPYh4
  $avVideoId = $avVideos[av_lang()] ?? $avVideos['es'];
  ?>
  <section class="seccion bg-arena" id="sobre-aquaviva">
    <div class="contenedor grid items-center gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,8fr)] lg:gap-12">
      <div>
        <h2 class="font-display text-sm font-medium text-tierra-700"><?= t('sobre.etiqueta') ?></h2>
        <figure class="mt-6 inline-block">
          <img src="<?= e(asset('img/logo_aquaviva.png')) ?>" alt="<?= e(t('sobre.logo_alt')) ?>" class="h-auto w-56 max-w-full" width="460" height="201" loading="lazy">
          <figcaption class="mt-2"><span class="ia-etiqueta"><?= t('sobre.logo_ia') ?></span></figcaption>
        </figure>
        <p class="mt-8 font-display text-[clamp(1.375rem,2.6vw,2rem)] font-light leading-snug text-azul-900">
          <?= t('sobre.a') ?>
          <span class="text-oliva-700"><?= t('sobre.b') ?></span><?= t('sobre.c') ?>
        </p>
      </div>
      <div x-data="{ v: '<?= e(av_lang()) ?>', ids: <?= e(json_encode($avVideos)) ?> }">
      <div class="mb-3 flex flex-wrap items-center justify-end gap-2" role="group" aria-label="<?= e(t('sobre.video_idioma')) ?>">
        <span class="mr-1 text-sm font-medium text-azul-900"><?= t('sobre.video_idioma') ?></span>
        <button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="v === 'es'" @click="v = 'es'" lang="es">Español</button>
        <button type="button" class="pill-toggle sobre-arena compacto" :aria-pressed="v === 'en'" @click="v = 'en'" lang="en">English</button>
      </div>
      <div class="relative aspect-video w-full overflow-hidden rounded-[28px] bg-azul-900 shadow-pill ring-1 ring-azul-900/15">
        <?php if ($avVideoId !== '' && preg_match('/^[A-Za-z0-9_-]{11}$/', $avVideoId)): ?>
          <iframe class="absolute inset-0 h-full w-full" src="https://www.youtube-nocookie.com/embed/<?= e($avVideoId) ?>" :src="'https://www.youtube-nocookie.com/embed/' + ids[v]" title="<?= e(t('sobre.video_titulo')) ?>"
                  loading="lazy" allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
        <?php else: ?>
          <div class="absolute inset-0 grid place-items-center text-arena" role="img" aria-label="<?= e(t('sobre.video_pronto')) ?>">
            <div class="text-center">
              <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-arena/15 ring-2 ring-arena/60" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.5v13l11-6.5z"/></svg></span>
              <p class="mt-4 font-display text-xl font-medium"><?= t('sobre.video_pronto') ?></p>
            </div>
          </div>
        <?php endif; ?>
      </div>
      </div>
    </div>
  </section>

  <!-- EL PROBLEMA EN MAO -->
  <section class="seccion on-dark bg-azul-900 text-arena" id="problema">
    <div class="contenedor">
      <h2 class="font-display text-[clamp(1.75rem,4vw,3rem)] font-light leading-tight"><?= t('problema.titulo') ?></h2>
      <p class="lectura mt-4 text-lg leading-relaxed text-arena/90"><?= t('problema.intro') ?></p>
      <div class="mt-10 grid gap-6 md:grid-cols-3">
        <?php foreach ([['problema.arroz', 'problema.arroz_t'], ['problema.platano', 'problema.platano_t'], ['problema.guineo', 'problema.guineo_t']] as [$a, $b]): ?>
          <article class="tarjeta border border-arena/20 bg-azul-700/50 p-6">
            <h3 class="font-display text-xl font-medium"><?= t($a) ?></h3>
            <p class="mt-3 leading-relaxed text-arena/90"><?= t($b) ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- CÓMO FUNCIONA: Agua → Suelo → Qué sembrar -->
  <section class="seccion bg-arena" id="como-funciona">
    <div class="contenedor">
      <h2 class="font-display text-[clamp(1.75rem,4vw,3rem)] font-light leading-tight"><?= t('como.titulo') ?></h2>
      <ol class="mt-10 grid gap-6 md:grid-cols-3">
        <?php
        $pasos = [
            ['como.agua', 'como.agua_t', 'bg-azul-700 text-arena', '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>'],
            ['como.suelo', 'como.suelo_t', 'bg-tierra-700 text-arena', '<path d="M3 17c3-2 6-2 9 0s6 2 9 0M3 12c3-2 6-2 9 0s6 2 9 0"/>'],
            ['como.sembrar', 'como.sembrar_t', 'bg-oliva-700 text-arena', '<path d="M12 20v-8M12 12c0-4 3-6 7-6 0 4-3 6-7 6ZM12 15c0-3-2-5-6-5 0 3 2 5 6 5Z"/>'],
        ];
        foreach ($pasos as $i => [$h, $p, $cls, $svg]): ?>
          <li class="tarjeta bg-arena-50 p-6 ring-1 ring-azul-900/10">
            <div class="flex items-center gap-3">
              <span class="grid h-12 w-12 place-items-center rounded-full <?= $cls ?>" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><?= $svg ?></svg>
              </span>
              <h3 class="font-display text-xl font-medium"><?= t($h) ?></h3>
              <?php if ($i < 2): ?><span class="ml-auto hidden text-2xl text-azul-700 md:inline" aria-hidden="true">→</span><?php endif; ?>
            </div>
            <p class="mt-4 leading-relaxed"><?= t($p) ?></p>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </section>

  <!-- FUENTES -->
  <section class="seccion on-dark bg-azul-700 text-arena" id="fuentes">
    <div class="contenedor">
      <h2 class="font-display text-[clamp(1.75rem,4vw,3rem)] font-light leading-tight"><?= t('fuentes.titulo') ?></h2>
      <p class="lectura mt-4 text-lg leading-relaxed"><?= t('fuentes.intro') ?></p>
      <ul class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($fuentes as [$n, $d, $href, $org]): ?>
          <li class="tarjeta flex flex-col bg-azul-900 p-6">
            <p class="text-sm text-arena/80"><?= t($org) ?></p>
            <h3 class="mt-1 font-display text-xl font-medium"><?= t($n) ?></h3>
            <p class="mt-3 flex-1 leading-relaxed text-arena/90"><?= t($d) ?></p>
            <a href="<?= e($href) ?>" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex min-h-[44px] items-center gap-1 self-start underline decoration-arena/50 underline-offset-4 hover:decoration-arena"><?= t('fuentes.origen') ?> <span aria-hidden="true">↗</span></a>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="mt-10"><a href="<?= e(url('fuentes')) ?>" class="btn-pill btn-pill-claro"><?= t('fuentes.ver_todas') ?> <span aria-hidden="true">→</span></a></p>
    </div>
  </section>

  <!-- EQUIPO -->
  <section class="seccion bg-arena" id="equipo">
    <div class="contenedor grid items-center gap-10 lg:grid-cols-[1fr_auto]">
      <div>
        <h2 class="font-display text-[clamp(1.75rem,4vw,3rem)] font-light leading-tight"><?= t('equipo.titulo') ?></h2>
        <p class="lectura mt-4 text-lg leading-relaxed"><?= t('equipo.texto') ?></p>
        <p class="mt-6 inline-flex items-center gap-2 rounded-full bg-oliva-700 px-5 py-3 text-arena">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
          <span><?= t('equipo.apoyo') ?></span>
        </p>
      </div>
      <img src="<?= e(asset('img/logo_agrobyterd.png')) ?>" alt="<?= e(t('equipo.logo_alt')) ?>" class="h-24 w-auto sm:h-28" width="300" height="120" loading="lazy">
    </div>
  </section>

</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
