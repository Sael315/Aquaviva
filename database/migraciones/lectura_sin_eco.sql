-- Lecturas sin eco del ultrasónico (2026-11-14, Fase 6).
-- El ESP-01 publica Distancia = 999 cuando el sensor no ve ninguna superficie entre 2 y 400 cm.
-- Antes la RPC rechazaba la lectura entera; ahora guarda temperatura y humedad con distancia y nivel vacíos.
-- Esas filas no cuentan para el nivel de agua ni para la recomendación (el motor solo usa nivel_agua_cm no nulo).
-- Se mantienen: token sha256, prototipo activo, rangos de temperatura/humedad, fuente y 1 lectura cada 10 s.

alter table public.lecturas alter column distancia_cm drop not null;
alter table public.lecturas alter column nivel_agua_cm drop not null;

create or replace function public.registrar_lectura(
  p_codigo text, p_token text, p_distancia_cm numeric,
  p_temperatura_c numeric default null, p_humedad_rel numeric default null, p_fuente text default 'esp01')
returns jsonb
language plpgsql
security definer
set search_path to 'public', 'pg_temp'
as $function$
declare
  v_proto public.prototipos%rowtype;
  v_dist numeric;
  v_nivel numeric;
  v_ultima timestamptz;
begin
  if p_codigo is null or p_token is null then
    raise exception 'Faltan datos obligatorios' using errcode = '22023';
  end if;

  select * into v_proto from public.prototipos where codigo = p_codigo;
  if not found or not v_proto.activo
     or v_proto.token_hash <> encode(extensions.digest(p_token, 'sha256'), 'hex') then
    raise exception 'Prototipo o token no válido' using errcode = '28000';
  end if;

  -- Sin eco (999) o fuera de 2–400 cm: la distancia queda vacía, no se rechaza la lectura.
  v_dist := case when p_distancia_cm between 2 and 400 then p_distancia_cm else null end;

  if p_temperatura_c is not null and (p_temperatura_c < 0 or p_temperatura_c > 60) then
    raise exception 'temperatura_c fuera de rango (0–60)' using errcode = '22003';
  end if;
  if p_humedad_rel is not null and (p_humedad_rel < 0 or p_humedad_rel > 100) then
    raise exception 'humedad_rel fuera de rango (0–100)' using errcode = '22003';
  end if;
  if v_dist is null and p_temperatura_c is null and p_humedad_rel is null then
    raise exception 'Lectura vacía: sin distancia válida, temperatura ni humedad' using errcode = '22023';
  end if;
  if coalesce(p_fuente, 'esp01') not in ('esp01','mqtt','prueba') then
    raise exception 'fuente no válida' using errcode = '22023';
  end if;

  perform 1 from public.prototipos where id = v_proto.id for update;
  select max(ts) into v_ultima from public.lecturas where prototipo_id = v_proto.id;
  if v_ultima is not null and v_ultima > now() - interval '10 seconds' then
    raise exception 'Demasiadas lecturas: máximo 1 cada 10 s' using errcode = 'PT429';
  end if;

  v_nivel := case when v_dist is null then null else greatest(0, v_proto.altura_montaje_cm - v_dist) end;

  insert into public.lecturas (prototipo_id, distancia_cm, nivel_agua_cm, temperatura_c, humedad_rel, fuente)
  values (v_proto.id, v_dist, v_nivel, p_temperatura_c, p_humedad_rel, coalesce(p_fuente, 'esp01'));

  update public.prototipos set ultima_conexion = now() where id = v_proto.id;

  return jsonb_build_object('ok', true, 'codigo', v_proto.codigo, 'sin_eco', v_dist is null,
                            'nivel_agua_cm', v_nivel, 'umbral_desborde_cm', v_proto.umbral_desborde_cm);
end;
$function$;
