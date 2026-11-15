-- =====================================================================
-- AquaViva · Datos semilla. Generado por script; idempotente.
-- Poligonos APROXIMADOS (dibujados a mano): reemplazar por limites oficiales de la ONE.
-- Cultivos revisados con imagen Esri y GLAD 2020: 1, 3 y 7 son plantaciones (no arroz); 2 son campos anuales; 5 y 9 son parcelas mixtas con arrozal.
-- Fechas de siembra del arroz (5 y 9) estimadas a partir de las campañas que observa DSWx-S1 (dic-jun y sep-nov).
-- Parcelas = EJEMPLOS (es_demo = true), no fincas reales. Ubicadas sobre campos reales: arrozales donde OPERA DSWx-S1 ve agua estacional (36 pasadas, 2025-26) y platanales/bananales en campos vecinos sin agua detectada, verificados con imagen Esri.
-- Tokens de prototipos: aqui solo va su sha256. El texto plano esta en firmware/secrets.local.txt (ignorado por git).
-- =====================================================================

insert into public.regiones (slug, nombre, geojson) values ('mao', 'Mao', '{"type": "Polygon", "coordinates": [[[-71.115, 19.515], [-70.97, 19.495], [-70.962, 19.553], [-71.02, 19.563], [-71.018, 19.64], [-71.072, 19.636], [-71.078, 19.597], [-71.115, 19.577], [-71.115, 19.515]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson;
insert into public.regiones (slug, nombre, geojson) values ('esperanza', 'Esperanza', '{"type": "Polygon", "coordinates": [[[-70.962, 19.553], [-70.925, 19.56], [-70.93, 19.645], [-71.018, 19.64], [-71.02, 19.563], [-70.962, 19.553]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson;
insert into public.regiones (slug, nombre, geojson) values ('laguna-salada', 'Laguna Salada', '{"type": "Polygon", "coordinates": [[[-71.185, 19.585], [-71.115, 19.577], [-71.078, 19.597], [-71.072, 19.636], [-71.018, 19.64], [-71.03, 19.69], [-71.125, 19.695], [-71.185, 19.655], [-71.185, 19.585]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'mao'), 'mao-centro', 'Mao Centro – Río Mao', '{"type": "Polygon", "coordinates": [[[-71.05533, 19.56022], [-71.0667, 19.57143], [-71.08215, 19.57118], [-71.09549, 19.56507], [-71.10211, 19.55143], [-71.09405, 19.53874], [-71.08177, 19.52958], [-71.06722, 19.53498], [-71.05478, 19.54442], [-71.05533, 19.56022]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'mao'), 'amina', 'Amina', '{"type": "Polygon", "coordinates": [[[-70.98605, 19.54201], [-70.99724, 19.54946], [-71.01075, 19.54597], [-71.01888, 19.53564], [-71.01917, 19.52255], [-71.00885, 19.51405], [-70.99596, 19.51268], [-70.98247, 19.51727], [-70.98057, 19.53077], [-70.98605, 19.54201]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'mao'), 'boca-de-mao', 'Boca de Mao', '{"type": "Polygon", "coordinates": [[[-71.04213, 19.62493], [-71.05408, 19.62589], [-71.06366, 19.61949], [-71.06878, 19.60889], [-71.06158, 19.59961], [-71.05206, 19.59267], [-71.04117, 19.59748], [-71.03308, 19.60531], [-71.03476, 19.61627], [-71.04213, 19.62493]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'esperanza'), 'esperanza', 'Esperanza', '{"type": "Polygon", "coordinates": [[[-70.98827, 19.60592], [-71.00069, 19.6025], [-71.01042, 19.59323], [-71.00815, 19.5801], [-70.99772, 19.57254], [-70.98528, 19.57118], [-70.97306, 19.57674], [-70.96945, 19.58962], [-70.97736, 19.59982], [-70.98827, 19.60592]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'laguna-salada'), 'jaibon', 'Jaibón', '{"type": "Polygon", "coordinates": [[[-71.14063, 19.63349], [-71.1531, 19.6265], [-71.15563, 19.61296], [-71.15039, 19.59999], [-71.13638, 19.59648], [-71.1236, 19.60021], [-71.11655, 19.61067], [-71.1169, 19.62331], [-71.12729, 19.6313], [-71.14063, 19.63349]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;
insert into public.sectores (region_id, slug, nombre, geojson) values ((select id from public.regiones where slug = 'laguna-salada'), 'laguna-salada', 'Laguna Salada', '{"type": "Polygon", "coordinates": [[[-71.09711, 19.66502], [-71.10498, 19.65428], [-71.10263, 19.64147], [-71.09285, 19.63242], [-71.07871, 19.63084], [-71.068, 19.63968], [-71.06645, 19.65221], [-71.0711, 19.66414], [-71.08403, 19.6687], [-71.09711, 19.66502]]]}'::jsonb)
  on conflict (slug) do update set nombre = excluded.nombre, geojson = excluded.geojson, region_id = excluded.region_id;

insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 1 · Platanal al este de Mao', '{"type": "Polygon", "coordinates": [[[-71.047582, 19.560626], [-71.045198, 19.560626], [-71.045198, 19.562434], [-71.047582, 19.562434], [-71.047582, 19.560626]]]}'::jsonb, 5.0, 'platano', 'platano', 1, '2025-08-10', 'ingreso', array['ingreso','mercado']::text[], true, 'manual', 'mercado local y exportación', '["platano"]'::jsonb, true
from public.sectores s where s.slug = 'mao-centro'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 1 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 2 · Campos de maíz al este de Mao', '{"type": "Polygon", "coordinates": [[[-71.051212, 19.565056], [-71.048828, 19.565056], [-71.048828, 19.566864], [-71.051212, 19.566864], [-71.051212, 19.565056]]]}'::jsonb, 5.0, 'maiz', 'habichuela', 0, '2026-09-20', 'ingreso', array['ingreso','forraje']::text[], true, 'tractor alquilado', 'mercado local', '["habichuela", "maiz"]'::jsonb, true
from public.sectores s where s.slug = 'mao-centro'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 2 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 3 · Bananal de Amina', '{"type": "Polygon", "coordinates": [[[-71.024392, 19.557636], [-71.022008, 19.557636], [-71.022008, 19.559444], [-71.024392, 19.559444], [-71.024392, 19.557636]]]}'::jsonb, 5.0, 'guineo', 'guineo', 1, '2025-05-15', 'suelo', array['estructura_suelo','materia_organica']::text[], true, 'manual', 'exportación', '["guineo"]'::jsonb, true
from public.sectores s where s.slug = 'amina'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 3 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 4 · Guineal de Amina', '{"type": "Polygon", "coordinates": [[[-71.029062, 19.557766], [-71.026678, 19.557766], [-71.026678, 19.559574], [-71.029062, 19.559574], [-71.029062, 19.557766]]]}'::jsonb, 5.0, 'guineo', 'guineo', 1, '2025-03-01', 'agua', array['agua','erosion']::text[], false, 'manual', 'exportación (orgánico)', '["guineo"]'::jsonb, true
from public.sectores s where s.slug = 'amina'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 4 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 5 · Arrozal de Esperanza (parcela mixta)', '{"type": "Polygon", "coordinates": [[[-71.025472, 19.575506], [-71.023088, 19.575506], [-71.023088, 19.577314], [-71.025472, 19.577314], [-71.025472, 19.575506]]]}'::jsonb, 5.0, 'arroz', 'arroz', 2, '2026-09-05', 'agua', array['agua','ingreso']::text[], false, 'tractor propio', 'molinos de Esperanza', '["arroz", "arroz"]'::jsonb, true
from public.sectores s where s.slug = 'esperanza'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 5 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 6 · Bananal de Esperanza', '{"type": "Polygon", "coordinates": [[[-71.027182, 19.578556], [-71.024798, 19.578556], [-71.024798, 19.580364], [-71.027182, 19.580364], [-71.027182, 19.578556]]]}'::jsonb, 5.0, 'guineo', 'arroz', 0, '2026-02-10', 'ingreso', array['ingreso','materia_organica']::text[], true, 'manual', 'exportación', '["arroz", "guineo"]'::jsonb, true
from public.sectores s where s.slug = 'esperanza'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 6 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 7 · Platanal de Laguna Salada', '{"type": "Polygon", "coordinates": [[[-71.100632, 19.617726], [-71.098248, 19.617726], [-71.098248, 19.619534], [-71.100632, 19.619534], [-71.100632, 19.617726]]]}'::jsonb, 5.0, 'platano', 'platano', 1, '2025-10-01', 'agua', array['agua','erosion']::text[], true, 'manual', 'mercado local', '["platano"]'::jsonb, true
from public.sectores s where s.slug = 'laguna-salada'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 7 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 8 · Platanal de Jaibón', '{"type": "Polygon", "coordinates": [[[-71.101772, 19.594786], [-71.099388, 19.594786], [-71.099388, 19.596594], [-71.101772, 19.596594], [-71.101772, 19.594786]]]}'::jsonb, 5.0, 'platano', 'yuca', 0, '2026-04-05', 'agua', array['agua','ingreso']::text[], true, 'manual', 'mercado local', '["yuca", "platano"]'::jsonb, true
from public.sectores s where s.slug = 'jaibon'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 8 %');
insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo, fecha_siembra, prioridad, prioridades, tiene_riego, maquinaria, mercado_preferido, rotacion_actual, es_demo)
select s.id, 'Parcela de ejemplo 9 · Arrozal de Boca de Mao (parcela mixta)', '{"type": "Polygon", "coordinates": [[[-71.063482, 19.597026], [-71.061098, 19.597026], [-71.061098, 19.598834], [-71.063482, 19.598834], [-71.063482, 19.597026]]]}'::jsonb, 5.0, 'arroz', 'habichuela', 1, '2026-09-15', 'ingreso', array['ingreso','nitrogeno']::text[], true, 'tractor alquilado', 'mercado local', '["arroz", "habichuela", "arroz"]'::jsonb, true
from public.sectores s where s.slug = 'boca-de-mao'
  and not exists (select 1 from public.parcelas p where p.nombre like 'Parcela de ejemplo 9 %');

insert into public.prototipos (codigo, nombre, sector_id, parcela_id, lat, lon, altura_montaje_cm, umbral_desborde_cm, token_hash, activo)
values ('AR-001', 'Puente río Mao', (select id from public.sectores where slug = 'mao-centro'), (select id from public.parcelas where nombre = 'Parcela de ejemplo 1 · Platanal al este de Mao'), 19.5552, -71.0812, 200, 150, 'bc33028d5c2b9b3841252674eaf97ecb717cb4eb34b0a71d89a7b079fae70ba1', true)
  on conflict (codigo) do update set token_hash = excluded.token_hash, activo = excluded.activo, parcela_id = excluded.parcela_id, sector_id = excluded.sector_id;
insert into public.prototipos (codigo, nombre, sector_id, parcela_id, lat, lon, altura_montaje_cm, umbral_desborde_cm, token_hash, activo)
values ('AR-002', 'Canal río Amina', (select id from public.sectores where slug = 'amina'), (select id from public.parcelas where nombre = 'Parcela de ejemplo 3 · Bananal de Amina'), 19.5328, -71.003, 180, 130, '710170bdad5e86802b4065fc24d5e6b3d10e457edea94a85a61a5d11456bb94c', false)
  on conflict (codigo) do update set token_hash = excluded.token_hash, activo = excluded.activo, parcela_id = excluded.parcela_id, sector_id = excluded.sector_id;
insert into public.prototipos (codigo, nombre, sector_id, parcela_id, lat, lon, altura_montaje_cm, umbral_desborde_cm, token_hash, activo)
values ('AR-003', 'Canal de riego Jaibón', (select id from public.sectores where slug = 'jaibon'), (select id from public.parcelas where nombre = 'Parcela de ejemplo 8 · Platanal de Jaibón'), 19.6172, -71.1368, 120, 90, '4de090320682a8cab4611c65d3f661f0c08883a8cc8949ccda116cf444f1ba42', false)
  on conflict (codigo) do update set token_hash = excluded.token_hash, activo = excluded.activo, parcela_id = excluded.parcela_id, sector_id = excluded.sector_id;
