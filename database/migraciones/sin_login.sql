-- =====================================================================
-- App de un solo usuario (2026-11-15): SIN login. SOLO ADITIVA / reemplaza funciones.
--   * Las escrituras siguen pasando por RPC con validación, pero ya no exigen sesión ni es_equipo():
--     EXECUTE revocado a public, anon y authenticated → el navegador NO puede llamarlas; solo PHP en el servidor.
--   * Protecciones: papelera recuperable 30 días (parcelas y cultivos), «Restaurar datos de demo» (instantánea de las
--     9 parcelas de ejemplo, sus datos NASA y la calibración), límite de escrituras por IP y minuto, historial de calibración.
--   * La tabla equipo y Supabase Auth quedan sin uso.
-- =====================================================================

-- Instantánea de la demo (se crea una sola vez)
create table if not exists public.demo_parcelas_snap as select * from public.parcelas where es_demo;
create table if not exists public.demo_datos_snap as select d.* from public.datos_nasa d join public.parcelas p on p.id = d.parcela_id where p.es_demo;
create table if not exists public.demo_zonas_snap as select z.* from public.zonas_restriccion z join public.parcelas p on p.id = z.parcela_id where p.es_demo;
create table if not exists public.demo_prototipos_snap as
  select codigo, nombre, parcela_id, sector_id, lat, lon, activo, 'provisional'::text as calibracion_tipo,
         200.0::numeric(6,1) as altura_montaje_cm, 150.0::numeric(6,1) as umbral_desborde_cm
    from public.prototipos;

create table if not exists public.papelera (
  id         bigint generated always as identity primary key,
  tipo       text not null check (tipo in ('parcela','cultivo')),
  ref        text not null,
  nombre     text,
  datos      jsonb not null,
  borrado_en timestamptz not null default now()
);

create table if not exists public.escrituras_limite (
  ip_hash   text not null,
  creado_en timestamptz not null default now()
);
create index if not exists escrituras_limite_idx on public.escrituras_limite(ip_hash, creado_en);

do $$
declare t text;
begin
  foreach t in array array['demo_parcelas_snap','demo_datos_snap','demo_zonas_snap','demo_prototipos_snap','papelera','escrituras_limite'] loop
    execute format('alter table public.%I enable row level security', t);
    execute format('revoke all on public.%I from anon, authenticated', t);
  end loop;
end $$;

-- Límite de escrituras: 30 por minuto y por IP (HMAC del servidor). Error AV429.
create or replace function public.limite_escritura(p_ip_hash text)
returns void language plpgsql security definer set search_path = ''
as $$
begin
  if coalesce(p_ip_hash, '') !~ '^[0-9a-f]{64}$' then raise exception 'ip inválida' using errcode = '22023'; end if;
  perform pg_advisory_xact_lock(hashtext('esc|' || p_ip_hash));
  if (select count(*) from public.escrituras_limite where ip_hash = p_ip_hash and creado_en > now() - interval '1 minute') >= 30 then
    raise exception 'demasiados cambios seguidos; espera un minuto' using errcode = 'AV429';
  end if;
  insert into public.escrituras_limite (ip_hash) values (p_ip_hash);
  delete from public.escrituras_limite where creado_en < now() - interval '1 hour';
end $$;

create or replace function public.guardar_parcela(
  p_id bigint, p_nombre text, p_geojson jsonb, p_area_ha numeric, p_sector_id bigint,
  p_cultivo_actual text, p_fecha_siembra date, p_rotacion jsonb, p_tiene_riego boolean,
  p_meses_inundacion smallint[], p_prioridad text, p_maquinaria text, p_mercado text
) returns bigint language plpgsql security definer set search_path = ''
as $$
declare v_id bigint; v_rot jsonb; v_ant text; v_ciclos int := 0; i int;
begin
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
    if exists (select 1 from public.parcelas where id = p_id and geojson is distinct from p_geojson) then
      delete from public.datos_nasa where parcela_id = p_id;
      delete from public.zonas_restriccion where parcela_id = p_id;
    end if;
    update public.parcelas set sector_id = p_sector_id, nombre = p_nombre, geojson = p_geojson, area_ha = round(p_area_ha, 2),
           cultivo_actual = p_cultivo_actual, cultivo_anterior = v_ant, ciclos_mismo_cultivo = v_ciclos, fecha_siembra = p_fecha_siembra,
           prioridad = p_prioridad, tiene_riego = coalesce(p_tiene_riego, false), maquinaria = left(btrim(p_maquinaria), 120),
           mercado_preferido = left(btrim(p_mercado), 120), rotacion_actual = v_rot, meses_inundacion = coalesce(p_meses_inundacion, '{}'),
           actualizado_en = now()
     where id = p_id
    returning id into v_id;
    if v_id is null then raise exception 'parcela no editable' using errcode = '42501'; end if;
  end if;
  delete from public.recomendaciones where parcela_id = v_id;   -- invalida la caché del panel
  return v_id;
