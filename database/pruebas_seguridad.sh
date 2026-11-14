#!/usr/bin/env bash
# AquaViva · Pruebas de seguridad de Supabase como rol anon (Fase 2).
# Uso (desde C:\AquaViva, en Git Bash):  bash database/pruebas_seguridad.sh
# Lee la clave publishable de .env y el token de AR-001 de firmware/secrets.local.txt; no imprime secretos.
# Crea lecturas con fuente='prueba': bórralas después (delete from lecturas where fuente='prueba').
set -u
U=$(grep ^SUPABASE_URL= .env | cut -d= -f2)
K=$(grep ^SUPABASE_ANON_KEY= .env | cut -d= -f2)
T=$(grep ^AR-001= firmware/secrets.local.txt | cut -d= -f2)
H=(-H "apikey: $K" -H "Content-Type: application/json")
t(){ printf "%-46s esperado %-4s → " "$1" "$2"; shift 2; curl -s -m 20 -o /dev/null -w "%{http_code}\n" "$@"; }
t "anon lee parcelas"                 200 "${H[@]}" "$U/rest/v1/parcelas?select=id&limit=1"
t "anon lee token_hash"               401 "${H[@]}" "$U/rest/v1/prototipos?select=token_hash"
t "anon lee prototipos sin token"     200 "${H[@]}" "$U/rest/v1/prototipos?select=codigo,activo"
t "anon inserta en lecturas"          401 "${H[@]}" -X POST "$U/rest/v1/lecturas" -d '{"prototipo_id":1,"distancia_cm":50,"nivel_agua_cm":1,"fuente":"prueba"}'
t "anon modifica parcelas"            401 "${H[@]}" -X PATCH "$U/rest/v1/parcelas?id=eq.1" -d '{"nombre":"x"}'
t "RPC token incorrecto"              403 "${H[@]}" -X POST "$U/rest/v1/rpc/registrar_lectura" -d '{"p_codigo":"AR-001","p_token":"malo","p_distancia_cm":80,"p_fuente":"prueba"}'
t "RPC distancia fuera de rango"      400 "${H[@]}" -X POST "$U/rest/v1/rpc/registrar_lectura" -d "{\"p_codigo\":\"AR-001\",\"p_token\":\"$T\",\"p_distancia_cm\":999,\"p_fuente\":\"prueba\"}"
t "RPC prototipo inactivo (AR-002)"   403 "${H[@]}" -X POST "$U/rest/v1/rpc/registrar_lectura" -d "{\"p_codigo\":\"AR-002\",\"p_token\":\"$T\",\"p_distancia_cm\":80,\"p_fuente\":\"prueba\"}"
t "RPC válida"                        200 "${H[@]}" -X POST "$U/rest/v1/rpc/registrar_lectura" -d "{\"p_codigo\":\"AR-001\",\"p_token\":\"$T\",\"p_distancia_cm\":120,\"p_fuente\":\"prueba\"}"
t "RPC repetida en menos de 10 s"     429 "${H[@]}" -X POST "$U/rest/v1/rpc/registrar_lectura" -d "{\"p_codigo\":\"AR-001\",\"p_token\":\"$T\",\"p_distancia_cm\":120,\"p_fuente\":\"prueba\"}"
t "anon lee reportes no aprobados"    200 "${H[@]}" "$U/rest/v1/reportes_agricultor?select=id"
