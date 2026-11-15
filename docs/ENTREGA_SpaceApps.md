# AquaViva — NASA Space Apps Challenge 2026 submission

> Draft generated 2026-11-15. Items marked **[TEAM]** must be filled in or confirmed by the team before submitting.

## Project name
**AquaViva**

## One-line summary
AquaViva tells farmers in Mao (Valverde, Dominican Republic) what to plant next and when, using the surface water that NASA's OPERA product maps from Sentinel-1 radar.

## Challenge
**Field Shift: Adapting Farms with NASA Data**

## Team
AgroByteRD, with INPONOR. **[TEAM]** Names and roles as listed on the app's "About" page.

---

## High-level summary (≤ 150 words)
In Mao, in the Yaque del Norte valley, rice, plantain and banana farms alternate between floods and dry spells. Farmers decide what to plant next with little data, and fields that flood every season keep getting crops that drown. AquaViva turns NASA observations into a clear recommendation for each plot: what to plant in the next cycle, when to plant it and why. It reads surface water from the OPERA DSWx-S1 radar (it sees through clouds), rainfall from GPM IMERG, soil moisture from NASA POWER and SMAP, terrain from NASADEM and crop vigor from HLS NDVI. A transparent rule engine compares at least three rotation strategies per plot, builds a 52-week planting calendar and flags flood-restriction zones. A low-cost field sensor prototype, still in testing, already feeds the water index. Everything is labeled with its source, date and limits, and it supports, not replaces, the farmer's judgment.

## Project details

### How it works
1. **Data layer.** Python preprocessing (Earthdata login) extracts per-plot and per-region values from NASA products and stores them in Supabase (Postgres): OPERA DSWx-S1 water passes per plot (12 months), NASADEM elevation, slope and relative height, HLS NDVI monthly, IMERG Late daily rainfall per region, a 2001–2025 IMERG monthly climatology spread to weeks, and SMAP soil moisture per region. A GitHub Actions job refreshes IMERG, SMAP, DSWx-S1 and NDVI every day (with retries, writing only new values). NASA POWER (root-zone moisture, temperature) and the NOAA GFS/GEFS forecast are read live with caching.
2. **Water state.** Six weighted indicators (radar water persistence 30 %, sensor 20 %, rainfall 7/30 days vs. the IMERG normal 15 %, root-zone moisture 15 %, low-lying terrain 10 %, forecast 10 %; the sensor only counts once its location is verified, otherwise the other weights are renormalized) give a 0–100 index: dry, optimal, wet or saturated, with a confidence level. A rice rule treats radar water during the rice cycle as irrigation, not flooding, unless the sensor or extreme rain confirms a flood.
3. **Recommendation engine.** Rules (marked "initial proposal, to validate with local technicians") pick the next crop and compare ≥ 3 strategies (including the current one) on water fit, nitrogen, organic matter, erosion, pests, income and forage, each with evidence, benefits, missing information and risks.
4. **Planting calendar (52 weeks)** per crop, combining the IMERG climatology, the months when the radar saw water, the hurricane season, POWER and the 16-day GFS/GEFS forecast.
5. **Flood-restriction zones** (none / caution / restricted / do not plant) with reasons and confidence; they constrain the recommendations.
6. **Gota, the AquaViva analyst, powered by Google Gemini.** Writes a plain-language explanation and personalizes the flood preparedness plan (before / during / after) from the engine's JSON only. Fixed safety rules are enforced after the response (never enter flooded land or channels; not an official warning). It falls back to a rule-engine template if the AI is unavailable.
7. **Field prototype AR-001 (in testing).** Arduino + ESP-01 measures distance to water, temperature and humidity and publishes via MQTT. A Supabase Edge Function, triggered every minute by pg_cron, reads the broker and saves the readings through a token-protected, rate-limited database function (secrets in Supabase Vault), so no local computer is needed. The engine already uses it with an automatic provisional calibration (mounting height = maximum valid distance over 24 h; threshold = half), clearly labeled, until it is calibrated on site: water level (median of the last 5 readings; no echo = 0), rise speed (≥ 10 cm/h triggers the preparedness plan), and air temperature and humidity next to NASA POWER.
8. **Interface.** Dashboard, map (water state, crops, land limitations, radar water layer), plot page, calendar, "how it decides" page, sensors page, data sources page, in Spanish and English, responsive, with a guided "How to read this?" tour and a WhatsApp share button.

