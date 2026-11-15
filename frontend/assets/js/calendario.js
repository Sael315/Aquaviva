/* Calendario de siembra (?route=calendario&id=N). Datos: api/calendario (+ api/parcelas para el selector). */
(function () {
  function tt(k, v) { return window.t(k, v); }

  window.calendarioVista = function (cfg) {
    return Object.assign({}, window.AvGantt.mixin(), {
      id: cfg.id, lang: cfg.lang, raiz: cfg.raiz, max: cfg.max || 6,
      cargando: true, error: false, d: null, sel: [], parcelas: [], escenario: window.avEscenario ? window.avEscenario() : 'actual',
      _tk: 0,

      init: function () {
        var self = this;
        try { var u = new URLSearchParams(location.search).get('cultivos'); if (u) { this.sel = u.split(',').filter(Boolean).slice(0, this.max); } } catch (e) { /* sin URL */ }
        window.addEventListener('av:escenario', function (e) { self.escenario = (e.detail && e.detail.escenario) || 'actual'; self.cargar(); });
        this.cargar().then(function () { self.cargarParcelas(); });
      },
      calDatos: function () { return (this.d && this.d.calendario) || null; },
      clima: function () { return (this.d && this.d.climatologia) || null; },
      elegibles: function () { return (this.d && this.d.cultivos_elegibles) || []; },
      nombreCultivo: function (k) { var s = 'cultivo.' + k, v = tt(s); return v === s ? k : v; },

      cargar: function () {
        var self = this, tk = ++this._tk;
        var q = 'route=api/calendario&id=' + encodeURIComponent(this.id) + '&lang=' + this.lang;
        if (this.sel.length) q += '&cultivos=' + encodeURIComponent(this.sel.join(','));
        if (this.escenario && this.escenario !== 'actual') q += '&escenario=' + encodeURIComponent(this.escenario);
        return fetch(this.raiz + '?' + q, { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (x) {
            if (tk !== self._tk) return;
            if (!x.ok || !x.j || !x.j.ok || !x.j.calendario) throw new Error('api');
            self.d = x.j; self.error = false;
            if (!self.sel.length) { self.sel = Object.keys(x.j.calendario.cultivos); }
            self.det = null;
            if (!self.plan.slug) { self.plan.slug = self.sel[0] || ''; }
          })
          .catch(function () { if (tk === self._tk) { self.error = true; } })
          .then(function () { if (tk === self._tk) { self.cargando = false; } });
      },
      cargarParcelas: function () {
        var self = this;
        fetch(this.raiz + '?route=api/parcelas&lang=' + this.lang).then(function (r) { return r.json(); })
          .then(function (j) {
            if (j && j.ok && Array.isArray(j.parcelas)) {
              self.parcelas = j.parcelas.map(function (p) { return { id: p.id, nombre: p.nombre_corto || p.nombre }; });
            }
          }).catch(function () { /* el selector se queda con la parcela actual */ });
      },
      parcelasLista: function () {
        if (this.parcelas.length) return this.parcelas;
        return [{ id: this.id, nombre: (this.d && this.d.parcela && this.d.parcela.nombre) || ('#' + this.id) }];
      },
      urlEstado: function () {
        try {
          var u = new URL(location.href); u.searchParams.set('id', this.id);
          if (this.sel.length) { u.searchParams.set('cultivos', this.sel.join(',')); } else { u.searchParams.delete('cultivos'); }
          history.replaceState(null, '', u.toString());
        } catch (e) { /* sin history */ }
      },
      cambiaParcela: function () { this.sel = []; this.plan.slug = ''; this.cargando = !this.d; this.urlEstado(); this.cargar(); },
      alternar: function (slug) {
        var i = this.sel.indexOf(slug);
        if (i >= 0) { if (this.sel.length <= 1) return; this.sel.splice(i, 1); }
        else if (this.sel.length < this.max) { this.sel.push(slug); }
        else { return; }
        this.cambioCultivos();
      },
      cambioCultivos: function () {
        var self = this; clearTimeout(this._deb);
        this._deb = setTimeout(function () { if (self.sel.length) { self.plan.slug = self.sel.indexOf(self.plan.slug) >= 0 ? self.plan.slug : self.sel[0]; self.urlEstado(); self.cargar(); } }, 350);
      }
    });
  };
})();
