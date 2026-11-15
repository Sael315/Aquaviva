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

/* ---------- Cultivos (página de rotación). Ámbito anidado: usa r (api/reglas) y cargar() de rotacionVista ---------- */
(function () {
  'use strict';
  var CAMPOS = ['agua_necesaria', 'tolera_encharcamiento', 'tolera_sequia', 'fija_nitrogeno', 'raiz', 'ciclo_dias'];
  function slugDe(s) {
    return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 30);
  }
  function etapasPorDefecto(ciclo) {
    var c = Math.max(20, parseInt(ciclo, 10) || 90), f = [0.2, 0.5, 0.8, 1], k = ['establecimiento', 'crecimiento', 'floracion_llenado', 'cosecha'], ini = 0;
    return k.map(function (clave, i) {
      var fin = i === 3 ? c : Math.max(ini + 1, Math.round(c * f[i]));
      var e = { etapa: clave, dias_inicio: ini, dias_fin: fin, sens_exceso: 0.5, sens_deficit: 0.5, fuente: '' }; ini = fin; return e;
    });
  }
  window.avCultivos = function () {
    return {
      CAMPOS: CAMPOS, ETAPAS: ['establecimiento', 'crecimiento', 'floracion_llenado', 'cosecha'],
      cf: null, cfError: '', cfOk: '', cfGuardando: false, filtro: '',
      lista: function () {
        var C = (this.r && this.r.cultivos) || {}, en = window.AV_LANG === 'en';
        return Object.keys(C).map(function (k) { var c = C[k]; return Object.assign({ slug: k, nombre: (en ? c.nombre_en : c.nombre_es) || k }, c); })
          .sort(function (a, b) { return (b.personalizado ? 1 : 0) - (a.personalizado ? 1 : 0) || a.nombre.localeCompare(b.nombre); });
      },
      sinFuente: function (c) { return c.personalizado && (!c.fuente || (c.sin_fuente || []).length > 0); },
      nuevo: function () {
        this.cfOk = ''; this.cfError = '';
        this.cf = { editar: false, slug: '', nombre: '', nombre_en: '', tipo: 'cultivo', agua: 3, encharcamiento: 3, sequia: 3, fija_n: false,
          raiz: 'media', ciclo: 90, perenne: false, cobertura: '', forraje: '', materia_organica: '', ruptura: '', ingreso: '',
          fuente: '', fuentes: {}, etapas: etapasPorDefecto(90) };
      },
      editar: function (c) {
        this.cfOk = ''; this.cfError = '';
        var et = ((this.r.etapas || {})[c.slug] || {}).etapas || [];
        this.cf = { editar: true, slug: c.slug, nombre: c.nombre_es, nombre_en: c.nombre_en === c.nombre_es ? '' : c.nombre_en, tipo: c.tipo,
          agua: c.agua_necesaria, encharcamiento: c.tolera_encharcamiento, sequia: c.tolera_sequia, fija_n: !!c.fija_nitrogeno, raiz: c.raiz,
          ciclo: c.ciclo_dias, perenne: !!c.perenne,
          cobertura: (c.por_defecto || []).indexOf('cobertura_suelo') >= 0 ? '' : c.cobertura_suelo,
          forraje: (c.por_defecto || []).indexOf('valor_forraje') >= 0 ? '' : c.valor_forraje,
          materia_organica: (c.por_defecto || []).indexOf('materia_organica') >= 0 ? '' : c.materia_organica,
          ruptura: (c.por_defecto || []).indexOf('ruptura_plagas_arroz') >= 0 ? '' : c.ruptura_plagas_arroz,
          ingreso: (c.por_defecto || []).indexOf('ingreso') >= 0 ? '' : c.ingreso,
          fuente: c.fuente || '', fuentes: Object.assign({}, c.fuentes || {}),
          etapas: et.map(function (e) { return { etapa: e.clave, dias_inicio: e.dias_inicio - 1, dias_fin: e.dias_fin, sens_exceso: e.sensibilidad_exceso, sens_deficit: e.sensibilidad_deficit, fuente: e.fuente || '' }; }) };
        var self = this; this.$nextTick(function () { var el = document.getElementById('cult-form'); if (el) { el.scrollIntoView({ block: 'start' }); } });
      },
      /* Las etapas son contiguas: cada una empieza donde termina la anterior; la última termina en el ciclo */
      ajustarEtapas: function () {
        var ini = 0, n = this.cf.etapas.length, ciclo = parseInt(this.cf.ciclo, 10) || 0;
        this.cf.etapas.forEach(function (e, i) {
          e.dias_inicio = ini;
          if (i === n - 1) { e.dias_fin = ciclo; }
          e.dias_fin = parseInt(e.dias_fin, 10) || 0; ini = e.dias_fin;
        });
      },
      cambiarCiclo: function () { this.cf.etapas = etapasPorDefecto(this.cf.ciclo).map(function (e, i) { return e; }); },
      agregarEtapa: function () {
        if (this.cf.etapas.length >= 8) { return; }
        var u = this.cf.etapas[this.cf.etapas.length - 1];
        this.cf.etapas.splice(this.cf.etapas.length - 1, 0, { etapa: 'crecimiento', dias_inicio: 0, dias_fin: Math.max(1, (u ? u.dias_inicio : 0) + 1), sens_exceso: 0.5, sens_deficit: 0.5, fuente: '' });
        this.ajustarEtapas();
      },
      quitarEtapa: function (i) { if (this.cf.etapas.length > 2) { this.cf.etapas.splice(i, 1); this.ajustarEtapas(); } },
      guardarCultivo: function () {
        var self = this, cf = this.cf;
        this.cfError = ''; this.cfOk = '';
        this.ajustarEtapas();
        if (!cf.editar) { cf.slug = slugDe(cf.nombre); }
        if (cf.slug.length < 2) { this.cfError = window.t('cul.err_nombre'); return; }
        var malas = cf.etapas.some(function (e) { return e.dias_fin <= e.dias_inicio; });
        if (malas) { this.cfError = window.t('cul.err_etapas'); return; }
        this.cfGuardando = true;
        window.avGestion.enviar('api/gestion', Object.assign({ accion: 'cultivo_guardar' }, cf)).then(function (r) {
          self.cfGuardando = false;
          if (!r.ok) { self.cfError = window.avGestion.mensajeError(r); return; }
          self.cfOk = window.t('cul.ok', { n: cf.nombre });
          self.cf = null;
          self.cargar();
        });
      },
      borrarCultivo: function (c) {
        var self = this;
        if (!window.confirm(window.t('cul.borrar_confirmar', { n: c.nombre }))) { return; }
        window.avGestion.enviar('api/gestion', { accion: 'cultivo_borrar', slug: c.slug }).then(function (r) {
          if (!r.ok) { self.cfError = window.avGestion.mensajeError(r); return; }
          self.cfOk = window.t('cul.borrado', { n: c.nombre }); self.cargar();
        });
      }
    };
  };
})();

