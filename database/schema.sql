-- =====================================================================
-- AquaViva · Esquema (Supabase / PostgreSQL 17)
-- Proyecto oficial: itdxoedtdjvivyugozci. Idempotente en lo posible.
-- Reglas: RLS en todas las tablas; anon solo LEE datos públicos; nadie escribe
-- directo en lecturas (solo vía RPC registrar_lectura); token_hash nunca es legible.
-- =====================================================================

create extension if not exists pgcrypto with schema extensions;

-- ---------- Geografía ----------
create table if not exists public.regiones (
  id       bigint generated always as identity primary key,
  slug     text not null unique,
  nombre   text not null,
  geojson  jsonb,
  aproximado boolean not null default true
);

create table if not exists public.sectores (
  id        bigint generated always as identity primary key,
  region_id bigint not null references public.regiones(id) on delete restrict,
  slug      text not null unique,
  nombre    text not null,
  geojson   jsonb,
  aproximado boolean not null default true
);
create index if not exists sectores_region_idx on public.sectores(region_id);

create table if not exists public.parcelas (
  id                   bigint generated always as identity primary key,
  sector_id            bigint not null references public.sectores(id) on delete restrict,
  nombre               text not null,
  geojson              jsonb not null,
  area_ha              numeric(8,2) check (area_ha > 0),
  cultivo_actual       text,
  cultivo_anterior     text,
  ciclos_mismo_cultivo smallint not null default 0 check (ciclos_mismo_cultivo >= 0),
  fecha_siembra        date,
  tipo_suelo           text,
  prioridad            text not null default 'ingreso',
  prioridades          text[] not null default '{}',
  tiene_riego          boolean not null default false,
  maquinaria           text,
  mercado_preferido    text,
  rotacion_actual      jsonb not null default '[]'::jsonb,
  es_demo              boolean not null default true,
  creado_en            timestamptz not null default now(),
  constraint parcelas_prioridad_chk check (prioridad in ('ingreso','suelo','agua')),
  constraint parcelas_prioridades_chk check (prioridades <@ array[
    'agua','ingreso','estructura_suelo','forraje','nitrogeno','erosion','materia_organica','mercado'
  ]::text[])
);
create index if not exists parcelas_sector_idx on public.parcelas(sector_id);

-- ---------- Cultivos (los valores se cargan en la Fase 4, con fuente y «a validar») ----------
create table if not exists public.cultivos (
  id                     bigint generated always as identity primary key,
  slug                   text not null unique,
  nombre                 text not null,
  nombre_en              text,
  agua_necesaria         smallint check (agua_necesaria between 1 and 5),
  fija_nitrogeno         boolean not null default false,
  raiz                   text check (raiz in ('superficial','media','profunda')),
  tolera_encharcamiento  smallint check (tolera_encharcamiento between 1 and 5),
  tolera_sequia          smallint check (tolera_sequia between 1 and 5),
  ciclo_dias             smallint check (ciclo_dias > 0),
  cobertura_suelo        smallint check (cobertura_suelo between 1 and 5),
  valor_forraje          smallint check (valor_forraje between 1 and 5),
  perenne                boolean not null default false,
  fuente                 text not null default 'Propuesta inicial. A validar con técnicos locales.'
);

create table if not exists public.etapas_cultivo (
  id                   bigint generated always as identity primary key,
  cultivo_id           bigint not null references public.cultivos(id) on delete cascade,
  etapa                text not null,
  orden                smallint not null,
  dias_inicio          smallint not null check (dias_inicio >= 0),
  dias_fin             smallint not null,
  sensibilidad_exceso  numeric(3,2) not null check (sensibilidad_exceso between 0 and 1),
  sensibilidad_deficit numeric(3,2) not null check (sensibilidad_deficit between 0 and 1),
  fuente               text not null default 'Propuesta inicial. A validar con técnicos locales.',
  constraint etapas_rango_chk check (dias_fin > dias_inicio),
  unique (cultivo_id, orden)
);

create table if not exists public.recomendaciones_cultivo (
  id             bigint generated always as identity primary key,
  cultivo_id     bigint not null references public.cultivos(id) on delete cascade,
  estado_hidrico text not null check (estado_hidrico in ('seco','optimo','humedo','saturado')),
  etapa          text,
  medida         text not null,
  medida_en      text,
  fuente         text not null default 'Propuesta inicial. A validar con técnicos locales.'
);
create index if not exists rec_cultivo_idx on public.recomendaciones_cultivo(cultivo_id, estado_hidrico);

