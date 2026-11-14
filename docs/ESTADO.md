# AquaViva — Estado del trabajo (traspaso entre sesiones)

> Léelo primero si retomas el trabajo desde otra cuenta o sesión. Se actualiza en cada parada.

**Última actualización:** 2026-11-14, fin de la Fase 2

## Cómo retomar

1. Abre `C:\AquaViva` en Claude Code. Rama de trabajo: **`dev`** (`main` = producción en Vercel).
2. Lee en este orden: este archivo → `docs/PLAN.md` → `docs/PROMPT_ClaudeCode_AquaViva.md` (instrucción principal, no está en git) → `docs/RETO_FieldShift.md` → `docs/FUENTES_DATOS_AquaViva.md`.
3. Asesor: `/advisor fable`. Al inicio de cada fase pide plan y reparto; al final, revisión crítica.
4. Subagentes en `.claude/agents/` (no están en git porque `.claude/` está ignorado; si faltan, se recrean según la sección 1.1 del prompt).
5. Skills: se cargan con el gestor de skills (`~/skills-biblioteca`), justo antes de la tarea que las necesita.

## Fases

| Fase | Estado |
|---|---|
| 0 Preparación | ✅ hecha y respondida |
| 1 Esqueleto y despliegue | ✅ código y build en Vercel OK · ⏳ falta: ver `api/diag` en el preview (protegido por Vercel Auth), variables en Vercel, claves en `.env`, borrar `diag` |
| 2 Base de datos | ✅ esquema, RLS, RPC, vista y seed aplicados; 13 pruebas de seguridad OK · ⏳ revisión crítica de Fable pendiente (estaba saturado) |
| 2–9 | pendientes |

## Datos clave (sin secretos)

- Repo: `Sael315/Aquaviva` (privado). Vercel: equipo AgroByte.
- Supabase oficial: proyecto **Aquaviva**, ref `itdxoedtdjvivyugozci` (vacío). Demo: `otanuqcyqmusjqaognum` (**no tocar**).
- MCP de Supabase en esta máquina: `supabase-cuenta`.
- PHP local: `C:/xampp/php/php.exe -d extension=pdo_pgsql`.
- Secretos: solo en `.env` (local) y en Vercel. Tokens de prototipos: `firmware/secrets.local.txt` (ignorado).

## Pendiente del equipo (🧑)

Al responder, marcar la casilla y anotar la decisión.

- [x] **Hora límite de entrega** (⚠️ supuesta, sin confirmar: dom 15-nov 11:59 p. m. RD; meta 6:00 p. m.) (fecha y hora local) → para fijar el tope de cada fase.
- [x] **Modelo de la sesión:** corre en Opus 5.5; el prompt (1.1) pide Sonnet 5.5 como ejecutor. ¿Cambiar con `/model sonnet` para gastar menos límite?
- [x] **Supabase oficial:** confirmar que es el proyecto «Aquaviva» (`itdxoedtdjvivyugozci`).
- [x] **Regla del arroz y DSWx** (`docs/PLAN.md` §2.6): ¿visto bueno?
- [x] **Logo AquaViva:** ¿fue generado con IA? (si sí, se declara en la entrega). ¿Hay **fotos reales de Mao** con permiso para el hero? Si no, se usa una foto libre con licencia citada.
- [x] **Lema del logo** «Recuperar • Filtrar • Reutilizar»: confirmar con el equipo que no se usa como eslogan.
- [x] **Skills a copiar al proyecto:** `frontend-design`, `supabase`, `supabase-postgres-best-practices`, `webapp-testing` (`dataviz` ya está integrada).
- [x] **Paralelizar la interfaz:** fijar el JSON de `api/recomendacion` al inicio de la Fase 4 para que la vista `parcela` se haga en paralelo (adelanta trabajo de la Fase 5).
- [ ] **Ya, en paralelo** (en `.env` y en Vercel, nunca en el chat): token de **Earthdata** (con GES DISC autorizado), clave de **Gemini**, contraseña y host del **pooler de Supabase**.

## Decisiones tomadas

- Ver `docs/PLAN.md` §2.
- **2026-11-14 (respuestas del equipo a la Fase 0):**
  - Entrega: se asume **domingo 15-nov 11:59 p. m. hora RD** (sin confirmar con el Local Lead). **Meta interna: todo desplegado y entregado el domingo a las 6:00 p. m.**
  - Supabase oficial confirmado: `itdxoedtdjvivyugozci`. El demo no se toca.
  - **Regla del arroz aprobada** (versión del equipo): en parcelas de arroz, el agua del radar durante el ciclo = lámina de riego normal, **salvo** que el sensor pase el umbral de desborde o la lluvia extrema (IMERG/GFS) confirme inundación.
  - Skills copiadas: frontend-design, supabase, supabase-postgres-best-practices, webapp-testing. `dataviz` ya viene integrada en Claude Code (no está en la biblioteca).
  - Logo AquaViva **generado con IA**: declararlo en «Sobre» y en la entrega, con etiqueta pequeña visible donde aparece en grande (landing y «Sobre»).
  - Sin fotos propias de Mao: usar Unsplash/Pexels (arrozales o bananales) con crédito al autor y marcador para reemplazarlas. **Nada de imágenes de IA en la portada.**
  - Lema «Recuperar • Filtrar • Reutilizar»: no se usa.
  - Ficha `parcela` en paralelo con subagentes desde la Fase 4, sin conflictos de archivos.
  - Ejecutor: Sonnet 5.5; asesor: Fable 5.2.
  - `.env` creado en la Fase 1 con los valores públicos ya puestos; el equipo rellena los secretos.

## Notas técnicas

- Preview de `dev`: `https://aquaviva-git-dev-agro-byte.vercel.app` (protegido por *Vercel Authentication*; hay que iniciar sesión en Vercel para verlo).
- `api/diag` es **temporal**: borrarlo (y quitarlo de `AV_APIS` en `index.php`) cuando se lea su resultado en el preview.
- Local: `C:/xampp/php/php.exe -d extension=pdo_pgsql -S localhost:8765 index.php`.
- PDO con el usuario `postgres` se salta la RLS: todo endpoint público es de solo lectura y con parámetros; escrituras públicas solo por RPC.

## Base de datos (Fase 2)

- Esquema: `database/schema.sql` (migraciones `aquaviva_schema_v1` y `registrar_lectura_429` en Supabase). Seed: `database/seed.sql`, generado por un script (regiones y sectores de `frontend/assets/geo/*.geojson`, 9 parcelas de ejemplo, AR-001 activo, AR-002 y AR-003 inactivos).
- Tokens de prototipos: **sha256** con `pgcrypto.digest` (son aleatorios de 256 bits; bcrypt no aporta con esa entropía). El texto plano está solo en `firmware/secrets.local.txt` (ignorado).
- Tabla `parcelas` con `prioridades text[]` (las 8 del reto) además de `prioridad` (las 3 del prompt). `cultivos.valor_forraje` añadido (lo pide el reto). `datos_nasa.producto` admite también `NDVI` y `SMAP`.
- Pruebas: `bash database/pruebas_seguridad.sh` (luego `delete from lecturas where fuente='prueba'`).
- Aviso del Security Advisor «Public Can Execute SECURITY DEFINER Function» en `registrar_lectura`: **intencional** (el ESP-01 llama sin sesión; la función valida token, rango y frecuencia).
- Ubicación de AR-001 = la de la demo, `ubicacion_verificada = false` hasta medir en campo (altura, umbral y GPS).