end $$;

create or replace function public.guardar_cultivo(
  p_slug text, p_nombre text, p_nombre_en text, p_tipo text, p_agua smallint, p_encharcamiento smallint, p_sequia smallint,
  p_fija_n boolean, p_raiz text, p_ciclo smallint, p_cobertura smallint, p_forraje smallint, p_perenne boolean,
  p_materia_organica smallint, p_ruptura smallint, p_ingreso smallint, p_fuente text, p_fuentes jsonb, p_etapas jsonb,
  p_bloqueados text[]
) returns bigint language plpgsql security definer set search_path = ''
as $$
declare v_id bigint; e jsonb; n int; ord int := 0; fin_ant int := 0;
begin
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

create or replace function public.calibrar_prototipo(
  p_codigo text, p_tipo text, p_altura_cm numeric, p_umbral_cm numeric, p_lat double precision, p_lon double precision,
  p_parcela_id bigint, p_usar_lectura boolean
) returns jsonb language plpgsql security definer set search_path = ''
as $$
declare v public.prototipos%rowtype; v_alt numeric; v_n int; v_ant jsonb;
begin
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

create or replace function public.moderar_reporte(p_publico uuid, p_oculto boolean, p_motivo text)
returns boolean language plpgsql security definer set search_path = ''
as $$
begin
  update public.reportes_campo
     set oculto = coalesce(p_oculto, true), oculto_motivo = left(nullif(btrim(p_motivo), ''), 200),
         oculto_en = case when coalesce(p_oculto, true) then now() else null end,
         oculto_por = case when coalesce(p_oculto, true) then (select auth.uid()) else null end
   where publico_id = p_publico;
  if not found then raise exception 'reporte no encontrado' using errcode = '22023'; end if;
  return true;
end $$;

create or replace function public.moderacion_lista(p_dias integer default 60)
returns jsonb language plpgsql stable security definer set search_path = ''
as $$
begin
  return coalesce((select jsonb_agg(jsonb_build_object(
      'id', r.publico_id, 'estado', r.estado, 'fecha', r.fecha, 'nota', r.nota, 'lat', r.lat_pub, 'lon', r.lon_pub,
      'sector', s.nombre, 'oculto', r.oculto, 'motivo', r.oculto_motivo, 'creado_en', r.creado_en,
      'nombre', c.nombre, 'contacto', c.contacto,
      'fotos', coalesce((select jsonb_agg(f.publico_id order by f.id) from public.reportes_fotos f where f.reporte_id = r.id), '[]'::jsonb))
      order by r.creado_en desc)
    from public.reportes_campo r left join public.sectores s on s.id = r.sector_id left join public.reportes_contacto c on c.reporte_id = r.id
   where r.creado_en > now() - make_interval(days => greatest(1, least(coalesce(p_dias, 60), 365)))), '[]'::jsonb);
end $$;

