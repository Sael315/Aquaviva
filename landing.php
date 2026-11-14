<?php
/** Landing provisional (Fase 1). El diseño VERDA llega en la Fase 5. */
declare(strict_types=1);
$titulo = 'AquaViva';
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo) ?></title>
  <style>
    :root { --azul-900:#113348; --arena:#ECE2CC; --oliva:#657046; }
    body { margin:0; min-height:100vh; display:grid; place-items:center; background:var(--azul-900);
           color:var(--arena); font-family:system-ui, sans-serif; padding:16px; box-sizing:border-box; }
    main { max-width:40rem; text-align:center; }
    h1 { font-weight:300; font-size:clamp(2.5rem, 6vw, 4.5rem); margin:0 0 .5rem; }
    p { line-height:1.6; }
    small { display:block; margin-top:2rem; opacity:.85; }
  </style>
</head>
<body>
  <main>
    <h1>AquaViva</h1>
    <p>Sembrar lo correcto, en el momento correcto.<br>Apoyo a la rotación de cultivos con datos satelitales para Mao, Valverde.</p>
    <p>En construcción.</p>
    <small>Proyecto independiente para NASA Space Apps Challenge 2026. No está afiliado ni respaldado por la NASA.<br>
    Independent project for the NASA Space Apps Challenge 2026. Not affiliated with or endorsed by NASA.</small>
  </main>
</body>
</html>
