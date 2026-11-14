<?php
/** Página temporal para rutas cuya vista aún no existe. */
declare(strict_types=1);
http_response_code(200);
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>AquaViva · En construcción</title>
  <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#ECE2CC;color:#113348;font-family:system-ui,sans-serif;padding:16px}a{color:#024B75}</style>
</head>
<body>
  <main>
    <h1>En construcción</h1>
    <p>Esta sección estará disponible pronto. <a href="<?= e(url()) ?>">Volver al inicio</a></p>
    <small>Proyecto independiente para NASA Space Apps Challenge 2026. No está afiliado ni respaldado por la NASA.</small>
  </main>
</body>
</html>