-- Borrar parcela = a la papelera (con sus datos NASA, su zona y su vínculo con prototipos), recuperable 30 días
create or replace function public.borrar_parcela(p_id bigint)
returns boolean language plpgsql security definer set search_path = ''
as $$
declare v jsonb;
begin
  select jsonb_build_object('parcela', to_jsonb(p),
           'datos', coalesce((select jsonb_agg(to_jsonb(d)) from public.datos_nasa d where d.parcela_id = p.id), '[]'::jsonb),
           'zonas', coalesce((select jsonb_agg(to_jsonb(z)) from public.zonas_restriccion z where z.parcela_id = p.id), '[]'::jsonb),
           'prototipos', coalesce((select jsonb_agg(x.codigo) from public.prototipos x where x.parcela_id = p.id), '[]'::jsonb))
    into v from public.parcelas p where p.id = p_id;
  if v is null then raise exception 'parcela no encontrada' using errcode = '22023'; end if;
  insert into public.papelera (tipo, ref, nombre, datos) values ('parcela', p_id::text, v->'parcela'->>'nombre', v);
  delete from public.parcelas where id = p_id;
  delete from public.papelera where borrado_en < now() - interval '30 days';
  delete from public.recomendaciones where true;
  return true;
end $$;

create or replace function public.borrar_cultivo(p_slug text)
returns boolean language plpgsql security definer set search_path = ''
as $$
declare v jsonb;
begin
  if exists (select 1 from public.parcelas where cultivo_actual = p_slug or rotacion_actual ? p_slug) then
    raise exception 'cultivo en uso en una parcela' using errcode = '23503'; end if;
  select jsonb_build_object('cultivo', to_jsonb(c),
           'etapas', coalesce((select jsonb_agg(to_jsonb(e)) from public.etapas_cultivo e where e.cultivo_id = c.id), '[]'::jsonb))
    into v from public.cultivos c where c.slug = p_slug and c.personalizado;
  if v is null then raise exception 'cultivo no borrable' using errcode = '22023'; end if;
  insert into public.papelera (tipo, ref, nombre, datos) values ('cultivo', p_slug, v->'cultivo'->>'nombre', v);
  delete from public.cultivos where slug = p_slug and personalizado;
  delete from public.papelera where borrado_en < now() - interval '30 days';
  delete from public.recomendaciones where true;
  return true;
end $$;

create or replace function public.papelera_lista()
returns jsonb language sql stable security definer set search_path = ''
as $$ select coalesce(jsonb_agg(jsonb_build_object('id', id, 'tipo', tipo, 'nombre', nombre, 'borrado_en', borrado_en,
        'caduca', borrado_en + interval '30 days') order by borrado_en desc), '[]'::jsonb)
      from public.papelera where borrado_en > now() - interval '30 days' $$;

create or replace function public.restaurar_papelera(p_id bigint)
returns text language plpgsql security definer set search_path = ''
as $$
declare r public.papelera%rowtype;
begin
  select * into r from public.papelera where id = p_id and borrado_en > now() - interval '30 days' for update;
  if not found then raise exception 'no está en la papelera' using errcode = '22023'; end if;
  if r.tipo = 'parcela' then
    if exists (select 1 from public.parcelas where id = r.ref::bigint) then raise exception 'la parcela ya existe' using errcode = '22023'; end if;
    insert into public.parcelas overriding system value select * from jsonb_populate_record(null::public.parcelas, r.datos->'parcela');
    insert into public.datos_nasa overriding system value select * from jsonb_populate_recordset(null::public.datos_nasa, r.datos->'datos')
      on conflict do nothing;
    insert into public.zonas_restriccion overriding system value select * from jsonb_populate_recordset(null::public.zonas_restriccion, r.datos->'zonas')
      on conflict do nothing;
    update public.prototipos set parcela_id = r.ref::bigint where codigo in (select jsonb_array_elements_text(r.datos->'prototipos'));
  else
    if exists (select 1 from public.cultivos where slug = r.ref) then raise exception 'el cultivo ya existe' using errcode = '22023'; end if;
    insert into public.cultivos overriding system value select * from jsonb_populate_record(null::public.cultivos, r.datos->'cultivo');
    insert into public.etapas_cultivo overriding system value select * from jsonb_populate_recordset(null::public.etapas_cultivo, r.datos->'etapas');
  end if;
  delete from public.papelera where id = p_id;
  delete from public.recomendaciones where true;
  return r.tipo;
end $$;

