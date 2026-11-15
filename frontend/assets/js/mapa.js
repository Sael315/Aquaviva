/* AquaViva — vista Mapa (?route=mapa). Leaflet 1.9.4 + Alpine.
   Leaflet vive en variables de cierre (no en el estado reactivo de Alpine).
   Todo texto que viene de la API se pinta con x-text o se escapa con esc(); los SVG son cadenas fijas de este archivo. */
(function () {
  'use strict';

  var COL_ESTADO = { seco: '#7F5D45', optimo: '#657046', humedo: '#024B75', saturado: '#113348', insuficiente: '#6B7378' };
  var COL_REST = { sin_restriccion: '#657046', precaucion: '#8A5A2B', restringida: '#7F5D45', no_sembrar: '#113348' };
  // Categórica validada (validate_palette.js): par verde/magenta en zona 6-8 ΔE para daltonismo, por eso cada cultivo lleva pictograma propio.
  var COL_CULTIVO = { arroz: '#9A7414', platano: '#3F66C4', guineo: '#1E8A55', habichuela: '#B23C7E', maiz: '#0E8FA8', caupi: '#C4501F' };
  var COL_OTRO = '#5C6B73';
  // Probabilidad de inundación (7 días): escala secuencial de la paleta, siempre con el % en texto
  var PROB_TRAMOS = [[10, '#D8E6EE', '#113348'], [25, '#8FB8D1', '#113348'], [45, '#3E7FA8', '#F6F1E4'], [65, '#024B75', '#F6F1E4'], [101, '#113348', '#F6F1E4']];
  function tramoProb(pct) { for (var i = 0; i < PROB_TRAMOS.length; i++) { if (pct < PROB_TRAMOS[i][0]) { return PROB_TRAMOS[i]; } } return PROB_TRAMOS[4]; }
  var GOTA_PCT = '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>';
  var VALVERDE = [[19.49, -71.19], [19.70, -70.92]];
  var BASES = {
    gris: {
      url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}',
      ref: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Reference/MapServer/tile/{z}/{y}/{x}',
      opts: { maxZoom: 16, attribution: 'Esri, HERE, Garmin, &copy; colaboradores de OpenStreetMap &mdash; Esri World Gray Canvas' }
    },
    satelite: {
      url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
      opts: { maxZoom: 19, attribution: 'Imágenes &copy; Esri &mdash; Esri, Maxar, Earthstar Geographics y la comunidad de usuarios SIG (World Imagery)' }
    }
  };

  /* Pictogramas de línea (viewBox 24). Se usan dentro de círculos de color con trazo blanco. */
  var G = {
    estado: {
      seco: '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.600 5.600l1.400 1.400M17 17l1.400 1.400M5.600 18.400L7 17M17 7l1.400-1.400"/>',
      optimo: '<path d="M5 13l4 4L19 7"/>',
      humedo: '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>',
      saturado: '<path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/>',
      insuficiente: '<path d="M9.500 9a2.500 2.500 0 1 1 3.500 2.300c-.7.400-1 .9-1 1.700M12 17h.01"/>'
    },
    rest: {
      sin_restriccion: '<path d="M5 13l4 4L19 7"/>',
      precaucion: '<path d="M12 4l9 16H3zM12 10v4M12 17h.01"/>',
      restringida: '<circle cx="12" cy="12" r="8"/><path d="M8 12h8"/>',
      no_sembrar: '<circle cx="12" cy="12" r="8"/><path d="M8 8l8 8M16 8l-8 8"/>'
    },
    conf: {
      alta: '<path d="M6 18v-4M12 18V9M18 18V5"/>',
      media: '<path d="M6 18v-4M12 18V9"/><path d="M18 18V5" opacity=".3"/>',
      baja: '<path d="M6 18v-4"/><path d="M12 18V9M18 18V5" opacity=".3"/>'
    },
    cultivo: {
      arroz: '<path d="M12 21V8M12 8c-2-1-3-3-3-5 2 1 3 3 3 5zM12 8c2-1 3-3 3-5-2 1-3 3-3 5zM12 15c-2-1-3-3-3-5M12 15c2-1 3-3 3-5"/>',
      platano: '<path d="M5 8c0 7 5 12 14 11-1-2-3-3-5-3-4 0-6-3-6-8z"/>',
      guineo: '<path d="M6 7c0 6 3 10 7 12M10 5c0 6 2 11 6 13M14 4c1 5 2 9 5 12"/>',
      habichuela: '<path d="M5 19C5 9 11 4 19 5c1 8-5 14-14 14zM8 16l6-6"/>',
      maiz: '<path d="M12 3c3 3 4 7 3 12l-3 6-3-6C8 10 9 6 12 3zM9 9h6M9 13h6"/>',
      otro: '<path d="M5 19c0-8 5-13 14-14 0 9-5 14-13 14M5 19l8-8"/>'
    }
  };
  function svg(inner, ancho) {
    return '<svg viewBox="0 0 24 24" width="' + (ancho || '100%') + '" height="' + (ancho || '100%') + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + inner + '</svg>';
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function glifo(tipo, clave) {
    var g = G[tipo] || {};
    return g[clave] || (tipo === 'cultivo' ? g.otro : '') || '';
  }
  function centro(geom) {
    var anillo = geom && geom.coordinates && geom.coordinates[0];
    if (!anillo || !anillo.length) { return null; }
    var x = 0, y = 0, n = anillo.length - 1 || 1;
    for (var i = 0; i < n; i++) { x += anillo[i][0]; y += anillo[i][1]; }
    return [y / n, x / n];
  }

  /* MQTT en vivo (solo se muestra, no se guarda): mismos temas y rangos físicos que la vista Prototipos */
  var BROKER = 'wss://broker.hivemq.com:8884/mqtt';
  var MQTT_JS = 'https://unpkg.com/mqtt@5.10.1/dist/mqtt.min.js';
  var TEMAS = { 'aquaviva/Humedad': 'humedad', 'aquaviva/Temperatura': 'temperatura', 'aquaviva/Distancia': 'distancia' };
  var RANGO = { humedad: [0, 100], temperatura: [-20, 60], distancia: [2, 400] };
  function areaHa(anillo) {
    var lat0 = anillo.reduce(function (s, x) { return s + x[1]; }, 0) / anillo.length * Math.PI / 180, s = 0;
    for (var i = 0; i < anillo.length - 1; i++) {
      var x1 = anillo[i][0] * 111320 * Math.cos(lat0), y1 = anillo[i][1] * 110574;
      var x2 = anillo[i + 1][0] * 111320 * Math.cos(lat0), y2 = anillo[i + 1][1] * 110574;
      s += x1 * y2 - x2 * y1;
    }
    return Math.round(Math.abs(s) / 2 / 100) / 100;
  }
  function vivoVacio() { return { distancia: null, temperatura: null, humedad: null, sinEco: false, hora: '' }; }

  window.mapaVista = function (cfg) {
    var cliente = null, temporizador = null;
    var gBorrador = null, gLocales = null, gReportes = null, capaCalor = null;   // dibujo de la parcela nueva · parcelas de prueba (solo este navegador)
    var map = null, base = null, baseRef = null, rend = null, overlayAgua = null;
    var gReg = null, gSec = null, gPar = null, gProto = null, gRios = null;
    var marcas = {};   // id parcela -> marker
    var polis = {};    // id parcela -> polygon
    var suspendeUrl = false;

    return {
      cfg: cfg, COL_ESTADO: COL_ESTADO, COL_REST: COL_REST, SENS: {},
      cargando: true, error: false,
      capa: 'estado', vista: 'parcelas', base: 'gris', agua: false, aguaDisp: false, aguaMeta: null,
      cultivo: '', selId: null, hoja: 'min', escritorio: true,
      tab: 'parcela', panelAbierto: true, ctlAbierto: false, pantalla: false, simulada: false,
      datos: null, parcelas: [], bounds: null, visIds: [],
      // Sensor seleccionado (clic en la gota): propiedades del mapa + bloque «sensor» de api/recomendacion de su parcela
      protoSel: null, sen: null, senCargando: false, senError: false, vivo: vivoVacio(), mqEstado: 'apagado',
      // Agregar / editar parcela (equipo: se guarda · visitante: «Probar mi parcela», solo en este dispositivo)
      form: null, dibujo: { on: false, pts: [] }, formError: '', formEstado: '', formRes: null, cultivosLista: [],
      locales: [], localSel: null, marcando: false, _marcarCb: null, MESES: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
      // Probabilidad de inundación (api/probabilidad): por parcela, sector y región
      prob: null, probCargando: false, probError: false, selDiv: null, PROB_TRAMOS: PROB_TRAMOS,
      // Reportes de agricultores (públicos, sin login; no verificados)
      reportes: null, verReportes: false, calor: false, repSel: null, zonaRep: null, repForm: null, repEstado: '', repError: '', repOk: null,

      /* ---------- ciclo de vida ---------- */
      init: function () {
        var self = this;
        var mq = window.matchMedia('(min-width: 1200px)');
        this.escritorio = mq.matches;
        var fn = function (e) { self.escritorio = e.matches; self.refrescar(); };
        if (mq.addEventListener) { mq.addEventListener('change', fn); }
        this.leerUrl();
        this.$watch('hoja', function (v) { document.body.classList.toggle('mp-hoja-abierta', v !== 'min'); });
        if (!this.escritorio && this.selId) { this.hoja = 'med'; }
        document.addEventListener('fullscreenchange', function () { self.pantalla = document.fullscreenElement === self.$refs.escena; self.refrescar(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && self.simulada) { self.simulada = false; self.refrescar(); } });
        window.addEventListener('av:escenario', function () { self.cargar(); });
        window.addEventListener('av:calibrado', function () { self.cargar(); if (self.protoSel) { self.cargarSensor(true); } });
        window.addEventListener('av:marcar-punto', function (e) {
          self._marcarCb = e.detail && e.detail.cb; self.marcando = true;
          if (!self.escritorio) { self.hoja = 'min'; }
        });
        if (window.avGestion) { this.locales = window.avGestion.locales.leer(); }
        if (new URLSearchParams(location.search).get('nueva') === '1') { this.$nextTick(function () { self.abrirForm(null); }); }
        if (new URLSearchParams(location.search).get('reportar') === '1') { this._abrirReporte = true; }
        this.$nextTick(function () { self.crearMapa(); self.cargar(); self.probarAgua(); self.cargarReglas(); self.cargarProb(); self.cargarReportes(); });
      },

      leerUrl: function () {
        var q = new URLSearchParams(location.search);
        if (['estado', 'cultivos', 'limites', 'inundacion'].indexOf(q.get('capa')) >= 0) { this.capa = q.get('capa'); }
        if (['regiones', 'sectores', 'parcelas'].indexOf(q.get('v')) >= 0) { this.vista = q.get('v'); }
        if (q.get('base') === 'satelite') { this.base = 'satelite'; }
        if (q.get('agua') === '1') { this.agua = true; }
        if (q.get('reportes') === '1') { this.verReportes = true; }
        if (q.get('calor') === '1') { this.verReportes = true; this.calor = true; }
        if (q.get('cultivo')) { this.cultivo = q.get('cultivo').replace(/[^a-z0-9_]/gi, ''); }
        var p = parseInt(q.get('p'), 10);
        if (p > 0) { this.selId = p; }
        this._vista0 = null;
        var z = parseFloat(q.get('z')), la = parseFloat(q.get('lat')), lo = parseFloat(q.get('lng'));
        if (isFinite(z) && isFinite(la) && isFinite(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180) { this._vista0 = { z: z, c: [la, lo] }; }
      },

      sincUrl: function () {
        if (!map || suspendeUrl) { return; }
        var q = new URLSearchParams(location.search);
        var c = map.getCenter();
        q.set('capa', this.capa); q.set('v', this.vista);
        q.set('z', String(Math.round(map.getZoom() * 100) / 100));
        q.set('lat', c.lat.toFixed(4)); q.set('lng', c.lng.toFixed(4));
        ['p', 'cultivo', 'base', 'agua', 'reportes', 'calor', 'reportar', 'nueva'].forEach(function (k) { q.delete(k); });
        if (this.verReportes) { q.set('reportes', '1'); }
        if (this.calor) { q.set('calor', '1'); }
        if (this.selId) { q.set('p', this.selId); }
        if (this.cultivo && this.capa === 'cultivos') { q.set('cultivo', this.cultivo); }
        if (this.base !== 'gris') { q.set('base', this.base); }
        if (this.agua) { q.set('agua', '1'); }
        try { history.replaceState(null, '', location.pathname + '?' + q.toString()); } catch (e) { /* sin historial */ }
      },

      /* ---------- mapa ---------- */
      crearMapa: function () {
        var self = this;
        var el = document.getElementById('mapa-el');
        if (!window.L || !el) { this.error = true; this.cargando = false; return; }
        map = L.map(el, { zoomControl: false, zoomSnap: 0.25, keyboard: true });
        L.control.zoom({ position: 'bottomright' }).addTo(map);
        if (this._vista0) { map.setView(this._vista0.c, this._vista0.z); } else { map.fitBounds(VALVERDE); }
        map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
        [['rios', 405], ['regiones', 410], ['sectores', 420], ['parcelas', 430], ['proto', 620], ['etiquetas', 395]].forEach(function (p) {
          map.createPane(p[0]).style.zIndex = p[1];
        });
        map.getPane('etiquetas').style.pointerEvents = 'none';
        this.ponerBase();
        gRios = L.layerGroup().addTo(map);
        gReg = L.layerGroup().addTo(map);
        gSec = L.layerGroup().addTo(map);
        gPar = L.layerGroup().addTo(map);
        gProto = L.layerGroup().addTo(map);
        gLocales = L.layerGroup().addTo(map);
        gBorrador = L.layerGroup().addTo(map);
        gReportes = L.layerGroup().addTo(map);
        // Renderizador SVG con patrones (trama) para saturado y limitaciones
        rend = L.svg({ pane: 'parcelas' }).addTo(map);
        var defs = '<defs>'
          + '<pattern id="av-p-sat" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="#113348"/><rect width="3" height="8" fill="#8FB8D1"/></pattern>'
          + '<pattern id="av-p-prec" width="8" height="8" patternUnits="userSpaceOnUse"><rect width="8" height="8" fill="#D2B195"/><circle cx="4" cy="4" r="1.6" fill="#6B4C37"/></pattern>'
          + '<pattern id="av-p-rest" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="#7F5D45"/><rect width="3" height="8" fill="#ECE2CC"/></pattern>'
          + '<pattern id="av-p-nosem" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="6" height="6" fill="#113348"/><rect width="1.500" height="6" fill="#ECE2CC"/><rect width="6" height="1.500" fill="#ECE2CC"/></pattern>'
          + '</defs>';
        if (rend._container) { rend._container.insertAdjacentHTML('afterbegin', defs); }
        map.on('moveend', function () { self.alMover(); });
        map.on('click', function (ev) { self.clicMapa(ev.latlng); });
        fetch(cfg.rios).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
          if (j && gRios) {
            L.geoJSON(j, { pane: 'rios', interactive: false, style: { color: '#024B75', weight: 1.5, opacity: .4 } }).addTo(gRios);
          }
        }).catch(function () { /* sin ríos: no pasa nada */ });
      },

      ponerBase: function () {
        var b = BASES[this.base] || BASES.gris;
        if (base) { map.removeLayer(base); }
        if (baseRef) { map.removeLayer(baseRef); baseRef = null; }
        base = L.tileLayer(b.url, b.opts).addTo(map);
        if (b.ref) { baseRef = L.tileLayer(b.ref, { maxZoom: b.opts.maxZoom, pane: 'etiquetas' }).addTo(map); }
        base.bringToBack();
      },

      alMover: function () {
        this.bounds = map.getBounds();
        this.calcVisibles();
        this.sincUrl();
      },

      calcVisibles: function () {
        var b = this.bounds, ids = [];
        if (b) {
          this.parcelas.forEach(function (p) {
            var c = p._c; if (c && b.contains(c)) { ids.push(p.id); }
          });
        }
        this.visIds = ids;
      },

      /* ---------- datos ---------- */
      cargar: function () {
        var self = this;
        this.cargando = true; this.error = false;
        fetch(cfg.api + (window.avEscenario && window.avEscenario() !== 'actual' ? '&escenario=' + encodeURIComponent(window.avEscenario()) : ''), { headers: { Accept: 'application/json' } }).then(function (r) {
          if (!r.ok) { throw new Error('http'); }
          return r.json();
        }).then(function (d) {
          if (!d || !d.ok) { throw new Error('datos'); }
          self.datos = d;
          // Tras calibrar o editar: el sensor abierto toma sus datos nuevos (tipo, parcela vinculada)
          if (self.protoSel) {
            var nuevo = (d.prototipos.features || []).filter(function (f) { return f.properties.codigo === self.protoSel.codigo; })[0];
            if (nuevo) { var c = nuevo.geometry.coordinates; self.protoSel = Object.assign({}, nuevo.properties, { _lat: c[1], _lng: c[0] }); }
          }
          self.parcelas = d.parcelas.features.map(function (f) {
            var p = Object.assign({}, f.properties); p._c = centro(f.geometry); p._g = f.geometry; return p;
          });
          self.cargando = false;
          self.$nextTick(function () {
            if (map) { map.invalidateSize(); }
            self.dibujar();
            self.alMover();
            if (self.selId && !self.sel) { self.selId = null; }
            if (self.selId) { self.resaltar(); }
            if (self._abrirReporte) { self._abrirReporte = false; self.abrirReporte(self.sel); }
          });
        }).catch(function () { self.cargando = false; self.error = true; });
      },

      /* Sensibilidad al agua: api/reglas (cultivos.*.tolera_encharcamiento / tolera_sequia, escala 1-5) */
      cargarReglas: function () {
        var self = this;
        fetch(cfg.reglas, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
          if (!j || !j.cultivos) { return; }
          var o = {};
          Object.keys(j.cultivos).forEach(function (k) {
            var c = j.cultivos[k];
            if (c && c.tolera_encharcamiento != null && c.tolera_sequia != null) { o[k] = [c.tolera_encharcamiento, c.tolera_sequia]; }
          });
          self.SENS = o;
        }).catch(function () { /* sin reglas: el panel dice «Información insuficiente» */ });
      },

      probarAgua: function () {
        var self = this;
        fetch(cfg.aguaJson).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
          if (!j || !j.bounds || j.bounds.length !== 2) { return; }
          return new Promise(function (ok) {
            var im = new Image();
            im.onload = function () { ok(j); }; im.onerror = function () { ok(null); };
            im.src = cfg.aguaPng;
          });
        }).then(function (j) {
          if (!j) { return; }
          self.aguaMeta = j; self.aguaDisp = true;
          if (self.agua) { self.setAgua(true); }
        }).catch(function () { /* sin capa de radar: el control no aparece */ });
      },

      aguaTexto: function () {
        var m = this.aguaMeta; if (!m) { return ''; }
        var f = m.fechas;
        var rango = m.desde && m.hasta ? m.desde + ' → ' + m.hasta
          : (Array.isArray(f) ? (f.length > 1 ? f[0] + ' → ' + f[f.length - 1] : (f[0] || '')) : (f ? String(f) : ''));
        return t('mapa.agua_fuente', { n: m.n_pasadas != null ? m.n_pasadas : '—', f: rango || '—', s: m.fuente || 'NASA OPERA DSWx-S1' });
      },

      aguaLeyenda: function () {
        var m = this.aguaMeta, en = window.AV_LANG === 'en';
        return m && Array.isArray(m.leyenda) ? m.leyenda.map(function (l) { return en ? (l.texto_en || l.texto_es) : (l.texto_es || l.texto_en); }).filter(Boolean) : [];
      },

      /* ---------- dibujo ---------- */
      dibujar: function () {
        if (!map || !this.datos) { return; }
        var self = this, d = this.datos;
        gReg.clearLayers(); gSec.clearLayers(); gPar.clearLayers(); gProto.clearLayers();
        marcas = {}; polis = {};

        // Regiones
        L.geoJSON(d.regiones, {
          pane: 'regiones', interactive: this.vista === 'regiones',
          style: function (f) {
            var pr = self.vista === 'regiones' ? self.probDiv('regiones', f.properties.slug) : null;
            return { color: '#024B75', weight: self.vista === 'regiones' ? 3 : 1.500, dashArray: '6 6',
              fillColor: pr && pr.pct !== null ? tramoProb(pr.pct)[1] : '#024B75', fillOpacity: self.vista === 'regiones' ? (pr && pr.pct !== null ? 0.55 : 0.12) : 0 };
          },
          onEachFeature: function (f, l) {
            if (self.vista !== 'regiones') { return; }
            self.etiquetaDiv('regiones', f, l); return;
            var n = self.parcelas.filter(function (p) { return p.region === f.properties.slug; }).length;
            l.bindTooltip('<strong>' + esc(f.properties.nombre) + '</strong><br>' + esc(t('mapa.tt_region', { n: n })) + '<br><em>' + esc(t('mapa.aprox')) + '</em>', { sticky: true });
            l.on('click', function () { self.setVista('sectores'); map.fitBounds(l.getBounds(), { padding: [30, 30] }); });
          }
        }).addTo(gReg);

        // Sectores
        L.geoJSON(d.sectores, {
          pane: 'sectores', interactive: this.vista === 'sectores',
          style: function (f) {
            var pr = self.vista === 'sectores' ? self.probDiv('sectores', f.properties.slug) : null;
            return { color: '#113348', weight: self.vista === 'sectores' ? 2.500 : 1, dashArray: '4 5',
              fillColor: pr && pr.pct !== null ? tramoProb(pr.pct)[1] : '#657046', fillOpacity: self.vista === 'sectores' ? (pr && pr.pct !== null ? 0.55 : 0.14) : 0,
              opacity: self.vista === 'regiones' ? 0 : 0.7 };
          },
          onEachFeature: function (f, l) {
            if (self.vista !== 'sectores') { return; }
            self.etiquetaDiv('sectores', f, l); return;
            var n = self.parcelas.filter(function (p) { return p.sector === f.properties.slug; }).length;
            l.bindTooltip('<strong>' + esc(f.properties.nombre) + '</strong><br>' + esc(t('mapa.tt_sector', { n: n })) + '<br><em>' + esc(t('mapa.aprox')) + '</em>', { sticky: true });
            l.on('click', function () { self.setVista('parcelas'); map.fitBounds(l.getBounds(), { padding: [30, 30], maxZoom: 15 }); });
          }
        }).addTo(gSec);

        // Parcelas (polígonos aproximados) + pin con icono
        if (this.vista === 'parcelas' || this.vista === 'sectores') {
          this.parcelas.forEach(function (p) { self.dibujarParcela(p); });
        }

        // Parcelas de prueba (solo en este navegador): contorno discontinuo y su rótulo
        gLocales.clearLayers();
        this.locales.forEach(function (lp) {
          if (!lp.geojson) { return; }
          var capa = L.geoJSON({ type: 'Feature', geometry: lp.geojson }, {
            pane: 'parcelas', style: { color: '#ECE2CC', weight: 3, dashArray: '6 6', fillColor: '#ECE2CC', fillOpacity: 0.18 }
          });
          capa.bindTooltip('<strong>' + esc(lp.nombre) + '</strong><br><em>' + esc(t('pp.rotulo')) + '</em>', { sticky: true });
          capa.on('click', function () { self.verLocal(lp.id); });
          capa.addTo(gLocales);
        });

        // Prototipos
        d.prototipos.features.forEach(function (f) {
          var pr = f.properties, c = f.geometry.coordinates;
          pr._lat = c[1]; pr._lng = c[0];
          var activo = pr.activo && pr.en_linea;
          var elegido = self.protoSel && self.protoSel.codigo === pr.codigo;
          var color = activo ? '#024B75' : '#6B7378';
          var marca = activo
            ? '<path d="M9 18q2.500-2.500 5 0t5 0" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round"/>'
            : '<path d="M9 16l10 10M19 16L9 26" stroke="#fff" stroke-width="2.400" stroke-linecap="round"/>';
          var html = '<svg class="m-gota' + (elegido ? ' m-gota-sel' : '') + '" viewBox="0 0 28 36" width="28" height="36" aria-hidden="true"><path d="M14 2C14 2 4 14 4 22a10 10 0 0 0 20 0C24 14 14 2 14 2z" fill="' + color + '" stroke="#F6F1E4" stroke-width="2"' + (activo ? '' : ' stroke-dasharray="4 3"') + '/>' + marca + '</svg>';
          var m = L.marker([c[1], c[0]], {
            pane: 'proto', keyboard: true, zIndexOffset: elegido ? 1000 : 0,
            title: pr.codigo + ' · ' + pr.nombre + ' — ' + t('mapa.sen_abrir'),
            icon: L.divIcon({ className: '', html: html, iconSize: [28, 36], iconAnchor: [14, 34], tooltipAnchor: [12, -18] })
          });
          var tt = '<strong>' + esc(pr.codigo) + ' · ' + esc(pr.nombre) + '</strong><br>'
            + esc(activo ? t('mapa.proto_on') : t('mapa.proto_off')) + '<br>'
            + esc(t('mapa.proto_nivel')) + ': ' + (pr.nivel_agua_cm != null ? esc(pr.nivel_agua_cm) + ' cm' + (pr.ubicacion_verificada ? '' : ' (' + esc(t('sen.prov_corto')) + ')') : esc(t('mapa.sin_info')))
            + (pr.ubicacion_verificada ? '' : '<br><em>' + esc(t('mapa.proto_sinverif')) + '</em>');
          if (self.escritorio) { m.bindTooltip(tt + '<br><em>' + esc(t('mapa.sen_tt_clic')) + '</em>'); }
          m.on('click', function () { self.seleccionarProto(pr); });
          m.addTo(gProto);
        });
      },

      claveCapa: function (p) {
        if (this.capa === 'inundacion') { var q = this.probParcela(p.id); return q ? 'p' + tramoProb(q.pct)[0] : 'sin'; }
        if (this.capa === 'estado') { return p.estado; }
        if (this.capa === 'cultivos') { return p.cultivo_actual || 'otro'; }
        return this.nivelRest(p);
      },
      colorParcela: function (p) {
        if (this.capa === 'inundacion') { var q = this.probParcela(p.id); return q ? tramoProb(q.pct)[1] : COL_OTRO; }
        if (this.capa === 'estado') { return COL_ESTADO[p.estado] || COL_ESTADO.insuficiente; }
        if (this.capa === 'cultivos') { return this.colorCultivo(p.cultivo_actual); }
        return COL_REST[this.nivelRest(p)];
      },
      patron: function (p) {
        if (this.capa === 'estado' && p.estado === 'saturado') { return 'av-pat-sat'; }
        if (this.capa === 'limites') { return { precaucion: 'av-pat-prec', restringida: 'av-pat-rest', no_sembrar: 'av-pat-nosem' }[this.nivelRest(p)] || ''; }
        return '';
      },
      glifoParcela: function (p) {
        if (this.capa === 'inundacion') { return GOTA_PCT; }
        if (this.capa === 'estado') { return glifo('estado', p.estado); }
        if (this.capa === 'cultivos') { return glifo('cultivo', G.cultivo[p.cultivo_actual] ? p.cultivo_actual : 'otro'); }
        return glifo('rest', this.nivelRest(p));
      },
      etiquetaParcela: function (p) {
        if (this.capa === 'inundacion') { var q = this.probParcela(p.id); return q ? t('pi.etq', { p: q.pct }) : t('mapa.sin_info'); }
        if (this.capa === 'estado') { return t('mapa.estado_' + p.estado); }
        if (this.capa === 'cultivos') { return this.nombreCultivo(p.cultivo_actual); }
        return t('mapa.rest_' + this.nivelRest(p));
      },
      opaca: function (p) { return !(this.capa === 'cultivos' && this.cultivo && p.cultivo_actual !== this.cultivo); },

      dibujarParcela: function (p) {
        var self = this;
        if (!p._g) { return; }
        var op = this.opaca(p);
        var pat = this.patron(p);
        var poly = L.geoJSON({ type: 'Feature', geometry: p._g }, {
          pane: 'parcelas', renderer: rend, interactive: true, bubblingMouseEvents: false,
          style: { color: '#113348', weight: 1.500, fillColor: this.colorParcela(p), fillOpacity: op ? 0.75 : 0.12, opacity: op ? 0.9 : 0.3, className: pat }
        }).addTo(gPar);
        poly.on('click', function (ev) { if (self.clicMapa(ev.latlng)) { return; } self.seleccionar(p.id, false); });
        polis[p.id] = poly;
        if (!p._c) { return; }
        var sel = this.selId === p.id;
        var q = this.capa === 'inundacion' ? this.probParcela(p.id) : null;
        var html = q
          ? '<div class="m-pct' + (sel ? ' m-pin-sel' : '') + '" style="background:' + tramoProb(q.pct)[1] + ';color:' + tramoProb(q.pct)[2] + '">' + q.pct + '%</div>'
          : '<div class="m-pin' + (sel ? ' m-pin-sel' : '') + (op ? '' : ' m-pin-tenue') + '" style="background:' + this.colorParcela(p) + '">' + svg(this.glifoParcela(p)) + '</div>'
            + (this.probParcela(p.id) ? '<span class="m-pin-pct">' + this.probParcela(p.id).pct + ' %</span>' : '');
        var m = L.marker(p._c, {
          pane: 'parcelas', zIndexOffset: sel ? 500 : 0, keyboard: true, riseOnHover: true,
          title: p.nombre + ': ' + this.etiquetaParcela(p),
          icon: L.divIcon({ className: '', html: html, iconSize: [30, 30], iconAnchor: [15, 15], tooltipAnchor: [14, 0] })
        });
        var tip = '<strong>' + esc(p.nombre) + '</strong><br>' + esc(this.etiquetaParcela(p))
          + (this.capa === 'estado' ? ' · ' + esc(t('mapa.confianza_' + p.confianza)) : '')
          + (this.capa === 'limites' && p.restriccion ? ' · ' + esc(t('mapa.confianza_' + (p.restriccion.confianza || 'baja'))) : '')
          + '<br><em>' + esc(t('mapa.tt_clic')) + '</em>';
        if (this.escritorio) { m.bindTooltip(tip, { direction: 'top' }); }
        m.on('click', function () { self.seleccionar(p.id, false); });
        m.addTo(gPar);
        marcas[p.id] = m;
      },

      resaltar: function () {
        var p = this.sel;
        if (!p || !map) { return; }
        this.dibujar();
      },

      /* ---------- acciones ---------- */
      setCapa: function (c) { this.capa = c; if (c !== 'cultivos') { /* el filtro se conserva pero no se muestra */ } this.dibujar(); this.sincUrl(); },
      setVista: function (v) { this.vista = v; this.dibujar(); this.sincUrl(); },
      setBase: function (b) { this.base = b; this.ponerBase(); this.sincUrl(); },
      setCultivo: function (c) { this.cultivo = c; this.dibujar(); this.sincUrl(); if (c) { this.tab = 'parcela'; if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; } } },
      setAgua: function (v) {
        this.agua = v;
        if (!map) { return; }
        if (v && this.aguaMeta) {
          if (!overlayAgua) {
            overlayAgua = L.imageOverlay(cfg.aguaPng, this.aguaMeta.bounds, { opacity: 0.65, pane: 'regiones', interactive: false, alt: t('mapa.agua_radar') });
          }
          overlayAgua.addTo(map);
        } else if (overlayAgua) { map.removeLayer(overlayAgua); }
        this.sincUrl();
      },

      seleccionar: function (id, centrar) {
        if (this.dibujo.on || this.marcando) { return; }
        if (this.protoSel) { this.cerrarProto(true); }
        this.form = null; this.localSel = null; this.selDiv = null; this.repSel = null; this.zonaRep = null; this.repForm = null;
        this.selId = id;
        this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
        this.dibujar();
        var p = this.sel;
        if (!centrar && this.escritorio && marcas[id] && marcas[id]._icon) { marcas[id]._icon.focus({ preventScroll: true }); }
        if (!this.escritorio && !centrar && p && p._c && map) { this.subirMarca(p._c); }
        if (centrar && p && p._c && map) {
          map.setView(p._c, Math.max(map.getZoom(), 15));
        }
        this.sincUrl();
      },
      /* Móvil: la hoja tapa la parte baja del mapa; sube el punto a la zona visible */
      subirMarca: function (c) {
        var self = this;
        setTimeout(function () {
          var el = document.getElementById('mapa-el'), r = el.getBoundingClientRect();
          var pt = map.latLngToContainerPoint(c);
          var objetivo = Math.min(r.height * 0.3, 170);
          if (pt.y > objetivo) { map.panBy([0, pt.y - objetivo], { animate: false }); }
        }, 30);
      },
      cerrarSel: function () { this.selId = null; this.dibujar(); this.sincUrl(); },

      /* ---------- sensor (clic en la gota del prototipo) ---------- */
      seleccionarProto: function (pr) {
        var self = this;
        if (this.dibujo.on || this.marcando) { return; }
        this.selId = null; this.form = null; this.localSel = null; this.selDiv = null; this.repSel = null; this.zonaRep = null; this.repForm = null;
        this.protoSel = pr; this.sen = null; this.senError = false; this.vivo = vivoVacio();
        var cuerpo = document.querySelector('.mp-cuerpo'); if (cuerpo) { cuerpo.scrollTop = 0; }
        this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
        this.dibujar();
        if (!this.escritorio && map) { this.subirMarca(L.latLng(pr._lat, pr._lng)); }
        this.cargarSensor();
        if (pr.activo) { this.conectarVivo(); }
        clearInterval(temporizador);
        temporizador = setInterval(function () { if (self.protoSel) { self.cargarSensor(true); } }, 60000);
        this.sincUrl();
      },
      cerrarProto: function (sinRedibujar) {
        this.protoSel = null; this.sen = null; this.vivo = vivoVacio();
        clearInterval(temporizador); temporizador = null;
        this.desconectarVivo();
        if (!sinRedibujar) { this.dibujar(); }
      },
      /* Estado del sensor, aporte al índice, calibración y serie de 24 h: api/recomendacion de la parcela vinculada */
      cargarSensor: function (silencioso) {
        var self = this, pr = this.protoSel;
        if (!pr) { return; }
        if (!pr.activo) { return; }                      // prototipo inactivo: la plantilla lo explica
        if (!pr.parcela_id) { this.senError = true; return; }
        if (!silencioso) { this.senCargando = true; }
        var url = cfg.reco + (cfg.reco.indexOf('?') >= 0 ? '&' : '?') + 'id=' + encodeURIComponent(pr.parcela_id);
        fetch(url, { headers: { Accept: 'application/json' } }).then(function (r) {
          if (!r.ok) { throw new Error('http'); }
          return r.json();
        }).then(function (d) {
          if (!self.protoSel || self.protoSel.codigo !== pr.codigo) { return; }
          self.senCargando = false;
          if (!d || !d.ok || !d.sensor || d.sensor.codigo !== pr.codigo) { self.senError = true; return; }
          self.senError = false;
          self.sen = d.sensor;
          self.$nextTick(function () { if (window.avSensor) { window.avSensor.dibujar('sen-graf-mapa', d.sensor.serie_24h || [], d.sensor); } });
        }).catch(function () { self.senCargando = false; if (!self.sen) { self.senError = true; } });
      },
      /* MQTT en vivo: carga mqtt.js solo al abrir el sensor y se desconecta al cerrarlo */
      conectarVivo: function () {
        var self = this;
        if (cliente) { return; }
        this.mqEstado = 'conectando';
        var arrancar = function () {
          if (!window.mqtt || !self.protoSel) { self.mqEstado = self.protoSel ? 'error' : 'apagado'; return; }
          try {
            cliente = window.mqtt.connect(BROKER, { reconnectPeriod: 5000, connectTimeout: 10000, clientId: 'aquaviva_mapa_' + Math.random().toString(16).slice(2, 10) });
          } catch (e) { self.mqEstado = 'error'; return; }
          cliente.on('connect', function () {
            self.mqEstado = 'conectado';
            cliente.subscribe(Object.keys(TEMAS), function (err) { if (err) { self.mqEstado = 'error'; } });
          });
          cliente.on('close', function () { if (self.mqEstado === 'conectado') { self.mqEstado = 'conectando'; } });
          cliente.on('message', function (topic, msg) {
            var k = TEMAS[topic], n = parseFloat(String(msg).trim());
            if (!k || !isFinite(n)) { return; }
            var v = Object.assign({}, self.vivo);
            if (k === 'distancia') {
              var ok = n >= RANGO.distancia[0] && n <= RANGO.distancia[1];
              v.distancia = ok ? n : null; v.sinEco = !ok;     // 999 = sin eco
            } else if (n >= RANGO[k][0] && n <= RANGO[k][1]) { v[k] = n; } else { return; }
            v.hora = new Date().toISOString();
            self.vivo = v;
          });
        };
        if (window.mqtt) { arrancar(); return; }
        var sc = document.createElement('script');
        sc.src = MQTT_JS; sc.async = true;
        sc.onload = arrancar;
        sc.onerror = function () { self.mqEstado = 'error'; };
        document.head.appendChild(sc);
      },
      desconectarVivo: function () {
        if (cliente) { try { cliente.end(true); } catch (e) { /* ya cerrado */ } cliente = null; }
        this.mqEstado = 'apagado';
      },

      /* Derivados del sensor para la plantilla */
      get senEnLinea() { return !!(this.sen && this.sen.estado !== 'sin_conexion'); },
      get senHayVivo() { return !!this.vivo.hora && this.mqEstado === 'conectado'; },
      senEsVivo: function (k) {
        if (!this.senHayVivo) { return false; }
        if (k === 'distancia' || k === 'nivel') { return this.vivo.distancia !== null || this.vivo.sinEco; }
        return this.vivo[k] !== null;
      },
      senValor: function (k) {
        var s = this.sen, u = s && s.ultima, cal = s && s.calibracion, vivo = this.senEsVivo(k);
        if (k === 'distancia') {
          if (vivo) { return this.vivo.sinEco ? t('sen.sin_eco_corto') : this.vivo.distancia + ' cm'; }
          return !u ? '—' : (u.distancia_cm === null ? t('sen.sin_eco_corto') : u.distancia_cm + ' cm');
        }
        if (k === 'nivel') {
          if (vivo && cal && cal.altura_cm !== null) {
            return (this.vivo.sinEco ? 0 : Math.max(0, Math.round((cal.altura_cm - this.vivo.distancia) * 10) / 10)) + ' cm';
          }
          return !u || u.nivel_agua_cm === null || u.nivel_agua_cm === undefined ? '—' : u.nivel_agua_cm + ' cm';
        }
        if (k === 'temperatura') {
          if (vivo) { return this.vivo.temperatura + ' °C'; }
          return !u || u.temperatura_c === null ? '—' : u.temperatura_c + ' °C';
        }
        if (vivo) { return this.vivo.humedad + ' %'; }
        return !u || u.humedad_rel === null ? '—' : u.humedad_rel + ' %';
      },
      senTipoCalib: function () {
        var m = this.sen && this.sen.calibracion ? this.sen.calibracion.modo : '';
        return m ? t('mapa.sen_cal_' + m) : '';
      },
      senHora: function (iso) { return window.avSensor ? window.avSensor.hora(iso) : String(iso || ''); },
      get senParcela() {
        var id = this.protoSel && this.protoSel.parcela_id;
        return id ? (this.parcelas.find(function (p) { return p.id === id; }) || null) : null;
      },
      protoUrl: function () { return cfg.prototipos; },

      /* ---------- reportes de agricultores ---------- */
      cargarReportes: function () {
        var self = this;
        fetch(cfg.reportes, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
          if (!j || !j.ok) { return; }
          self.reportes = j; self.pintarReportes();
        }).catch(function () { /* sin reportes: la capa queda vacía */ });
      },
      alternarReportes: function () { this.verReportes = !this.verReportes; if (!this.verReportes) { this.calor = false; } this.pintarReportes(); this.sincUrl(); },
      alternarCalor: function () { this.calor = !this.calor; if (this.calor) { this.verReportes = true; } this.pintarReportes(); this.sincUrl(); },
      pintarReportes: function () {
        var self = this;
        if (!map || !gReportes) { return; }
        gReportes.clearLayers();
        if (capaCalor) { map.removeLayer(capaCalor); capaCalor = null; }
        if (!this.verReportes || !this.reportes) { return; }
        var R = window.avReportes;
        this.reportes.reportes.forEach(function (x) {
          var m = L.circleMarker([x.lat, x.lon], { pane: 'proto', radius: 9, color: '#F6F1E4', weight: 2.5, fillColor: R.COLOR[x.estado] || '#5C6B73', fillOpacity: 1 });
          var img = x.fotos.length ? '<img src="' + esc(R.foto(x.fotos[0], 'mini')) + '" alt="" width="120" height="90" loading="lazy" style="display:block;margin-top:6px;border-radius:8px;object-fit:cover">' : '';
          m.bindTooltip('<strong>' + esc(t('rep.e.' + x.estado)) + '</strong> · ' + esc(x.fecha) + '<br><em>' + esc(t('rep.no_verificado')) + '</em>' + img, { direction: 'top' });
          m.on('click', function () { self.verReporte(x); });
          m.addTo(gReportes);
        });
        // Calor: solo reportes con agua (inundado/encharcado), últimos 30 días
        if (this.calor && window.L && L.heatLayer) {
          var pts = this.reportes.reportes.filter(function (x) { return x.estado === 'inundado' || x.estado === 'encharcado'; })
            .map(function (x) { return [x.lat, x.lon, x.estado === 'inundado' ? 1 : 0.6]; });
          capaCalor = L.heatLayer(pts, { pane: 'regiones', radius: 35, blur: 25, maxZoom: 15, minOpacity: 0.35,
            gradient: { 0.2: '#8FB8D1', 0.5: '#3E7FA8', 0.8: '#024B75', 1: '#113348' } }).addTo(map);
        }
      },
      verReporte: function (x) {
        if (this.dibujo.on || this.marcando) { return; }
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.form = null; this.localSel = null; this.selDiv = null; this.repForm = null; this.zonaRep = null;
        this.repSel = x; this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
      },
      verZonaRep: function (z) {
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.form = null; this.localSel = null; this.selDiv = null; this.repForm = null; this.repSel = null;
        this.zonaRep = z; this.tab = 'parcela';
        if (!this.verReportes) { this.verReportes = true; this.pintarReportes(); }
        var f = this.datos && this.datos.sectores.features.filter(function (s) { return s.properties.slug === z.sector; })[0];
        if (f && map) { map.fitBounds(L.geoJSON(f).getBounds(), { padding: [30, 30], maxZoom: 15 }); }
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
      },
      get repsZona() {
        var z = this.zonaRep; if (!z || !this.reportes) { return []; }
        return this.reportes.reportes.filter(function (x) { return x.sector === z.sector; });
      },
      abrirReporte: function (p) {
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.form = null; this.localSel = null; this.selDiv = null; this.repSel = null; this.zonaRep = null;
        var hoy = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        this.repForm = { lat: null, lon: null, estado: '', fecha: hoy, nota: '', nombre: '', contacto: '', fotos: [] };
        if (p && p._c) { this.repForm.lat = Math.round(p._c[0] * 1e5) / 1e5; this.repForm.lon = Math.round(p._c[1] * 1e5) / 1e5; this.pintarPuntoRep(); }
        this.repError = ''; this.repOk = null; this.repEstado = '';
        this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio) { this.hoja = 'full'; }
        var cuerpo = document.querySelector('.mp-cuerpo'); if (cuerpo) { cuerpo.scrollTop = 0; }
      },
      cerrarReporte: function () { this.repForm = null; this.repOk = null; if (gBorrador) { gBorrador.clearLayers(); } if (!this.escritorio) { this.hoja = 'med'; } },
      marcarRep: function () {
        var self = this;
        this._marcarCb = function (la, lo) { self.repForm.lat = Math.round(la * 1e5) / 1e5; self.repForm.lon = Math.round(lo * 1e5) / 1e5; self.pintarPuntoRep(); };
        this.marcando = true;
        if (!this.escritorio) { this.hoja = 'min'; }
      },
      gpsRep: function () {
        var self = this; this.repEstado = 'gps'; this.repError = '';
        window.avGestion.gps(function (la, lo) {
          self.repEstado = ''; self.repForm.lat = Math.round(la * 1e5) / 1e5; self.repForm.lon = Math.round(lo * 1e5) / 1e5; self.pintarPuntoRep();
          if (map) { map.setView([la, lo], Math.max(map.getZoom(), 15)); }
        }, function (m) { self.repEstado = ''; self.repError = m; });
      },
      pintarPuntoRep: function () {
        if (!gBorrador || !this.repForm || this.repForm.lat === null) { return; }
        gBorrador.clearLayers();
        L.circleMarker([this.repForm.lat, this.repForm.lon], { pane: 'proto', radius: 11, color: '#113348', weight: 3, fillColor: '#ECE2CC', fillOpacity: 1 }).addTo(gBorrador);
      },
      elegirFotos: function (ev) {
        var self = this, files = Array.prototype.slice.call(ev.target.files || [], 0, 4 - this.repForm.fotos.length);
        this.repError = '';
        files.forEach(function (f) {
          window.avReportes.comprimir(f).then(function (b) {
            if (self.repForm.fotos.length >= 4) { return; }
            self.repForm.fotos.push({ blob: b, url: URL.createObjectURL(b), kb: Math.round(b.size / 1024) });
          }).catch(function (e) { self.repError = t(e && e.message === 'grande' ? 'rep.err_grande' : 'rep.err_tipo'); });
        });
        ev.target.value = '';
      },
      quitarFoto: function (i) { var f = this.repForm.fotos.splice(i, 1)[0]; if (f) { URL.revokeObjectURL(f.url); } },
      enviarReporte: function () {
        var self = this, f = this.repForm;
        this.repError = '';
        if (f.lat === null) { this.repError = t('rep.err_lugar'); return; }
        if (!f.estado) { this.repError = t('rep.err_estado'); return; }
        this.repEstado = 'enviando';
        window.avGestion.enviar('api/reportar', { lat: f.lat, lon: f.lon, estado: f.estado, fecha: f.fecha, nota: f.nota, nombre: f.nombre, contacto: f.contacto,
          dispositivo: window.avReportes.dispositivo() }).then(function (r) {
          if (!r.ok) {
            self.repEstado = '';
            self.repError = r.status === 429 ? t('rep.err_limite') : window.avGestion.mensajeError(r);
            return;
          }
          var subidas = 0, fallos = 0, cola = f.fotos.slice();
          var siguiente = function () {
            if (!cola.length || !r.j.fotos_disponibles) {
              self.repEstado = '';
              self.repOk = { sector: r.j.sector, fotos: subidas, fallos: fallos + (r.j.fotos_disponibles ? 0 : cola.length) };
              f.fotos.forEach(function (x) { URL.revokeObjectURL(x.url); });
              self.cargarReportes(); self.cargarProb();
              if (!self.verReportes) { self.verReportes = true; }
              return;
            }
            self.repEstado = 'fotos';
            window.avReportes.subirFoto(r.j.id, r.j.token, cola.shift().blob).then(function (x) { if (x.ok) { subidas++; } else { fallos++; } siguiente(); });
          };
          siguiente();
        });
      },

      /* ---------- probabilidad de inundación ---------- */
      cargarProb: function () {
        var self = this;
        if (this.probCargando) { return; }
        this.probCargando = true; this.probError = false;
        fetch(cfg.prob, { headers: { Accept: 'application/json' } }).then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); }).then(function (j) {
          if (!j || !j.ok) { throw new Error('datos'); }
          var idx = { parcelas: {}, sectores: {}, regiones: {} };
          j.parcelas.forEach(function (x) { idx.parcelas[x.id] = x; });
          j.sectores.forEach(function (x) { idx.sectores[x.slug] = x; });
          j.regiones.forEach(function (x) { idx.regiones[x.slug] = x; });
          j.idx = idx;
          self.prob = j; self.probCargando = false;
          self.dibujar();
        }).catch(function () { self.probCargando = false; self.probError = true; });
      },
      get selProb() { return this.selId ? this.probParcela(this.selId) : null; },
      probParcela: function (id) { var x = this.prob && this.prob.idx.parcelas[id]; return x ? x.prob : null; },
      probDiv: function (tipo, slug) { return this.prob ? (this.prob.idx[tipo][slug] || null) : null; },
      tramo: function (pct) { return tramoProb(pct); },
      /* Etiqueta con el % en el centro de la división y clic → su desglose en el panel */
      etiquetaDiv: function (tipo, f, l) {
        var self = this, pr = this.probDiv(tipo, f.properties.slug);
        var txt = f.properties.nombre + ' ' + (pr && pr.pct !== null ? pr.pct + ' %' : t('pi.sin_datos_corto'));
        l.bindTooltip('<strong>' + esc(f.properties.nombre) + '</strong><br>' + esc(pr && pr.pct !== null ? t('pi.etq', { p: pr.pct }) : t('pi.sin_datos')), { sticky: true });
        l.on('click', function (ev) { if (self.clicMapa(ev.latlng)) { return; } self.seleccionarDiv(tipo, f.properties.slug, l.getBounds()); });
        var c = l.getBounds().getCenter(), tr = pr && pr.pct !== null ? tramoProb(pr.pct) : ['', '#5C6B73', '#F6F1E4'];
        L.marker(c, { pane: 'proto', interactive: false, keyboard: false,
          icon: L.divIcon({ className: '', html: '<div class="m-pct m-pct-div" style="background:' + tr[1] + ';color:' + tr[2] + '">' + esc(txt) + '</div>', iconSize: [0, 0], iconAnchor: [0, 0] })
        }).addTo(tipo === 'regiones' ? gReg : gSec);
      },
      seleccionarDiv: function (tipo, slug, limites) {
        if (this.dibujo.on || this.marcando) { return; }
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.form = null; this.localSel = null; this.selDiv = null; this.repSel = null; this.zonaRep = null; this.repForm = null;
        this.selDiv = { tipo: tipo, slug: slug, limites: limites };
        this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
      },
      acercarDiv: function () {
        var d = this.selDiv; if (!d || !map) { return; }
        this.setVista(d.tipo === 'regiones' ? 'sectores' : 'parcelas');
        map.fitBounds(d.limites, { padding: [30, 30], maxZoom: 15 });
      },
      get divSel() {
        var d = this.selDiv; if (!d) { return null; }
        var x = this.probDiv(d.tipo, d.slug); if (!x) { return null; }
        var campo = d.tipo === 'regiones' ? 'region' : 'sector';
        var ps = this.prob.parcelas.filter(function (p) { return p[campo] === d.slug; });
        return Object.assign({ tipo: d.tipo, parcelas: ps }, x);
      },
      probFactor: function (f) {
        if (f.es_base) { return f.puntos + ' %'; }
        if (f.incluido) { return t('pi.incluido'); }
        return (f.puntos > 0 ? '+' : '') + f.puntos + ' ' + t('pi.puntos');
      },

      /* Clic en el mapa (o en un polígono): dibujar o marcar un punto. Devuelve true si lo usó. */
      clicMapa: function (ll) {
        if (this.marcando && this._marcarCb) {
          this._marcarCb(ll.lat, ll.lng); this._marcarCb = null; this.marcando = false;
          if (!this.escritorio) { this.hoja = 'full'; }
          return true;
        }
        if (this.dibujo.on) { this.dibujo.pts.push([ll.lat, ll.lng]); this.pintarBorrador(); return true; }
        return false;
      },

      /* ---------- agregar / editar parcela ---------- */
      get esEquipo() { return !!window.AV_EQUIPO; },
      formVacio: function () {
        return { id: null, nombre: '', cultivo_actual: '', fecha_siembra: '', previos: ['', '', ''], tiene_riego: false, meses: [],
          prioridad: 'ingreso', maquinaria: '', mercado: '', geojson: null, punto: null, radio: 100, area: null };
      },
      cargarCultivos: function () {
        var self = this;
        if (this.cultivosLista.length) { return; }
        fetch(cfg.reglas, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
          if (!j || !j.cultivos) { return; }
          var en = window.AV_LANG === 'en';
          self.cultivosLista = Object.keys(j.cultivos).map(function (k) {
            var c = j.cultivos[k]; return { slug: k, nombre: (en ? c.nombre_en : c.nombre_es) || k, nuevo: !!c.personalizado };
          }).sort(function (a, b) { return a.nombre.localeCompare(b.nombre); });
        }).catch(function () { /* sin lista: el campo queda vacío */ });
      },
      abrirForm: function (p) {
        var self = this;
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.localSel = null; this.selDiv = null; this.repSel = null; this.zonaRep = null; this.repForm = null; this.formError = ''; this.formRes = null; this.formEstado = '';
        this.form = this.formVacio();
        this.tab = 'parcela';
        if (!this.panelAbierto) { this.panelAbierto = true; this.refrescar(); }
        if (!this.escritorio) { this.hoja = 'full'; }
        this.cargarCultivos();
        var cuerpo = document.querySelector('.mp-cuerpo'); if (cuerpo) { cuerpo.scrollTop = 0; }
        if (p) {
          // Editar: datos completos de la parcela (api/recomendacion)
          this.formEstado = 'cargando';
          fetch(cfg.reco + '&id=' + encodeURIComponent(p.id), { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            var q = j && j.parcela ? j.parcela : {};
            var rot = Array.isArray(q.rotacion_actual) ? q.rotacion_actual.slice() : [];
            if (rot.length && rot[rot.length - 1] === q.cultivo_actual) { rot.pop(); }
            var prev = rot.slice(-3); while (prev.length < 3) { prev.push(''); }
            self.form = Object.assign(self.formVacio(), {
              id: p.id, nombre: p.nombre, cultivo_actual: q.cultivo_actual || '', fecha_siembra: q.fecha_siembra || '', previos: prev,
              tiene_riego: !!q.tiene_riego, meses: (q.meses_inundacion || []).map(Number), prioridad: q.prioridad || 'ingreso',
              maquinaria: q.maquinaria || '', mercado: q.mercado_preferido || '', geojson: p._g, area: p.area_ha
            });
            self.formEstado = '';
          }).catch(function () { self.formEstado = ''; self.formError = t('ges.err_red'); });
        }
        this.dibujar();
      },
      cerrarForm: function () { this.form = null; this.formRes = null; this.cancelarDibujo(); },
      empezarDibujo: function () {
        this.dibujo = { on: true, pts: [] };
        this.form.punto = null; this.form.geojson = null; this.form.area = null;
        if (!this.escritorio) { this.hoja = 'min'; }
        if (map) { map.getContainer().style.cursor = 'crosshair'; }
        this.pintarBorrador();
      },
      deshacerPunto: function () { this.dibujo.pts.pop(); this.pintarBorrador(); },
      cancelarDibujo: function () {
        this.dibujo = { on: false, pts: [] };
        if (map) { map.getContainer().style.cursor = ''; }
        if (gBorrador) { gBorrador.clearLayers(); }
      },
      terminarDibujo: function () {
        if (this.dibujo.pts.length < 3) { return; }
        var anillo = this.dibujo.pts.map(function (x) { return [Math.round(x[1] * 1e6) / 1e6, Math.round(x[0] * 1e6) / 1e6]; });
        anillo.push(anillo[0]);
        this.form.geojson = { type: 'Polygon', coordinates: [anillo] };
        this.form.area = areaHa(anillo);
        this.dibujo = { on: false, pts: [] };
        if (map) { map.getContainer().style.cursor = ''; }
        if (!this.escritorio) { this.hoja = 'full'; }
        this.pintarBorrador();
      },
      usarGpsParcela: function () {
        var self = this;
        this.formError = ''; this.formEstado = 'gps';
        window.avGestion.gps(function (la, lo) {
          self.formEstado = '';
          self.form.punto = { lat: la, lon: lo }; self.form.geojson = null;
          self.actualizarRadio();
          if (map) { map.setView([la, lo], Math.max(map.getZoom(), 15)); }
        }, function (m) { self.formEstado = ''; self.formError = m; });
      },
      actualizarRadio: function () {
        var r = parseFloat(this.form.radio); if (!(r >= 10 && r <= 1500)) { r = 100; }
        this.form.radio = r;
        if (this.form.punto) { this.form.area = Math.round(Math.PI * r * r / 100) / 100; }
        this.pintarBorrador();
      },
      pintarBorrador: function () {
        if (!gBorrador) { return; }
        gBorrador.clearLayers();
        var est = { color: '#ECE2CC', weight: 3, fillColor: '#ECE2CC', fillOpacity: 0.25, pane: 'proto' };
        if (this.dibujo.on) {
          var pts = this.dibujo.pts;
          if (pts.length >= 2) { L.polyline(pts.concat(pts.length >= 3 ? [pts[0]] : []), Object.assign({}, est, { dashArray: '6 6' })).addTo(gBorrador); }
          pts.forEach(function (x) { L.circleMarker(x, { radius: 6, color: '#113348', weight: 2, fillColor: '#ECE2CC', fillOpacity: 1, pane: 'proto' }).addTo(gBorrador); });
          return;
        }
        if (this.form && this.form.punto) { L.circle([this.form.punto.lat, this.form.punto.lon], Object.assign({ radius: this.form.radio }, est)).addTo(gBorrador); }
        else if (this.form && this.form.geojson && !this.form.id) { L.geoJSON(this.form.geojson, { style: est, pane: 'proto' }).addTo(gBorrador); }
      },
      alternarMes: function (m) {
        var i = this.form.meses.indexOf(m);
        if (i >= 0) { this.form.meses.splice(i, 1); } else { this.form.meses.push(m); this.form.meses.sort(function (a, b) { return a - b; }); }
      },
      nombreMes: function (m) {
        return new Date(2026, m - 1, 1).toLocaleDateString(window.AV_LANG === 'en' ? 'en-US' : 'es-DO', { month: 'short' }).replace('.', '');
      },
      cuerpoForm: function () {
        var f = this.form;
        var c = { nombre: f.nombre, cultivo_actual: f.cultivo_actual, fecha_siembra: f.fecha_siembra,
          previos: f.previos.filter(function (x) { return x; }), tiene_riego: f.tiene_riego, meses_inundacion: f.meses,
          prioridad: f.prioridad, maquinaria: f.maquinaria, mercado: f.mercado };
        if (f.punto) { c.punto = { lat: f.punto.lat, lon: f.punto.lon, radio: f.radio }; } else { c.geojson = f.geojson; }
        return c;
      },
      validarForm: function () {
        var f = this.form;
        if (!f.geojson && !f.punto) { return t('pp.err_ubicacion'); }
        if (String(f.nombre).trim().length < 2) { return t('pp.err_nombre'); }
        if (f.area !== null && f.area > 500) { return t('pp.err_area'); }
        return '';
      },
      enviarForm: function (modo) {
        var self = this, err = this.validarForm();
        this.formError = err; this.formRes = null;
        if (err) { return; }
        var cuerpo = this.cuerpoForm();
        this.formEstado = 'guardando';
        if (modo === 'guardar') {
          window.avGestion.enviar('api/gestion', Object.assign({ accion: 'parcela_guardar', id: this.form.id }, cuerpo)).then(function (r) {
            self.formEstado = '';
            if (!r.ok) { self.formError = window.avGestion.mensajeError(r); return; }
            self.formRes = { tipo: 'guardada', id: r.j.id, resumen: r.j.resumen, zona: r.j.datos_zona, sector: r.j.sector, area: r.j.area_ha };
            self.cancelarDibujo();
            self.cargar();
          });
          return;
        }
        window.avGestion.enviar('api/probar', cuerpo).then(function (r) {
          self.formEstado = '';
          if (!r.ok) { self.formError = window.avGestion.mensajeError(r); return; }
          var j = r.j, eh = j.estado_hidrico || {}, rec = j.recomendacion || {};
          var lp = window.avGestion.locales.poner({
            id: 'l' + Date.now().toString(36), nombre: cuerpo.nombre, cuerpo: Object.assign({}, cuerpo, { geojson: j.parcela.geojson, punto: undefined }),
            geojson: j.parcela.geojson, creado: new Date().toISOString(),
            resumen: { estado: eh.estado, etiqueta: eh.etiqueta, indice: eh.indice, sugerido: rec.nombre_sugerido, sector: j.parcela.sector_nombre, area: j.parcela.area_ha }
          });
          self.locales = window.avGestion.locales.leer();
          self.formRes = { tipo: 'prueba', local: lp, zona: j.datos_zona };
          self.cancelarDibujo();
          self.dibujar();
        });
      },
      borrarParcela: function (p) {
        var self = this;
        if (!window.confirm(t('pp.borrar_confirmar', { n: p.nombre }))) { return; }
        window.avGestion.enviar('api/gestion', { accion: 'parcela_borrar', id: p.id }).then(function (r) {
          if (!r.ok) { window.alert(window.avGestion.mensajeError(r)); return; }
          self.selId = null; self.cargar(); self.sincUrl();
        });
      },
      verLocal: function (id) {
        if (this.dibujo.on || this.marcando) { return; }
        if (this.protoSel) { this.cerrarProto(true); }
        this.selId = null; this.form = null; this.selDiv = null; this.repSel = null; this.zonaRep = null; this.repForm = null;
        this.localSel = window.avGestion.locales.una(id);
        this.tab = 'parcela';
        if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; }
      },
      borrarLocal: function (id) {
        window.avGestion.locales.quitar(id);
        this.locales = window.avGestion.locales.leer();
        if (this.localSel && this.localSel.id === id) { this.localSel = null; }
        if (this.formRes && this.formRes.local && this.formRes.local.id === id) { this.formRes = null; this.form = null; }
        this.dibujar();
      },
      fichaPruebaUrl: function (id) { return cfg.ficha + (cfg.ficha.indexOf('?') >= 0 ? '&' : '?') + 'prueba=' + encodeURIComponent(id); },
      etiquetaEstado: function (e) { return e ? t('mapa.estado_' + e) : '—'; },

      /* Hoja inferior (móvil): clic en el asa recorre min → med → full → min; arrastre vertical */
      ciclarHoja: function () { this.hoja = this.hoja === 'min' ? 'med' : (this.hoja === 'med' ? 'full' : 'min'); },
      arrastre: function (ev) {
        var self = this, y0 = ev.clientY, movido = false;
        var mover = function (e) { if (Math.abs(e.clientY - y0) > 8) { movido = true; } };
        var soltar = function (e) {
          window.removeEventListener('pointermove', mover); window.removeEventListener('pointerup', soltar);
          if (!movido) { return; }
          var dy = e.clientY - y0, orden = ['min', 'med', 'full'], i = orden.indexOf(self.hoja);
          if (dy < -30 && i < 2) { self.hoja = orden[i + 1]; } else if (dy > 30 && i > 0) { self.hoja = orden[i - 1]; }
          self._clicSuprimido = true; setTimeout(function () { self._clicSuprimido = false; }, 50);
        };
        window.addEventListener('pointermove', mover); window.addEventListener('pointerup', soltar);
      },

      /* Pestañas del panel (Parcela / Leyenda / Lista), con flechas izquierda/derecha */
      setTab: function (t0) { this.tab = t0; if (!this.escritorio && this.hoja === 'min') { this.hoja = 'med'; } },
      moverTab: function (d) {
        var o = ['parcela', 'leyenda', 'lista'], i = (o.indexOf(this.tab) + d + o.length) % o.length;
        this.setTab(o[i]);
        this.$nextTick(function () { var b = document.getElementById('tab-' + o[i]); if (b) { b.focus(); } });
      },
      /* Escritorio: plegar/desplegar el panel lateral */
      plegarPanel: function () { this.panelAbierto = !this.panelAbierto; this.refrescar(); },
      /* Pantalla completa real; si el navegador no la permite (iOS), pantalla completa simulada con CSS */
      alternarPantalla: function () {
        var el = this.$refs.escena;
        if (document.fullscreenElement) { document.exitFullscreen(); return; }
        if (this.simulada) { this.simulada = false; this.refrescar(); return; }
        if (el && el.requestFullscreen && document.fullscreenEnabled) {
          var self = this;
          el.requestFullscreen().catch(function () { self.simulada = true; self.refrescar(); });
        } else { this.simulada = true; this.refrescar(); }
      },
      refrescar: function () { setTimeout(function () { if (map) { map.invalidateSize(); } }, 260); },
      capaTipo: function () { return this.capa === 'estado' ? 'estado' : (this.capa === 'cultivos' ? 'cultivo' : 'rest'); },
      nombreCorto: function (p) { return String(p.nombre || '').replace(/^(Parcela de ejemplo|Example plot) /, '#'); },

      /* ---------- derivados ---------- */
      get sel() { var id = this.selId; return id ? (this.parcelas.find(function (p) { return p.id === id; }) || null) : null; },
      get panelVisible() { return this.escritorio ? this.panelAbierto : true; },
      get cultivosPresentes() {
        var s = {}; this.parcelas.forEach(function (p) { if (p.cultivo_actual) { s[p.cultivo_actual] = 1; } });
        return Object.keys(s).sort();
      },
      get parcelasLista() {
        var self = this;
        return this.parcelas.filter(function (p) { return !(self.capa === 'cultivos' && self.cultivo) || p.cultivo_actual === self.cultivo; });
      },
      get infoCultivo() {
        var self = this, c = this.cultivo, vis = this.visIds;
        var todas = this.parcelas.filter(function (p) { return p.cultivo_actual === c && vis.indexOf(p.id) >= 0; });
        return { visibles: todas, enRestr: todas.filter(function (p) { return self.nivelRest(p) !== 'sin_restriccion'; }) };
      },
      contarCultivo: function (c) { return this.parcelas.filter(function (p) { return p.cultivo_actual === c; }).length; },
      nivelRest: function (p) { return p && p.restriccion && p.restriccion.nivel ? p.restriccion.nivel : 'sin_restriccion'; },
      claseRest: function (p) { return { sin_restriccion: 'm-r-sin', precaucion: 'm-r-prec', restringida: 'm-r-rest', no_sembrar: 'm-r-nosem' }[this.nivelRest(p)]; },
      colorCultivo: function (c) { return COL_CULTIVO[c] || COL_OTRO; },
      nombreCultivo: function (c) {
        if (!c) { return t('mapa.sin_info'); }
        var k = 'cultivo.' + c, v = t(k);
        return v === k ? c : v;
      },
      medidas: function (c) {
        var out = [], i = 1, k;
        while (i < 8) { k = 'mapa.med_' + c + '_' + i; var v = t(k); if (v === k) { break; } out.push(v); i++; }
        if (!out.length) { out.push(t('mapa.med_generica')); }
        return out;
      },
      fichaUrl: function (id) { return cfg.ficha + (cfg.ficha.indexOf('?') >= 0 ? '&' : '?') + 'id=' + encodeURIComponent(id); },
      icono: function (tipo, clave) {
        return svg(glifo(tipo, clave));
      }
    };
  };
})();
