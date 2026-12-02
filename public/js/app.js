// OVYLY App Individual (PWA): service worker, install hint, dynamic 60 s QR, Web Push, shop helpers.
(function () {
  const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

  const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const hint = document.getElementById('installHint');
  if (hint && !standalone) hint.hidden = false;

  // Dynamic token QR (rewards): refresh every 30 s, countdown bar for 60 s validity.
  const dyn = document.getElementById('dynamicQr');
  if (dyn) {
    const box = document.getElementById('dynQr'), bar = document.getElementById('dynBar');
    let exp = 0, ttl = 60;
    const load = async () => {
      const r = await fetch('/token?target=' + encodeURIComponent(dyn.dataset.target), { headers: { Accept: 'application/json' } });
      if (!r.ok) { box.textContent = 'Nie można wygenerować kodu.'; return; }
      const d = await r.json(); box.innerHTML = d.qr; exp = d.expires_at; ttl = d.ttl;
    };
    load(); setInterval(load, 30000);
    setInterval(() => { const left = Math.max(0, exp - Date.now() / 1000); bar.style.width = (left / ttl * 100) + '%'; }, 500);
  }

  // Web Push
  const pushBtn = document.getElementById('pushBtn');
  if (pushBtn && window.OVYLY.vapid && 'PushManager' in window && Notification.permission !== 'granted') {
    pushBtn.hidden = false;
    pushBtn.addEventListener('click', async () => {
      const reg = await navigator.serviceWorker.ready;
      const key = Uint8Array.from(atob(window.OVYLY.vapid.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
      const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
      await fetch('/push', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(sub) });
      pushBtn.hidden = true;
    });
  }

  // Shop: open amount field and live design preview with the dedication
  const shop = document.getElementById('shopForm');
  if (shop) {
    const amountBox = document.getElementById('shopAmount'), list = document.getElementById('amountOptions');
    const design = document.getElementById('designSelect'), preview = document.getElementById('designPreview');
    const current = () => shop.querySelector('[name=template_id]:checked');
    const syncAmount = () => {
      const t = current(); if (!t) return;
      amountBox.hidden = t.dataset.open !== '1';
      list.innerHTML = JSON.parse(t.dataset.options || '[]').map(a => '<option value="' + a + '">').join('');
    };
    let timer;
    const refresh = () => {
      if (!design || !preview) return;
      clearTimeout(timer);
      timer = setTimeout(async () => {
        const amt = shop.querySelector('[name=amount]').value;
        const label = current() && current().dataset.open === '1' ? (amt ? amt + ' zł' : 'Twoja kwota') : (current() ? current().closest('label').querySelector('strong').textContent : '');
        const q = new URLSearchParams({ amount: label, dedication: shop.querySelector('[name=dedication]').value, recipient: shop.querySelector('[name=recipient_name]').value });
        const r = await fetch('/sklep/wzor/' + design.value + '?' + q); if (r.ok) preview.innerHTML = await r.text();
        const w = preview.firstElementChild ? preview.firstElementChild.getBoundingClientRect().width : 0;
        const max = preview.parentElement.clientWidth - 20; preview.style.zoom = w > max ? String(max / (w / (parseFloat(preview.style.zoom) || 1))) : '1';
      }, 300);
    };
    shop.addEventListener('change', () => { syncAmount(); refresh(); });
    shop.addEventListener('input', refresh);
    syncAmount(); refresh();
  }
})();
