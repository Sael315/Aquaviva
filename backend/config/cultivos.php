<?php
declare(strict_types=1);

/**
 * Tabla de características de cultivos (Fase 4, motor de rotación).
 *
 * VALIDEZ: ningún valor de esta tabla se verificó contra una publicación concreta.
 * Son escalas ordinales 1-5 (1 = bajo, 5 = alto) puestas por el equipo a partir de
 * literatura agronómica general. No se cita ninguna fuente que no se haya abierto y
 * comprobado. A validar con técnicos del Ministerio de Agricultura, IDIAF o la
 * asociación de productores.
 *
 * Campos:
 *  agua_necesaria 1-5 (5 = mucha agua) · tolera_encharcamiento 1-5 · tolera_sequia 1-5
 *  cobertura_suelo 1-5 (cuánto protege el suelo) · valor_forraje 1-5
 *  materia_organica 1-5 (aporte) · ruptura_plagas_arroz 1-5 (cuánto interrumpe el ciclo
 *  de plagas/enfermedades del arroz si entra después de él) · ingreso 1-5 (referencia
 *  relativa, sin precios locales)
 *  ciclo_dias: días representativos (a validar con la variedad real). En perennes
 *  (platano, guineo) es un ciclo productivo representativo (aprox. un año), no una vida útil.
 */
$f = 'Estimación del equipo a partir de literatura agronómica general. A validar con técnicos locales.';

return [
    'arroz' => [
        'nombre_es' => 'Arroz', 'nombre_en' => 'Rice', 'tipo' => 'cultivo',
        'agua_necesaria' => 5, 'fija_nitrogeno' => false, 'raiz' => 'superficial',
        'tolera_encharcamiento' => 5, 'tolera_sequia' => 1, 'ciclo_dias' => 120,
        'cobertura_suelo' => 2, 'valor_forraje' => 2, 'perenne' => false,
        'materia_organica' => 2, 'ruptura_plagas_arroz' => 1, 'ingreso' => 4,
        'fuente' => $f,
    ],
    'platano' => [
        'nombre_es' => 'Plátano', 'nombre_en' => 'Plantain', 'tipo' => 'cultivo',
        'agua_necesaria' => 4, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 1, 'tolera_sequia' => 2, 'ciclo_dias' => 365,
        'cobertura_suelo' => 4, 'valor_forraje' => 1, 'perenne' => true,
        'materia_organica' => 3, 'ruptura_plagas_arroz' => 3, 'ingreso' => 4,
        'fuente' => $f,
    ],
    'guineo' => [
        'nombre_es' => 'Guineo (banano)', 'nombre_en' => 'Banana (guineo)', 'tipo' => 'cultivo',
        'agua_necesaria' => 4, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 1, 'tolera_sequia' => 2, 'ciclo_dias' => 365,
        'cobertura_suelo' => 4, 'valor_forraje' => 1, 'perenne' => true,
        'materia_organica' => 3, 'ruptura_plagas_arroz' => 3, 'ingreso' => 4,
        'fuente' => $f,
    ],
    'habichuela' => [
        'nombre_es' => 'Habichuela', 'nombre_en' => 'Common bean (habichuela)', 'tipo' => 'cultivo',
        'agua_necesaria' => 2, 'fija_nitrogeno' => true, 'raiz' => 'media',
        'tolera_encharcamiento' => 1, 'tolera_sequia' => 2, 'ciclo_dias' => 75,
        'cobertura_suelo' => 3, 'valor_forraje' => 2, 'perenne' => false,
        'materia_organica' => 2, 'ruptura_plagas_arroz' => 5, 'ingreso' => 3,
        'fuente' => $f,
    ],
    'caupi' => [
        'nombre_es' => 'Frijol caupí', 'nombre_en' => 'Cowpea', 'tipo' => 'cultivo',
        'agua_necesaria' => 1, 'fija_nitrogeno' => true, 'raiz' => 'media',
        'tolera_encharcamiento' => 2, 'tolera_sequia' => 4, 'ciclo_dias' => 70,
        'cobertura_suelo' => 4, 'valor_forraje' => 4, 'perenne' => false,
        'materia_organica' => 3, 'ruptura_plagas_arroz' => 5, 'ingreso' => 2,
        'fuente' => $f,
    ],
    'gandul' => [
        'nombre_es' => 'Gandul', 'nombre_en' => 'Pigeon pea (gandul)', 'tipo' => 'cultivo',
        'agua_necesaria' => 1, 'fija_nitrogeno' => true, 'raiz' => 'profunda',
        'tolera_encharcamiento' => 2, 'tolera_sequia' => 5, 'ciclo_dias' => 150,
        'cobertura_suelo' => 3, 'valor_forraje' => 4, 'perenne' => false,
        'materia_organica' => 4, 'ruptura_plagas_arroz' => 4, 'ingreso' => 3,
        'fuente' => $f,
    ],
    'maiz' => [
        'nombre_es' => 'Maíz', 'nombre_en' => 'Maize', 'tipo' => 'cultivo',
        'agua_necesaria' => 3, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 2, 'tolera_sequia' => 3, 'ciclo_dias' => 110,
        'cobertura_suelo' => 3, 'valor_forraje' => 4, 'perenne' => false,
        'materia_organica' => 3, 'ruptura_plagas_arroz' => 4, 'ingreso' => 3,
        'fuente' => $f,
    ],
    'yuca' => [
        'nombre_es' => 'Yuca', 'nombre_en' => 'Cassava (yuca)', 'tipo' => 'cultivo',
        'agua_necesaria' => 2, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 1, 'tolera_sequia' => 5, 'ciclo_dias' => 270,
        'cobertura_suelo' => 3, 'valor_forraje' => 2, 'perenne' => false,
        'materia_organica' => 2, 'ruptura_plagas_arroz' => 4, 'ingreso' => 3,
        'fuente' => $f,
    ],
    'batata' => [
        'nombre_es' => 'Batata', 'nombre_en' => 'Sweet potato (batata)', 'tipo' => 'cultivo',
        'agua_necesaria' => 2, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 1, 'tolera_sequia' => 4, 'ciclo_dias' => 120,
        'cobertura_suelo' => 4, 'valor_forraje' => 3, 'perenne' => false,
        'materia_organica' => 3, 'ruptura_plagas_arroz' => 4, 'ingreso' => 3,
        'fuente' => $f,
    ],
    'mucuna' => [
        'nombre_es' => 'Mucuna (cobertura)', 'nombre_en' => 'Velvet bean (mucuna, cover crop)', 'tipo' => 'cobertura',
        'agua_necesaria' => 2, 'fija_nitrogeno' => true, 'raiz' => 'media',
        'tolera_encharcamiento' => 2, 'tolera_sequia' => 4, 'ciclo_dias' => 120,
        'cobertura_suelo' => 5, 'valor_forraje' => 3, 'perenne' => false,
        'materia_organica' => 5, 'ruptura_plagas_arroz' => 5, 'ingreso' => 1,
        'fuente' => $f,
    ],
    'barbecho' => [
        'nombre_es' => 'Barbecho con cobertura', 'nombre_en' => 'Cover fallow (barbecho)', 'tipo' => 'barbecho',
        'agua_necesaria' => 1, 'fija_nitrogeno' => false, 'raiz' => 'media',
        'tolera_encharcamiento' => 3, 'tolera_sequia' => 4, 'ciclo_dias' => 90,
        'cobertura_suelo' => 4, 'valor_forraje' => 2, 'perenne' => false,
        'materia_organica' => 4, 'ruptura_plagas_arroz' => 5, 'ingreso' => 1,
        'fuente' => $f,
    ],
];
