<?php
/**
 * Entrada para Vercel (runtime vercel-php). Todas las rutas se reescriben aquí
 * (ver vercel.json) y se delega en el gestor de rutas de la raíz.
 */
declare(strict_types=1);

define('AV_BASE', '');
require __DIR__ . '/../index.php';