-- ---------- Resultados calculados ----------
create table if not exists public.zonas_restriccion (
  id           bigint generated always as identity primary key,
  sector_id    bigint references public.sectores(id) on delete cascade,
  parcela_id   bigint references public.parcelas(id) on delete cascade,
  geojson      jsonb not null,
  nivel        text not null check (nivel in ('precaucion','restringida','no_sembrar')),
  razones      jsonb not null default '[]'::jsonb,
  confianza    text not null check (confianza in ('alta','media','baja')),
  calculado_en timestamptz not null default now()
);
create index if not exists zonas_sector_idx on public.zonas_restriccion(sector_id);
create index if not exists zonas_parcela_idx on public.zonas_restriccion(parcela_id);

create table if not exists public.climatologia (
  id              bigint generated always as identity primary key,
  region_id       bigint references public.regiones(id) on delete cascade,
  parcela_id      bigint references public.parcelas(id) on delete cascade,
  semana_del_anio smallint not null check (semana_del_anio between 1 and 53),
  lluvia_p50      numeric(7,2),
  lluvia_p90      numeric(7,2),
  prob_agua_dswx  numeric(4,3) check (prob_agua_dswx between 0 and 1),
  gwet_medio      numeric(4,3),
  t2m_max         numeric(5,2),
  fuente          text not null,
  periodo         text not null,
  constraint clim_ambito_chk check ((region_id is null) <> (parcela_id is null))
);
create unique index if not exists clim_region_semana_uq on public.climatologia(region_id, semana_del_anio) where region_id is not null;
create unique index if not exists clim_parcela_semana_uq on public.climatologia(parcela_id, semana_del_anio) where parcela_id is not null;

create table if not exists public.calendario_siembra (
  id             bigint generated always as identity primary key,
  parcela_id     bigint not null references public.parcelas(id) on delete cascade,
  cultivo_id     bigint not null references public.cultivos(id) on delete cascade,
  semana_siembra date not null,
  puntaje        smallint not null check (puntaje between 0 and 100),
  nivel          text not null check (nivel in ('bueno','aceptable','riesgoso')),
  riesgo_exceso  numeric(5,3),
  riesgo_deficit numeric(5,3),
  segun_pronostico boolean not null default false,
  razones        jsonb not null default '[]'::jsonb,
  calculado_en   timestamptz not null default now(),
  unique (parcela_id, cultivo_id, semana_siembra)
);
create index if not exists cal_cultivo_idx on public.calendario_siembra(cultivo_id);

create table if not exists public.estrategias (
  id         bigint generated always as identity primary key,
  parcela_id bigint not null references public.parcelas(id) on delete cascade,
  tipo       text not null check (tipo in ('actual','sugerida','alternativa')),
  secuencia  jsonb not null,
  puntajes   jsonb not null,
  por_que    text,
  evidencia  jsonb not null default '[]'::jsonb,
  vacios     jsonb not null default '[]'::jsonb,
  riesgos    jsonb not null default '[]'::jsonb,
  creado_en  timestamptz not null default now()
);
create index if not exists estrategias_parcela_idx on public.estrategias(parcela_id, creado_en desc);

-- ---------- Sensores ----------
create table if not exists public.prototipos (
  id                 bigint generated always as identity primary key,
  codigo             text not null unique check (codigo ~ '^AR-[0-9]{3}$'),
  nombre             text,
  parcela_id         bigint references public.parcelas(id) on delete set null,
  sector_id          bigint references public.sectores(id) on delete set null,
  altura_montaje_cm  numeric(6,1) not null check (altura_montaje_cm > 0),
  umbral_desborde_cm numeric(6,1) not null check (umbral_desborde_cm > 0),
  lat                double precision check (lat between -90 and 90),
  lon                double precision check (lon between -180 and 180),
  ubicacion_verificada boolean not null default false,
  token_hash         text not null,
  activo             boolean not null default false,
  ultima_conexion    timestamptz
);
create index if not exists prototipos_parcela_idx on public.prototipos(parcela_id);
create index if not exists prototipos_sector_idx on public.prototipos(sector_id);

create table if not exists public.lecturas (
  id            bigint generated always as identity primary key,
  prototipo_id  bigint not null references public.prototipos(id) on delete cascade,
  ts            timestamptz not null default now(),
  distancia_cm  numeric(6,1) not null,
  nivel_agua_cm numeric(6,1) not null,
  temperatura_c numeric(4,1),
  humedad_rel   numeric(4,1),
  fuente        text not null check (fuente in ('esp01','mqtt','prueba'))
);
create index if not exists lecturas_proto_ts_idx on public.lecturas(prototipo_id, ts desc);

