<?php
/** Chat flotante con Gota (asistente de IA). Se incluye desde footer.php; llama a POST api/gota. */
declare(strict_types=1);
$gEn = av_lang() === 'en';
$gTx = $gEn
    ? ['abrir' => 'Open chat with Gota', 'cerrar' => 'Close', 'tit' => 'Gota', 'sub' => 'AquaViva assistant', 'ph' => 'Ask Gota…', 'env' => 'Send',
       'hola' => 'Hi, I am Gota. Ask me about the sensor, rain or your plots.', 'pen' => 'Gota is thinking…', 'err' => 'Gota is not available right now.',
       'ia' => 'Gota is an AI assistant that works with Google Gemini.',
       'ej' => ['Latest humidity reading from the sensor?', 'What do you recommend for plot 1?', 'How much did it rain this week in Mao?']]
    : ['abrir' => 'Abrir chat con Gota', 'cerrar' => 'Cerrar', 'tit' => 'Gota', 'sub' => 'Asistente de AquaViva', 'ph' => 'Pregúntale a Gota…', 'env' => 'Enviar',
       'hola' => 'Hola, soy Gota. Pregúntame por el sensor, la lluvia o tus parcelas.', 'pen' => 'Gota está pensando…', 'err' => 'Gota no está disponible ahora.',
       'ia' => 'Gota es un asistente de IA que funciona con Google Gemini.',
       'ej' => ['¿Último dato de humedad del sensor?', '¿Qué me recomiendas en la parcela 1?', '¿Cuánto llovió esta semana en Mao?']];
$gSvg = '<svg viewBox="0 0 100 112" width="100%" height="100%" aria-hidden="true" focusable="false">'
    . '<defs><linearGradient id="gotaG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4CB8E6"/><stop offset="1" stop-color="#1C6FB8"/></linearGradient></defs>'
    . '<path d="M50 4 C50 4 14 44 14 70 a36 36 0 0 0 72 0 C86 44 50 4 50 4 Z" fill="url(#gotaG)"/>'
    . '<ellipse cx="50" cy="72" rx="46" ry="12" fill="none" stroke="#56C5DE" stroke-width="3" transform="rotate(-12 50 72)" opacity=".95"/>'
    . '<rect x="27" y="52" width="46" height="34" rx="14" fill="#0A1736"/>'
    . '<circle cx="39" cy="67" r="4.2" fill="#8FF3FF"/><circle cx="61" cy="67" r="4.2" fill="#8FF3FF"/>'
    . '<path d="M41 76 Q50 83 59 76" fill="none" stroke="#8FF3FF" stroke-width="3" stroke-linecap="round"/></svg>';
