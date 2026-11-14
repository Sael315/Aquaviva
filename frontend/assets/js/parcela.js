/* Ficha de parcela (?route=parcela&id=N). Alpine + Chart.js (versión fija en la vista).
   Todo texto que viene de la API se pinta con x-text (nunca como HTML). */
(function () {
  var ICON = {
    optimo: '<path d="M5 13l4 4L19 7"/>',
    seco: '<path d="M12 3v3M5.600 5.600l2.100 2.100M3 12h3M12 21a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z"/>',
    humedo: '<path d="M12 3.500c3 4 5.500 6.600 5.500 9.800a5.500 5.500 0 0 1-11 0C6.500 10.100 9 7.500 12 3.500Z"/>',
    saturado: '<path d="M3 9c3-2 6-2 9 0s6 2 9 0M3 15c3-2 6-2 9 0s6 2 9 0"/>',
    insuficiente: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>'
  };
  var CONF = { alta: '<path d="M6 18v-4M12 18V9M18 18V5"/>', media: '<path d="M6 18v-4M12 18V9" /><path d="M18 18V5" opacity=".3"/>', baja: '<path d="M6 18v-4"/><path d="M12 18V9M18 18V5" opacity=".3"/>' };
  var COLORES = { actual: '#7F5D45', sugerida: '#024B75', agua: '#657046', suelo: '#8FB8D1' };
  var METRICAS = ['agua', 'nitrogeno', 'materia_organica', 'erosion', 'plagas', 'ingreso', 'forraje', 'encaje_hidrico'];
  var charts = {};

  function tt(k, v) { return window.t(k, v); }
  function claveEst(e, i) { return e.tipo === 'alternativa' ? (e.etiqueta === 'suelo' ? 'suelo' : 'agua') : e.tipo; }

  window.parcelaVista = function (cfg) {
    return {
      id: cfg.id, lang: cfg.lang, raiz: cfg.raiz, region: cfg.region,
      cargando: true, error: false, calculando: false, d: null,
      pron: null, errPron: false, nasa: null, errNasa: false,
      f: { cultivo_actual: '', ciclos: '', prioridad: '', riego: '', prioridades: [] },
      _tk: 0, _deb: null,
      cultivos: ['arroz', 'platano', 'guineo', 'habichuela', 'caupi', 'gandul', 'maiz', 'yuca', 'batata', 'mucuna', 'barbecho'],
      prios: ['estructura_suelo', 'materia_organica', 'nitrogeno', 'agua', 'erosion', 'forraje', 'ingreso', 'mercado'],

      init: function () {
        var self = this;
        this.cargar().then(function () { self.cargarExtra(); });
      },
      api: function (ruta, extra) {
        var q = 'route=' + ruta + '&lang=' + this.lang + (extra ? '&' + extra : '');
        return this.raiz + '?' + q;
      },
      qSim: function () {
        var p = [], f = this.f;
        if (f.cultivo_actual) p.push('cultivo_actual=' + encodeURIComponent(f.cultivo_actual));
        if (f.ciclos !== '' && f.ciclos !== null) p.push('ciclos=' + encodeURIComponent(f.ciclos));
        if (f.prioridad) p.push('prioridad=' + encodeURIComponent(f.prioridad));
        if (f.riego !== '') p.push('riego=' + f.riego);
        if (f.prioridades.length) p.push('prioridades=' + encodeURIComponent(f.prioridades.join(',')));
        return p.join('&');
      },
      hayCambios: function () { return this.qSim() !== ''; },
      cargar: function () {
        var self = this, tk = ++this._tk;
        if (this.d) this.calculando = true;
        return fetch(this.api('api/recomendacion', 'id=' + encodeURIComponent(this.id) + (this.qSim() ? '&' + this.qSim() : '')), { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (x) {
            if (tk !== self._tk) return;
            if (!x.ok || !x.j || !x.j.ok) throw new Error('api');
            self.d = x.j; self.error = false;
          })
          .catch(function () { if (tk === self._tk) { self.error = true; } })
          .then(function () {
            if (tk !== self._tk) return;
            self.cargando = false; self.calculando = false;
            self.$nextTick(function () { self.dibujarBarras(); });
          });
      },
      cargarExtra: function () {
        var self = this;
        fetch(this.api('api/pronostico', 'region=' + this.region)).then(function (r) { return r.json(); })
          .then(function (j) { if (!j || !j.ok || !j.dias || !j.dias.length) throw 0; self.pron = j; self.$nextTick(function () { self.dibujarPron(); }); })
          .catch(function () { self.errPron = true; });
        fetch(this.api('api/nasa', 'region=' + this.region)).then(function (r) { return r.json(); })
          .then(function (j) { if (!j || !j.ok || !j.datos) throw 0; self.nasa = j; })
          .catch(function () { self.errNasa = true; });
      },
      cambio: function () {
        var self = this; clearTimeout(this._deb);
        this._deb = setTimeout(function () { self.cargar(); }, 300);
      },
      limpiar: function () {
        this.f = { cultivo_actual: '', ciclos: '', prioridad: '', riego: '', prioridades: [] };
        this.cargar();
      },

      /* ---- presentación ---- */
      t: function (k, v) { return tt(k, v); },
      estado: function () { return (this.d && this.d.estado_hidrico && this.d.estado_hidrico.estado) || 'insuficiente'; },
      iconoEstado: function () { return ICON[this.estado()] || ICON.insuficiente; },
      iconoConf: function () { return CONF[this.d && this.d.recomendacion && this.d.recomendacion.confianza] || CONF.baja; },
      claveEst: claveEst,
      etiquetaEst: function (e) { var k = 'est.' + claveEst(e); var v = tt(k); return v === k ? e.nombre : v; },
      colorEst: function (e) { return COLORES[claveEst(e)] || '#024B75'; },
      nombreInd: function (k) { var s = 'ind.' + k, v = tt(s); return v === s ? k : v; },
      nombreBen: function (k) { return tt('ben.' + k); },
      nombreCultivo: function (k) { var s = 'cultivo.' + k, v = tt(s); return v === s ? k : v; },
      nombrePrio: function (k) { return tt('pr.' + k); },
      tipoDe: function (fuente) {
        var ind = (this.d && this.d.estado_hidrico.indicadores) || [];
        for (var i = 0; i < ind.length; i++) { if (ind[i].fuente === fuente) return ind[i].tipo; }
        return null;
      },
      pct: function (x) { return Math.round((x || 0) * 100); },
      fmt: function (x) { return (x === null || x === undefined) ? '—' : String(x); },
      banderas: function () {
        var e = (this.d && this.d.estado_hidrico) || {}, o = [];
        ['encharcamiento_recurrente', 'zona_baja', 'sensor_supera_umbral', 'lluvia_extrema'].forEach(function (k) { if (e[k]) o.push(k); });
        return o;
      },
      srcPower: function (k) { return this.nasa && this.nasa.datos && this.nasa.datos[k] ? this.nasa.datos[k] : null; },
      urlFicha: function () { return location.origin + location.pathname + '?route=parcela&id=' + encodeURIComponent(this.id); },
      urlWhatsapp: function () {
        if (!this.d) return '#';
        var r = this.d.recomendacion || {};
        var txt = tt('wa.texto', {
          parcela: this.d.parcela.nombre, cultivo: r.nombre_sugerido || tt('parcela.sin_info'),
          ventana: (r.ventana && r.ventana.texto) || '', url: this.urlFicha()
        });
        return 'https://wa.me/?text=' + encodeURIComponent(txt);
      },
      mejor: function () { return ((this.d && this.d.estrategias) || []).filter(function (e) { return e.mejor_encaje; }); },

      /* ---- gráficos ---- */
      destruir: function (k) { if (charts[k]) { charts[k].destroy(); charts[k] = null; } },
      base: function () {
        Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#113348';
      },
      dibujarBarras: function () {
        var cv = document.getElementById('graf-estrategias');
        this.destruir('est');
        if (!cv || !window.Chart || !this.d || !this.d.estrategias || !this.d.estrategias.length) return;
        this.base();
        var self = this;
        charts.est = new Chart(cv, {
          type: 'bar',
          data: {
            labels: METRICAS.map(function (m) { return tt('ben.' + m); }),
            datasets: this.d.estrategias.map(function (e) {
              var c = self.colorEst(e);
              return { label: self.etiquetaEst(e), data: METRICAS.map(function (m) { return e.beneficios[m]; }),
                backgroundColor: c, borderColor: claveEst(e) === 'suelo' ? '#113348' : c, borderWidth: claveEst(e) === 'suelo' ? 1.5 : 0,
                borderRadius: 4, borderSkipped: false, barPercentage: 0.9, categoryPercentage: 0.82 };
            })
          },
          options: {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false,
            scales: {
              x: { min: 0, max: 5, ticks: { stepSize: 1 }, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: tt('parcela.ben_escala') } },
              y: { grid: { display: false } }
            },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, boxHeight: 12, usePointStyle: false } },
              tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + c.parsed.x + '/5'; } } } }
          }
        });
      },
      dibujarPron: function () {
        var a = document.getElementById('graf-pron-mm'), b = document.getElementById('graf-pron-prob');
        this.destruir('mm'); this.destruir('prob');
        if (!a || !b || !window.Chart || !this.pron) return;
        this.base();
        var dias = this.pron.dias;
        var etq = dias.map(function (x) { return x.fecha.slice(5).replace('-', '/'); });
        var cor = dias.map(function (x, i) { return i < 7 ? '#024B75' : '#8FB8D1'; });
        var comun = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
          scales: { x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } } } };
        charts.mm = new Chart(a, { type: 'bar',
          data: { labels: etq, datasets: [{ label: tt('pron.mm'), data: dias.map(function (x) { return x.lluvia_mm; }), backgroundColor: cor, borderRadius: 4, borderSkipped: false, barPercentage: 0.8 }] },
          options: Object.assign({}, comun, { scales: { x: comun.scales.x, y: { beginAtZero: true, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: 'mm' } } } }) });
        charts.prob = new Chart(b, { type: 'line',
          data: { labels: etq, datasets: [{ label: tt('pron.prob'), data: dias.map(function (x) { return x.prob_lluvia_pct; }), borderColor: '#113348', backgroundColor: '#113348', borderWidth: 2, pointRadius: 3, pointHoverRadius: 6, tension: 0.25 }] },
          options: Object.assign({}, comun, { scales: { x: comun.scales.x, y: { min: 0, max: 100, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: '%' } } } }) });
      }
    };
  };
})();
