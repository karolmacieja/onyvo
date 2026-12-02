// ORYVO scanner: PIN pad, camera QR scanning (BarcodeDetector), redemption calculator, sale form toggles.
(function () {
  // PIN pad
  const pinForm = document.getElementById('pinForm');
  if (pinForm) {
    let pin = '';
    const dots = document.getElementById('pinDots');
    const input = document.getElementById('pinValue');
    const render = () => { dots.textContent = '•'.repeat(pin.length); input.value = pin; };
    pinForm.querySelectorAll('button[data-d]').forEach(b => b.addEventListener('click', () => {
      const d = b.dataset.d;
      if (d === 'clear') pin = pin.slice(0, -1); else if (pin.length < 6) pin += d;
      render();
      if (pin.length === 6) pinForm.submit();
    }));
    document.addEventListener('keydown', e => {
      if (/^\d$/.test(e.key) && pin.length < 6) { pin += e.key; render(); }
      if (e.key === 'Backspace') { pin = pin.slice(0, -1); render(); }
      if (e.key === 'Enter' && pin.length >= 4) pinForm.submit();
    });
  }

  // Camera scanning
  const camBtn = document.getElementById('camBtn');
  const video = document.getElementById('qrVideo');
  const scanForm = document.getElementById('scanForm');
  if (camBtn && video && scanForm) {
    const code = scanForm.querySelector('[name=code]');
    const start = async () => {
      if (!('BarcodeDetector' in window)) { document.getElementById('qrHint').textContent = 'Ta przeglądarka nie obsługuje skanowania aparatem — wpisz kod ręcznie lub użyj czytnika.'; return; }
      const detector = new BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13', 'code_39'] });
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      video.srcObject = stream; video.hidden = false; await video.play();
      const tick = async () => {
        try {
          const found = await detector.detect(video);
          if (found.length) { code.value = found[0].rawValue; stream.getTracks().forEach(t => t.stop()); scanForm.submit(); return; }
        } catch (e) {}
        requestAnimationFrame(tick);
      };
      tick();
    };
    camBtn.addEventListener('click', () => start().catch(() => alert('Brak dostępu do aparatu.')));
    if (code) code.focus();
  }

  // Redemption calculator (fiscal hint)
  const rf = document.getElementById('redeemForm');
  if (rf) {
    const toGr = v => { const s = (v || '').replace(/\s|zł/g, '').replace(',', '.'); return s === '' || isNaN(+s) ? null : Math.round(+s * 100); };
    const fmt = g => (g / 100).toFixed(2).replace('.', ',') + ' zł';
    const bal = +rf.dataset.balance, mode = rf.dataset.mode, single = rf.dataset.single === '1';
    const bill = rf.querySelector('[name=bill_total]'), amount = rf.querySelector('[name=amount]'), out = document.getElementById('calc');
    const calc = () => {
      const b = toGr(bill.value);
      if (amount && b !== null && !amount.dataset.touched) amount.value = (Math.min(b, bal) / 100).toFixed(2).replace('.', ',');
      const a = single ? bal : toGr(amount && amount.value);
      if (b === null || a === null) { out.hidden = true; return; }
      const sur = Math.max(0, b - a);
      const fiscal = mode === 'MPV' ? b : sur;
      out.hidden = false;
      out.innerHTML = 'Z vouchera: <strong>' + fmt(Math.min(a, bal)) + '</strong><br>Dopłata gościa: <strong>' + fmt(sur) + '</strong><br>Do zafiskalizowania na kasie: <strong>' + fmt(fiscal) + '</strong>' + (a > bal ? '<br><span style="color:#C8384B">Kwota przekracza saldo!</span>' : '');
    };
    bill.addEventListener('input', calc);
    if (amount) amount.addEventListener('input', () => { amount.dataset.touched = 1; calc(); });
  }

  // Sale form: open amount + SPV receipt field + banner switch
  const sf = document.getElementById('sellForm');
  if (sf) {
    const sel = sf.querySelector('[name=template_id]');
    const sync = () => {
      const o = sel.selectedOptions[0];
      document.getElementById('amountField').hidden = o.dataset.open !== '1';
      document.getElementById('receiptField').hidden = o.dataset.mode !== 'SPV';
      document.querySelectorAll('#saleBanners [data-mode]').forEach(el => el.hidden = o.dataset.mode !== 'MPV');
      document.querySelectorAll('#saleBanners [data-template]').forEach(el => el.hidden = el.dataset.template !== sel.value);
    };
    sel.addEventListener('change', sync); sync();
  }

  // Prevent double submits (idempotency keys protect the server too)
  document.querySelectorAll('form').forEach(f => f.addEventListener('submit', () => {
    f.querySelectorAll('button:not([type=button])').forEach(b => setTimeout(() => b.disabled = true, 0));
  }));
})();
