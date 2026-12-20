(function () {
  function setStatus(el, msg) { if (el) el.textContent = msg; }

  async function run(url, limit, statusEl, button) {
    if (button) button.disabled = true;
    let total = 0;
    let lastQueue = -1;
    for (let i = 0; i < 40; i++) {
      let text = '';
      try {
        const r = await fetch(url + '&max=' + limit, { credentials: 'same-origin' });
        text = await r.text();
      } catch (e) {
        setStatus(statusEl, 'Netzwerkfehler');
        break;
      }
      const m = text.match(/worker: done processed=(\d+) queue=(\d+)/);
      if (!m) {
        const lines = text.trim().split('\n');
        setStatus(statusEl, lines[lines.length - 1] || 'keine Antwort');
        break;
      }
      const p = parseInt(m[1], 10), q = parseInt(m[2], 10);
      total += p;
      lastQueue = q;
      setStatus(statusEl, 'aufgelöst: ' + total + ' · Warteschlange: ' + q);
      if (p === 0 || q === 0) break;
    }
    if (button) button.disabled = false;
    return { total: total, queue: lastQueue };
  }

  document.addEventListener('DOMContentLoaded', function () {
    const statusEl = document.getElementById('worker-status');
    if (!statusEl) return;
    const url = statusEl.dataset.workerUrl;
    const btn = document.querySelector('[data-worker-run]');
    const autoBox = document.querySelector('[data-worker-auto]');
    if (btn) btn.addEventListener('click', function () { run(url, 100, statusEl, btn); });
    if (autoBox) {
      run(url, 100, statusEl, btn).then(function (res) {
        if (res.total > 0) {
          const u = new URL(location.href);
          u.searchParams.delete('autowork');
          u.searchParams.delete('imported');
          setTimeout(function () { location.replace(u.toString()); }, 900);
        }
      });
    }
  });
})();
