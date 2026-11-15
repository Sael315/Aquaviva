<?php
/**
 * Registro (?route=registro): CERRADO. Solo el dueño crea cuentas del equipo (Supabase → Authentication → Users)
 * y las agrega a public.equipo. Ver la app no necesita cuenta; «Probar mi parcela» tampoco.
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';

$pagina = 'registro';
$bodyClass = 'vista-app';
$titulo = t('registro.titulo');
$descripcion = t('registro.texto');
require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pt-28 pb-24 sm:pt-32">
  <section class="tarjeta mx-auto max-w-md bg-arena-50 p-6 sm:p-10" aria-labelledby="reg-h1">
    <h1 id="reg-h1" class="font-display text-3xl font-medium"><?= t('registro.titulo') ?></h1>
    <p class="mt-4 text-base leading-normal"><?= t('registro.texto') ?></p>
    <p class="mt-3 text-base leading-normal"><?= t('registro.probar') ?></p>
    <a href="<?= e(url('mapa')) ?>" class="btn-pill mt-6 w-full"><?= t('registro.ir_mapa') ?> <span aria-hidden="true">→</span></a>
    <p class="mt-6 text-sm"><a class="underline underline-offset-4" href="<?= e(url('login')) ?>"><?= t('registro.login') ?></a></p>
  </section>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