/* ---------- Reportes de agricultores: id de dispositivo y fotos comprimidas en el navegador ---------- */
(function () {
  'use strict';
  /* Id aleatorio de este navegador (solo para el límite de envíos; el servidor lo guarda con HMAC) */
  function dispositivo() {
    var k = 'av_dispositivo_v1', v = null;
    try { v = localStorage.getItem(k); } catch (e) { /* sin almacenamiento */ }
    if (!v || !/^[a-zA-Z0-9-]{16,64}$/.test(v)) {
      v = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('d' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12));
      try { localStorage.setItem(k, v); } catch (e) { /* queda en memoria */ }
    }
    return v;
  }
  /* Comprime a JPEG ≤ 1600 px con canvas: el archivo nuevo NO lleva EXIF (ni el GPS oculto). El servidor lo vuelve a limpiar. */
  function comprimir(file) {
    if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type)) { return Promise.reject(new Error('tipo')); }
    if (file.size > 25 * 1024 * 1024) { return Promise.reject(new Error('grande')); }
    var abrir = window.createImageBitmap ? createImageBitmap(file, { imageOrientation: 'from-image' }) : new Promise(function (ok, mal) {
      var im = new Image(); im.onload = function () { ok(im); }; im.onerror = mal; im.src = URL.createObjectURL(file);
    });
    return abrir.then(function (im) {
      var w = im.width, h = im.height, k = Math.min(1, 1600 / Math.max(w, h));
      var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(im, 0, 0, c.width, c.height);
      return new Promise(function (ok, mal) {
        c.toBlob(function (b) { if (!b) { mal(new Error('canvas')); return; } ok(b.size > 5 * 1024 * 1024 ? null : b); }, 'image/jpeg', 0.8);
      });
    }).then(function (b) { if (!b) { throw new Error('grande'); } return b; });
  }
  function subirFoto(reporte, token, blob) {
    var fd = new FormData();
    fd.append('reporte', reporte); fd.append('token', token); fd.append('foto', blob, 'foto.jpg');
    return fetch(window.avGestion.raiz('api/reportar_foto'), { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok && j.ok, status: r.status, j: j }; }); })
      .catch(function () { return { ok: false, status: 0, j: {} }; });
  }
  window.avReportes = { dispositivo: dispositivo, comprimir: comprimir, subirFoto: subirFoto,
    ESTADOS: ['inundado', 'encharcado', 'humedo', 'seco'],
    COLOR: { inundado: '#113348', encharcado: '#024B75', humedo: '#8FB8D1', seco: '#7F5D45' },
    foto: function (id, t) { return window.avGestion.raiz('api/foto') + '?id=' + encodeURIComponent(id) + '&t=' + (t || 'mini'); } };
})();

