<?php
/**
 * Moderación de reportes de agricultores (?route=moderacion). SOLO el equipo con sesión: ocultar (no borrar) reportes
 * falsos o inapropiados. Sin sesión muestra un mensaje neutro, sin redirigir ni enlazar al login (la app es pública).
 * Datos: api/moderar (RPC con el JWT del usuario y es_equipo() en la base).
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'moderacion';
$bodyClass = 'vista-app';
$titulo = t('mod.titulo');
$descripcion = t('mod.intro');
$headExtra = '<script defer src="' . e(asset('js/gestion.js')) . '"></script>';
header('X-Robots-Tag: noindex');
require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pb-24 pt-28 sm:pt-32" x-data="{
    lista: [], cargando: true, sinPermiso: false, error: '', filtro: 'todos',
    init() { this.cargar(); },
    cargar() {
      this.cargando = true;
      fetch(avGestion.raiz('api/moderar'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(r => r.json().then(j => ({ s: r.status, j })))
        .then(x => { this.cargando = false; if (x.s === 401 || x.s === 403 || (x.j && x.j.permitido === false)) { this.sinPermiso = true; return; } this.lista = (x.j && x.j.reportes) || []; })
        .catch(() => { this.cargando = false; this.error = t('ges.err_red'); });
    },
    visibles() { return this.lista.filter(r => this.filtro === 'todos' || (this.filtro === 'ocultos' ? r.oculto : !r.oculto)); },
    cambiar(r, ocultar) {
      let motivo = '';
      if (ocultar) { motivo = window.prompt(t('mod.motivo'), '') || ''; }
      avGestion.enviar('api/moderar', { id: r.id, oculto: ocultar, motivo }).then(x => {
        if (!x.ok) { this.error = avGestion.mensajeError(x); return; }
        r.oculto = ocultar; r.motivo = ocultar ? motivo : null;
      });
    }
  }">
  <section class="on-dark rounded-[28px] bg-azul-900 p-6 text-arena sm:rounded-[32px] sm:p-10" aria-labelledby="mod-h1">
    <h1 id="mod-h1" class="font-display text-3xl font-light sm:text-4xl"><?= t('mod.titulo') ?></h1>
    <p class="mt-3 max-w-[65ch] text-base leading-normal" x-show="!sinPermiso"><?= t('mod.intro') ?></p>
  </section>

  <p class="mt-8 text-base" x-show="cargando"><?= t('mod.cargando') ?></p>
  <div class="tarjeta mt-8 bg-arena-50 p-6" x-show="sinPermiso" x-cloak role="status"><p class="text-base"><?= t('mod.solo_equipo') ?></p></div>
  <p class="mt-6 rounded-2xl bg-tierra-700 px-4 py-3 text-sm text-arena" x-show="error" x-text="error" role="alert"></p>

  <section class="mt-10" aria-labelledby="mod-lista" x-show="!cargando && !sinPermiso" x-cloak>
    <h2 id="mod-lista" class="sr-only"><?= t('mod.lista') ?></h2>
    <div class="segmented flex flex-wrap gap-2" role="group" aria-label="<?= e(t('mod.filtro')) ?>">
      <?php foreach (['todos', 'visibles', 'ocultos'] as $f): ?>
        <button type="button" class="pill-toggle sobre-azul" :aria-pressed="filtro === '<?= $f ?>'" @click="filtro = '<?= $f ?>'"><?= t('mod.f_' . $f) ?></button>
      <?php endforeach; ?>
    </div>
    <p class="mt-4 text-sm" x-show="!visibles().length"><?= t('mod.vacio') ?></p>
    <ul class="mt-6 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
      <template x-for="r in visibles()" :key="r.id">
        <li class="tarjeta flex flex-col bg-arena-50 p-6" :class="r.oculto ? 'opacity-70' : ''">
          <div class="flex flex-wrap items-center gap-2">
            <p class="font-display text-xl font-medium" x-text="t('rep.e.' + r.estado)"></p>
            <span class="cul-rot" x-show="r.oculto"><?= t('mod.oculto') ?></span>
          </div>
          <p class="mt-1 text-sm" x-text="r.fecha + (r.sector ? ' · ' + r.sector : '') + ' · ' + r.lat + ', ' + r.lon"></p>
          <p class="mt-3 text-base leading-normal" x-show="r.nota" x-text="r.nota"></p>
          <div class="mt-3 grid grid-cols-3 gap-2" x-show="r.fotos.length && !r.oculto">
            <template x-for="fid in r.fotos" :key="fid"><a :href="avReportes.foto(fid, 'full')" target="_blank" rel="noopener"><img :src="avReportes.foto(fid, 'mini')" alt="" class="aspect-square w-full rounded-lg object-cover" loading="lazy"></a></template>
          </div>
          <p class="mt-2 text-sm" x-show="r.fotos.length && r.oculto" x-text="t('mod.fotos_retiradas', {n: r.fotos.length})"></p>
          <p class="mt-3 text-sm" x-show="r.nombre || r.contacto"><span class="font-medium"><?= t('mod.contacto') ?>:</span> <span x-text="[r.nombre, r.contacto].filter(Boolean).join(' · ')"></span></p>
          <p class="mt-1 text-sm" x-show="r.oculto && r.motivo" x-text="t('mod.motivo_t') + ': ' + r.motivo"></p>
          <div class="mt-auto pt-4">
            <button type="button" class="btn-pill w-full" x-show="!r.oculto" @click="cambiar(r, true)"><?= t('mod.ocultar') ?></button>
            <button type="button" class="inline-flex min-h-[44px] items-center text-base font-medium underline underline-offset-4" x-show="r.oculto" @click="cambiar(r, false)"><?= t('mod.mostrar') ?></button>
          </div>
        </li>
      </template>
    </ul>
  </section>
  <style>.cul-rot{display:inline-block;padding:1px 10px;border-radius:999px;border:1.5px dashed #6B4C37;color:#6B4C37;font-size:.8125rem;font-weight:600}</style>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