### Benefits
- One clear answer per plot ("plant X, from week Y, because Z"), with the NASA datum and link behind it.
- Avoids planting flood-sensitive crops in recurrently flooded fields and plans rotations that rest the soil.
- Honest about uncertainty: every value shows its source, date, type (observed / modeled / forecast) and limits.

### What we hope to achieve
A tool that agricultural technicians and producer associations in Mao can validate and adopt, then calibrate with local rain gauges and official boundaries, and extend to other irrigated valleys in the Dominican Republic.

### Tools and languages
PHP 8 (API and server-rendered views), JavaScript (Alpine.js, Leaflet, Chart.js), Tailwind CSS, Python (rasterio, shapely, requests) for preprocessing, PostgreSQL on Supabase (RLS, RPC, Vault, pg_cron, pg_net, Edge Functions in Deno/TypeScript), Node.js MQTT bridge (local backup), Arduino/STEAMakersBlocks + ESP-01, Vercel hosting, Playwright for QA.

---

## NASA data used

| Product | Use in AquaViva | Link / DOI |
|---|---|---|
| OPERA DSWx-S1 (L3, v1) | Surface water seen by Sentinel-1 radar per plot; core input of the water state, map layer and calendar | https://podaac.jpl.nasa.gov/dataset/OPERA_L3_DSWX-S1_V1 · doi:10.5067/OPDSWS1-L3V1 |
| GPM IMERG Late daily V07 (GPM_3IMERGDL) | Rainfall last 7 and 30 days per region | https://gpm.nasa.gov/data/imerg · doi:10.5067/GPM/IMERGDL/DAY/07 |
| GPM IMERG monthly V07 (GPM_3IMERGM) | 2001–2025 rainfall climatology for the 52-week calendar | doi:10.5067/GPM/IMERG/3B-MONTH/07 |
| NASA POWER (AG community; MERRA-2/GEOS) | Root-zone soil moisture (GWETROOT), temperature (T2M_MAX); backup rainfall | https://power.larc.nasa.gov |
| NASADEM (NASADEM_HGT v001) | Elevation, slope and low-lying terrain per plot | https://lpdaac.usgs.gov/products/nasadem_hgtv001/ · doi:10.5067/MEASURES/NASADEM/NASADEM_HGT.001 |
| HLS (HLSL30 / HLSS30 v2.0) | Monthly NDVI per plot (crop vigor, bare soil) | doi:10.5067/HLS/HLSL30.002 · doi:10.5067/HLS/HLSS30.002 |
| SMAP L3 Enhanced (SPL3SMP_E v006) | Observed soil moisture per region (shown next to the modeled POWER value; not part of the index) | doi:10.5067/M20OXIZHY3RJ |

## Other data and resources
- **NOAA GFS / GEFS** forecast via **Open-Meteo** (always labeled NOAA, never NASA).
- **Google Gemini API** (text analysis, labeled in the app).
- **Leaflet**, **Esri** World Gray Canvas and World Imagery basemaps, **OpenStreetMap** contributors.
- **Copernicus Sentinel-1** (radar behind OPERA DSWx-S1) and **Sentinel-2** (part of HLS), ESA / European Union.
- **Supabase**, **Vercel**, **HiveMQ** public MQTT broker.
- Hero photo: Eyestetix Studio on Unsplash (illustrative, not Mao). **[TEAM]** replace with an own photo of Mao if available.
- Region and sector outlines are approximate (hand-drawn), to be replaced by official ONE boundaries.

