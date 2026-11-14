/* AquaViva — JS mínimo. El menú móvil y el selector de idioma viven en Alpine (header.php).
   Alpine está disponible como `Alpine`; t('clave') viene de i18n_js() (window.t). */
document.addEventListener('alpine:init', function () {
  // Preferencia de idioma: se guarda también en localStorage por si la cookie se bloquea.
  try { if (window.AV_LANG) { localStorage.setItem('av_lang', window.AV_LANG); } } catch (e) { /* sin almacenamiento */ }
  if (window.Alpine) {
    Alpine.store('idioma', { actual: window.AV_LANG || 'es', t: function (k, v) { return window.t(k, v); } });
  }
});
