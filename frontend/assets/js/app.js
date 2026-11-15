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