-- ---------- Datos externos ----------
create table if not exists public.datos_nasa (
  id             bigint generated always as identity primary key,
  parcela_id     bigint references public.parcelas(id) on delete cascade,
  region_id      bigint references public.regiones(id) on delete cascade,
  producto       text not null check (producto in ('DSWX_S1','IMERG','POWER','NASADEM','NDVI','SMAP')),
  variable       text not null,
  valor          double precision,
  fecha_dato     date not null,
  granulo_origen text,
  obtenido_en    timestamptz not null default now(),
  constraint dn_ambito_chk check ((parcela_id is null) <> (region_id is null))
);
create unique index if not exists dn_parcela_uq on public.datos_nasa(parcela_id, producto, variable, fecha_dato) where parcela_id is not null;
create unique index if not exists dn_region_uq on public.datos_nasa(region_id, producto, variable, fecha_dato) where region_id is not null;

create table if not exists public.pronostico (
  id             bigint generated always as identity primary key,
  region_id      bigint not null references public.regiones(id) on delete cascade,
  fecha_objetivo date not null,
  lluvia_mm      numeric(6,1),
  prob_lluvia    numeric(5,1) check (prob_lluvia between 0 and 100),
  modelo         text not null check (modelo in ('GFS','GEFS')),
  corrida        timestamptz,
  obtenido_en    timestamptz not null default now(),
  unique (region_id, fecha_objetivo, modelo)
);

-- ---------- Recomendaciones e IA ----------
create table if not exists public.recomendaciones (
  id               bigint generated always as identity primary key,
  parcela_id       bigint not null references public.parcelas(id) on delete cascade,
  estado_hidrico   text not null check (estado_hidrico in ('seco','optimo','humedo','saturado','insuficiente')),
  indice           numeric(5,1) check (indice between 0 and 100),
  confianza        text not null check (confianza in ('alta','media','baja')),
  cultivo_sugerido text,
  alternativas     jsonb not null default '[]'::jsonb,
  evitar           jsonb not null default '[]'::jsonb,
  ventana          text,
  razones          jsonb not null default '[]'::jsonb,
  creado_en        timestamptz not null default now()
);
create index if not exists recs_parcela_idx on public.recomendaciones(parcela_id, creado_en desc);

create table if not exists public.analisis_ia (
  id           bigint generated always as identity primary key,
  parcela_id   bigint not null references public.parcelas(id) on delete cascade,
  idioma       text not null check (idioma in ('es','en')),
  hash_entrada text not null,
  salida       jsonb not null,
  modelo       text not null,
  creado_en    timestamptz not null default now(),
  unique (parcela_id, idioma, hash_entrada)
);

create table if not exists public.reportes_agricultor (
  id         bigint generated always as identity primary key,
  parcela_id bigint references public.parcelas(id) on delete set null,
  foto_url   text,
  lat        double precision,
  lon        double precision,
  nota       text check (char_length(nota) <= 1000),
  creado_en  timestamptz not null default now(),
  aprobado   boolean not null default false
);
create index if not exists reportes_parcela_idx on public.reportes_agricultor(parcela_id);

create table if not exists public.alertas (
  id         bigint generated always as identity primary key,
  parcela_id bigint references public.parcelas(id) on delete cascade,
  nivel      text not null check (nivel in ('normal','atencion','prepararse')),
  mensaje    text not null,
  creado_en  timestamptz not null default now()
);
create index if not exists alertas_parcela_idx on public.alertas(parcela_id, creado_en desc);

create table if not exists public.asociaciones (
  id        bigint generated always as identity primary key,
  nombre    text not null,
  contacto  text,
  sector_id bigint references public.sectores(id) on delete set null
);
create index if not exists asociaciones_sector_idx on public.asociaciones(sector_id);

-- =====================================================================
-- RLS: activada en todas; anon/authenticated solo leen lo público.
-- Las escrituras las hace el backend (PDO con rol con bypass) o las RPC.
-- =====================================================================
do $$
declare t text;
begin
  foreach t in array array[
    'regiones','sectores','parcelas','cultivos','etapas_cultivo','recomendaciones_cultivo',
    'zonas_restriccion','climatologia','calendario_siembra','estrategias','prototipos','lecturas',
    'datos_nasa','pronostico','recomendaciones','analisis_ia','reportes_agricultor','alertas','asociaciones'
  ] loop
    execute format('alter table public.%I enable row level security', t);
    execute format('revoke insert, update, delete, truncate on public.%I from anon, authenticated', t);
    execute format('grant select on public.%I to anon, authenticated', t);
    if t <> 'reportes_agricultor' then
      execute format('drop policy if exists lectura_publica on public.%I', t);
      execute format('create policy lectura_publica on public.%I for select to anon, authenticated using (true)', t);
    end if;
  end loop;
end $$;

-- Reportes: solo los aprobados son públicos.
drop policy if exists lectura_publica_aprobados on public.reportes_agricultor;
create policy lectura_publica_aprobados on public.reportes_agricultor
  for select to anon, authenticated using (aprobado);

