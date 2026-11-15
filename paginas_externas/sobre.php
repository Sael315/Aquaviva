<?php
/** Sobre AquaViva: ?route=sobre. Equipo, contexto del reto, historia, cómo se hizo y uso de IA declarado. Textos en sobre.es.json / sobre.en.json (claves sob.*). */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'sobre';
$titulo = t('sob.titulo_pagina');
$descripcion = t('sob.descripcion');
$bodyClass = 'vista-app';
$fotoAutor = 'Eyestetix Studio';
$urlReto = 'https://www.spaceappschallenge.org/2026/challenges/adapting-farms-with-nasa-data/';

$recorrido = [
    ['[data-recorrido="1"]', 'sob.rec.1.t', 'sob.rec.1.x'],
    ['[data-recorrido="2"]', 'sob.rec.2.t', 'sob.rec.2.x'],
    ['[data-recorrido="3"]', 'sob.rec.3.t', 'sob.rec.3.x'],
    ['[data-recorrido="4"]', 'sob.rec.4.t', 'sob.rec.4.x'],
];

$ico = static fn(string $p, int $s = 22): string => '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';

$como = [
    ['nasa', 'M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z'],
    ['motor', 'M4 6h16M4 12h16M4 18h10M18 17l2 2 3-4'],
    ['sensor', 'M12 20v-6M8.500 9.500a5 5 0 0 1 7 0M5.500 6.500a9 9 0 0 1 13 0M12 14h.01'],
];
// Uso de IA: [clave, estado, icono]. estado: ok = en uso, pend = en integración, no = no decide.
$ia = [
    ['codigo', 'ok', 'M8 8l-4 4 4 4M16 8l4 4-4 4M13.500 5l-3 14'],
    ['gemini', 'pend', 'M12 3l1.800 5.200L19 10l-5.200 1.800L12 17l-1.800-5.200L5 10l5.200-1.800L12 3Z'],
    ['logo', 'ok', 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5'],
    ['motor', 'no', 'M12 3l8 4v5c0 5-3.500 8-8 9-4.500-1-8-4-8-9V7l8-4Z'],
];
$iaEstado = [
    'ok'   => ['bg-oliva-700 text-arena', 'M5 13l4 4L19 7'],
    'pend' => ['bg-tierra-700 text-arena', 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z'],
    'no'   => ['bg-azul-700 text-arena', 'M12 3l8 4v5c0 5-3.500 8-8 9-4.500-1-8-4-8-9V7l8-4Z'],
];

$headExtra = '<style>'
    . 'body.vista-app main.contenedor{max-width:1200px;padding-bottom:96px}'
    . 'body.vista-app main.contenedor section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section){background:transparent;padding:0;border-radius:0;margin-top:64px}'
    . '@media(min-width:1024px){body.vista-app main.contenedor section[aria-labelledby]:not(.on-dark):not(.tarjeta):not(.tarjeta section){margin-top:96px}}'
    . '.sob-mas>summary{list-style:none;cursor:pointer;min-height:44px;display:inline-flex;align-items:center;gap:8px;font-weight:500;text-decoration:underline;text-underline-offset:4px}.sob-mas>summary::-webkit-details-marker{display:none}'
    . '.sob-mas>summary::after{content:"+";font-size:1.25rem;line-height:1}.sob-mas[open]>summary::after{content:"\\2212"}</style>';

require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pt-28 sm:pt-32">

  <!-- Encabezado con foto en marco redondeado -->
  <section class="on-dark relative isolate overflow-hidden rounded-[28px] bg-azul-900 text-arena sm:rounded-[32px]" aria-labelledby="sob-h1" data-recorrido="1">
    <img src="<?= e(asset('public/images/hero.jpg')) ?>" alt="<?= e(t('hero.foto_alt')) ?>" class="absolute inset-0 -z-20 h-full w-full object-cover" width="2000" height="1125" loading="eager">
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-azul-900/70 via-azul-900/60 to-azul-900/95" aria-hidden="true"></div>
    <div class="px-6 pb-8 pt-16 sm:px-10 sm:pt-24 lg:px-14">
      <h1 id="sob-h1" class="max-w-4xl font-display text-[clamp(2rem,5.5vw,3.75rem)] font-light leading-[1.1] texto-balance"><?= t('sob.h1') ?></h1>
      <p class="lectura mt-6 text-lg leading-relaxed"><?= t('sob.lead') ?></p>
      <p class="mt-10 text-sm text-arena/90"><?= t('hero.foto_credito', ['autor' => $fotoAutor]) ?></p>
      <!-- REEMPLAZAR por foto propia de Mao (public/images/hero.jpg; créditos en docs/REFERENCIAS.md) -->
    </div>
  </section>

  <!-- Aviso destacado: no afiliación -->
  <aside class="tarjeta mt-6 flex items-start gap-4 border-4 border-arena bg-arena-50 p-6" aria-label="<?= e(t('sob.aviso_et')) ?>" role="note">
    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-azul-900 text-arena" aria-hidden="true"><?= $ico('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>', 26) ?></span>
    <p class="font-display text-lg font-medium leading-snug"><?= t('aviso.no_afiliacion') ?></p>
  </aside>

  <!-- Reto -->
  <section aria-labelledby="sob-reto">
    <h2 id="sob-reto" class="font-display text-3xl font-light sm:text-4xl"><?= t('sob.reto.h') ?></h2>
    <div class="mt-8 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
      <p class="lectura text-lg leading-relaxed"><?= t('sob.reto.t') ?></p>
      <div class="tarjeta bg-arena-50 p-6">
        <p class="font-display text-xl font-medium"><?= t('sob.reto.nombre') ?></p>
        <p class="mt-2 text-base leading-relaxed"><?= t('sob.reto.pregunta') ?></p>
        <p class="mt-4"><a class="enlace" href="<?= e($urlReto) ?>" target="_blank" rel="noopener noreferrer"><?= t('sob.reto.enlace') ?></a></p>
      </div>
    </div>
  </section>

  <!-- Historia -->
  <section aria-labelledby="sob-historia" data-recorrido="2">
    <h2 id="sob-historia" class="font-display text-3xl font-light sm:text-4xl"><?= t('sob.hist.h') ?></h2>
    <div class="mt-8 grid gap-6 md:grid-cols-2">
      <article class="tarjeta bg-arena-50 p-6">
        <h3 class="font-display text-xl font-medium"><?= t('sob.hist.mao_h') ?></h3>
        <p class="mt-3 leading-relaxed"><?= t('sob.hist.mao') ?></p>
        <details class="sob-mas mt-2"><summary><?= t('sob.ver_mas') ?></summary><p class="mt-1 leading-relaxed"><?= t('sob.hist.mao2') ?></p></details>
      </article>
      <article class="tarjeta bg-arena-50 p-6">
        <h3 class="font-display text-xl font-medium"><?= t('sob.hist.radar_h') ?></h3>
        <p class="mt-3 leading-relaxed"><?= t('sob.hist.radar') ?></p>
        <details class="sob-mas mt-2"><summary><?= t('sob.ver_mas') ?></summary><p class="mt-1 leading-relaxed"><?= t('sob.hist.radar_lim') ?></p></details>
      </article>
    </div>
  </section>

  <!-- Cómo se hizo -->
  <section aria-labelledby="sob-como">
    <h2 id="sob-como" class="font-display text-3xl font-light sm:text-4xl"><?= t('sob.como.h') ?></h2>
    <div class="mt-8 grid gap-6 md:grid-cols-3">
      <?php foreach ($como as [$k, $p]): ?>
        <article class="tarjeta bg-arena-50 p-6">
          <span class="grid h-12 w-12 place-items-center rounded-2xl bg-tierra-700 text-arena" aria-hidden="true"><?= $ico('<path d="' . $p . '"/>', 26) ?></span>
          <h3 class="mt-4 font-display text-xl font-medium"><?= t('sob.como.' . $k . '_h') ?></h3>
          <p class="mt-2 leading-relaxed"><?= t('sob.como.' . $k) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
    <p class="mt-6"><a class="enlace" href="<?= e(url('fuentes')) ?>"><?= t('sob.como.fuentes') ?></a> · <a class="enlace" href="<?= e(url('rotacion')) ?>"><?= t('sob.como.reglas') ?></a></p>
  </section>

  <!-- Equipo -->
  <section aria-labelledby="sob-equipo" data-recorrido="3">
    <h2 id="sob-equipo" class="font-display text-3xl font-light sm:text-4xl"><?= t('equipo.titulo') ?></h2>
    <p class="lectura mt-4 text-lg leading-relaxed"><?= t('sob.equipo.texto') ?></p>
    <p class="lectura mt-3 text-base leading-relaxed"><?= t('equipo.apoyo') ?></p>
    <div class="mt-8 grid gap-6 md:grid-cols-2">
      <div class="tarjeta bg-arena-50 p-6">
        <img src="<?= e(asset('img/logo_agrobyterd.png')) ?>" alt="<?= e(t('equipo.logo_alt')) ?>" class="h-20 w-auto" width="240" height="81" loading="lazy">
        <ul class="mt-5 space-y-2" role="list">
          <li class="flex items-start gap-2"><?= str_replace('<svg ', '<svg class="mt-1 shrink-0 text-tierra-700" ', $ico('<path d="M12 21s7-6 7-12a7 7 0 1 0-14 0c0 6 7 12 7 12Z"/><circle cx="12" cy="9" r="2.500"/>', 18)) ?><span><?= t('sob.equipo.mao') ?></span></li>
          <li class="flex items-start gap-2"><?= str_replace('<svg ', '<svg class="mt-1 shrink-0 text-tierra-700" ', $ico('<path d="M12 21s7-6 7-12a7 7 0 1 0-14 0c0 6 7 12 7 12Z"/><circle cx="12" cy="9" r="2.500"/>', 18)) ?><span><?= t('sob.equipo.valverde') ?></span></li>
          <li class="flex items-start gap-2"><?= str_replace('<svg ', '<svg class="mt-1 shrink-0 text-tierra-700" ', $ico('<path d="M4 20V10l8-6 8 6v10zM9 20v-6h6v6"/>', 18)) ?><span><?= t('sob.equipo.inponor') ?></span></li>
        </ul>
      </div>
      <div class="tarjeta bg-arena-50 p-6">
        <h3 class="font-display text-xl font-medium"><?= t('sob.equipo.integrantes') ?></h3>
        <?php
        // TODO Fase 9 (equipo): rellenar nombre, apellido y rol de cada integrante. Mientras esté vacío se muestra el marcador.
        $integrantes = [
            ['nombre' => '', 'apellido' => '', 'rol' => ''],
            ['nombre' => '', 'apellido' => '', 'rol' => ''],
            ['nombre' => '', 'apellido' => '', 'rol' => ''],
            ['nombre' => '', 'apellido' => '', 'rol' => ''],
        ];
        ?>
        <ul class="mt-4 grid gap-2 sm:grid-cols-2" role="list">
          <?php foreach ($integrantes as $i => $m): $vacio = trim($m['nombre'] . $m['apellido']) === ''; ?>
            <li class="rounded-2xl px-4 py-3 <?= $vacio ? 'border-2 border-dashed border-tierra-700 text-tierra-700' : 'bg-arena-50 text-azul-900' ?>">
              <span class="block font-medium"><?= $vacio ? '[' . e(t('sob.equipo.nombre_apellido')) . ' ' . ($i + 1) . ']' : e($m['nombre'] . ' ' . $m['apellido']) ?></span>
              <span class="block text-sm"><?= $vacio ? '[' . e(t('sob.equipo.rol')) . ']' : e($m['rol']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-4 text-sm"><?= t('sob.equipo.pendiente_t') ?></p>
      </div>
    </div>
  </section>

  <!-- Uso de IA declarado -->
  <section aria-labelledby="sob-ia" data-recorrido="4">
    <h2 id="sob-ia" class="font-display text-3xl font-light sm:text-4xl"><?= t('sob.ia.h') ?></h2>
    <p class="lectura mt-4 text-lg leading-relaxed"><?= t('sob.ia.intro') ?></p>
    <div class="mt-8 grid gap-6 md:grid-cols-2">
      <?php foreach ($ia as [$k, $est, $p]): [$cl, $ep] = $iaEstado[$est]; ?>
        <article class="tarjeta bg-arena-50 p-6">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="grid h-12 w-12 place-items-center rounded-2xl bg-azul-900 text-arena" aria-hidden="true"><?= $ico('<path d="' . $p . '"/>', 26) ?></span>
            <span class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full px-3 text-sm font-medium <?= $cl ?>"><?= $ico('<path d="' . $ep . '"/>', 16) ?><span><?= t('sob.ia.estado_' . $est) ?></span></span>
          </div>
          <h3 class="mt-4 font-display text-xl font-medium"><?= t('sob.ia.' . $k . '_h') ?></h3>
          <p class="mt-2 leading-relaxed"><?= t('sob.ia.' . $k) ?></p>
          <?php if ($k === 'gemini'): ?><p class="mt-3"><span class="ia-etiqueta"><?= t('sob.ia.etiqueta_gemini') ?></span></p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="tarjeta mt-6 grid items-center gap-6 bg-arena-50 p-6 sm:grid-cols-[auto_1fr]">
      <figure class="m-0">
        <img src="<?= e(asset('img/logo_aquaviva.png')) ?>" alt="<?= e(t('sobre.logo_alt')) ?>" class="h-24 w-auto sm:h-28" width="260" height="114" loading="lazy">
        <figcaption class="mt-2"><span class="ia-etiqueta"><?= t('sobre.logo_ia') ?></span></figcaption>
      </figure>
      <p class="leading-relaxed"><?= t('sob.ia.logo_t') ?></p>
    </div>
    <p class="mt-6 max-w-2xl rounded-2xl bg-oliva-700 px-5 py-3 text-base text-arena"><?= t('sob.ia.principio') ?></p>
  </section>

  <!-- Créditos -->
  <section aria-labelledby="sob-cred">
    <h2 id="sob-cred" class="font-display text-3xl font-light sm:text-4xl"><?= t('sob.cred.h') ?></h2>
    <ul class="lectura mt-6 space-y-3 text-base leading-relaxed" role="list">
      <li><?= t('sob.cred.foto') ?> <a class="enlace" href="https://unsplash.com/@eyestetix_studio" target="_blank" rel="noopener noreferrer"><?= e($fotoAutor) ?></a> · <a class="enlace" href="https://unsplash.com/photos/an-aerial-view-of-a-lush-green-rice-field-V8_5LeatPdE" target="_blank" rel="noopener noreferrer">Unsplash</a> (<a class="enlace" href="https://unsplash.com/license" target="_blank" rel="noopener noreferrer"><?= t('sob.cred.licencia') ?></a>)</li>
      <li><?= t('sob.cred.datos') ?> <a class="enlace" href="<?= e(url('fuentes')) ?>"><?= t('sob.cred.ver_fuentes') ?></a></li>
      <li><?= t('sob.cred.meteo') ?> <a class="enlace" href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo.com</a> (CC BY 4.0)</li>
    </ul>
  </section>

</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
