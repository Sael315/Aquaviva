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

## 5. Escenarios de demostración (Fase 5, cierre)

- Parámetro `escenario=actual|lluvias|crecida` (por defecto `actual`) en `api/recomendacion`, `api/parcelas`, `api/mapa` y `api/calendario`. Va en la URL de la vista (no en cookie).
- Función pura `RotacionService::aplicarEscenario(array $entrada, string $escenario, string $idioma): array` que transforma la ENTRADA del motor:
  - `lluvias`: lluvia 7/30 d al p90 climatológico de la semana (o ×2 si no hay climatología), GWETROOT +0.2 (máx. 0.95), pronóstico 7 d con 120 mm y `regla_esperar=true`.
  - `crecida`: lo anterior + las 6 últimas pasadas DSWx con 60 % de agua (fuera de ciclo de arroz), sensor (si existe) al 110 % del umbral con `ubicacion_verificada=true`, y GWETROOT 0.95.
  - Todo bloque modificado lleva `simulado=true`; el motor rotula esos indicadores/razones como «simulado» y **sin fecha ni enlace NASA**.
- Respuesta: clave raíz `escenario` = `{clave, simulado: bool, texto}`; con `simulado=true` la vista muestra la franja «Escenario simulado: no son datos actuales».
- **Nunca** se guarda en caché (`Repositorio::resumenes` solo cachea `actual`). Plan y WhatsApp en escenario simulado llevan «ESCENARIO SIMULADO».
- Prueba obligatoria: con `crecida`, al menos una parcela sin arroz llega a `saturado`.

## 6. APIs nuevas (las escribe el principal)

- `api/calendario?id=N&cultivos=a,b,c&escenario=` → `{parcela, climatologia (52 semanas: lluvia_p50, lluvia_p90, fuente, periodo), meses_con_agua, cultivos_elegibles[], calendario (salida de CalendarioService para los cultivos pedidos; máx. 6), fuentes, limites}`. Las 52 columnas del Gantt y la climatología están alineadas por semana de siembra.
- `api/reglas?lang=` → `{pesos, umbrales, reglas[], cultivos (tabla completa de cultivos.php), etapas, limites, que_no_reemplaza}` leído de los PHP (las vistas no copian tablas a mano).
- `api/prototipos?lang=` → `{prototipos[{codigo, nombre, activo, en_linea, ultima_conexion, ubicacion_verificada, altura_montaje_cm, umbral_desborde_cm, parcela}], lecturas{codigo: [{ts, distancia_cm, nivel_agua_cm, temperatura_c, humedad_rel, fuente}] (últimas 200)}, mqtt{broker_wss: "wss://broker.hivemq.com:8884/mqtt", temas: ["aquaviva/Humedad","aquaviva/Temperatura","aquaviva/Distancia"], aviso_publico}}`.
