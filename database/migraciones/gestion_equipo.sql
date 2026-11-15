-- =====================================================================
-- Gestión desde la app (2026-11-15): parcelas, cultivos y calibración del sensor.
-- SOLO ADITIVA (columnas y tablas nuevas): producción (main) comparte esta base y su código no cambia.
--
-- Seguridad:
--   * Ver sigue siendo público. Escribir exige sesión de Supabase Auth Y pertenecer a public.equipo.
--   * Ninguna escritura directa: anon/authenticated siguen sin INSERT/UPDATE/DELETE en las tablas.
--     Las escrituras pasan por RPC SECURITY DEFINER que comprueban es_equipo() primero.
--   * EXECUTE revocado a public y anon; concedido solo a authenticated.
--   * search_path = '' en todas las funciones (nombres calificados).
-- Alta de un miembro (lo hace el dueño en el SQL Editor, tras crear la cuenta en Authentication → Users):
--   insert into public.equipo (user_id, nombre) select id, 'Nombre' from auth.users where email = '<correo>';
-- =====================================================================

-- ---------- Equipo ----------
create table if not exists public.equipo (
  user_id   uuid primary key references auth.users(id) on delete cascade,
  nombre    text,
  creado_en timestamptz not null default now()
);
alter table public.equipo enable row level security;
revoke all on public.equipo from anon, authenticated;

create or replace function public.es_equipo()
returns boolean language sql stable security definer set search_path = ''
as $$ select exists (select 1 from public.equipo e where e.user_id = (select auth.uid())) $$;
revoke execute on function public.es_equipo() from public, anon;
grant execute on function public.es_equipo() to authenticated;

-- ---------- Parcelas: campos nuevos ----------
alter table public.parcelas add column if not exists creado_por uuid references auth.users(id) on delete set null;
alter table public.parcelas add column if not exists meses_inundacion smallint[] not null default '{}';
alter table public.parcelas add column if not exists actualizado_en timestamptz;
create index if not exists parcelas_creado_por_idx on public.parcelas(creado_por);

-- ---------- Cultivos: los que agrega el equipo (los de base viven en backend/config/cultivos.php) ----------
alter table public.cultivos add column if not exists personalizado boolean not null default false;
alter table public.cultivos add column if not exists tipo text not null default 'cultivo';
alter table public.cultivos add column if not exists materia_organica smallint check (materia_organica between 1 and 5);
alter table public.cultivos add column if not exists ruptura_plagas_arroz smallint check (ruptura_plagas_arroz between 1 and 5);
alter table public.cultivos add column if not exists ingreso smallint check (ingreso between 1 and 5);
alter table public.cultivos add column if not exists fuentes jsonb not null default '{}'::jsonb;   -- fuente por campo
alter table public.cultivos add column if not exists creado_por uuid references auth.users(id) on delete set null;
alter table public.cultivos add column if not exists actualizado_en timestamptz;
alter table public.cultivos alter column fuente drop not null;   -- vacía = «sin fuente»
alter table public.etapas_cultivo alter column fuente drop not null;

-- ---------- Prototipos: tipo de calibración e historial ----------
alter table public.prototipos add column if not exists calibracion_tipo text not null default 'provisional';
do $$ begin
  if not exists (select 1 from pg_constraint where conname = 'prototipos_calibracion_tipo_chk') then
    alter table public.prototipos add constraint prototipos_calibracion_tipo_chk check (calibracion_tipo in ('provisional','maqueta','real'));
  end if;
end $$;
update public.prototipos set calibracion_tipo = 'real' where ubicacion_verificada and calibracion_tipo <> 'real';
grant select (calibracion_tipo) on public.prototipos to anon, authenticated;

create table if not exists public.calibraciones (
  id            bigint generated always as identity primary key,
  prototipo_id  bigint not null references public.prototipos(id) on delete cascade,
  tipo          text not null check (tipo in ('provisional','maqueta','real')),
  altura_cm     numeric(6,1),
  umbral_cm     numeric(6,1),
  lat           double precision,
  lon           double precision,
  parcela_id    bigint references public.parcelas(id) on delete set null,
  desde_lectura boolean not null default false,
  anterior      jsonb,
  creado_por    uuid references auth.users(id) on delete set null,
  creado_en     timestamptz not null default now()
);
create index if not exists calibraciones_proto_idx on public.calibraciones(prototipo_id, creado_en desc);
alter table public.calibraciones enable row level security;
revoke all on public.calibraciones from anon, authenticated;   -- se lee por la API (sin el autor)

