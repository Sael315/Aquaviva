-- =====================================================================
-- Reportes de agricultores con foto y mapa (2026-11-15). Públicos, sin login. SOLO ADITIVA.
--
-- Seguridad y privacidad:
--   * Ninguna tabla tiene grants para anon/authenticated: el navegador NO lee ni escribe directo.
--     La API pública (PHP) lee solo columnas públicas (coordenada redondeada ~100 m, sin nombre ni contacto).
--   * crear_reporte / registrar_foto: EXECUTE revocado a public, anon y authenticated. Solo las llama PHP en el
--     servidor (parámetros ligados), así nadie con la clave pública se salta los límites.
--   * Límites atómicos dentro de la RPC: por dispositivo, por IP (HMAC del servidor, nunca la IP cruda) y global.
--   * Nombre y contacto en una tabla aparte (reportes_contacto) que nunca sale en público.
--   * Moderación: ocultar (no borrar) con el JWT del equipo y es_equipo(). Ocultar retira también las fotos del proxy.
--   * Purga: los hashes de IP se borran a las 48 h (dentro de crear_reporte; sin cron).
--   * Fotos: bucket PRIVADO «reportes»; se suben y se sirven solo desde PHP (proxy por id opaco).
-- =====================================================================

create table if not exists public.reportes_campo (
  id               bigint generated always as identity primary key,
  publico_id       uuid not null default gen_random_uuid() unique,
  lat              double precision not null check (lat between 19.40 and 19.80),      -- exacta: privada (cálculo)
  lon              double precision not null check (lon between -71.30 and -70.80),
  lat_pub          double precision not null,                                          -- redondeada ~100 m: pública
  lon_pub          double precision not null,
  estado           text not null check (estado in ('inundado','encharcado','humedo','seco')),
  fecha            date not null,
  nota             text check (char_length(nota) <= 280),
  sector_id        bigint references public.sectores(id) on delete set null,
  parcela_id       bigint references public.parcelas(id) on delete set null,
  dispositivo_hash text,
  ip_hash          text,
  subida_token_hash text,
  subida_expira    timestamptz,
  n_fotos          smallint not null default 0,
  oculto           boolean not null default false,
  oculto_motivo    text,
  oculto_en        timestamptz,
  oculto_por       uuid references auth.users(id) on delete set null,
  creado_en        timestamptz not null default now()
);
create index if not exists reportes_campo_fecha_idx on public.reportes_campo(fecha desc) where not oculto;
create index if not exists reportes_campo_disp_idx on public.reportes_campo(dispositivo_hash, creado_en);
create index if not exists reportes_campo_ip_idx on public.reportes_campo(ip_hash, creado_en);
create index if not exists reportes_campo_sector_idx on public.reportes_campo(sector_id);
create index if not exists reportes_campo_parcela_idx on public.reportes_campo(parcela_id);

create table if not exists public.reportes_fotos (
  id          bigint generated always as identity primary key,
  publico_id  uuid not null default gen_random_uuid() unique,
  reporte_id  bigint not null references public.reportes_campo(id) on delete cascade,
  ruta        text not null,
  ruta_mini   text not null,
  bytes       integer not null check (bytes > 0 and bytes <= 5242880),
  ancho       integer, alto integer,
  creado_en   timestamptz not null default now()
);
create index if not exists reportes_fotos_rep_idx on public.reportes_fotos(reporte_id);

create table if not exists public.reportes_contacto (
  reporte_id bigint primary key references public.reportes_campo(id) on delete cascade,
  nombre     text check (char_length(nombre) <= 80),
  contacto   text check (char_length(contacto) <= 120)
);

do $$
declare t text;
begin
  foreach t in array array['reportes_campo','reportes_fotos','reportes_contacto'] loop
    execute format('alter table public.%I enable row level security', t);
    execute format('revoke all on public.%I from anon, authenticated', t);
  end loop;
end $$;

-- Crear un reporte (solo PHP). Devuelve el id interno. Errores: 22023 datos, AV429 límite.
create or replace function public.crear_reporte(
  p_lat double precision, p_lon double precision, p_estado text, p_fecha date, p_nota text,
  p_dispositivo_hash text, p_ip_hash text, p_sector_id bigint, p_parcela_id bigint,
  p_nombre text, p_contacto text, p_token_hash text
) returns bigint language plpgsql security definer set search_path = ''
as $$
declare v_id bigint;
begin
  if p_lat is null or p_lon is null or p_lat not between 19.40 and 19.80 or p_lon not between -71.30 and -70.80 then
    raise exception 'ubicación fuera de la zona' using errcode = '22023'; end if;
  if p_estado not in ('inundado','encharcado','humedo','seco') then raise exception 'estado inválido' using errcode = '22023'; end if;
  if p_fecha is null or p_fecha > current_date + 1 or p_fecha < current_date - 30 then raise exception 'fecha inválida' using errcode = '22023'; end if;
  if char_length(coalesce(p_nota, '')) > 280 or char_length(coalesce(p_nombre, '')) > 80 or char_length(coalesce(p_contacto, '')) > 120 then
    raise exception 'texto demasiado largo' using errcode = '22023'; end if;
  if coalesce(p_dispositivo_hash, '') !~ '^[0-9a-f]{64}$' or coalesce(p_ip_hash, '') !~ '^[0-9a-f]{64}$' or coalesce(p_token_hash, '') !~ '^[0-9a-f]{64}$' then
    raise exception 'identificadores inválidos' using errcode = '22023'; end if;
  -- Límites (atómicos: un candado por dispositivo e IP evita la carrera entre peticiones simultáneas)
  perform pg_advisory_xact_lock(hashtext(p_dispositivo_hash));
  perform pg_advisory_xact_lock(hashtext(p_ip_hash));
  if (select count(*) from public.reportes_campo where dispositivo_hash = p_dispositivo_hash and creado_en > now() - interval '1 hour') >= 3
     or (select count(*) from public.reportes_campo where ip_hash = p_ip_hash and creado_en > now() - interval '1 hour') >= 6
     or (select count(*) from public.reportes_campo where creado_en > now() - interval '1 hour') >= 200 then
    raise exception 'demasiados reportes; inténtalo más tarde' using errcode = 'AV429';
  end if;
  insert into public.reportes_campo (lat, lon, lat_pub, lon_pub, estado, fecha, nota, sector_id, parcela_id, dispositivo_hash, ip_hash,
                                     subida_token_hash, subida_expira)
  values (p_lat, p_lon, round(p_lat::numeric, 3)::double precision, round(p_lon::numeric, 3)::double precision, p_estado, p_fecha,
          nullif(btrim(p_nota), ''), p_sector_id, p_parcela_id, p_dispositivo_hash, p_ip_hash, p_token_hash, now() + interval '20 minutes')
  returning id into v_id;
  if nullif(btrim(coalesce(p_nombre, '')), '') is not null or nullif(btrim(coalesce(p_contacto, '')), '') is not null then
    insert into public.reportes_contacto (reporte_id, nombre, contacto) values (v_id, nullif(btrim(p_nombre), ''), nullif(btrim(p_contacto), ''));
  end if;
  -- Privacidad: el hash de IP solo sirve para el límite; se borra a las 48 h
  update public.reportes_campo set ip_hash = null where ip_hash is not null and creado_en < now() - interval '48 hours';
  return v_id;
