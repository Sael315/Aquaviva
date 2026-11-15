/* AquaViva — vista Prototipos (?route=prototipos). Alpine + Chart.js + mqtt.js (versiones fijas en la vista).
   - Lecturas GUARDADAS: api/prototipos.
   - EN VIVO: MQTT por WebSocket, sin guardar. Temas EXACTOS: aquaviva/Humedad, aquaviva/Temperatura, aquaviva/Distancia.
   Todo texto de la API se pinta con x-text; los SVG son cadenas fijas. */
(function () {
  'use strict';
  var BROKER = 'wss://broker.hivemq.com:8884/mqtt';
  var TEMAS = { 'aquaviva/Humedad': 'humedad', 'aquaviva/Temperatura': 'temperatura', 'aquaviva/Distancia': 'distancia' };
  // Rangos físicos generales de los sensores (DHT y HC-SR04), no son umbrales agronómicos.
  var RANGO = { humedad: [0, 100], temperatura: [-20, 60], distancia: [2, 400] };
  var UNIDAD = { humedad: '%', temperatura: '°C', distancia: 'cm' };
  var ICO = {
    on: '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>',
    off: '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 3l18 18M8.500 8.500A6 6 0 0 0 6 12M5 12a7 7 0 0 1 3-5.700M12 17h.01"/></svg>',
    ina: '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 5v14M15 5v14"/></svg>'
  };

  window.protoVista = function (cfg) {
    var client = null, graficos = {}, fallos = 0;
    return {
      cfg: cfg, UNIDAD: UNIDAD, RANGO: RANGO,
      cargando: true, error: false, datos: null, prototipos: [], notas: [], avisoPublico: '',
      mq: { estado: 'conectando', ultimo: '' },
      vivo: { humedad: { valor: null, hora: '', fuera: false }, temperatura: { valor: null, hora: '', fuera: false }, distancia: { valor: null, hora: '', fuera: false } },

      init: function () {
        var self = this;
        this.cargar(); this.conectar();
        window.addEventListener('av:calibrado', function () { self.cargar(); });
      },

      cargar: function () {
        var self = this;
        this.cargando = true; this.error = false;
        fetch(cfg.api, { headers: { Accept: 'application/json' } }).then(function (r) {
          if (!r.ok) { throw new Error('http'); }
          return r.json();
        }).then(function (d) {
          if (!d || !d.ok) { throw new Error('datos'); }
          self.datos = d; self.prototipos = d.prototipos || []; self.notas = d.notas || [];
          self.avisoPublico = d.mqtt && d.mqtt.aviso_publico ? d.mqtt.aviso_publico : '';
          self.cargando = false;
          self.$nextTick(function () { self.graficar(); });
        }).catch(function () { self.cargando = false; self.error = true; });
      },

      /* ---------- estado y formato ---------- */
      estadoDe: function (p) { return !p.activo ? 'ina' : (p.en_linea ? 'on' : 'off'); },
      textoEstado: function (p) { return t('proto.est_' + this.estadoDe(p)); },
      claseEstado: function (p) { return 'p-' + this.estadoDe(p); },
      iconoEstado: function (p) { return ICO[this.estadoDe(p)]; },
      fecha: function (iso) {
        if (!iso) { return t('proto.sin_conexion_reg'); }
        var d = new Date(iso);
        return isNaN(d) ? t('proto.sin_conexion_reg') : d.toLocaleString(window.AV_LANG === 'en' ? 'en-US' : 'es-DO', { dateStyle: 'medium', timeStyle: 'short' });
      },
      fichaUrl: function (id) { return cfg.ficha + (cfg.ficha.indexOf('?') >= 0 ? '&' : '?') + 'id=' + encodeURIComponent(id); },
      ultima: function (p) { var l = this.lecturas(p); return l.length ? l[l.length - 1] : null; },
      lecturas: function (p) { return (this.datos && this.datos.lecturas && this.datos.lecturas[p.codigo]) || []; },

      /* ---------- gráfico de lecturas guardadas ---------- */
      graficar: function () {
        var self = this;
        if (!window.Chart) { return; }
        Object.keys(graficos).forEach(function (k) { graficos[k].destroy(); delete graficos[k]; });
        this.prototipos.forEach(function (p) {
          var ls = self.lecturas(p).slice().reverse();
          var el = document.getElementById('graf-' + p.codigo);
          if (!ls.length || !el) { return; }
          var ds = [{ label: t('proto.distancia') + ' (cm)', data: ls.map(function (l) { return l.distancia_cm; }), borderColor: '#024B75', backgroundColor: '#024B75', borderWidth: 2, pointRadius: 3, tension: 0.2 }];
          // El nivel de agua solo se grafica si la ubicación está verificada (altura de montaje y umbral aún sin medir)
          if (p.ubicacion_verificada) {
            ds.push({ label: t('proto.nivel') + ' (cm)', data: ls.map(function (l) { return l.nivel_agua_cm; }), borderColor: '#4F5936', backgroundColor: '#4F5936', borderDash: [6, 4], borderWidth: 2, pointRadius: 3, tension: 0.2 });
          }
          graficos[p.codigo] = new Chart(el, {
            type: 'line',
            data: { labels: ls.map(function (l) { return self.fecha(l.ts); }), datasets: ds },
            options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: true, labels: { color: '#113348' } } },
              scales: { x: { ticks: { color: '#113348', maxTicksLimit: 4 } }, y: { ticks: { color: '#113348' }, title: { display: true, text: 'cm', color: '#113348' } } } }
          });
        });
      },

      /* ---------- MQTT en vivo (no guarda nada) ---------- */
      conectar: function () {
        var self = this;
        if (client) { try { client.end(true); } catch (e) { /* ya cerrado */ } client = null; }
        fallos = 0;
        this.mq.estado = 'conectando';
        if (!window.mqtt) { this.mq.estado = 'error'; return; }
        try {
          client = window.mqtt.connect(BROKER, { reconnectPeriod: 5000, connectTimeout: 10000, clientId: 'aquaviva_web_' + Math.random().toString(16).slice(2, 10) });
        } catch (e) { this.mq.estado = 'error'; return; }
        client.on('connect', function () {
          fallos = 0; self.mq.estado = 'conectado';
          client.subscribe(Object.keys(TEMAS), function (err) { if (err) { self.mq.estado = 'error'; } });
        });
        client.on('reconnect', function () { if (self.mq.estado !== 'error') { self.mq.estado = 'reconectando'; } });
        client.on('close', function () {
          fallos += 1;
          if (fallos >= 3) { self.mq.estado = 'error'; try { client.end(true); } catch (e) { /* ya cerrado */ } }
          else if (self.mq.estado === 'conectado') { self.mq.estado = 'reconectando'; }
        });
        client.on('error', function () { if (fallos >= 2) { self.mq.estado = 'error'; } });
        client.on('message', function (topic, msg) {
          var k = TEMAS[topic];
          if (!k) { return; }
          var txt = msg.toString().trim(), n = parseFloat(txt);
          var hora = new Date().toLocaleTimeString(window.AV_LANG === 'en' ? 'en-US' : 'es-DO');
          var fuera = !isFinite(n) || n < RANGO[k][0] || n > RANGO[k][1];
          self.vivo[k] = { valor: isFinite(n) ? n : txt.slice(0, 12), hora: hora, fuera: fuera };
          self.mq.ultimo = topic + ' = ' + txt.slice(0, 24) + ' (' + hora + ')';
        });
      }
    };
  };
})();
