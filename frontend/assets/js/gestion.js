/* AquaViva — gestión desde la app (equipo con sesión) y «Probar mi parcela» (público, solo en este navegador).
   Escrituras: SIEMPRE por api/gestion (PHP → RPC con el JWT del usuario). El navegador no habla con Supabase.
   Componentes Alpine: avCalibrar · avParcelaForm (en mapa.js) · avCultivos.  Utilidades: window.avGestion. */
(function () {
  'use strict';

  function raiz(ruta) { return (window.AV_RAIZ || '/').replace(/\/$/, '') + '/' + ruta; }
  function lang() { return window.AV_LANG === 'en' ? 'en' : 'es'; }

  /* POST JSON a api/gestion o api/probar. Devuelve {ok, status, j}. */
  function enviar(ruta, cuerpo) {
    return fetch(raiz(ruta) + '?lang=' + lang(), {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(cuerpo)
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok && j && j.ok, status: r.status, j: j || {} }; });
    }).catch(function () { return { ok: false, status: 0, j: {} }; });
  }
  function mensajeError(res) {
    if (res.status === 401) { return window.t('ges.err_sesion'); }
    if (res.status === 403) { return window.t('ges.err_permiso'); }
    if (res.status === 422) { return window.t('ges.err_datos') + (res.j && res.j.error ? ' (' + res.j.error + ')' : ''); }
    if (res.status === 0) { return window.t('ges.err_red'); }
    return window.t('ges.err_servidor');
  }

  /* Parcelas de prueba: SOLO en este navegador (localStorage). Si no hay almacenamiento, viven mientras dure la página. */
  var CLAVE = 'av_parcelas_prueba_v1', memoria = [];
  var locales = {
    leer: function () {
      try { var v = JSON.parse(localStorage.getItem(CLAVE) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return memoria.slice(); }
    },
    guardar: function (lista) {
      memoria = lista.slice(0, 20);
      try { localStorage.setItem(CLAVE, JSON.stringify(memoria)); } catch (e) { /* sin almacenamiento: queda en memoria */ }
    },
    poner: function (p) {
      var l = locales.leer().filter(function (x) { return x.id !== p.id; });
      l.unshift(p); locales.guardar(l); return p;
    },
    quitar: function (id) { locales.guardar(locales.leer().filter(function (x) { return x.id !== id; })); },
    una: function (id) { return locales.leer().find(function (x) { return x.id === id; }) || null; }
  };

  var cacheParcelas = null;
  function listaParcelas() {
    if (!cacheParcelas) {
      cacheParcelas = fetch(raiz('api/parcelas') + '?lang=' + lang(), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { parcelas: [] }; })
        .then(function (j) { return (j.parcelas || []).map(function (p) { return { id: p.id, nombre: p.nombre }; }); })
        .catch(function () { cacheParcelas = null; return []; });
    }
    return cacheParcelas;
  }

  function gps(ok, mal) {
    if (!navigator.geolocation) { mal(window.t('ges.gps_no')); return; }
    navigator.geolocation.getCurrentPosition(function (pos) {
      ok(Math.round(pos.coords.latitude * 1e6) / 1e6, Math.round(pos.coords.longitude * 1e6) / 1e6, pos.coords.accuracy);
    }, function () { mal(window.t('ges.gps_error')); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 });
  }

  window.avGestion = { enviar: enviar, mensajeError: mensajeError, locales: locales, listaParcelas: listaParcelas, gps: gps, raiz: raiz,
    equipo: function () { return !!window.AV_EQUIPO; } };

  /* ---------- Calibración del sensor (Prototipos y desglose del mapa) ---------- */
  window.avCalibrar = function (o) {
    o = o || {};
    return {
      codigo: o.codigo, tipo: o.tipo || 'provisional', altura: o.altura != null ? o.altura : '', umbral: o.umbral != null ? o.umbral : '',
      lat: o.lat != null ? o.lat : '', lon: o.lon != null ? o.lon : '', parcela: o.parcela != null ? String(o.parcela) : '',
      distanciaActual: o.distancia != null ? o.distancia : null,
      usarLectura: false, guardando: false, error: '', aviso: '', res: null, parcelas: [], abierto: false,
      abrir: function () {
        var self = this;
        this.abierto = !this.abierto;
        if (this.abierto && !this.parcelas.length) { listaParcelas().then(function (l) { self.parcelas = l; }); }
      },
      tomarLectura: function () {
        this.usarLectura = true;
        this.aviso = this.distanciaActual != null ? window.t('cal.lectura_aviso', { d: this.distanciaActual }) : window.t('cal.lectura_aviso_sin');
      },
      escribirAltura: function () { this.usarLectura = false; this.aviso = ''; },
      usarGps: function () {
        var self = this; this.aviso = window.t('ges.gps_buscando');
        gps(function (la, lo, prec) { self.lat = la; self.lon = lo; self.aviso = window.t('ges.gps_ok', { m: Math.round(prec) }); },
            function (m) { self.aviso = m; });
      },
      ponerPunto: function (la, lo) { this.lat = Math.round(la * 1e6) / 1e6; this.lon = Math.round(lo * 1e6) / 1e6; },
      guardar: function () {
        var self = this;
        this.error = ''; this.res = null;
        if (this.tipo !== 'provisional') {
          var a = this.usarLectura ? null : parseFloat(this.altura), u = parseFloat(this.umbral);
          if (!this.usarLectura && !(a >= 5 && a <= 400)) { this.error = window.t('cal.err_altura'); return; }
          if (!(u > 0) || (a !== null && u >= a)) { this.error = window.t('cal.err_umbral'); return; }
        }
        this.guardando = true;
        enviar('api/gestion', {
          accion: 'calibrar', codigo: this.codigo, tipo: this.tipo,
          altura_cm: this.usarLectura || this.tipo === 'provisional' ? null : this.altura, umbral_cm: this.tipo === 'provisional' ? null : this.umbral,
          lat: this.lat === '' ? null : this.lat, lon: this.lon === '' ? null : this.lon,
          parcela_id: this.parcela === '' ? null : this.parcela, usar_lectura: this.usarLectura && this.tipo !== 'provisional'
        }).then(function (r) {
          self.guardando = false;
          if (!r.ok) { self.error = mensajeError(r); return; }
          self.res = r.j;
          if (r.j.calibracion && r.j.calibracion.altura_cm != null) { self.altura = r.j.calibracion.altura_cm; }
          self.usarLectura = false; self.aviso = '';
          window.dispatchEvent(new CustomEvent('av:calibrado', { detail: { codigo: self.codigo } }));
        });
      },
      cambio: function (k) {
        var r = this.res; if (!r || !r.antes || !r.despues) { return null; }
        return { antes: r.antes[k], despues: r.despues[k] };
      }
    };
  };

  /* Textos comunes de la calibración */
  window.avCal = {
    tipo: function (t0) { return window.t('cal.tipo_' + (t0 || 'provisional')); },
    fecha: function (iso) { return window.avSensor ? window.avSensor.hora(iso) : String(iso || ''); },
    fila: function (h) {
      var m = h.tipo === 'provisional' ? window.t('cal.auto') : window.t('cal.medidas', { a: h.altura_cm, u: h.umbral_cm });
      return window.avCal.fecha(h.fecha) + ' · ' + window.avCal.tipo(h.tipo) + ' · ' + m
        + (h.desde_lectura ? ' · ' + window.t('cal.desde_lectura') : '') + (h.parcela ? ' · ' + h.parcela : '');
    }
  };
})();
