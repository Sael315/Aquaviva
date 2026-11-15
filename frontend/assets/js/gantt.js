/* AquaViva — Gantt de siembra de 52 semanas (compartido por la ficha y la vista calendario).
   Uso: Alpine.data / x-data de la vista con  Object.assign({}, AvGantt.mixin(), { ... })
   La vista debe aportar:  d (respuesta de la API), lang, calDatos() → objeto «calendario» de la API
   (cultivos, meses_con_agua, fuentes, limites, hoy) y, si muestra la lluvia típica, clima() → climatologia.
   El marcado HTML está en frontend/partials/gantt.php (usa estas funciones). */
(function () {
  function tt(k, v) { return window.t(k, v); }
  var DIA = 86400000;

  window.AvGantt = {
    mixin: function () {
      return {
        det: null, plan: { fecha: '', slug: '' },

        /* ---- formato ---- */
        fmtF: function (s, corto) {
          if (!s) return '—';
          try { return new Intl.DateTimeFormat(this.lang, corto ? { day: 'numeric', month: 'short', timeZone: 'UTC' } : { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.parse(s))); }
          catch (e) { return s; }
        },
        nivelTxt: function (n) { return tt('p2.nivel_' + n); },

        /* ---- datos del calendario ---- */
        cal: function () { var c = this.calDatos(); return (c && c.cultivos) || null; },
        calLista: function () {
          var c = this.cal(); if (!c) return [];
          return Object.keys(c).map(function (k) { var o = c[k]; o.slug = k; return o; });
        },
        semanas: function () { var l = this.calLista(); return l.length ? l[0].filas : []; },
        colHoy: function () {
          var s = this.semanas(), c = this.calDatos(), h = c && c.hoy, r = -1;
          if (!h) return -1;
          for (var i = 0; i < s.length; i++) { if (Date.parse(s[i].semana_siembra) <= Date.parse(h)) r = i; }
          return r;
        },
        cabMeses: function () {
          var s = this.semanas(), o = [], prev = -1, self = this;
          s.forEach(function (w, i) {
            var d = new Date(Date.parse(w.semana_siembra)), m = d.getUTCMonth();
            if (m !== prev) { o.push({ i: i, mes: m + 1, et: new Intl.DateTimeFormat(self.lang, { month: 'short', timeZone: 'UTC' }).format(d) }); prev = m; }
          });
          return o;
        },

        /* ---- agua detectada por el radar, por mes ---- */
        aguaMes: function (w) {
          var m = new Date(Date.parse(w.semana_siembra)).getUTCMonth() + 1, a = ((this.calDatos() || {}).meses_con_agua || []);
          for (var i = 0; i < a.length; i++) { if (a[i].mes === m) return a[i]; }
          return null;
        },
        /* sin entrada = el radar no pasó ese mes («sin pasadas»), distinto de «sin agua» (frecuencia 0) */
        claseAgua: function (w) {
          var a = this.aguaMes(w);
          if (!a || !a.pasadas) return 'agua-sin';
          return !(a.frecuencia > 0) ? 'agua-0' : (a.frecuencia >= 0.5 ? 'agua-alta' : 'agua-media');
        },
        tituloAgua: function (w) {
          var a = this.aguaMes(w);
          return (!a || !a.pasadas) ? tt('p2.radar_gap') : (a.pasadas_con_agua + '/' + a.pasadas);
        },

        /* ---- temporada ciclónica: 1 jun – 30 nov ---- */
        ciclonica: function (w) {
          var d = new Date(Date.parse(w.semana_siembra)), m = d.getUTCMonth() + 1;
          return m >= 6 && m <= 11;
        },

        /* ---- celdas ---- */
        esMejor: function (c, w) { return !!(c.mejor_fecha && c.mejor_fecha.semana_siembra === w.semana_siembra); },
        celda: function (c, w) { return c.nombre + ', ' + this.fmtF(w.semana_siembra) + ': ' + this.nivelTxt(w.nivel) + ' (' + w.puntaje + '/100)'; },
        elegir: function (c, w) { this.det = { c: c, w: w }; },

        /* ---- comparar con mi plan (en el cliente) ---- */
        cmpPlan: function () {
          var p = this.plan, c = this.cal();
          if (!p.fecha || !c) return null;
          var slug = p.slug || Object.keys(c)[0], cult = c[slug]; if (!cult) return null;
          var t = Date.parse(p.fecha), f = cult.filas, best = -1, dist = Infinity;
          f.forEach(function (w, i) { var d = Math.abs(Date.parse(w.semana_siembra) + 3.5 * DIA - t); if (d < dist) { dist = d; best = i; } });
          if (best < 0 || dist > 8 * DIA) return { fuera: true, c: cult };
          var mejor = null;
          for (var j = Math.max(0, best - 4); j <= Math.min(f.length - 1, best + 4); j++) { if (!mejor || f[j].puntaje > mejor.puntaje) mejor = f[j]; }
          return { c: cult, w: f[best], mejor: mejor, igual: !!mejor && mejor.semana_siembra === f[best].semana_siembra };
        },

        /* ---- lluvia típica semanal (SVG alineado con las 52 columnas) ---- */
        climaSemanas: function () {
          var cl = this.clima ? this.clima() : null, s = this.semanas();
          if (!cl || !cl.semanas || !s.length) return [];
          var mapa = {}; cl.semanas.forEach(function (x) { mapa[x.semana_siembra] = x; });
          return s.map(function (w) { return mapa[w.semana_siembra] || null; });
        },
        climaMax: function () {
          var m = 0; this.climaSemanas().forEach(function (x) { if (x && x.lluvia_p90 > m) m = x.lluvia_p90; });
          return Math.max(10, Math.ceil(m / 10) * 10);
        },
        climaBarras: function () {
          var H = 60, max = this.climaMax();
          return this.climaSemanas().map(function (x, i) {
            if (!x) return null;
            var h = Math.max(0, x.lluvia_p50 / max * H);
            return { x: i + 0.12, w: 0.76, y: H - h, h: h, t: x.semana_siembra + ': p50 ' + x.lluvia_p50 + ' mm · p90 ' + x.lluvia_p90 + ' mm' };
          }).filter(Boolean);
        },
        climaSvg: function () {
          var r = this.climaBarras().map(function (b) {
            return '<rect x="' + b.x + '" y="' + b.y.toFixed(2) + '" width="' + b.w + '" height="' + b.h.toFixed(2) + '" fill="#024B75"><title>' + b.t + '</title></rect>';
          }).join('');
          return r + '<polyline points="' + this.climaLinea() + '" fill="none" stroke="#6B4C37" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>';
        },
        climaLinea: function () {
          var H = 60, max = this.climaMax();
          return this.climaSemanas().map(function (x, i) { return x ? (i + 0.5) + ',' + (H - x.lluvia_p90 / max * H).toFixed(2) : null; }).filter(Boolean).join(' ');
        }
      };
    }
  };
})();