## Use of AI
- **Code:** written with the help of Claude Code (Anthropic). **[TEAM]** confirm how the team reviewed and tested it.
- **This document:** drafted with Claude Code and reviewed by the team.
- **Gota, the AquaViva analyst, powered by Google Gemini:** the "Gota's analysis" block and the personalized preparedness plan are written by Google Gemini from the rule engine's data, without changing the engine's result. Every block says "Gota is an AI assistant powered by Google Gemini. It writes from the data shown; review it with a technician." and is labeled "Generated with AI", or "Template without AI" ("Gota is not available right now: automatic template") when the fallback is used.
- **Logo:** the AquaViva logo was generated with AI; it carries a visible "AI-generated logo" label where it appears large (landing and About).
- **No AI images or video** are used as photos or as data. **[TEAM]** If the demo video uses AI-generated footage, add a visible "AI-generated" watermark.
- No NASA logos are used. AquaViva is not affiliated with or endorsed by NASA (stated in the footer and on the About page).

## Limitations and next steps
- **Agronomic validation:** weights, thresholds and crop rules are team estimates from general literature; they must be validated with the Ministry of Agriculture, IDIAF or producer associations.
- **Example plots:** the 9 plots sit on real fields, but local data (crop, dates, priorities) is illustrative.
- **Local rain gauge:** IMERG is a ~10 km satellite estimate; a local gauge would calibrate it.
- **Official boundaries:** replace hand-drawn regions and sectors with ONE boundaries.
- **Sensor:** AR-001 uses an automatic provisional calibration until it is measured on site (mounting height, overflow threshold, GPS); today it sits on a test bench, so its readings move plot 1's recommendation. It uses a public MQTT broker (anyone could publish on its topics; the database function limits range and frequency but cannot authenticate the publisher). If the broker is down, nothing is saved and the app shows the sensor as offline after 5 minutes.
- **Radar limits:** DSWx-S1 is uncertain under dense canopy (plantain/banana); mixed plots blend nearby fields.
- **Next:** weight calibration with field data, farmer reports with photos, WhatsApp alerts, more valleys.

## Links
- **App:** https://aquaviva.space (official link; public, no login. `www.aquaviva.space` redirects to it).
- **Repository:** https://github.com/Sael315/Aquaviva — **[TEAM]** currently *private*: make it public before submitting, or confirm the submission does not require it.
- **Demo video:** **[TEAM]** link.

---

## 30-second demo video script
Spoken in Spanish with English subtitles. About 80 spoken words.

| Time | Scene (screen / footage) | Voice (ES) | Subtitle (EN) |
|---|---|---|---|
| 0–6 s | **[TEAM]** footage of rice and plantain fields and a flooded field (own footage, or credited stock; AI footage only with a visible watermark) | «En Mao, un mismo campo se inunda una temporada y se seca la siguiente. ¿Qué sembramos ahora?» | "In Mao, the same field floods one season and dries out the next. What do we plant now?" |
| 6–12 s | AquaViva map with the "Radar water" layer on; zoom to a plot | «Con el radar Sentinel-1, el producto OPERA de la NASA ve el agua a través de las nubes, parcela por parcela.» | "With Sentinel-1 radar, NASA's OPERA product sees water through the clouds, plot by plot." |
| 12–21 s | Plot page: big recommendation ("Pigeon pea"), planting window, NASA datum line, then "Why?" | «AquaViva dice qué sembrar, cuándo y por qué, con la lluvia de IMERG, el suelo y el pronóstico.» | "AquaViva says what to plant, when and why, using IMERG rain, soil data and the forecast." |
| 21–26 s | The AR-001 prototype; the Sensors page with live readings | «Y probamos un sensor de bajo costo para medir el agua en el campo.» | "And we are testing a low-cost sensor to measure water in the field." |
| 26–30 s | AquaViva logo + "Not affiliated with NASA" + URL | «AquaViva: decisiones del campo, con datos del espacio.» | "AquaViva: farm decisions, with data from space." |

Notes: do not show NASA logos; if the footage or the logo is AI-generated, keep the visible label.
