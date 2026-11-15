<?php
/**
 * <head> común + apertura de <body>. footer.php cierra </body></html>.
 * Variables opcionales antes del require: $titulo, $descripcion, $pagina, $bodyClass, $headExtra (HTML).
 * Contrastes WCAG calculados (texto normal ≥ 4.5): ver docs/REFERENCIAS.md y el informe de Fase 5.
 */
declare(strict_types=1);
require_once AV_RAIZ . '/backend/utils/i18n.php';
$lang = av_lang();
$titulo = $titulo ?? t('app.nombre');
$descripcion = $descripcion ?? t('app.lema');
$bodyClass = $bodyClass ?? '';
// App de un solo usuario (sin login): cualquiera puede editar; las escrituras van por el servidor con límite por IP.
$avSesion = null;
?><!doctype html>
<html lang="<?= e($lang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo === t('app.nombre') ? $titulo : $titulo . ' · ' . t('app.nombre')) ?></title>
  <meta name="description" content="<?= e($descripcion) ?>">
  <?php $avCanon = 'https://aquaviva.space' . (($_GET['route'] ?? '') !== '' && preg_match('/^[a-z]+$/', (string)$_GET['route']) ? '/?route=' . $_GET['route'] : '/'); ?>
  <link rel="canonical" href="<?= e($avCanon) ?>">
  <meta property="og:url" content="<?= e($avCanon) ?>">
  <meta property="og:title" content="<?= e($titulo) ?>">
  <meta property="og:description" content="<?= e($descripcion) ?>">
  <meta property="og:site_name" content="AquaViva">
  <meta name="theme-color" content="#113348">
  <link rel="icon" type="image/png" href="<?= e(asset('img/gota.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@300;400;500;600&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            'azul-900': '#113348', 'azul-800': '#0A3F5E', 'azul-700': '#024B75', 'azul-300': '#8FB8D1',
            'arena': '#ECE2CC', 'arena-50': '#F6F1E4', 'arena-300': '#D8CBAA',
            /* oliva #657046 = relleno/ícono; para TEXTO o botón con texto crema usar oliva-700 (5.80:1) */
            'oliva': '#657046', 'oliva-700': '#4F5936', 'oliva-300': '#A9B67F',
            /* tierra #7F5D45 sobre arena = 4.59:1 (AA); tierra-700 para texto pequeño */
            'tierra': '#7F5D45', 'tierra-700': '#6B4C37', 'tierra-300': '#D2B195'
          },
          fontFamily: {
            display: ['Manrope', 'system-ui', 'sans-serif'],
            sans: ['Inter', 'system-ui', 'sans-serif']
          },
          boxShadow: { pill: '0 8px 30px -8px rgba(17,51,72,.35)' }
        }
      }
    };
  </script>
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <?= i18n_js() ?>
  <?php
  // Nombres de los cultivos agregados por el equipo (tabla cultivos): así todas las vistas los rotulan sin tocar código
  $avNombresCultivos = [];
  try {
      if (in_array($pagina ?? '', ['mapa', 'dashboard', 'calendario', 'rotacion'], true)) {
          require_once AV_RAIZ . '/backend/config/database.php';
          foreach (pdo()->query('select slug, nombre, nombre_en from public.cultivos where personalizado')->fetchAll() as $c) {
              $avNombresCultivos['cultivo.' . $c['slug']] = $lang === 'en' ? ($c['nombre_en'] ?: $c['nombre']) : $c['nombre'];
          }
      }
  } catch (Throwable) {
      $avNombresCultivos = [];
  }
  ?>
  <script>window.AV_I18N = Object.assign(<?= json_encode((object)$avNombresCultivos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>, window.AV_I18N || {}); window.AV_EQUIPO = true; window.AV_RAIZ = <?= json_encode(url(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;</script>

  <script defer src="<?= e(asset('js/app.js')) ?>"></script>
  <?= $headExtra ?? '' ?>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
</head>
<body class="<?= str_contains($bodyClass, 'vista-app') ? '' : 'bg-arena text-azul-900 ' ?>font-sans antialiased <?= e($bodyClass) ?>">
<a href="#contenido" class="skip-link"><?= t('nav.saltar') ?></a>
