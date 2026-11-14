<?php
/**
 * Constantes de AquaViva. Los pesos y reglas del motor se añaden en la Fase 4
 * (comentados como «propuesta inicial, calibrar»).
 */
declare(strict_types=1);

const AV_VERSION = '0.1.0';

/** Carpeta temporal escribible (en Vercel solo /tmp lo es). */
function dirTemporal(): string
{
    $d = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'aquaviva';
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}
