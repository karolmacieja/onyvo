// Live preview of the voucher design editor: re-renders the design server-side (same template as the PDF).
(function () {
  const form = document.getElementById('designForm');
  const target = document.getElementById('preview');
  if (!form || !target) return;
  const token = document.querySelector('meta[name="csrf-token"]').content;
  let timer = null;
  const refresh = () => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
      const data = new FormData(form);
      data.delete('background'); data.delete('logo');
      const res = await fetch(form.dataset.preview, { method: 'POST', headers: { 'X-CSRF-TOKEN': token }, body: data });
      if (res.ok) target.innerHTML = await res.text();
    }, 250);
  };
  form.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
})();
