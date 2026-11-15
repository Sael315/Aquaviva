/* Cómo decide AquaViva (?route=rotacion). Lee api/reglas y api/parcelas; el planificador pide api/recomendacion (simulación, no guarda).
   Todo texto que viene de la API se pinta con x-text; los únicos x-html son iconos estáticos de este archivo. */
(function () {
  var ESTADO_ICONO = {
    seco: '<path d="M12 3v3M5.600 5.600l2.100 2.100M3 12h3M12 21a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z"/>',
    optimo: '<path d="M5 13l4 4L19 7"/>',
    humedo: '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>',
    saturado: '<path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/>'
  };
  var CLS = { seco: 'bg-tierra-700', optimo: 'bg-oliva-700', humedo: 'bg-azul-700', saturado: 'bg-azul-900' };
  var NIVEL_ICONO = {
    bueno: '<path d="M5 13l4 4L19 7"/>',
    aceptable: '<path d="M6 12h12"/>',
    riesgoso: '<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>'
  };
  var NIVEL_CLASE = { bueno: 'bg-oliva-700 text-arena', aceptable: 'bg-azul-700 text-arena', riesgoso: 'bg-tierra-700 text-arena' };

  function tt(k, v) { return window.t(k, v); }
  function fechaDe(s) {
    if (!s) return null;
    var d = new Date(String(s).slice(0, 10) + 'T00:00:00Z');
    return isNaN(d.getTime()) ? null : d;
  }

  window.rotacionVista = function (cfg) {
    return {
      lang: cfg.lang, raiz: cfg.raiz,
      cargando: true, error: false, r: null,
      parcelas: [], errParcelas: false,
      sel: { id: '', prioridad: '' }, calc: false, errCalc: false, res: null, resPrio: '', _tk: 0,
      ordenPesos: ['dswx_persistencia', 'sensor', 'lluvia', 'gwetroot', 'zona_baja', 'pronostico'],

      init: function () { this.cargar(); },
      api: function (ruta, extra) { return this.raiz + '?route=' + ruta + '&lang=' + this.lang + (extra ? '&' + extra : ''); },
      cargar: function () {
        var self = this;
        this.cargando = true; this.error = false;
        fetch(this.api('api/reglas'), { headers: { Accept: 'application/json' } })
          .then(function (x) { return x.json(); })
          .then(function (j) { if (!j || !j.ok) throw new Error('reglas'); self.r = j; self.cargando = false; })
          .catch(function () { self.error = true; self.cargando = false; });
        fetch(this.api('api/parcelas'), { headers: { Accept: 'application/json' } })
          .then(function (x) { return x.json(); })
          .then(function (j) {
            if (!j || !j.ok) throw new Error('parcelas');
            self.parcelas = j.parcelas || [];
            if (self.parcelas.length && !self.sel.id) self.sel.id = String(self.parcelas[0].id);
          })
          .catch(function () { self.errParcelas = true; });
      },

      /* ---- Paso 1 ---- */
      pesoPct: function (k) { return Math.round(((this.r.pesos || {})[k] || 0) * 100); },
      pesoAncho: function (k) { return Math.round(((this.r.pesos || {})[k] || 0) / 0.3 * 100); },
      sumaPesos: function () {
        var p = this.r.pesos || {}, s = 0;
        for (var k in p) s += p[k];
        return Math.round(s * 100);
      },
      tramos: function () {
        var u = this.r.umbrales_estado || {};
        var c = [0, u.seco, u.optimo, u.humedo, 100], ks = ['seco', 'optimo', 'humedo', 'saturado'], out = [];
        for (var i = 0; i < 4; i++) {
          var hasta = i < 3 ? c[i + 1] - 1 : 100;
          out.push({ k: ks[i], cls: CLS[ks[i]], estilo: ks[i] === 'saturado' ? 'background:repeating-linear-gradient(135deg,#113348 0 8px,#0A3F5E 8px 16px);' : '', desde: c[i], hasta: hasta, ancho: c[i + 1] - c[i], icono: ESTADO_ICONO[ks[i]] });
        }
        return out;
      },
      pct: function (v) { return Math.round((v || 0) * 100); },

      /* ---- Cultivos ---- */
      nombre: function (slug) {
        var c = this.r && this.r.cultivos && this.r.cultivos[slug];
        return c ? (this.lang === 'en' ? c.nombre_en : c.nombre_es) : slug;
      },
      grupo: function (cual) {
        var C = (this.r && this.r.cultivos) || {}, out = [];
        for (var slug in C) {
          var c = C[slug], ok = false, dato = '';
          if (cual === 'fija') { ok = c.fija_nitrogeno === true; dato = tt('rot.dato.fija'); }
          if (cual === 'cobertura') { ok = c.cobertura_suelo >= 4; dato = tt('rot.dato.cobertura', { n: c.cobertura_suelo }); }
          if (cual === 'profunda') { ok = c.raiz === 'profunda'; dato = tt('rot.dato.profunda'); }
          if (cual === 'sequia') { ok = c.tolera_sequia >= 4; dato = tt('rot.dato.sequia', { n: c.tolera_sequia }); }
          if (ok) out.push({ slug: slug, nombre: this.nombre(slug), dato: dato });
        }
        return out;
      },
      /* Sugerencia de una regla: slugs de cultivo o marcadores ('aviso', 'esperar', 'sin_perennes', 'platano*'). */
      sugerencia: function (regla) {
        var self = this;
        return (regla.sugerencia || []).map(function (s) {
          var cond = /\*$/.test(s), slug = s.replace(/\*$/, '');
          if (self.r.cultivos && self.r.cultivos[slug]) return self.nombre(slug) + (cond ? ' *' : '');
          var k = 'rot.sug.' + slug;
          return window.AV_I18N && window.AV_I18N[k] ? tt(k) : slug;
        }).join(', ');
      },
      fuentesReglas: function () {
        var out = [];
        ((this.r && this.r.reglas_rotacion) || []).forEach(function (x) { if (x.fuente_agronomica && out.indexOf(x.fuente_agronomica) < 0) out.push(x.fuente_agronomica); });
        return out;
      },
      hayCondicional: function () {
        return ((this.r && this.r.reglas_rotacion) || []).some(function (x) { return (x.sugerencia || []).some(function (s) { return /\*$/.test(s); }); });
      },

      /* ---- Planificador ---- */
      prioridades: ['ingreso', 'suelo', 'agua'],
      planificar: function () {
        var self = this, tk = ++this._tk;
        if (!this.sel.id) return;
        this.calc = true; this.errCalc = false;
        var extra = 'id=' + encodeURIComponent(this.sel.id) + (this.sel.prioridad ? '&prioridad=' + encodeURIComponent(this.sel.prioridad) : '');
        fetch(this.api('api/recomendacion', extra), { headers: { Accept: 'application/json' } })
          .then(function (x) { return x.json(); })
          .then(function (j) {
            if (tk !== self._tk) return;
            if (!j || !j.ok) throw new Error('rec');
            self.res = j; self.resPrio = self.sel.prioridad; self.calc = false;
          })
          .catch(function () { if (tk === self._tk) { self.errCalc = true; self.calc = false; } });
      },
      fecha: function (s) {
        var d = fechaDe(s);
        if (!d) return '';
        return d.toLocaleDateString(this.lang === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
      },
      nivelTxt: function (n) { return n ? tt('rot.nivel.' + n) : ''; },
      nivelIcono: function (n) { return NIVEL_ICONO[n] || ''; },
      nivelClase: function (n) { return NIVEL_CLASE[n] || ''; },
      tipoTxt: function (e) { return tt('rot.tipo.' + e.tipo); },
      /* Ciclos con fechas: estrategias[i].calendario.ciclos si existe; si no, la secuencia sin fechas. */
      ciclos: function (e) {
        var cal = e.calendario && e.calendario.ciclos;
        if (cal && cal.length) return cal.map(function (c) { return { n: c.ciclo, nombre: c.nombre, siembra: c.siembra, cosecha: c.cosecha_aprox, nivel: c.nivel }; });
        return (e.secuencia || []).map(function (c) { return { n: c.ciclo, nombre: c.nombre, siembra: null, cosecha: null, nivel: null }; });
      },
      ciclosTop: function (e) { return this.ciclos(e).slice(0, 3); },
      sinFechas: function (e) { return !(e.calendario && e.calendario.ciclos && e.calendario.ciclos.length); },
      fichaUrl: function () { return this.raiz + '?route=parcela&id=' + encodeURIComponent(this.res.parcela.id) + '&lang=' + this.lang; },
      encajePct: function (e) { return Math.round((e.encaje_prioridades || 0) * 100); }
    };
  };
})();
