-- Mantenimiento diario (2026-11-15). PENDIENTE DE EJECUTAR por el equipo:
-- Supabase → proyecto Aquaviva → SQL Editor → pegar y «Run».
-- Borra cada día a las 03:15 UTC el registro de pg_cron y las respuestas de pg_net de más de 7 días
-- (el puente cada minuto añade ~1.440 filas al día a cron.job_run_details).

select cron.unschedule(jobid) from cron.job where jobname = 'limpiar-registros-cron';
select cron.schedule(
  'limpiar-registros-cron',
  '15 3 * * *',
  $cron$
  delete from cron.job_run_details where end_time < now() - interval '7 days';
  delete from net._http_response where created < now() - interval '7 days';
  $cron$
);

-- Comprobar:  select jobname, schedule, active from cron.job order by jobname;