-- =====================================================================
-- RPC
-- =====================================================================

-- Valida un polígono GeoJSON: anillo cerrado, 4-200 vértices, dentro del recuadro de Valverde.
create or replace function public._geojson_valido(g jsonb)
returns boolean language plpgsql immutable set search_path = ''
as $$
declare anillo jsonb; n int; pt jsonb;
begin
  if g is null or g->>'type' <> 'Polygon' or jsonb_typeof(g->'coordinates') <> 'array' then return false; end if;
  anillo := g->'coordinates'->0;
  if jsonb_typeof(anillo) <> 'array' then return false; end if;
  n := jsonb_array_length(anillo);
  if n < 4 or n > 201 or anillo->0 <> anillo->(n - 1) then return false; end if;
  for pt in select * from jsonb_array_elements(anillo) loop
    if jsonb_typeof(pt->0) <> 'number' or jsonb_typeof(pt->1) <> 'number'
       or (pt->>0)::float not between -71.30 and -70.80 or (pt->>1)::float not between 19.40 and 19.80 then
      return false;
    end if;
  end loop;
  return true;
end $$;
revoke execute on function public._geojson_valido(jsonb) from public, anon, authenticated;

-- Crear (p_id null) o editar una parcela del equipo. Las de ejemplo (es_demo) no se editan.
create or replace function public.guardar_parcela(
  p_id bigint, p_nombre text, p_geojson jsonb, p_area_ha numeric, p_sector_id bigint,
  p_cultivo_actual text, p_fecha_siembra date, p_rotacion jsonb, p_tiene_riego boolean,
  p_meses_inundacion smallint[], p_prioridad text, p_maquinaria text, p_mercado text
) returns bigint language plpgsql security definer set search_path = ''
as $$
declare v_id bigint; v_rot jsonb; v_ant text; v_ciclos int := 0; i int;
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede guardar parcelas' using errcode = '42501'; end if;
  p_nombre := btrim(coalesce(p_nombre, ''));
  if length(p_nombre) < 2 or length(p_nombre) > 80 then raise exception 'nombre inválido' using errcode = '22023'; end if;
  if not public._geojson_valido(p_geojson) then raise exception 'polígono inválido' using errcode = '22023'; end if;
  if p_area_ha is null or p_area_ha <= 0 or p_area_ha > 500 then raise exception 'área inválida' using errcode = '22023'; end if;
  if not exists (select 1 from public.sectores where id = p_sector_id) then raise exception 'sector inválido' using errcode = '22023'; end if;
  if p_prioridad not in ('ingreso','suelo','agua') then raise exception 'prioridad inválida' using errcode = '22023'; end if;
  if p_fecha_siembra is not null and (p_fecha_siembra < date '2000-01-01' or p_fecha_siembra > current_date + 366) then
    raise exception 'fecha inválida' using errcode = '22023'; end if;
  if p_meses_inundacion is not null and exists (select 1 from unnest(p_meses_inundacion) m where m not between 1 and 12) then
    raise exception 'meses inválidos' using errcode = '22023'; end if;
  v_rot := coalesce(p_rotacion, '[]'::jsonb);
  if jsonb_typeof(v_rot) <> 'array' or jsonb_array_length(v_rot) > 4
     or exists (select 1 from jsonb_array_elements(v_rot) x where jsonb_typeof(x) <> 'string' or length(x #>> '{}') > 40 or (x #>> '{}') !~ '^[a-z0-9_]+$') then
    raise exception 'rotación inválida' using errcode = '22023'; end if;
  if p_cultivo_actual is not null and (length(p_cultivo_actual) > 40 or p_cultivo_actual !~ '^[a-z0-9_]+$') then
    raise exception 'cultivo inválido' using errcode = '22023'; end if;
  -- Cultivo anterior y ciclos seguidos del mismo cultivo, derivados de la rotación (último = actual)
  if jsonb_array_length(v_rot) >= 2 then v_ant := v_rot->>(jsonb_array_length(v_rot) - 2); end if;
  for i in reverse jsonb_array_length(v_rot) - 2 .. 0 loop
    exit when v_rot->>i is distinct from p_cultivo_actual;
    v_ciclos := v_ciclos + 1;
  end loop;

  if p_id is null then
    insert into public.parcelas (sector_id, nombre, geojson, area_ha, cultivo_actual, cultivo_anterior, ciclos_mismo_cultivo,
                                 fecha_siembra, prioridad, tiene_riego, maquinaria, mercado_preferido, rotacion_actual,
                                 meses_inundacion, es_demo, creado_por)
    values (p_sector_id, p_nombre, p_geojson, round(p_area_ha, 2), p_cultivo_actual, v_ant, v_ciclos,
            p_fecha_siembra, p_prioridad, coalesce(p_tiene_riego, false), left(btrim(p_maquinaria), 120), left(btrim(p_mercado), 120), v_rot,
            coalesce(p_meses_inundacion, '{}'), false, (select auth.uid()))
    returning id into v_id;
  else
    -- Si cambia el polígono, sus datos NASA y su zona de restricción ya no valen: se borran (vuelve a «datos de zona»
    -- y el relleno diario los recalcula para el polígono nuevo)
    if exists (select 1 from public.parcelas where id = p_id and not es_demo and geojson is distinct from p_geojson) then
      delete from public.datos_nasa where parcela_id = p_id;
      delete from public.zonas_restriccion where parcela_id = p_id;
    end if;
    update public.parcelas set sector_id = p_sector_id, nombre = p_nombre, geojson = p_geojson, area_ha = round(p_area_ha, 2),
           cultivo_actual = p_cultivo_actual, cultivo_anterior = v_ant, ciclos_mismo_cultivo = v_ciclos, fecha_siembra = p_fecha_siembra,
           prioridad = p_prioridad, tiene_riego = coalesce(p_tiene_riego, false), maquinaria = left(btrim(p_maquinaria), 120),
           mercado_preferido = left(btrim(p_mercado), 120), rotacion_actual = v_rot, meses_inundacion = coalesce(p_meses_inundacion, '{}'),
           actualizado_en = now()
     where id = p_id and not es_demo
    returning id into v_id;
    if v_id is null then raise exception 'parcela no editable' using errcode = '42501'; end if;
  end if;
  delete from public.recomendaciones where parcela_id = v_id;   -- invalida la caché del panel
  return v_id;
end $$;

create or replace function public.borrar_parcela(p_id bigint)
returns boolean language plpgsql security definer set search_path = ''
as $$
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede borrar parcelas' using errcode = '42501'; end if;
  delete from public.parcelas where id = p_id and not es_demo;
  if not found then raise exception 'parcela no borrable' using errcode = '42501'; end if;
  return true;
end $$;

-- Crear o editar un cultivo del equipo (los de base no se tocan). p_etapas: [{etapa, dias_inicio, dias_fin, sens_exceso, sens_deficit, fuente}]
create or replace function public.guardar_cultivo(
  p_slug text, p_nombre text, p_nombre_en text, p_tipo text, p_agua smallint, p_encharcamiento smallint, p_sequia smallint,
  p_fija_n boolean, p_raiz text, p_ciclo smallint, p_cobertura smallint, p_forraje smallint, p_perenne boolean,
  p_materia_organica smallint, p_ruptura smallint, p_ingreso smallint, p_fuente text, p_fuentes jsonb, p_etapas jsonb,
  p_bloqueados text[]
) returns bigint language plpgsql security definer set search_path = ''
as $$
declare v_id bigint; e jsonb; n int; ord int := 0; fin_ant int := 0;
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede guardar cultivos' using errcode = '42501'; end if;
  if p_slug is null or p_slug !~ '^[a-z][a-z0-9_]{1,30}$' or p_slug = any(coalesce(p_bloqueados, '{}')) then
    raise exception 'identificador inválido o reservado' using errcode = '22023'; end if;
  p_nombre := btrim(coalesce(p_nombre, ''));
  if length(p_nombre) < 2 or length(p_nombre) > 60 then raise exception 'nombre inválido' using errcode = '22023'; end if;
  if p_tipo not in ('cultivo','cobertura','barbecho') then raise exception 'tipo inválido' using errcode = '22023'; end if;
  if p_raiz not in ('superficial','media','profunda') then raise exception 'raíz inválida' using errcode = '22023'; end if;
  if p_ciclo is null or p_ciclo not between 20 and 730 then raise exception 'ciclo inválido' using errcode = '22023'; end if;
  if p_fuentes is not null and jsonb_typeof(p_fuentes) <> 'object' then raise exception 'fuentes inválidas' using errcode = '22023'; end if;
  -- Etapas contiguas: la primera empieza en 0, cada una empieza donde termina la anterior y la última termina en el ciclo
  if jsonb_typeof(p_etapas) <> 'array' then raise exception 'etapas inválidas' using errcode = '22023'; end if;
  n := jsonb_array_length(p_etapas);
  if n < 2 or n > 8 then raise exception 'se necesitan de 2 a 8 etapas' using errcode = '22023'; end if;
  for e in select * from jsonb_array_elements(p_etapas) loop
    if (e->>'dias_inicio')::int <> fin_ant or (e->>'dias_fin')::int <= (e->>'dias_inicio')::int
       or (e->>'sens_exceso')::numeric not between 0 and 1 or (e->>'sens_deficit')::numeric not between 0 and 1
       or coalesce(e->>'etapa', '') !~ '^[a-z0-9_]{2,30}$' then
      raise exception 'etapa % inválida', ord + 1 using errcode = '22023'; end if;
    fin_ant := (e->>'dias_fin')::int; ord := ord + 1;
  end loop;
  if fin_ant <> p_ciclo then raise exception 'la última etapa debe terminar en el ciclo' using errcode = '22023'; end if;

  insert into public.cultivos as c (slug, nombre, nombre_en, tipo, agua_necesaria, tolera_encharcamiento, tolera_sequia, fija_nitrogeno, raiz,
                               ciclo_dias, cobertura_suelo, valor_forraje, perenne, materia_organica, ruptura_plagas_arroz, ingreso,
                               fuente, fuentes, personalizado, creado_por)
  values (p_slug, p_nombre, nullif(btrim(p_nombre_en), ''), p_tipo, p_agua, p_encharcamiento, p_sequia, coalesce(p_fija_n, false), p_raiz,
          p_ciclo, p_cobertura, p_forraje, coalesce(p_perenne, false), p_materia_organica, p_ruptura, p_ingreso,
          nullif(btrim(left(p_fuente, 300)), ''), coalesce(p_fuentes, '{}'), true, (select auth.uid()))
  on conflict (slug) do update set nombre = excluded.nombre, nombre_en = excluded.nombre_en, tipo = excluded.tipo,
     agua_necesaria = excluded.agua_necesaria, tolera_encharcamiento = excluded.tolera_encharcamiento, tolera_sequia = excluded.tolera_sequia,
     fija_nitrogeno = excluded.fija_nitrogeno, raiz = excluded.raiz, ciclo_dias = excluded.ciclo_dias, cobertura_suelo = excluded.cobertura_suelo,
     valor_forraje = excluded.valor_forraje, perenne = excluded.perenne, materia_organica = excluded.materia_organica,
     ruptura_plagas_arroz = excluded.ruptura_plagas_arroz, ingreso = excluded.ingreso, fuente = excluded.fuente, fuentes = excluded.fuentes,
     actualizado_en = now()
   where c.personalizado
  returning id into v_id;
  if v_id is null then raise exception 'cultivo no editable' using errcode = '42501'; end if;

  delete from public.etapas_cultivo where cultivo_id = v_id;
  ord := 0;
  for e in select * from jsonb_array_elements(p_etapas) loop
    ord := ord + 1;
    insert into public.etapas_cultivo (cultivo_id, etapa, orden, dias_inicio, dias_fin, sensibilidad_exceso, sensibilidad_deficit, fuente)
    values (v_id, e->>'etapa', ord, (e->>'dias_inicio')::int, (e->>'dias_fin')::int, (e->>'sens_exceso')::numeric, (e->>'sens_deficit')::numeric,
            nullif(btrim(left(e->>'fuente', 300)), ''));
  end loop;
  delete from public.recomendaciones where true;   -- caché del panel (safeupdate de PostgREST exige WHERE)
  return v_id;
end $$;

create or replace function public.borrar_cultivo(p_slug text)
returns boolean language plpgsql security definer set search_path = ''
as $$
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede borrar cultivos' using errcode = '42501'; end if;
  if exists (select 1 from public.parcelas where cultivo_actual = p_slug or rotacion_actual ? p_slug) then
    raise exception 'cultivo en uso en una parcela' using errcode = '23503'; end if;
  delete from public.cultivos where slug = p_slug and personalizado;
  if not found then raise exception 'cultivo no borrable' using errcode = '42501'; end if;
  delete from public.recomendaciones where true;
  return true;
end $$;

-- Calibrar un prototipo. p_usar_lectura: altura = mediana de las lecturas con eco de los últimos 10 min (≥ 3), tomada aquí, no del navegador.
create or replace function public.calibrar_prototipo(
  p_codigo text, p_tipo text, p_altura_cm numeric, p_umbral_cm numeric, p_lat double precision, p_lon double precision,
  p_parcela_id bigint, p_usar_lectura boolean
) returns jsonb language plpgsql security definer set search_path = ''
as $$
declare v public.prototipos%rowtype; v_alt numeric; v_n int; v_ant jsonb;
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede calibrar' using errcode = '42501'; end if;
  select * into v from public.prototipos where codigo = p_codigo for update;
  if not found then raise exception 'prototipo no encontrado' using errcode = '22023'; end if;
  if p_tipo not in ('provisional','maqueta','real') then raise exception 'tipo inválido' using errcode = '22023'; end if;
  if p_parcela_id is not null and not exists (select 1 from public.parcelas where id = p_parcela_id) then
    raise exception 'parcela inválida' using errcode = '22023'; end if;
  if (p_lat is null) <> (p_lon is null) or (p_lat is not null and (p_lat not between 19.40 and 19.80 or p_lon not between -71.30 and -70.80)) then
    raise exception 'ubicación fuera de la zona' using errcode = '22023'; end if;

  v_alt := p_altura_cm;
  if coalesce(p_usar_lectura, false) then
    select percentile_cont(0.5) within group (order by distancia_cm), count(*) into v_alt, v_n
      from public.lecturas where prototipo_id = v.id and distancia_cm is not null and ts > now() - interval '10 minutes';
    if v_n < 3 then raise exception 'no hay al menos 3 lecturas con eco en los últimos 10 minutos' using errcode = 'P0002'; end if;
    v_alt := round(v_alt::numeric, 1);
  end if;
  if p_tipo <> 'provisional' then
    if v_alt is null or v_alt not between 5 and 400 then raise exception 'altura inválida (5-400 cm)' using errcode = '22023'; end if;
    if p_umbral_cm is null or p_umbral_cm <= 0 or p_umbral_cm >= v_alt then raise exception 'umbral inválido (mayor que 0 y menor que la altura)' using errcode = '22023'; end if;
  end if;

  v_ant := jsonb_build_object('tipo', v.calibracion_tipo, 'altura_cm', v.altura_montaje_cm, 'umbral_cm', v.umbral_desborde_cm,
                              'lat', v.lat, 'lon', v.lon, 'parcela_id', v.parcela_id);
  update public.prototipos set
      calibracion_tipo = p_tipo,
      ubicacion_verificada = (p_tipo = 'real'),
      altura_montaje_cm = case when p_tipo = 'provisional' then altura_montaje_cm else v_alt end,
      umbral_desborde_cm = case when p_tipo = 'provisional' then umbral_desborde_cm else p_umbral_cm end,
      lat = coalesce(p_lat, lat), lon = coalesce(p_lon, lon),
      parcela_id = p_parcela_id
   where id = v.id;
  -- Nivel guardado coherente con la nueva calibración (provisional: el nivel se calcula al leer)
  if p_tipo <> 'provisional' then
    update public.lecturas set nivel_agua_cm = greatest(0, round(v_alt - distancia_cm, 1))
     where prototipo_id = v.id and distancia_cm is not null;
  end if;
  insert into public.calibraciones (prototipo_id, tipo, altura_cm, umbral_cm, lat, lon, parcela_id, desde_lectura, anterior, creado_por)
  values (v.id, p_tipo, case when p_tipo = 'provisional' then null else v_alt end, case when p_tipo = 'provisional' then null else p_umbral_cm end,
          p_lat, p_lon, p_parcela_id, coalesce(p_usar_lectura, false), v_ant, (select auth.uid()));
  delete from public.recomendaciones where parcela_id in (v.parcela_id, p_parcela_id);
  return jsonb_build_object('altura_cm', v_alt, 'umbral_cm', p_umbral_cm, 'tipo', p_tipo);
end $$;

do $$
declare f text;
begin
  foreach f in array array[
    'public.guardar_parcela(bigint,text,jsonb,numeric,bigint,text,date,jsonb,boolean,smallint[],text,text,text)',
    'public.borrar_parcela(bigint)',
    'public.guardar_cultivo(text,text,text,text,smallint,smallint,smallint,boolean,text,smallint,smallint,smallint,boolean,smallint,smallint,smallint,text,jsonb,jsonb,text[])',
    'public.borrar_cultivo(text)',
    'public.calibrar_prototipo(text,text,numeric,numeric,double precision,double precision,bigint,boolean)'
  ] loop
    execute format('revoke execute on function %s from public, anon', f);
    execute format('grant execute on function %s to authenticated', f);
  end loop;
end $$;
