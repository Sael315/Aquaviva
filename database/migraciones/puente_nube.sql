-- Puente MQTT en la nube (2026-11-15). Aplicado en Supabase como migraciones puente_nube_base y puente_nube_cron.
-- Edge Function: supabase/functions/puente-mqtt/index.ts (verify_jwt = false; se autentica con x-puente-secreto).
-- Secretos en Supabase Vault (nunca en el código):
--   puente_cron_secret : se genera aquí con gen_random_bytes (nadie lo ve).
--   ar001_token        : se carga con un script local que lo lee de firmware/secrets.local.txt sin imprimirlo
--                        (select vault.create_secret('<token>', 'ar001_token', '...')).

create extension if not exists pg_net;
create extension if not exists pg_cron;

do $$
begin
  if not exists (select 1 from vault.secrets where name = 'puente_cron_secret') then
    perform vault.create_secret(encode(extensions.gen_random_bytes(32), 'hex'), 'puente_cron_secret',
                                'Cabecera x-puente-secreto que pg_cron envía a la Edge Function puente-mqtt');
  end if;
end $$;

-- Solo service_role (la Edge Function): valida el secreto del cron, devuelve el token del prototipo (Vault)
-- y si hubo una lectura en los últimos 30 s (el .bat de respaldo corre) para no duplicar.
create or replace function public.puente_verificar(p_secreto text, p_codigo text default 'AR-001')
returns jsonb
language plpgsql
security definer
set search_path to 'public', 'pg_temp'
as $$
declare
  v_ok boolean;
  v_token text;
  v_ultima timestamptz;
begin
  select p_secreto is not null and length(p_secreto) = 64 and decrypted_secret = p_secreto
    into v_ok from vault.decrypted_secrets where name = 'puente_cron_secret';
  if not coalesce(v_ok, false) then
    return jsonb_build_object('ok', false);
  end if;
  select decrypted_secret into v_token from vault.decrypted_secrets where name = lower(replace(p_codigo, '-', '')) || '_token';
  select max(l.ts) into v_ultima from public.lecturas l join public.prototipos p on p.id = l.prototipo_id where p.codigo = p_codigo;
  return jsonb_build_object('ok', true, 'token', v_token,
                            'reciente', v_ultima is not null and v_ultima > now() - interval '30 seconds');  -- .bat guarda cada 15–25 s
end;
$$;
revoke all on function public.puente_verificar(text, text) from public, anon, authenticated;
grant execute on function public.puente_verificar(text, text) to service_role;

-- Cada minuto
select cron.unschedule(jobid) from cron.job where jobname = 'puente-mqtt';
select cron.schedule(
  'puente-mqtt',
  '* * * * *',
  $cron$
  select net.http_post(
    url := 'https://itdxoedtdjvivyugozci.supabase.co/functions/v1/puente-mqtt',
    headers := jsonb_build_object(
      'Content-Type', 'application/json',
      'x-puente-secreto', (select decrypted_secret from vault.decrypted_secrets where name = 'puente_cron_secret')),
    body := '{}'::jsonb,
    timeout_milliseconds := 40000);
  $cron$
);

-- Pausar:   select cron.unschedule('puente-mqtt');
-- Ver runs: select * from cron.job_run_details where jobid = (select jobid from cron.job where jobname='puente-mqtt') order by start_time desc limit 10;
-- Respuestas de la función: select id, status_code, content from net._http_response order by id desc limit 10;