-- Prototipos: token_hash jamás legible por anon/authenticated (permiso por columna).
revoke select on public.prototipos from anon, authenticated;
grant select (id, codigo, nombre, parcela_id, sector_id, altura_montaje_cm, umbral_desborde_cm,
              lat, lon, ubicacion_verificada, activo, ultima_conexion)
  on public.prototipos to anon, authenticated;

-- =====================================================================
-- Vista: última lectura por prototipo (respeta la RLS del que consulta).
-- =====================================================================
create or replace view public.v_ultima_lectura with (security_invoker = true) as
select distinct on (l.prototipo_id)
  l.prototipo_id, p.codigo, p.parcela_id, p.sector_id, p.activo, p.ultima_conexion,
  p.umbral_desborde_cm, l.ts, l.distancia_cm, l.nivel_agua_cm, l.temperatura_c, l.humedad_rel, l.fuente
from public.lecturas l
join public.prototipos p on p.id = l.prototipo_id
order by l.prototipo_id, l.ts desc;
grant select on public.v_ultima_lectura to anon, authenticated;

-- =====================================================================
-- RPC: registrar_lectura (la llaman el ESP-01 y el puente MQTT sin sesión).
-- SECURITY DEFINER a propósito: valida token, rangos y frecuencia antes de insertar.
-- Token: aleatorio de 256 bits; se guarda sha256 (pgcrypto.digest). Con tokens de alta
-- entropía, un hash rápido es suficiente y no se puede atacar por diccionario.
-- =====================================================================
create or replace function public.registrar_lectura(
  p_codigo        text,
  p_token         text,
  p_distancia_cm  numeric,
  p_temperatura_c numeric default null,
  p_humedad_rel   numeric default null,
  p_fuente        text default 'esp01'
) returns jsonb
language plpgsql
security definer
set search_path = public, pg_temp
as $$
declare
  v_proto public.prototipos%rowtype;
  v_nivel numeric;
  v_ultima timestamptz;
begin
  if p_codigo is null or p_token is null or p_distancia_cm is null then
    raise exception 'Faltan datos obligatorios' using errcode = '22023';
  end if;

  select * into v_proto from public.prototipos where codigo = p_codigo;
  if not found or not v_proto.activo
     or v_proto.token_hash <> encode(extensions.digest(p_token, 'sha256'), 'hex') then
    -- Mismo mensaje para todo: no revela si el código existe.
    raise exception 'Prototipo o token no válido' using errcode = '28000';
  end if;

  if p_distancia_cm < 2 or p_distancia_cm > 400 then
    raise exception 'distancia_cm fuera de rango (2–400)' using errcode = '22003';
  end if;
  if p_temperatura_c is not null and (p_temperatura_c < 0 or p_temperatura_c > 60) then
    raise exception 'temperatura_c fuera de rango (0–60)' using errcode = '22003';
  end if;
  if p_humedad_rel is not null and (p_humedad_rel < 0 or p_humedad_rel > 100) then
    raise exception 'humedad_rel fuera de rango (0–100)' using errcode = '22003';
  end if;
  if coalesce(p_fuente, 'esp01') not in ('esp01','mqtt','prueba') then
    raise exception 'fuente no válida' using errcode = '22023';
  end if;

  -- Bloquea la fila del prototipo: dos llamadas simultáneas no se saltan el límite.
  perform 1 from public.prototipos where id = v_proto.id for update;
  select max(ts) into v_ultima from public.lecturas where prototipo_id = v_proto.id;
  if v_ultima is not null and v_ultima > now() - interval '10 seconds' then
    raise exception 'Demasiadas lecturas: máximo 1 cada 10 s' using errcode = 'PT429';
  end if;

  v_nivel := greatest(0, v_proto.altura_montaje_cm - p_distancia_cm);

  insert into public.lecturas (prototipo_id, distancia_cm, nivel_agua_cm, temperatura_c, humedad_rel, fuente)
  values (v_proto.id, p_distancia_cm, v_nivel, p_temperatura_c, p_humedad_rel, coalesce(p_fuente, 'esp01'));

  update public.prototipos set ultima_conexion = now() where id = v_proto.id;

  return jsonb_build_object('ok', true, 'codigo', v_proto.codigo, 'nivel_agua_cm', v_nivel,
                            'umbral_desborde_cm', v_proto.umbral_desborde_cm);
end;
$$;

revoke all on function public.registrar_lectura(text, text, numeric, numeric, numeric, text) from public, authenticated;
grant execute on function public.registrar_lectura(text, text, numeric, numeric, numeric, text) to anon, service_role;
