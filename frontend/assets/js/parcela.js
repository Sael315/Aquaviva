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
    return Object.assign({}, window.AvGantt.mixin(), {
      id: cfg.id, lang: cfg.lang, raiz: cfg.raiz, region: cfg.region, prueba: cfg.prueba || '', pruebaFalta: false,
      cargando: true, error: false, calculando: false, d: null, ia: null, iaCargando: false, iaError: false, _tkIa: 0,
      pron: null, errPron: false, nasa: null, errNasa: false,
      f: { cultivo_actual: '', ciclos: '', prioridad: '', riego: '', prioridades: [] },
      escenario: (window.avEscenario ? window.avEscenario() : 'actual'), baseF: null, ser: null, errSer: false, det: null, plan: { fecha: '', slug: '' },
      _tk: 0, _deb: null,
      cultivos: ['arroz', 'platano', 'guineo', 'habichuela', 'caupi', 'gandul', 'maiz', 'yuca', 'batata', 'mucuna', 'barbecho'],
      prios: ['estructura_suelo', 'materia_organica', 'nitrogeno', 'agua', 'erosion', 'forraje', 'ingreso', 'mercado'],

      init: function () {
        var self = this;
        window.addEventListener('av:escenario', function (e) {
          self.escenario = (e.detail && e.detail.escenario) || 'actual';
          clearTimeout(self._deb); self.cargar();
        });
        // Lista de cultivos del «¿Y si…?»: los de base + los agregados por el equipo (api/reglas)
        fetch(this.api('api/reglas')).then(function (r) { return r.json(); }).then(function (j) {
          if (j && j.cultivos) { self.cultivos = Object.keys(j.cultivos); }
        }).catch(function () { /* se queda la lista de base */ });
        this.cargar().then(function () {
          if (self.prueba && self.d && self.d.parcela && self.d.parcela.region_slug) { self.region = self.d.parcela.region_slug; }
          self.cargarExtra();
        });
        // Parcela con sensor: se actualiza sola cada 30 s (pestaña visible, sin «¿Y si…?»), para que un cambio
        // del nivel de agua se vea en el índice en menos de 2 minutos (cron cada minuto + ≤ 20 s del puente).
        setInterval(function () {
          if (document.hidden || !self.d || !self.d.sensor || self.d.simulacion || self.calculando) return;
          self.cargar();
        }, 30000);
      },
      /* Análisis redactado por Gemini (api/ia). Solo con datos guardados: en «¿Y si…?» no se pide. */
      cargarIa: function () {
        var self = this, tk = ++this._tkIa;
        if (this.prueba || (this.d && this.d.simulacion)) { this.ia = null; this.iaCargando = false; this.iaError = false; return; }
        this.iaCargando = true; this.iaError = false;
        fetch(this.api('api/ia', 'id=' + encodeURIComponent(this.id) + (this.escenario && this.escenario !== 'actual' ? '&escenario=' + encodeURIComponent(this.escenario) : '')), { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { if (tk !== self._tkIa) return; if (!j || !j.ok) throw new Error('ia'); self.ia = j; })
          .catch(function () { if (tk === self._tkIa) { self.iaError = true; self.ia = null; } })
          .then(function () { if (tk === self._tkIa) self.iaCargando = false; });
      },
      esIa: function () { return !!(this.ia && this.ia.fuente === 'ia'); },
      planIa: function () { return this.esIa() && !(this.d && this.d.simulacion) && !!(this.ia.analisis && this.ia.analisis.plan_preparacion); },
      /* Plan de preparación: el personalizado por la IA si existe; si no, la plantilla del motor */
      planCol: function (col) {
        if (this.planIa()) {
          var l = this.ia.analisis.plan_preparacion[col] || [];
          if (l.length) return l.map(function (s) { return { accion: s }; });
        }
        return (this.d && this.d.plan_preparacion && this.d.plan_preparacion[col]) || [];
      },
      api: function (ruta, extra) {
        var q = 'route=' + ruta + '&lang=' + this.lang + (extra ? '&' + extra : '');
        return this.raiz + '?' + q;
      },
      /* Valores actuales de la parcela (la API los devuelve en parcela.*): precargan el formulario. */
      desdeParcela: function (p) {
        return {
          cultivo_actual: p.cultivo_actual || '',
          ciclos: (p.ciclos_mismo_cultivo === null || p.ciclos_mismo_cultivo === undefined) ? '' : String(p.ciclos_mismo_cultivo),
          prioridad: p.prioridad || '',
          riego: (p.tiene_riego === true || p.tiene_riego === 1) ? '1' : (p.tiene_riego === false || p.tiene_riego === 0 ? '0' : ''),
          prioridades: (p.prioridades || []).slice()
        };
      },
      qSim: function () {
        var p = [], f = this.f, b = this.baseF || { cultivo_actual: '', ciclos: '', prioridad: '', riego: '', prioridades: [] };
        if (f.cultivo_actual && f.cultivo_actual !== b.cultivo_actual) p.push('cultivo_actual=' + encodeURIComponent(f.cultivo_actual));
        if (f.ciclos !== '' && f.ciclos !== null && String(f.ciclos) !== b.ciclos) p.push('ciclos=' + encodeURIComponent(f.ciclos));
        if (f.prioridad && f.prioridad !== b.prioridad) p.push('prioridad=' + encodeURIComponent(f.prioridad));
        if (f.riego !== '' && f.riego !== b.riego) p.push('riego=' + f.riego);
        if (f.prioridades.slice().sort().join(',') !== b.prioridades.slice().sort().join(',')) p.push('prioridades=' + encodeURIComponent(f.prioridades.join(',')));
        return p.join('&');
      },
      hayCambios: function () { return this.qSim() !== ''; },
      prioActiva: function (p) { return this.f.prioridades.indexOf(p) >= 0; },
      togglePrio: function (p) {
        var a = this.f.prioridades.slice(), i = a.indexOf(p);
        if (i >= 0) a.splice(i, 1); else a.push(p);
        this.f.prioridades = a; this.cambio();
      },
      /* Avisos repetidos unidos en una sola línea (sin duplicados). */
      avisosLista: function () {
        var r = (this.d && this.d.recomendacion) || {}, o = [];
        (r.avisos || []).concat(r.aviso ? [r.aviso] : []).forEach(function (x) { if (x && o.indexOf(x) < 0) o.push(x); });
        return o;
      },
      /* Dato NASA clave para el resumen: persistencia del agua en el radar DSWx-S1; si falta, lluvia IMERG */
      datoNasa: function () {
        var ind = (this.d && this.d.estado_hidrico && this.d.estado_hidrico.indicadores) || [];
        var r = ind.filter(function (i) { return i.clave === 'dswx_persistencia' && i.valor; })[0];
        var l = ind.filter(function (i) { return i.clave === 'lluvia' && i.valor && /IMERG/.test(i.fuente || ''); })[0];
        var x = r || l; if (!x) return null;
        var arroz = r && this.d.estado_hidrico.regla_arroz_aplicada ? t('parcela.dato_radar_arroz') : '';
        return { texto: r ? t('parcela.dato_radar', { v: r.valor }) + arroz : t('parcela.dato_lluvia', { v: l.valor }),
          fuente: x.fuente, fecha: x.fecha || '', enlace: x.enlace || '#' };
      },
      avisoUnico: function () {
        var r = (this.d && this.d.recomendacion) || {}, o = [];
        (r.avisos || []).concat(r.aviso ? [r.aviso] : []).forEach(function (x) { if (x && o.indexOf(x) < 0) o.push(x); });
        return o.join(' · ');
      },
      /* Parcela de prueba: se calcula con datos reales al abrirla (api/probar), sin guardar nada */
      cargarPrueba: function () {
        var self = this, lp = window.avGestion ? window.avGestion.locales.una(this.prueba) : null;
        if (!lp) { this.pruebaFalta = true; this.error = true; this.cargando = false; return Promise.resolve(); }
        return window.avGestion.enviar('api/probar', lp.cuerpo).then(function (r) {
          if (!r.ok) { self.error = true; return; }
          self.d = r.j; self.error = false;
        }).then(function () {
          self.cargando = false; self.calculando = false;
          self.$nextTick(function () { self.dibujarBarras(); self.dibujarRadar(); });
        });
      },
      cargar: function () {
        var self = this, tk = ++this._tk;
        if (this.prueba) return this.cargarPrueba();
        if (this.d) this.calculando = true;
        return fetch(this.api('api/recomendacion', 'id=' + encodeURIComponent(this.id) + (this.qSim() ? '&' + this.qSim() : '') + (this.escenario && this.escenario !== 'actual' ? '&escenario=' + encodeURIComponent(this.escenario) : '')), { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (x) {
            if (tk !== self._tk) return;
            if (!x.ok || !x.j || !x.j.ok) throw new Error('api');
            self.d = x.j; self.error = false;
            self.cargarIa();
            if (x.j.sensor && window.avSensor) {
              self.$nextTick(function () { avSensor.dibujar('sen-graf-ficha', x.j.sensor.serie_24h, x.j.sensor); });
            }
            if (!x.j.simulacion && x.j.parcela && !self.baseF) {
              self.baseF = self.desdeParcela(x.j.parcela);
              self.f = self.desdeParcela(x.j.parcela);
            }
          })
          .catch(function () { if (tk === self._tk) { self.error = true; } })
          .then(function () {
            if (tk !== self._tk) return;
            self.cargando = false; self.calculando = false;
            self.$nextTick(function () { self.dibujarBarras(); self.dibujarRadar(); });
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
        if (this.prueba) { this.errSer = true; return; }
        fetch(this.api('api/series', 'id=' + encodeURIComponent(this.id))).then(function (r) { return r.json(); })
          .then(function (j) { if (!j || !j.ok || !j.dswx) throw 0; self.ser = j; self.$nextTick(function () { self.dibujarRadar(); self.dibujarNdvi(); self.dibujarImerg(); }); })
          .catch(function () { self.errSer = true; });
      },
      cambio: function () {
        var self = this; clearTimeout(this._deb);
        this._deb = setTimeout(function () { self.cargar(); }, 300);
      },
      limpiar: function () {
        this.f = this.baseF ? JSON.parse(JSON.stringify(this.baseF)) : { cultivo_actual: '', ciclos: '', prioridad: '', riego: '', prioridades: [] };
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
      esSim: function () { return !!((this.d && this.d.escenario && this.d.escenario.simulado) || (this.escenario && this.escenario !== 'actual')); },
      urlWhatsapp: function () {
        if (!this.d) return '#';
        var r = this.d.recomendacion || {};
        var txt = tt('wa.texto', {
          parcela: this.d.parcela.nombre, cultivo: r.nombre_sugerido || tt('parcela.sin_info'),
          ventana: (r.ventana && r.ventana.texto) || '', url: this.urlFicha()
        });
        if (this.esSim()) txt = tt('p2.wa_sim') + String.fromCharCode(10) + txt;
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
      /* ---- fechas ---- */
      fmtF: function (s, corto) {
        if (!s) return '—';
        try { return new Intl.DateTimeFormat(this.lang, corto ? { day: 'numeric', month: 'short', timeZone: 'UTC' } : { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.parse(s))); }
        catch (e) { return s; }
      },
      fmtMes: function (ms) {
        try { return new Intl.DateTimeFormat(this.lang, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(ms)); } catch (e) { return ''; }
      },

      /* ---- radar DSWx-S1 ---- */
      cicloArroz: function () {
        // Banda del ciclo de arroz declarado: fecha_siembra + ciclo_dias (solo si el cultivo actual es arroz).
        var p = this.d && this.d.parcela, cal = this.d && this.d.calendario;
        if (!p || p.cultivo_actual !== 'arroz' || !p.fecha_siembra) return null;
        var dias = cal && cal.cultivos && cal.cultivos.arroz && cal.cultivos.arroz.ciclo_dias;
        if (!dias) return null;
        var ini = Date.parse(p.fecha_siembra);
        return { ini: ini, fin: ini + dias * 86400000, dias: dias };
      },
      resumenRadar: function () {
        var S = (this.ser && this.ser.dswx && this.ser.dswx.serie) || [];
        if (!S.length) return null;
        var con = S.filter(function (x) { return x.pct_agua > 10; }).length, b = this.cicloArroz();
        var ult = S[S.length - 1], dentro = 0, dentroCon = 0;
        if (b) { S.forEach(function (x) { var m = Date.parse(x.fecha); if (m >= b.ini && m <= b.fin) { dentro++; if (x.pct_agua > 10) dentroCon++; } }); }
        return { n: S.length, con: con, ult: ult, dentro: dentro, dentroCon: dentroCon, banda: !!b, desde: S[0].fecha };
      },
      gapsRadar: function () {
        // Huecos de más de 30 días sin pasadas del radar: se rotulan «sin pasadas», no «sin agua».
        var S = (this.ser && this.ser.dswx && this.ser.dswx.serie) || [], o = [];
        for (var i = 1; i < S.length; i++) {
          var a = Date.parse(S[i - 1].fecha), b = Date.parse(S[i].fecha);
          if (b - a > 30 * 86400000) o.push({ ini: a + 3 * 86400000, fin: b - 3 * 86400000 });
        }
        return o;
      },
      dibujarRadar: function () {
        var cv = document.getElementById('graf-radar');
        this.destruir('radar');
        if (!cv || !window.Chart || !this.ser || !this.ser.dswx || !this.ser.dswx.serie.length) return;
        this.base_();
        var self = this, S = this.ser.dswx.serie, banda = this.cicloArroz(), gaps = this.gapsRadar(), demo = !!(this.d && this.d.parcela && this.d.parcela.es_demo);
        var pts = S.map(function (x) { return { x: Date.parse(x.fecha), y: x.pct_agua }; });
        var min = pts[0].x - 6 * 86400000, max = pts[pts.length - 1].x + 6 * 86400000;
        var grueso = window.innerWidth < 640 ? 5 : 9;
        charts.radar = new Chart(cv, {
          type: 'bar',
          data: { datasets: [{ label: tt('p2.radar_pasada'), data: pts,
            backgroundColor: pts.map(function (p) { return p.y > 10 ? '#024B75' : '#8FB8D1'; }),
            borderColor: '#113348', borderWidth: pts.map(function (p) { return p.y > 10 ? 0 : 1; }),
            barThickness: grueso, borderRadius: 3, borderSkipped: false }] },
          options: {
            responsive: true, maintainAspectRatio: false, layout: { padding: { top: 6 } },
            scales: {
              x: { type: 'linear', min: min, max: max, grid: { display: false },
                afterBuildTicks: function (sc) {
                  var t = [], d = new Date(min); d = Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 1);
                  var paso = window.innerWidth < 640 ? 3 : 2, k = 0;
                  while (d < max) { if (k % paso === 0) t.push({ value: d }); k++; var dd = new Date(d); d = Date.UTC(dd.getUTCFullYear(), dd.getUTCMonth() + 1, 1); }
                  sc.ticks = t;
                },
                ticks: { maxRotation: 0, callback: function (v) { return self.fmtMes(v); } } },
              y: { min: 0, max: 100, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: tt('p2.radar_eje') } }
            },
            plugins: { legend: { display: false },
              tooltip: { callbacks: {
                title: function (c) { return self.fmtF(S[c[0].dataIndex].fecha); },
                label: function (c) { return c.parsed.y + ' %' + (c.parsed.y > 10 ? ' · ' + tt('p2.radar_agua') : ' · ' + tt('p2.radar_sin')); },
                afterLabel: function (c) { return tt('p2.radar_validos', { n: S[c.dataIndex].pixeles_validos }); } } } }
          },
          plugins: [{
            id: 'bandaCiclo', beforeDatasetsDraw: function (ch) {
              if (!banda) return;
              var a = ch.chartArea, x = ch.scales.x, ctx = ch.ctx;
              var x0 = x.getPixelForValue(Math.max(banda.ini, x.min)), x1 = x.getPixelForValue(Math.min(banda.fin, x.max));
              if (banda.ini > x.max || banda.fin < x.min || x1 <= x0) return;
              ctx.save();
              ctx.fillStyle = 'rgba(101,112,70,.14)'; ctx.fillRect(x0, a.top, x1 - x0, a.bottom - a.top);
              ctx.strokeStyle = 'rgba(79,89,54,.35)'; ctx.lineWidth = 1;
              ctx.beginPath(); ctx.rect(x0, a.top, x1 - x0, a.bottom - a.top); ctx.clip();
              for (var i = -(a.bottom - a.top); i < x1 - x0; i += 9) { ctx.beginPath(); ctx.moveTo(x0 + i, a.bottom); ctx.lineTo(x0 + i + (a.bottom - a.top), a.top); ctx.stroke(); }
              ctx.restore();
              ctx.save(); ctx.fillStyle = '#4F5936'; ctx.font = '600 12px Inter, sans-serif'; ctx.textBaseline = 'top';
              ctx.beginPath(); ctx.rect(x0, a.top, x1 - x0, 40); ctx.clip();
              ctx.fillText(tt('p2.radar_lamina'), x0 + 8, a.top + 6);
              if (demo) {
                ctx.font = 'italic 11px Inter, sans-serif'; ctx.fillStyle = '#113348';
                var pal = tt('p2.radar_siembra').split(' '), lin = '', y = a.top + 24, ancho = x1 - x0 - 16;
                if (ancho > 90) { pal.forEach(function (w) { var t2 = lin ? lin + ' ' + w : w; if (ctx.measureText(t2).width > ancho && lin) { ctx.fillText(lin, x0 + 8, y); y += 14; lin = w; } else { lin = t2; } }); ctx.fillText(lin, x0 + 8, y); }
              }
              ctx.restore();
            } }, {
            id: 'sinPasadas', beforeDatasetsDraw: function (ch) {
              var a = ch.chartArea, x = ch.scales.x, ctx = ch.ctx;
              gaps.forEach(function (g) {
                var x0 = x.getPixelForValue(Math.max(g.ini, x.min)), x1 = x.getPixelForValue(Math.min(g.fin, x.max));
                if (x1 <= x0) return;
                ctx.save(); ctx.beginPath(); ctx.rect(x0, a.top, x1 - x0, a.bottom - a.top); ctx.clip();
                ctx.strokeStyle = 'rgba(17,51,72,.22)'; ctx.lineWidth = 1;
                for (var i = -(a.bottom - a.top); i < x1 - x0; i += 7) { ctx.beginPath(); ctx.moveTo(x0 + i, a.top); ctx.lineTo(x0 + i + (a.bottom - a.top), a.bottom); ctx.stroke(); }
                ctx.restore();
                ctx.save(); ctx.fillStyle = '#113348'; ctx.font = '600 12px Inter, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
                var cx = (x0 + x1) / 2, cy = a.top + (a.bottom - a.top) * 0.55;
                if (x1 - x0 > 150) { ctx.fillText(tt('p2.radar_gap'), cx, cy); }
                else { ctx.translate(cx, cy); ctx.rotate(-Math.PI / 2); ctx.fillText(tt('p2.radar_gap'), 0, 0); }
                ctx.restore();
              });
            } }, {
            id: 'umbral10', afterDatasetsDraw: function (ch) {
              var a = ch.chartArea, y = ch.scales.y.getPixelForValue(10), ctx = ch.ctx;
              ctx.save(); ctx.strokeStyle = '#113348'; ctx.lineWidth = 1.5; ctx.setLineDash([6, 4]);
              ctx.beginPath(); ctx.moveTo(a.left, y); ctx.lineTo(a.right, y); ctx.stroke(); ctx.setLineDash([]);
              ctx.fillStyle = '#113348'; ctx.font = '600 11px Inter, sans-serif'; ctx.textAlign = 'right';
              ctx.fillText(tt('p2.radar_umbral'), a.right - 4, y - 5);
              ctx.restore();
            } }]
        });
      },

      /* ---- NDVI (HLS) ---- */
      caidasNdvi: function () {
        var S = (this.ser && this.ser.ndvi && this.ser.ndvi.serie) || [], o = [];
        for (var i = 1; i < S.length; i++) { if (S[i - 1].ndvi - S[i].ndvi >= 0.15) o.push(i); }
        return o;
      },
      dibujarNdvi: function () {
        var cv = document.getElementById('graf-ndvi');
        this.destruir('ndvi');
        if (!cv || !window.Chart || !this.ser || !this.ser.ndvi || !this.ser.ndvi.serie.length) return;
        this.base_();
        var self = this, S = this.ser.ndvi.serie, caidas = this.caidasNdvi(), umbral = this.ser.ndvi.umbral_suelo_desnudo || 0.3;
        charts.ndvi = new Chart(cv, {
          type: 'line',
          data: { labels: S.map(function (x) { return self.fmtMes(Date.parse(x.fecha)); }),
            datasets: [{ label: 'NDVI', data: S.map(function (x) { return x.ndvi; }), borderColor: '#657046', backgroundColor: '#657046', borderWidth: 2.5, tension: 0.2,
              pointStyle: S.map(function (x, i) { return caidas.indexOf(i) >= 0 ? 'triangle' : 'circle'; }),
              pointRadius: S.map(function (x, i) { return caidas.indexOf(i) >= 0 ? 9 : 4; }),
              pointBackgroundColor: S.map(function (x, i) { return caidas.indexOf(i) >= 0 ? '#7F5D45' : '#657046'; }),
              pointBorderColor: '#F6F1E4', pointBorderWidth: 2, pointHoverRadius: 8 }] },
          options: { responsive: true, maintainAspectRatio: false,
            scales: { y: { min: 0, max: 1, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: 'NDVI' } }, x: { grid: { display: false } } },
            plugins: { legend: { display: false }, tooltip: { callbacks: {
              title: function (c) { return self.fmtF(S[c[0].dataIndex].fecha); },
              label: function (c) { return 'NDVI ' + c.parsed.y + (caidas.indexOf(c.dataIndex) >= 0 ? ' · ' + tt('p2.ndvi_caida') : ''); },
              afterLabel: function (c) { return tt('p2.ndvi_despejado', { n: S[c.dataIndex].pct_despejado }); } } } } },
          plugins: [{ id: 'sueloDesnudo', beforeDatasetsDraw: function (ch) {
            var a = ch.chartArea, y = ch.scales.y, ctx = ch.ctx, y1 = y.getPixelForValue(umbral), y0 = y.getPixelForValue(0);
            ctx.save(); ctx.fillStyle = 'rgba(127,93,69,.16)'; ctx.fillRect(a.left, y1, a.right - a.left, y0 - y1);
            ctx.beginPath(); ctx.rect(a.left, y1, a.right - a.left, y0 - y1); ctx.clip(); ctx.strokeStyle = 'rgba(107,76,55,.4)';
            for (var i = -(y0 - y1); i < a.right - a.left; i += 9) { ctx.beginPath(); ctx.moveTo(a.left + i, y0); ctx.lineTo(a.left + i + (y0 - y1), y1); ctx.stroke(); }
            ctx.restore();
            ctx.save(); ctx.fillStyle = '#6B4C37'; ctx.font = '600 12px Inter, sans-serif'; ctx.fillText(tt('p2.ndvi_suelo', { u: umbral }), a.left + 8, y1 + 16); ctx.restore();
          } }]
        });
      },
      imergOk: function () { var l = this.ser && this.ser.lluvia_imerg; return !!(l && l.disponible && l.serie && l.serie.length); },
      dibujarImerg: function () {
        var cv = document.getElementById('graf-imerg');
        this.destruir('imerg');
        if (!cv || !window.Chart || !this.imergOk()) return;
        this.base_();
        var self = this, S = this.ser.lluvia_imerg.serie.slice(-30);
        charts.imerg = new Chart(cv, { type: 'bar',
          data: { labels: S.map(function (x) { return self.fmtF(x.fecha, true); }), datasets: [{ label: tt('p2.imerg_t'), data: S.map(function (x) { return x.mm; }), backgroundColor: '#024B75', borderRadius: 3, borderSkipped: false }] },
          options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: { x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } }, y: { beginAtZero: true, grid: { color: 'rgba(17,51,72,.12)' }, title: { display: true, text: 'mm' } } } } });
      },
      base_: function () {
        Chart.defaults.font.family = 'Inter, system-ui, sans-serif'; Chart.defaults.font.size = 12; Chart.defaults.color = '#113348';
      },

      /* ---- calendario de siembra: ver gantt.js (AvGantt.mixin) ---- */
      calDatos: function () { return (this.d && this.d.calendario) || null; },
      /* ---- restricción y plan de preparación ---- */
      iconoNivel: function (n) {
        return n === 'no_sembrar' ? '<circle cx="12" cy="12" r="9"/><path d="M5.600 5.600l12.800 12.800"/>' : (n === 'restringida' ? '<path d="M8 3h8l5 5v8l-5 5H8l-5-5V8z"/><path d="M12 8v5M12 16h.01"/>' : '<path d="M12 4 2.500 20h19L12 4ZM12 10v4M12 17h.01"/>');
      },
      urlWhatsappPlan: function () {
        var pl = this.d && this.d.plan_preparacion; if (!pl) return '#';
        function lis(a) { return (a || []).slice(0, 3).map(function (x) { return '- ' + (x.accion || x); }).join('\n'); }
        var txt = tt('p2.wa_plan', { parcela: this.d.parcela.nombre, nivel: pl.nivel_texto || pl.nivel_atencion || '', antes: lis(this.planCol('antes')), durante: lis(this.planCol('durante')), despues: lis(this.planCol('despues')), url: this.urlFicha() });
        if (this.esSim()) txt = tt('p2.wa_sim') + String.fromCharCode(10) + txt;
        return 'https://wa.me/?text=' + encodeURIComponent(txt);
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
    });
  };
})();
