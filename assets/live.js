(function () {
  var body = document.body;
  var pingUrl = body.getAttribute('data-live-ping');
  var state = body.getAttribute('data-live-state');
  if (!pingUrl || !state) return;

  var POLL_MS = 30000;          // Abfrage alle 30 s
  var RELOAD_MIN_MS = 60000;    // hoechstens ein Reload pro Minute
  var IDLE_MS = 10 * 60 * 1000; // nach 10 min ohne Interaktion pausieren (offener Tab im Hintergrund)
  var lastActivity = Date.now();
  var lastReload = Date.now();
  var pending = false;

  ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) {
    window.addEventListener(ev, function () { lastActivity = Date.now(); }, { passive: true, capture: true });
  });

  function idle() { return Date.now() - lastActivity > IDLE_MS; }
  function typing() {
    var a = document.activeElement;
    return a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName);
  }
  function check() {
    if (document.hidden || typing() || idle() || pending) return;
    pending = true;
    fetch(pingUrl + '?_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : null; })
      .then(function (t) {
        pending = false;
        if (t && t.trim() !== state.trim() && Date.now() - lastReload >= RELOAD_MIN_MS) {
          lastReload = Date.now();
          location.reload();
        }
      })
      .catch(function () { pending = false; });
  }
  setInterval(check, POLL_MS);
})();
