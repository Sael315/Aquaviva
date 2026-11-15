/* Panel (?route=dashboard). Datos de api/parcelas, se renuevan cada 60 s.
   Todo texto que viene de la API se pinta con x-text; los únicos x-html son iconos estáticos de este archivo. */
(function () {
  var ESTADO_ICONO = {
    optimo: '<path d="M5 13l4 4L19 7"/>',
    seco: '<path d="M12 3v3M5.600 5.600l2.100 2.100M3 12h3M12 21a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z"/>',
    humedo: '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>',
    saturado: '<path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/>',
    insuficiente: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>'
  };
  var CONF_ICONO = {
    alta: '<path d="M6 18v-4M12 18V9M18 18V5"/>',
    media: '<path d="M6 18v-4M12 18V9"/><path d="M18 18V5" opacity=".3"/>',
    baja: '<path d="M6 18v-4"/><path d="M12 18V9M18 18V5" opacity=".3"/>'
  };
  var REST_ICONO = {
    sin_restriccion: '<path d="M5 13l4 4L19 7"/>',
    precaucion: '<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>',
    restringida: '<path d="M12 4 2.500 20h19L12 4Z"/><path d="M9 12h6M9 16h6"/>',
    no_sembrar: '<circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/>'
  };
  var ACCION_ICONO = {
    mantener: '<path d="M6 12h12"/><circle cx="12" cy="12" r="9"/>',
    rotar: '<path d="M4 12a8 8 0 0 1 14-5M20 12a8 8 0 0 1-14 5"/><path d="M18 3v4h-4M6 21v-4h4"/>',
    renovar: '<path d="M12 21v-9M12 12c0-4 3-6.500 7.500-6.500 0 4.500-3 6.500-7.500 6.500ZM12 15.500c0-3-2-5-6-5 0 3 2 5 6 5Z"/>',
    barbecho: '<path d="M3 17h18M6 17c0-4 2-6 6-6s6 2 6 6"/>'
  };
  var NIVEL_REST = { sin_restriccion: 'r-ok', precaucion: 'r-prec', restringida: 'r-rest', no_sembrar: 'r-no' };

  function tt(k, v) { return window.t(k, v); }
  function tieneT(k) { return !!(window.AV_I18N && window.AV_I18N[k]); }
  function fechaDe(s) {
    if (!s) return null;
    var d = new Date(String(s).replace(' ', 'T').replace(/\+00$/, '+00:00'));
    if (isNaN(d.getTime())) d = new Date(String(s) + 'T00:00:00Z');
    return isNaN(d.getTime()) ? null : d;
  }

  window.dashboardVista = function (cfg) {
    return {
      lang: cfg.lang, raiz: cfg.raiz,
      cargando: true, error: false, errorViejo: false, d: null,
      escenario: (window.avEscenario ? window.avEscenario() : 'actual'),
      region: '', cultivo: '', actualizadoEn: null, _t: null, _tk: 0,
      hoy: new Date(),

      init: function () {
        var self = this;
        window.addEventListener('av:escenario', function (e) { self.escenario = (e.detail && e.detail.escenario) || 'actual'; self.cargar(false); });
        this.cargar(false);
        this._t = setInterval(function () { if (!document.hidden) self.cargar(true); }, 60000);
      },
      cargar: function (silencioso) {
        var self = this, tk = ++this._tk;
        if (!silencioso) { this.cargando = !this.d; this.error = false; }
        var ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var tmo = setTimeout(function () { if (ctl) ctl.abort(); }, 90000);
        return fetch(this.raiz + '?route=api/parcelas&lang=' + this.lang + (this.escenario && this.escenario !== 'actual' ? '&escenario=' + encodeURIComponent(this.escenario) : ''), { headers: { Accept: 'application/json' }, signal: ctl ? ctl.signal : undefined })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (x) {
            if (tk !== self._tk) return;
            if (!x.ok || !x.j || !x.j.ok || !Array.isArray(x.j.parcelas)) throw new Error('api');
            self.d = x.j; self.error = false; self.errorViejo = false; self.actualizadoEn = new Date();
            if (self.region && !self.regiones().some(function (r) { return r.slug === self.region; })) self.region = '';
            if (self.cultivo && self.cultivosActuales().indexOf(self.cultivo) < 0) self.cultivo = '';
          })
          .catch(function () { if (tk === self._tk) { if (self.d) self.errorViejo = true; else self.error = true; } })
          .then(function () { clearTimeout(tmo); if (tk === self._tk) self.cargando = false; });
      },
      reintentar: function () { this.error = false; this.cargando = true; this.cargar(false); },

      /* ---- datos derivados ---- */
      regiones: function () { return (this.d && this.d.regiones) || []; },
      parcelas: function () { return (this.d && this.d.parcelas) || []; },
      prototipos: function () { return (this.d && this.d.prototipos) || []; },
      nasa: function () { return (this.d && this.d.frescura && this.d.frescura.nasa) || []; },
      fuentesDetalle: function () { return (this.d && this.d.frescura && this.d.frescura.detalle) || []; },
      pronostico: function () { return (this.d && this.d.frescura && this.d.frescura.pronostico) || []; },
      cultivosActuales: function () {
        var s = {};
        this.parcelas().forEach(function (p) { if (p.cultivo_actual) s[p.cultivo_actual] = 1; });
        return Object.keys(s).sort();
      },
      filtradas: function () {
        var r = this.region, c = this.cultivo;
        return this.parcelas().filter(function (p) { return (!r || p.region === r) && (!c || p.cultivo_actual === c); });
      },
      hayFiltro: function () { return !!(this.region || this.cultivo); },
      limpiar: function () { this.region = ''; this.cultivo = ''; },
      alternarRegion: function (slug) { this.region = this.region === slug ? '' : slug; },
      estadosDe: function (reg) {
        var out = [], po = reg.por_estado || {};
        ['seco', 'optimo', 'humedo', 'saturado', 'insuficiente'].forEach(function (k) { if (po[k]) out.push({ k: k, n: po[k] }); });
        return out;
      },

      /* ---- textos ---- */
      nCultivo: function (slug) { var k = 'dash.cu.' + slug; return tieneT(k) ? tt(k) : (slug || ''); },
      nEstado: function (e) { var k = 'dash.e.' + e; return tieneT(k) ? tt(k) : tt('dash.e.insuficiente'); },
      nAccion: function (a) { var k = 'dash.a.' + a; return tieneT(k) ? tt(k) : (a || ''); },
      nConf: function (c) { var k = 'dash.c.' + c; return tieneT(k) ? tt(k) : tt('dash.sin_info'); },
      nRest: function (p) {
        var n = p.restriccion && p.restriccion.nivel, k = 'dash.r.' + n;
        return tieneT(k) ? tt(k) : (p.restriccion && p.restriccion.etiqueta) || tt('dash.sin_info');
      },
      nParcelas: function (n) { return n === 1 ? tt('dash.n_parcelas_1') : tt('dash.n_parcelas', { n: n }); },
      fraseVentana: function (p) { return p && p.ventana && p.ventana.texto ? p.ventana.texto : ''; },
      /* Parcelas mixtas (arrozal con otros usos dentro del polígono): el dato del radar mezcla señales */
      avisoCalidad: function (p) { return /parcela mixta|mixed plot/i.test(String(p && p.nombre || '')) ? t('dash.calidad_mixta') : ''; },
      nombreCorto: function (p) { return String(p.nombre || '').replace(/^Parcela de ejemplo\s*\d*\s*·\s*/i, '').replace(/^Example plot\s*\d*\s*·\s*/i, ''); },
      mostrando: function () { return tt('dash.mostrando', { n: this.filtradas().length, total: this.parcelas().length }); },
      fechaHoy: function () {
        return this.hoy.toLocaleDateString(this.lang === 'en' ? 'en-US' : 'es-DO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
      },
      fechaCorta: function (s) {
        var d = fechaDe(s);
        return d ? d.toLocaleDateString(this.lang === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }) : (s || '');
      },
      fechaHora: function (s) {
        var d = fechaDe(s);
        return d ? d.toLocaleString(this.lang === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : (s || '');
      },
      horaActual: function () {
        return this.actualizadoEn ? this.actualizadoEn.toLocaleTimeString(this.lang === 'en' ? 'en-US' : 'es-DO', { hour: '2-digit', minute: '2-digit' }) : '';
      },
      textoActualizado: function () { return tt('dash.actualizado', { hora: this.horaActual() }); },
      nProducto: function (p) { var k = 'dash.fp.' + p; return tieneT(k) ? tt(k) : p; },
      tipoProducto: function (p) {
        var m = { DSWX_S1: 'observado', NASADEM: 'observado', NDVI: 'observado', POWER: 'estimado', IMERG: 'estimado' };
        return tt('dash.ft.' + (m[p] || 'estimado'));
      },
      nProto: function (x) {
        if (!x.activo) return tt('dash.p.inactivo');
        return x.en_linea ? tt('dash.p.en_linea') : tt('dash.p.sin_conexion');
      },
      claveProto: function (x) { return !x.activo ? 'off' : (x.en_linea ? 'on' : 'down'); },
      lecturaProto: function (x) {
        var f = x.ts || x.ultima_conexion;
        return f ? this.fechaHora(f) : tt('dash.p.sin_lectura');
      },
      nivelProto: function (x) { if (x.nivel_agua_cm === null || x.nivel_agua_cm === undefined) return null; return t('sen.nivel') + ' ' + x.nivel_agua_cm + ' cm' + (x.calibracion === 'provisional' ? ' (' + t('sen.prov_corto') + ')' : ''); },
      fechaExacta: function (s) {
        var d = s ? new Date(String(s).replace(' ', 'T').replace(/\+00$/, '+00:00')) : null;
        return d && !isNaN(d) ? d.toLocaleString(this.lang === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }) : (s || '—');
      },
      parcelaDe: function (id) {
        var p = this.parcelas().filter(function (q) { return q.id === id; })[0];
        return p ? this.nombreCorto(p) : '';
      },
      urlFicha: function (id) { return this.raiz + '?route=parcela&id=' + encodeURIComponent(id) + '&lang=' + this.lang; },

      /* ---- iconos y clases (estáticos) ---- */
      icoEstado: function (e) { return ESTADO_ICONO[e] || ESTADO_ICONO.insuficiente; },
      icoConf: function (c) { return CONF_ICONO[c] || CONF_ICONO.baja; },
      icoRest: function (p) { return REST_ICONO[p.restriccion && p.restriccion.nivel] || REST_ICONO.precaucion; },
      icoAccion: function (a) { return ACCION_ICONO[a] || ACCION_ICONO.rotar; },
      claseRest: function (p) { return NIVEL_REST[p.restriccion && p.restriccion.nivel] || 'r-prec'; }
    };
  };
})();
