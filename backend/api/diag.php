<?php
/** TEMPORAL (Fase 1): comprueba el runtime de Vercel. Se borra al terminar la fase. */
declare(strict_types=1);

responderJson([
    'php' => PHP_VERSION,
    'pdo_pgsql' => extension_loaded('pdo_pgsql'),
    'pgsql' => extension_loaded('pgsql'),
    'curl' => extension_loaded('curl'),
    'pdo_drivers' => class_exists('PDO') ? PDO::getAvailableDrivers() : [],
]);