end $$;

-- Registrar una foto ya subida al bucket (solo PHP). Token de un solo uso por reporte, caduca en 20 min, máx. 4 fotos.
create or replace function public.registrar_foto(
  p_reporte_publico uuid, p_token_hash text, p_ruta text, p_ruta_mini text, p_bytes integer, p_ancho integer, p_alto integer
) returns uuid language plpgsql security definer set search_path = ''
as $$
declare r public.reportes_campo%rowtype; v uuid;
begin
  select * into r from public.reportes_campo where publico_id = p_reporte_publico for update;
  if not found or r.oculto or r.subida_token_hash is null or r.subida_token_hash <> p_token_hash or r.subida_expira < now() then
    raise exception 'subida no autorizada' using errcode = '42501'; end if;
  if r.n_fotos >= 4 then raise exception 'máximo 4 fotos' using errcode = '22023'; end if;
  if p_ruta !~ '^[0-9a-f-]{36}/[0-9a-f]{32}\.jpg$' or p_ruta_mini !~ '^[0-9a-f-]{36}/[0-9a-f]{32}_m\.jpg$' then
    raise exception 'ruta inválida' using errcode = '22023'; end if;
  insert into public.reportes_fotos (reporte_id, ruta, ruta_mini, bytes, ancho, alto) values (r.id, p_ruta, p_ruta_mini, p_bytes, p_ancho, p_alto)
  returning publico_id into v;
  update public.reportes_campo set n_fotos = n_fotos + 1,
         subida_token_hash = case when n_fotos + 1 >= 4 then null else subida_token_hash end
   where id = r.id;
  return v;
end $$;

-- Moderación (equipo, con su JWT por REST)
create or replace function public.moderar_reporte(p_publico uuid, p_oculto boolean, p_motivo text)
returns boolean language plpgsql security definer set search_path = ''
as $$
begin
  if not public.es_equipo() then raise exception 'solo el equipo puede moderar' using errcode = '42501'; end if;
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
  if not public.es_equipo() then raise exception 'solo el equipo' using errcode = '42501'; end if;
  return coalesce((select jsonb_agg(jsonb_build_object(
      'id', r.publico_id, 'estado', r.estado, 'fecha', r.fecha, 'nota', r.nota, 'lat', r.lat_pub, 'lon', r.lon_pub,
      'sector', s.nombre, 'oculto', r.oculto, 'motivo', r.oculto_motivo, 'creado_en', r.creado_en,
      'nombre', c.nombre, 'contacto', c.contacto,
      'fotos', coalesce((select jsonb_agg(f.publico_id order by f.id) from public.reportes_fotos f where f.reporte_id = r.id), '[]'::jsonb))
      order by r.creado_en desc)
    from public.reportes_campo r left join public.sectores s on s.id = r.sector_id left join public.reportes_contacto c on c.reporte_id = r.id
   where r.creado_en > now() - make_interval(days => greatest(1, least(coalesce(p_dias, 60), 365)))), '[]'::jsonb);
end $$;

do $$
begin
  revoke execute on function public.crear_reporte(double precision,double precision,text,date,text,text,text,bigint,bigint,text,text,text) from public, anon, authenticated;
  revoke execute on function public.registrar_foto(uuid,text,text,text,integer,integer,integer) from public, anon, authenticated;
  revoke execute on function public.moderar_reporte(uuid,boolean,text) from public, anon;
  grant execute on function public.moderar_reporte(uuid,boolean,text) to authenticated;
  revoke execute on function public.moderacion_lista(integer) from public, anon;
  grant execute on function public.moderacion_lista(integer) to authenticated;
end $$;

-- Bucket privado para las fotos (5 MB, solo JPEG: el servidor recodifica todo a JPEG sin EXIF)
insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values ('reportes', 'reportes', false, 5242880, array['image/jpeg'])
on conflict (id) do update set public = false, file_size_limit = 5242880, allowed_mime_types = array['image/jpeg'];
