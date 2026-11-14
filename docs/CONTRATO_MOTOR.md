# Contrato del motor de AquaViva (Fases 4, 4B y 5)

> Fuente de verdad para los agentes que trabajan en paralelo. Si algo aquí choca con el prompt, gana el prompt **y se avisa**.

## 1. Propiedad de archivos

| Quién | Archivos |
|---|---|
| Principal (integra) | `index.php`, `backend/config/constants.php`, `backend/config/database.php`, `backend/api/*.php`, git, Supabase |
| A · motor (Fase 4) | `backend/config/cultivos.php`, `backend/config/etapas.php`, `backend/config/reglas.php`, `backend/config/textos_motor.php`, `backend/services/RotacionService.php`, `backend/tests/motor_test.php`, `backend/tests/fixtures/*.json` |
| B · climatología (4B) | `backend/utils/preproceso/climatologia.py` (+ su salida en `.cache/`) |
| C · interfaz (Fase 5) | `backend/utils/i18n.php`, `frontend/assets/i18n/*.json`, `frontend/partials/*.php`, `frontend/assets/css/*`, `frontend/assets/js/app.js`, `frontend/assets/img/*`, `public/images/*`, `landing.php`, `docs/REFERENCIAS.md` |

Nadie hace commit ni escribe en Supabase: dejan SQL/JSON y el principal lo carga tras la revisión de Fable.

## 2. Slugs fijos de cultivos

`arroz`, `platano`, `guineo`, `habichuela`, `caupi` (frijol caupí), `gandul`, `maiz`, `yuca`, `batata`, `mucuna` (cobertura), `barbecho` (barbecho con cobertura).

## 3. Entrada del motor (`RotacionService`), funciones puras

```php
$entrada = [
  'hoy' => '2026-11-14',
  'parcela' => [ 'id'=>1, 'nombre'=>'…', 'cultivo_actual'=>'arroz', 'cultivo_anterior'=>'arroz',
     'ciclos_mismo_cultivo'=>3, 'fecha_siembra'=>'2026-07-10', 'tipo_suelo'=>null,
     'prioridad'=>'suelo', 'prioridades'=>['estructura_suelo','nitrogeno'],
     'tiene_riego'=>true, 'maquinaria'=>'…', 'mercado_preferido'=>'…', 'rotacion_actual'=>['arroz','arroz','arroz'],
     'area_ha'=>5.0, 'es_demo'=>true ],
  // Cualquier bloque puede ser null → su peso se reparte; cobertura < 0.5 → «insuficiente».
  'dswx' => [ ['fecha'=>'2026-11-09','pct_agua'=>35.2,'validos'=>58,'granulo'=>'OPERA_L3_DSWx-S1_…'], … ], // orden asc
  'nasadem' => ['elevacion_media_m'=>62.5,'percentil_altura_3km'=>30.2,'pendiente_media_pct'=>2.7,'fecha_dato'=>'2000-02-11'],
  'power' => ['gwetroot'=>0.56,'gwetroot_fecha'=>'2026-11-11','gwetroot_anomalia'=>-0.015,'t2m_max'=>29.4,'evland'=>3.9],
  'lluvia' => ['fuente'=>'IMERG'|'POWER','lluvia_7d'=>48.9,'lluvia_30d'=>185.9,'normal_7d'=>null,'normal_30d'=>null,'fecha_dato'=>'2026-11-11'],
  'pronostico' => ['lluvia_7d'=>29.6,'prob_max_7d'=>100,'regla_esperar'=>false,'max_3d_mm'=>22.0,'pct_miembros_gt50'=>0,'fecha_corrida'=>null],
  'sensor' => null | ['nivel_agua_cm'=>79.5,'umbral_desborde_cm'=>150,'ts'=>'…','ubicacion_verificada'=>false],
  'restriccion' => null | ['nivel'=>'precaucion'|'restringida'|'no_sembrar','confianza'=>'baja'],
];
```

Reglas fijas:
- **Arroz y DSWx (aprobada):** dentro del ciclo de arroz (`fecha_siembra` → `fecha_siembra + ciclo_dias`), el agua detectada es lámina de riego: el indicador DSWx **cuenta para la cobertura pero con subíndice 0**, salvo que el sensor pase el umbral o la lluvia extrema lo confirme (`pronostico.regla_esperar` o lluvia_7d muy alta).
- El sensor **no pesa** si `ubicacion_verificada = false` (se muestra, pero no entra al índice).
- La lluvia se rotula con `lluvia.fuente` (IMERG si existe; POWER solo de respaldo). **Nunca** se llama IMERG a datos de POWER.
- Perennes (plátano, guineo): las estrategias son *mantener*, *mantener con drenaje/camellones o cobertura*, *renovar hacia otro cultivo* (explicitando que implica renovar la plantación).

## 4. Salida de `api/recomendacion?id=1` (ejemplo)

```json
{
  "parcela": {"id":1,"nombre":"Parcela de ejemplo 1 · Arrozal al este de Mao","es_demo":true},
  "estado_hidrico": {"estado":"humedo","indice":61.0,"confianza":"media","cobertura":0.7,
    "indicadores":[{"clave":"dswx_persistencia","valor":"4 de 6","subindice":0.67,"peso":0.30,"fuente":"NASA OPERA DSWx-S1","fecha":"2026-11-09","tipo":"observado (satélite)","enlace":"https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1","nota":null}]},
  "recomendacion": {"cultivo_sugerido":"habichuela","alternativas":["caupi","gandul"],"evitar":["platano","guineo"],
    "ventana":{"tipo":"sembrar_ya|esperar_dias|esperar_agua","dias":null,"texto":"…"},
    "razones":[{"texto":"Hubo agua en 4 de las últimas 6 pasadas del radar","dato":"4/6","fuente":"NASA OPERA DSWx-S1","fecha":"2026-11-09","enlace":"…"}],
    "confianza":"media","aviso":"Propuesta inicial. Validar con técnicos del Ministerio de Agricultura, IDIAF o la asociación de productores."},
  "estrategias": [
    {"tipo":"actual","nombre":"Arroz continuo","secuencia":[{"ciclo":1,"cultivo":"arroz","suelo_desnudo":false}],
     "por_que":"…","evidencia":[{"texto":"…","fuente":"…","fecha":"…","enlace":"…"}],
     "beneficios":{"agua":2,"nitrogeno":1,"materia_organica":2,"erosion":3,"plagas":1,"ingreso":4,"forraje":2,"encaje_hidrico":4},
     "vacios":["Sin análisis de suelo"],"riesgos":["…"],"encaje_prioridades":0.4}
  ]
}
```
Todos los puntajes de beneficios son enteros 1–5. `encaje_prioridades` en 0–1. Textos visibles en ES y EN (`textos_motor.php`).
