-- Fuente 'mqtt_nube' para distinguir el puente en la nube (Edge Function) del puente local (.bat, 'mqtt').
-- Aplicada en Supabase como migración fuente_mqtt_nube (2026-11-15). La función registrar_lectura completa
-- es la de lectura_sin_eco.sql con 'mqtt_nube' añadido a la lista de fuentes válidas.
alter table public.lecturas drop constraint lecturas_fuente_check;
alter table public.lecturas add constraint lecturas_fuente_check check (fuente = any (array['esp01','mqtt','mqtt_nube','prueba']));
-- En registrar_lectura: if coalesce(p_fuente, 'esp01') not in ('esp01','mqtt','mqtt_nube','prueba') then raise ...
