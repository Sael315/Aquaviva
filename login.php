<?php
/**
 * Acceso del equipo (?route=login). Supabase Auth con correo y contraseña; el registro está cerrado (registro.php).
 * Ver la app NO requiere sesión. La sesión solo habilita guardar parcelas y cultivos y calibrar el sensor.
 * POST: iniciar sesión o salir (accion=salir). Exige el mismo origen (CSRF).
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';
require_once AV_RAIZ . '/backend/utils/sesion.php';

header('Cache-Control: private, no-store');
$destinos = ['mapa', 'dashboard', 'prototipos', 'rotacion'];
$sig = in_array($_GET['sig'] ?? '', $destinos, true) ? (string)$_GET['sig'] : 'mapa';
$error = null;
if (metodo() === 'POST') {
    if (!avMismoOrigen()) {
        $error = 'login.err_origen';
    } elseif (($_POST['accion'] ?? '') === 'salir') {
        sesionCerrar();
        header('Location: ' . url($sig));
        exit;
    } else {
        try {
            $error = sesionIniciar(trim((string)($_POST['correo'] ?? '')), (string)($_POST['clave'] ?? ''));
        } catch (Throwable) {
            $error = 'login.err_servicio';
        }
        if ($error === null) {
            header('Location: ' . url($sig));
            exit;
        }
        http_response_code(401);
    }
}

$pagina = 'login';
$bodyClass = 'vista-app';
$titulo = t('login.titulo');
$descripcion = t('login.intro');
require AV_RAIZ . '/frontend/partials/head.php';
require AV_RAIZ . '/frontend/partials/header.php';
?>
<main id="contenido" class="contenedor pt-28 pb-24 sm:pt-32">
  <section class="tarjeta mx-auto max-w-md bg-arena-50 p-6 sm:p-10" aria-labelledby="login-h1">
    <h1 id="login-h1" class="font-display text-3xl font-medium"><?= t('login.titulo') ?></h1>
    <?php if ($avSesion): ?>
      <p class="mt-4 text-base leading-normal"><?= t('login.ya', ['c' => $avSesion['correo']]) ?></p>
      <form method="post" action="<?= e(url('login', ['sig' => $sig])) ?>" class="mt-6">
        <input type="hidden" name="accion" value="salir">
        <button type="submit" class="btn-pill w-full"><?= t('login.salir') ?></button>
      </form>
    <?php else: ?>
      <p class="mt-3 text-base leading-normal"><?= t('login.intro') ?></p>
      <?php if ($error): ?>
        <p class="mt-4 rounded-2xl bg-tierra-700 px-4 py-3 text-base text-arena" role="alert"><?= t($error) ?></p>
      <?php endif; ?>
      <form method="post" action="<?= e(url('login', ['sig' => $sig])) ?>" class="mt-6 grid gap-4">
        <label class="grid gap-1 text-sm font-medium"><?= t('login.correo') ?>
          <input class="campo text-base" type="email" name="correo" autocomplete="username" required maxlength="200" value="<?= e((string)($_POST['correo'] ?? '')) ?>"></label>
        <label class="grid gap-1 text-sm font-medium"><?= t('login.clave') ?>
          <input class="campo text-base" type="password" name="clave" autocomplete="current-password" required maxlength="200"></label>
        <button type="submit" class="btn-pill mt-2 w-full"><?= t('login.entrar') ?></button>
      </form>
      <p class="mt-6 text-sm leading-normal"><?= t('login.solo_equipo') ?> <a class="underline underline-offset-4" href="<?= e(url('registro')) ?>"><?= t('login.registro_link') ?></a></p>
    <?php endif; ?>
    <p class="mt-6 text-sm"><a class="underline underline-offset-4" href="<?= e(url($sig)) ?>"><?= t('login.volver') ?></a></p>
  </section>
</main>
<?php require AV_RAIZ . '/frontend/partials/footer.php'; ?>
