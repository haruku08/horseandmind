/* CRM: read the build configuration from the JSON block (no inline script, so the page can run
   under a strict Content-Security-Policy). Loaded first; the other scripts read window.HM_CONFIG. */
(function () {
  var el = document.getElementById('hm-config');
  try { window.HM_CONFIG = JSON.parse(el ? el.textContent : '{}'); } catch (e) { window.HM_CONFIG = {}; }
})();
