// OVYLY scanner: PIN pad, camera QR scanning (BarcodeDetector), redemption calculator, sale form toggles.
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

  // Redemption calculators (fiscal hint). Same rules as FiscalHints::settle on the server.
  const toGr = v => { const s = (v || '').replace(/\s|zł/g, '').replace(',', '.'); return s === '' || isNaN(+s) ? null : Math.round(+s * 100); };
  const fmt = g => (g / 100).toFixed(2).replace('.', ',') + ' zł';
  const settle = (parts, bill) => {
    let total = 0, promo = 0, notFiscal = 0, single = false;
    parts.forEach(p => { total += p.amount; if (p.mode === 'PROMO') promo += p.amount; else if (p.single) single = true; if (p.mode !== 'MPV') notFiscal += p.amount; });
    const service = single ? Math.max(0, (total - promo) - Math.max(0, bill - promo)) : 0;
    return { total, surcharge: Math.max(0, bill - total), service, fiscal: Math.max(0, bill + service - notFiscal) };
  };
  const render = (out, r, extra) => {
    out.hidden = false;
    out.innerHTML = 'Z voucherów: <strong>' + fmt(r.total) + '</strong><br>Dopłata gościa: <strong>' + fmt(r.surcharge) + '</strong>'
      + (r.service ? '<br><span style="color:#B45309"><strong>Dobij do rachunku serwis: ' + fmt(r.service) + '</strong></span>' : '')
      + '<br>Do zafiskalizowania na kasie: <strong>' + fmt(r.fiscal) + '</strong>' + (extra || '');
  };

  const rf = document.getElementById('redeemForm');
  if (rf) {
    const bal = +rf.dataset.balance, mode = rf.dataset.mode, single = rf.dataset.single === '1';
    const bill = rf.querySelector('[name=bill_total]'), amount = rf.querySelector('[name=amount]'), out = document.getElementById('calc');
    const calc = () => {
      const b = toGr(bill.value);
      if (amount && b !== null && !amount.dataset.touched) amount.value = (Math.min(b, bal) / 100).toFixed(2).replace('.', ',');
      const a = single ? bal : toGr(amount && amount.value);
      if (b === null || a === null) { out.hidden = true; return; }
      const warn = a > bal ? '<br><span style="color:#C8384B">Kwota przekracza saldo!</span>' : (!single && a > b ? '<br><span style="color:#C8384B">Kwota z vouchera wyższa niż rachunek — reszta zostaje na voucherze.</span>' : '');
      render(out, settle([{ amount: Math.min(a, bal), mode, single }], b), warn);
    };
    bill.addEventListener('input', calc);
    if (amount) amount.addEventListener('input', () => { amount.dataset.touched = 1; calc(); });
  }

  const bf = document.getElementById('billForm');
  if (bf) {
    const items = JSON.parse(bf.dataset.items || '[]'), bill = bf.querySelector('[name=bill_total]'), out = document.getElementById('calc');
    bill.addEventListener('input', () => {
      const b = toGr(bill.value);
      if (b === null) { out.hidden = true; return; }
      let rest = b, extra = '';
      const parts = [];
      items.forEach((it, i) => {
        if (rest <= 0) { extra = '<br><span style="color:#C8384B">Rachunek pokryty już wcześniejszymi voucherami — usuń voucher nr ' + (i + 1) + '.</span>'; return; }
        const a = it.single ? it.balance : Math.min(it.balance, rest);
        rest -= a; parts.push({ amount: a, mode: it.mode, single: it.single });
      });
      render(out, settle(parts, b), extra);
    });
  }

  // Employee card: staff meal + discount preview (same rules as EmployeeBenefits::split)
  const ef = document.getElementById('employeeForm');
  if (ef && ef.dataset.rules && ef.dataset.rules !== 'null') {
    const r = JSON.parse(ef.dataset.rules), bill = ef.querySelector('[name=bill_total]'), out = document.getElementById('calc');
    bill.addEventListener('input', () => {
      const b = toGr(bill.value);
      if (b === null) { out.hidden = true; return; }
      const meal = r.duty && r.allowance > 0 && r.meals_left > 0 ? Math.min(b, r.allowance) : 0;
      const pct = r.duty ? r.on : r.off;
      let disc = Math.round((b - meal) * pct / 100);
      if (r.left !== null) disc = Math.min(disc, r.left);
      out.hidden = false;
      out.innerHTML = (meal ? 'Posiłek pracowniczy: <strong>' + fmt(meal) + '</strong><br>' : '')
        + (disc ? 'Rabat pracowniczy ' + pct + '%: <strong>' + fmt(disc) + '</strong><br>' : '')
        + 'Pracownik płaci: <strong>' + fmt(b - meal - disc) + '</strong>';
    });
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
