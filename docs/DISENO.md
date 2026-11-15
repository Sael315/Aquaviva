# AquaViva — Guía de diseño (pasada de limpieza, 2026-11-14)

Fuente: corrección de diseño del equipo. Aplica a TODAS las vistas. Estilo VERDA: más aire, menos cajas. Regla 60-30-10 (azul / arena / acento).

## 1. Botones, píldoras y chips seleccionables
- **Activo:** fondo arena `#ECE2CC`, texto azul-900 `#113348`, **icono de check** a la izquierda. Debe notarse siempre (sobre fondo azul, sobre arena y sobre vidrio).
- **Inactivo:** borde arena (1.5–2 px), texto arena, fondo transparente (sobre azul). Sobre fondo arena: borde azul-900, texto azul-900.
- Foco visible (anillo de 2 px oliva-300 o arena) y `aria-pressed` / `aria-selected` correctos.
- Contraste AA en ambos estados. Clases comunes en `app.css`: `.pill-toggle` (+ `[aria-pressed="true"]` / `.is-active`) y `.segmented` para grupos.

## 2. Espaciado (escala de 8 px)
- Entre secciones: 64–96 px (`py-16`–`py-24`).
- Entre tarjetas: 24 px (`gap-6`).
- Relleno interno de tarjeta: mínimo 24 px (`p-6`).
- Ancho máximo del contenido: 1200 px (`max-w-[1200px] mx-auto px-4 sm:px-6`). Texto de lectura ≤ ~70 caracteres por línea (`max-w-[65ch]`).

## 3. Tipografía
- Cuerpo ≥ 16 px (`text-base`), etiquetas ≥ 14 px (`text-sm`). Nada por debajo de 14 px salvo atribuciones del mapa.
- Interlineado 1.5 (`leading-normal`/`leading-relaxed` en párrafos).

## 4. Contenido
- Una idea por bloque: título corto + una frase como máximo. El resto va al icono «i» o al recorrido «¿Cómo leer esto?» (o a un `<details>` «Ver más»).
- En cada tarjeta, **un solo botón principal** (p. ej. «Ver ficha»); los secundarios como enlace de texto.
- **Máximo 2 chips por tarjeta** (estado del agua y restricción). La confianza va como texto pequeño o dentro del chip de estado.
- Avisos repetidos («Parcelas de ejemplo», «Polígonos aproximados», «Zonas estimadas…») se unen en **una sola línea de aviso discreta** por vista.

## 5. Prueba de 5 segundos (qué debe entenderse en cada vista)
| Vista | Debe entenderse en 5 s |
|---|---|
| Landing | AquaViva dice qué sembrar y cuándo en Mao usando agua vista desde el espacio. |
| Panel | Qué conviene sembrar en cada parcela y cuáles tienen riesgo de agua. |
| Mapa | Dónde están las parcelas y cuál es su estado de agua o su recomendación. |
| Ficha | Qué sembrar en esta parcela, cuándo y por qué (con el dato NASA). |
| Calendario | Qué semanas del año son buenas o riesgosas para sembrar cada cultivo. |
| Rotación | Cómo decide el motor (agua → reglas → estrategias) y que es una propuesta a validar. |
| Prototipos | Si el sensor está conectado y qué mide ahora. |
| Fuentes | De dónde sale cada dato, qué mide y sus límites. |
| Sobre | Quién hizo AquaViva, para qué reto y que no está afiliado a la NASA. |

## 6. Verificación
Capturas Playwright a 375, 768 y 1366 px de cada vista, antes (`antes_<vista>_<ancho>.png`) y después (`<vista>_<ancho>.png`), PNG de 256 colores, en `docs/capturas/`. Consola sin errores. Medir 60-30-10 con el script de proporción.
