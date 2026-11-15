-- AR-002 y AR-003 no tienen hardware (0 lecturas): se quitan (pedido del usuario, 2026-11-15). AR-001 sigue.
delete from public.prototipos where codigo in ('AR-002', 'AR-003') and not exists (select 1 from public.lecturas l where l.prototipo_id = prototipos.id);
delete from public.demo_prototipos_snap where codigo in ('AR-002', 'AR-003');
