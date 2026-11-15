-- Historial del radar DSWx-S1 anterior al periodo que usa el motor (desde dic. 2023) en un producto APARTE:
-- el motor (y producción) leen solo 'DSWX_S1'; 'DSWX_S1_HIST' solo lo usa la frecuencia histórica y la calibración
-- de la probabilidad de inundación. Solo amplía la lista permitida (aditiva).
alter table public.datos_nasa drop constraint if exists datos_nasa_producto_check;
alter table public.datos_nasa add constraint datos_nasa_producto_check
  check (producto in ('DSWX_S1','DSWX_S1_HIST','IMERG','POWER','NASADEM','NDVI','SMAP'));
