/* AquaViva — JS común. El menú móvil vive en Alpine (header.php); t('clave') viene de i18n_js() (window.t).
   Aquí: selector de escenario (?escenario=, evento 'av:escenario') y recorrido guiado «¿Cómo leer esto?». */
(function () {
  var ESCENARIOS = ['actual', 'lluvias', 'crecida'];

  /** Escenario actual según la URL (las vistas lo leen al cargar). */
  window.avEscenario = function () {
    try {
      var v = new URLSearchParams(location.search).get('escenario');
      return ESCENARIOS.indexOf(v) >= 0 ? v : 'actual';
    } catch (e) { return 'actual'; }
  };


  /* ---- Transparencia del sensor (ficha, panel y prototipos): textos, íconos y gráfica de 24 h ---- */
  var SEN_ICO = {
    usado: '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/>',
    calibracion_pendiente: '<path d="M4 17 17 4l3 3L7 20H4z"/><path d="M8 13l1.5 1.5M11 10l1.5 1.5M14 7l1.5 1.5"/>',
    sin_eco: '<path d="M3 12c2-3 4-3 6 0s4 3 6 0 4-3 6 0"/><path d="M4 4l16 16"/>',
    sin_conexion: '<path d="M2 8.5a15 15 0 0 1 20 0M5 12a10 10 0 0 1 14 0M8.5 15.5a5 5 0 0 1 7 0"/><path d="M12 19h.01"/><path d="M3 3l18 18"/>'
  };
  function senHora(iso) {
    if (!iso) return '—';
    var d = new Date(String(iso).replace(' ', 'T').replace(/\+00$/, '+00:00'));
    if (isNaN(d)) return String(iso);
    return d.toLocaleString(window.AV_LANG === 'en' ? 'en-US' : 'es-DO', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
  }
  var graficas = {};
  window.avSensor = {
    icono: function (e) { return SEN_ICO[e] || SEN_ICO.sin_conexion; },
    titulo: function (s) { return window.t('sen.e.' + s.estado, { c: s.codigo }); },
    detalle: function (s) {
      if (s.estado === 'usado') {
        var n = s.nivel_usado_cm === null || s.nivel_usado_cm === undefined ? '—' : s.nivel_usado_cm;
        return s.aporte_puntos !== undefined
          ? window.t('sen.d.usado', { n: n, p: s.peso_pct, pe: s.peso_efectivo_pct, a: s.aporte_puntos, an: s.aporte_nivel, aa: s.aporte_aire })
          : window.t('sen.d.usado_corto', { n: n, p: s.peso_pct });
      }
      if (s.estado === 'sin_conexion') return window.t(s.en_calculo ? 'sen.d.sin_conexion_calc' : 'sen.d.sin_conexion');
      return window.t('sen.d.' + s.estado);
    },
    ultima: function (s) {
      var u = s.ultima; if (!u) return '';
      var v = u.distancia_cm === null ? window.t('sen.sin_eco_corto') : (u.distancia_cm + ' cm');
      if (u.nivel_agua_cm !== null && u.nivel_agua_cm !== undefined) v += ' · ' + window.t('sen.nivel') + ' ' + u.nivel_agua_cm + ' cm';
      return window.t('sen.ultima', { h: senHora(u.ts), v: v, f: window.t('sen.f.' + u.fuente) });
    },
    hora: senHora,
    calibracion: function (s) {
      var c = s.calibracion || {};
      if (c.modo === 'provisional') return window.t('sen.calib_prov', { a: c.altura_cm, u: c.umbral_cm });
      if (c.modo === 'real') return window.t('sen.calib_real', { a: c.altura_cm, u: c.umbral_cm });
      if (c.modo === 'maqueta') return window.t('sen.calib_maqueta', { a: c.altura_cm, u: c.umbral_cm });
      return '';
    },
    lectura: function (l) {
      return senHora(l.ts) + ' · ' + (l.distancia_cm === null ? window.t('sen.sin_eco_corto') + ' (999)' : l.distancia_cm + ' cm')
        + ' → ' + window.t('sen.nivel') + ' ' + l.nivel_agua_cm + ' cm'
        + (l.temperatura_c !== null ? ' · ' + l.temperatura_c + ' °C' : '') + (l.humedad_rel !== null ? ' · ' + l.humedad_rel + ' %' : '');
    },
    /* Últimas 24 h (bloques de 15 min): nivel de agua si está calibrado; si no, distancia. Bloques con lecturas sin eco marcados. */
    dibujar: function (id, serie, s) {
      var el = document.getElementById(id);
      if (!el || !window.Chart || !serie || !serie.length) return;
      if (graficas[id]) { graficas[id].destroy(); }
      var nivel = serie.some(function (x) { return x.nivel_agua_cm !== null; });
      var etq = serie.map(function (x) { return senHora(x.t); });
      var val = serie.map(function (x) { return nivel ? x.nivel_agua_cm : x.distancia_cm; });
      var eco = serie.map(function (x) { return x.sin_eco > 0 ? 0 : null; });
      graficas[id] = new Chart(el, {
        type: 'line',
        data: { labels: etq, datasets: [
          { label: window.t(nivel ? 'sen.serie_nivel' : 'sen.serie_dist'), data: val, borderColor: '#024B75', backgroundColor: '#024B75', borderWidth: 2, pointRadius: 2, tension: 0.2, spanGaps: false },
          { label: window.t('sen.serie_sin_eco'), data: eco, borderColor: '#7F5D45', backgroundColor: '#7F5D45', showLine: false, pointStyle: 'triangle', pointRadius: 6 }
        ] },
        options: { responsive: true, maintainAspectRatio: false, animation: false,
          plugins: { legend: { labels: { boxWidth: 12, font: { size: 13 } } },
            tooltip: { callbacks: { afterBody: function (c) { var x = serie[c[0].dataIndex]; return x ? window.t('sen.tt_bloque', { n: x.n, e: x.sin_eco }) : ''; } } } },
          scales: { x: { ticks: { maxTicksLimit: 6, font: { size: 12 } } }, y: { beginAtZero: true, title: { display: true, text: 'cm' }, ticks: { font: { size: 12 } } } } }
      });
    }
  };

  document.addEventListener('alpine:init', function () {
    try { if (window.AV_LANG) { localStorage.setItem('av_lang', window.AV_LANG); } } catch (e) { /* sin almacenamiento */ }
    if (window.Alpine) {
      Alpine.store('idioma', { actual: window.AV_LANG || 'es', t: function (k, v) { return window.t(k, v); } });
    }

    /* ---- Selector de escenario ---- */
    Alpine.data('escenarioSel', function () {
      return {
        esc: window.avEscenario(),
        poner: function (v) {
          if (ESCENARIOS.indexOf(v) < 0 || v === this.esc) return;
          this.esc = v;
          try {
            var u = new URL(location.href);
            if (v === 'actual') { u.searchParams.delete('escenario'); } else { u.searchParams.set('escenario', v); }
            history.replaceState(null, '', u.toString());
          } catch (e) { /* sin history */ }
          window.dispatchEvent(new CustomEvent('av:escenario', { detail: { escenario: v } }));
        },
        init: function () {
          var self = this;
          this.$watch('esc', function (v) { document.body.classList.toggle('esc-sim', v !== 'actual'); });
          document.body.classList.toggle('esc-sim', this.esc !== 'actual');
        }
      };
    });

    /* ---- Recorrido guiado ---- */
    Alpine.data('recorrido', function (pasos) {
      return {
        pasos: pasos || [], i: 0, on: false, previo: null, _alto: null,
        abrir: function () {
          this.previo = document.activeElement; this.i = 0; this.on = true;
          var self = this;
          this.$nextTick(function () { self.mostrar(); });
        },
        cerrar: function () {
          this.quitar(); this.on = false;
          if (this.previo && this.previo.focus) { this.previo.focus(); }
        },
        quitar: function () { if (this._alto) { this._alto.classList.remove('rec-resalta'); this._alto = null; } },
        mostrar: function () {
          this.quitar();
          var p = this.pasos[this.i]; if (!p) return;
          var el = null;
          /* El primer elemento VISIBLE que cumpla el selector (p. ej. en móvil los controles del mapa están plegados) */
          try { el = Array.prototype.find.call(document.querySelectorAll(p.s), function (x) { return x.getClientRects().length > 0; }) || null; } catch (e) { el = null; }
          if (el) {
            el.classList.add('rec-resalta'); this._alto = el;
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            el.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' });
          }
          var b = this.$refs.sig; if (b) { b.focus({ preventScroll: true }); }
        },
        sig: function () { if (this.i < this.pasos.length - 1) { this.i++; this.mostrar(); } else { this.cerrar(); } },
        ant: function () { if (this.i > 0) { this.i--; this.mostrar(); } },
        teclas: function (e) {
          if (!this.on) return;
          if (e.key === 'Escape') { e.preventDefault(); this.cerrar(); return; }
          if (e.key === 'ArrowRight') { e.preventDefault(); this.sig(); return; }
          if (e.key === 'ArrowLeft') { e.preventDefault(); this.ant(); return; }
          if (e.key === 'Tab') { // el foco se queda dentro del cuadro
            var caja = this.$refs.caja; if (!caja) return;
            var f = caja.querySelectorAll('button:not([disabled])'); if (!f.length) return;
            var a = f[0], z = f[f.length - 1];
            if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
            else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
          }
        }
      };
    });
  });
})();