-- Restaurar datos de demo: las 9 parcelas de ejemplo como estaban, sin parcelas ni cultivos agregados (a la papelera),
-- y la calibración de los prototipos como estaba (queda en el historial).
create or replace function public.restaurar_demo()
returns jsonb language plpgsql security definer set search_path = ''
as $$
declare r record; n_par int := 0; n_cul int := 0;
begin
  for r in select id from public.parcelas where not es_demo loop
    perform public.borrar_parcela(r.id); n_par := n_par + 1;
  end loop;
  for r in select s.* from public.demo_parcelas_snap s loop
    if not exists (select 1 from public.parcelas where id = r.id) then
      insert into public.parcelas overriding system value select * from public.demo_parcelas_snap where id = r.id;
      insert into public.datos_nasa overriding system value select * from public.demo_datos_snap where parcela_id = r.id on conflict do nothing;
      insert into public.zonas_restriccion overriding system value select * from public.demo_zonas_snap where parcela_id = r.id on conflict do nothing;
    else
      update public.parcelas p set nombre = s.nombre, geojson = s.geojson, area_ha = s.area_ha, sector_id = s.sector_id, cultivo_actual = s.cultivo_actual,
             cultivo_anterior = s.cultivo_anterior, ciclos_mismo_cultivo = s.ciclos_mismo_cultivo, fecha_siembra = s.fecha_siembra,
             tipo_suelo = s.tipo_suelo, prioridad = s.prioridad, prioridades = s.prioridades, tiene_riego = s.tiene_riego,
             maquinaria = s.maquinaria, mercado_preferido = s.mercado_preferido, rotacion_actual = s.rotacion_actual,
             meses_inundacion = s.meses_inundacion, es_demo = true
        from public.demo_parcelas_snap s where s.id = r.id and p.id = r.id;
    end if;
  end loop;
  for r in select slug from public.cultivos where personalizado loop
    perform public.borrar_cultivo(r.slug); n_cul := n_cul + 1;
  end loop;
  for r in select * from public.demo_prototipos_snap loop
    insert into public.calibraciones (prototipo_id, tipo, altura_cm, umbral_cm, lat, lon, parcela_id, anterior)
      select p.id, r.calibracion_tipo, null, null, r.lat, r.lon, r.parcela_id,
             jsonb_build_object('tipo', p.calibracion_tipo, 'altura_cm', p.altura_montaje_cm, 'umbral_cm', p.umbral_desborde_cm, 'restaurar_demo', true)
        from public.prototipos p where p.codigo = r.codigo
         and (p.calibracion_tipo, p.altura_montaje_cm, p.umbral_desborde_cm, p.parcela_id) is distinct from (r.calibracion_tipo, r.altura_montaje_cm, r.umbral_desborde_cm, r.parcela_id);
    update public.prototipos set calibracion_tipo = r.calibracion_tipo, ubicacion_verificada = false, altura_montaje_cm = r.altura_montaje_cm,
           umbral_desborde_cm = r.umbral_desborde_cm, lat = r.lat, lon = r.lon, parcela_id = r.parcela_id
     where codigo = r.codigo;
  end loop;
  update public.lecturas l set nivel_agua_cm = greatest(0, round(p.altura_montaje_cm - l.distancia_cm, 1))
    from public.prototipos p where p.id = l.prototipo_id and l.distancia_cm is not null;
  delete from public.recomendaciones where true;
  return jsonb_build_object('parcelas_a_papelera', n_par, 'cultivos_a_papelera', n_cul);
end $$;

do $$
declare f text;
begin
  foreach f in array array[
    'public.limite_escritura(text)',
    'public.guardar_parcela(bigint,text,jsonb,numeric,bigint,text,date,jsonb,boolean,smallint[],text,text,text)',
    'public.borrar_parcela(bigint)',
    'public.guardar_cultivo(text,text,text,text,smallint,smallint,smallint,boolean,text,smallint,smallint,smallint,boolean,smallint,smallint,smallint,text,jsonb,jsonb,text[])',
    'public.borrar_cultivo(text)',
    'public.calibrar_prototipo(text,text,numeric,numeric,double precision,double precision,bigint,boolean)',
    'public.moderar_reporte(uuid,boolean,text)',
    'public.moderacion_lista(integer)',
    'public.papelera_lista()',
    'public.restaurar_papelera(bigint)',
    'public.restaurar_demo()'
  ] loop
    execute format('revoke execute on function %s from public, anon, authenticated', f);
  end loop;
end $$;