?>
<style>
  #gota-fab{position:fixed;right:14px;bottom:14px;z-index:9990;width:56px;height:64px;border:0;background:none;padding:0;cursor:pointer;animation:gotaFlota 3.2s ease-in-out infinite;filter:drop-shadow(0 4px 8px rgba(10,23,54,.35))}
  #gota-fab:focus-visible{outline:3px solid #8FF3FF;outline-offset:3px;border-radius:12px}
  @keyframes gotaFlota{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
  @media (prefers-reduced-motion:reduce){#gota-fab{animation:none}}
  #gota-panel{position:fixed;z-index:9991;right:0;bottom:0;left:0;max-height:78vh;height:78vh;display:none;flex-direction:column;background:#fff;color:#0A1736;border-radius:18px 18px 0 0;box-shadow:0 -8px 30px rgba(10,23,54,.35);font-size:15px}
  #gota-panel.abierto{display:flex}
  @media (min-width:640px){#gota-panel{left:auto;right:16px;bottom:16px;width:380px;height:560px;max-height:calc(100vh - 32px);border-radius:18px}}
  #gota-panel header{display:flex;align-items:center;gap:10px;padding:10px 14px;background:#0A1736;color:#fff;border-radius:18px 18px 0 0}
  #gota-panel header .av{width:34px;height:38px;flex:none}
  #gota-panel header b{display:block;font-size:16px}#gota-panel header small{opacity:.8;font-size:12px}
  #gota-panel header button{margin-left:auto;min-width:40px;min-height:40px;background:none;border:0;color:#fff;font-size:24px;cursor:pointer}
  #gota-log{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px;background:#F3F8FC}
  #gota-log .m{max-width:88%;padding:8px 12px;border-radius:14px;line-height:1.4;white-space:pre-wrap;word-wrap:break-word}
  #gota-log .g{background:#fff;border:1px solid #cfe3f1;align-self:flex-start}
  #gota-log .u{background:#1C6FB8;color:#fff;align-self:flex-end}
  #gota-ej{display:flex;flex-direction:column;gap:6px;align-items:flex-start}
  #gota-ej button{text-align:left;min-height:40px;padding:8px 12px;border:1px solid #1C6FB8;color:#1C6FB8;background:#fff;border-radius:14px;cursor:pointer;font-size:14px}
  #gota-ia{padding:6px 12px;font-size:12px;color:#44546b;background:#fff;border-top:1px solid #dbe7f0}
  #gota-form{display:flex;gap:8px;padding:8px 12px 12px;background:#fff}
  #gota-form input{flex:1;min-height:44px;padding:0 12px;border:1px solid #9db8cc;border-radius:12px;font-size:16px;color:#0A1736}
  #gota-form button{min-height:44px;padding:0 16px;border:0;border-radius:12px;background:#1C6FB8;color:#fff;font-weight:600;cursor:pointer}
</style>
<button id="gota-fab" type="button" aria-label="<?= e($gTx['abrir']) ?>" aria-expanded="false" aria-controls="gota-panel"><?= $gSvg ?></button>
<section id="gota-panel" role="dialog" aria-label="<?= e($gTx['tit']) ?>">
  <header><span class="av"><?= $gSvg ?></span><span><b><?= e($gTx['tit']) ?></b><small><?= e($gTx['sub']) ?></small></span>
    <button type="button" id="gota-x" aria-label="<?= e($gTx['cerrar']) ?>">×</button></header>
  <div id="gota-log" aria-live="polite">
    <div class="m g"><?= e($gTx['hola']) ?></div>
    <div id="gota-ej"><?php foreach ($gTx['ej'] as $q): ?><button type="button"><?= e($q) ?></button><?php endforeach; ?></div>
  </div>
  <div id="gota-ia"><?= e($gTx['ia']) ?></div>
  <form id="gota-form"><input id="gota-in" maxlength="400" autocomplete="off" placeholder="<?= e($gTx['ph']) ?>" aria-label="<?= e($gTx['ph']) ?>"><button type="submit"><?= e($gTx['env']) ?></button></form>
</section>
<script>
(function () {
  if (/\/mapa\/?$/.test(location.pathname) && innerWidth < 640) { document.getElementById('gota-fab').style.bottom = '112px'; }
  var fab = document.getElementById('gota-fab'), pan = document.getElementById('gota-panel'), log = document.getElementById('gota-log'),
      inp = document.getElementById('gota-in'), TX = <?= json_encode(['pen' => $gTx['pen'], 'err' => $gTx['err']], JSON_UNESCAPED_UNICODE) ?>,
      LANG = <?= json_encode($gEn ? 'en' : 'es') ?>, ocupado = false, dev;
  try { dev = localStorage.getItem('av_gota_dev'); if (!dev) { dev = 'd' + Math.random().toString(36).slice(2, 12); localStorage.setItem('av_gota_dev', dev); } } catch (e) { dev = 'anon'; }
  function abrir(v) { pan.classList.toggle('abierto', v); fab.style.display = v ? 'none' : ''; fab.setAttribute('aria-expanded', v); if (v) { inp.focus(); } else { fab.focus(); } }
  fab.onclick = function () { abrir(true); };
  document.getElementById('gota-x').onclick = function () { abrir(false); };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pan.classList.contains('abierto')) { abrir(false); } });
  function burbuja(t, c) { var d = document.createElement('div'); d.className = 'm ' + c; d.textContent = t; log.appendChild(d); log.scrollTop = log.scrollHeight; return d; }
  function enviar(q) {
    q = (q || '').trim(); if (!q || ocupado) { return; }
    var ej = document.getElementById('gota-ej'); if (ej) { ej.remove(); }
    burbuja(q, 'u'); inp.value = ''; ocupado = true;
    var p = burbuja(TX.pen, 'g');
    var pid = (new URLSearchParams(location.search).get('id') || '').match(/^\d+$/);
    var ctl = new AbortController(), to = setTimeout(function () { ctl.abort(); }, 55000);
    fetch(<?= json_encode(url('api/gota'), JSON_UNESCAPED_SLASHES) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json' }, signal: ctl.signal,
      body: JSON.stringify({ mensaje: q, lang: LANG, dispositivo: dev, parcela_id: pid ? +pid[0] : null }) })
      .then(function (r) { return r.json(); }).then(function (j) { p.textContent = (j && j.respuesta) || (j && j.error) || TX.err; })
      .catch(function () { p.textContent = TX.err; })
      .finally(function () { clearTimeout(to); ocupado = false; log.scrollTop = log.scrollHeight; });
  }
  document.getElementById('gota-form').onsubmit = function (e) { e.preventDefault(); enviar(inp.value); };
  document.querySelectorAll('#gota-ej button').forEach(function (b) { b.onclick = function () { enviar(b.textContent); }; });
})();
</script>