/* ---------- En vivo por MQTT (solo se muestra; no se guarda). Carga mqtt.js al usarlo. ---------- */
(function () {
  'use strict';
  var BROKER = 'wss://broker.hivemq.com:8884/mqtt', JS = 'https://unpkg.com/mqtt@5.10.1/dist/mqtt.min.js';
  var TEMAS = { 'aquaviva/Humedad': 'humedad', 'aquaviva/Temperatura': 'temperatura', 'aquaviva/Distancia': 'distancia' };
  var RANGO = { humedad: [0, 100], temperatura: [-20, 60], distancia: [2, 400] };
  window.avVivo = {
    /* onMsg(clave, valor|null(sin eco)) · onEstado('conectando'|'conectado'|'error'). Devuelve una función para cerrar. */
    conectar: function (onMsg, onEstado) {
      var cliente = null, cerrado = false;
      onEstado('conectando');
      var arrancar = function () {
        if (cerrado) { return; }
        if (!window.mqtt) { onEstado('error'); return; }
        try { cliente = window.mqtt.connect(BROKER, { reconnectPeriod: 5000, connectTimeout: 10000, clientId: 'aquaviva_panel_' + Math.random().toString(16).slice(2, 10) }); }
        catch (e) { onEstado('error'); return; }
        cliente.on('connect', function () { onEstado('conectado'); cliente.subscribe(Object.keys(TEMAS)); });
        cliente.on('message', function (topic, msg) {
          var k = TEMAS[topic], n = parseFloat(String(msg).trim());
          if (!k || !isFinite(n)) { return; }
          if (k === 'distancia') { onMsg(k, n >= RANGO.distancia[0] && n <= RANGO.distancia[1] ? n : null); }
          else if (n >= RANGO[k][0] && n <= RANGO[k][1]) { onMsg(k, n); }
        });
      };
      if (window.mqtt) { arrancar(); } else {
        var sc = document.createElement('script'); sc.src = JS; sc.async = true; sc.onload = arrancar; sc.onerror = function () { onEstado('error'); };
        document.head.appendChild(sc);
      }
      return function () { cerrado = true; if (cliente) { try { cliente.end(true); } catch (e) { /* ya cerrado */ } } };
    }
  };
})();
