// Ojito para mostrar/ocultar contraseña + evaluador de seguridad
(function () {
  const COMUNES = ['12345678','123456789','1234567890','password','contraseña','contrasena','qwerty123','abcd1234','admin123','admin1234','jerusalen','jerusalen123','11111111','00000000','iloveyou','password1','qwertyuiop','bolivia123'];
  function evaluar(p, usuario) {
    let s = 0;
    const r = { len: p.length >= 8, case: /[a-z]/.test(p) && /[A-Z]/.test(p), num: /\d/.test(p), sym: /[^A-Za-z0-9]/.test(p) };
    if (p.length >= 8) s++; if (p.length >= 12) s++; if (r.case) s++; if (r.num) s++; if (r.sym) s++;
    const lp = p.toLowerCase();
    const debil = COMUNES.includes(lp) || /^(.)\1+$/.test(p) || (usuario && usuario.length >= 4 && lp.includes(usuario.toLowerCase())) || /(0123|1234|2345|3456|4567|5678|6789|abcd|qwer|asdf)/i.test(p);
    if (debil) s = Math.min(s, 2);
    if (p.length < 8) s = Math.min(s, 1);
    return { s, r, debil };
  }
  const NIV = [['Débil', 'danger', 25], ['Débil', 'danger', 25], ['Débil', 'danger', 33], ['Media', 'warning', 60], ['Fuerte', 'success', 82], ['Muy fuerte', 'success', 100]];
  document.querySelectorAll('.pw-group').forEach(g => {
    const inp = g.querySelector('input'), btn = g.querySelector('.pw-eye'), ico = btn.querySelector('i');
    btn.addEventListener('click', () => { const show = inp.type === 'password'; inp.type = show ? 'text' : 'password'; ico.className = show ? 'bi bi-eye-slash' : 'bi bi-eye'; });
    if (!inp.dataset.pwMeter) return;
    const box = g.parentElement.querySelector('.pw-meter'), bar = box.querySelector('.pw-bar'), lab = box.querySelector('.pw-label'), ver = box.querySelector('.pw-verdict');
    const form = inp.form;
    const update = () => {
      const p = inp.value, u = form && form.querySelector('[name=usuario]') ? form.querySelector('[name=usuario]').value : '';
      if (!p) { bar.style.width = '0%'; lab.textContent = 'Escriba una contraseña'; lab.className = 'pw-label fw-semibold text-muted'; ver.textContent = ''; box.querySelectorAll('li').forEach(l => l.classList.remove('ok')); return; }
      const e = evaluar(p, u), n = NIV[e.s];
      bar.className = 'progress-bar pw-bar bg-' + n[1]; bar.style.width = n[2] + '%';
      lab.textContent = 'Seguridad: ' + n[0]; lab.className = 'pw-label fw-semibold text-' + n[1];
      ver.innerHTML = e.s >= 3 ? '<span class="text-success fw-semibold"><i class="bi bi-shield-check"></i> Contraseña confiable</span>' : '<span class="text-danger fw-semibold"><i class="bi bi-shield-exclamation"></i> No es confiable</span>';
      box.querySelectorAll('li').forEach(l => l.classList.toggle('ok', !!e.r[l.dataset.r]));
      inp.setCustomValidity(e.s >= 3 ? '' : 'La contraseña no es lo bastante segura.');
    };
    inp.addEventListener('input', update);
    if (form && form.querySelector('[name=usuario]')) form.querySelector('[name=usuario]').addEventListener('input', update);
  });
  // Generador de contraseña segura
  document.querySelectorAll('[data-gen-pw]').forEach(b => b.addEventListener('click', () => {
    const t = document.querySelector(b.dataset.genPw); if (!t) return;
    const A = 'ABCDEFGHJKLMNPQRSTUVWXYZ', a = 'abcdefghijkmnopqrstuvwxyz', n = '23456789', s = '!@#$%&*?';
    const pick = x => x[crypto.getRandomValues(new Uint32Array(1))[0] % x.length];
    let p = pick(A) + pick(a) + pick(n) + pick(s); const all = A + a + n + s;
    while (p.length < 14) p += pick(all);
    p = p.split('').sort(() => crypto.getRandomValues(new Uint32Array(1))[0] % 2 - .5).join('');
    t.value = p; t.type = 'text'; t.dispatchEvent(new Event('input'));
    const ic = t.parentElement.querySelector('.pw-eye i'); if (ic) ic.className = 'bi bi-eye-slash';
  }));
  document.querySelectorAll('[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
  // "No soy un robot" propio
  document.querySelectorAll('.cap-box').forEach(box => {
    const inp = box.querySelector('.cap-input'), msg = box.querySelector('.cap-msg'), btn = box.closest('form').querySelector('.cap-submit');
    const t0 = Date.now();
    inp.addEventListener('change', () => {
      if (!inp.checked || box.classList.contains('ok')) return;
      msg.textContent = ''; box.classList.add('loading');
      setTimeout(() => {
        fetch(box.dataset.url, { method: 'POST', credentials: 'same-origin' }).then(r => r.json()).then(j => {
          box.classList.remove('loading');
          if (j.ok) { box.classList.add('ok'); if (btn) btn.disabled = false; }
          else { inp.checked = false; msg.textContent = 'No se pudo verificar. Inténtelo de nuevo.'; }
        }).catch(() => { box.classList.remove('loading'); inp.checked = false; msg.textContent = 'Sin conexión con el servidor.'; });
      }, Math.max(0, 2300 - (Date.now() - t0)));
    });
  });
  // Mostrar/ocultar el bloque de entrega
  const ce = document.getElementById('ce'), be = document.getElementById('bloque-entrega');
  if (ce && be) ce.addEventListener('change', () => { be.style.display = ce.checked ? '' : 'none'; });
})();
// Google reCAPTCHA: habilita el botón al verificar
function capOk(){ document.querySelectorAll('.cap-submit').forEach(b => b.disabled = false); }
function capExp(){ document.querySelectorAll('.cap-submit').forEach(b => b.disabled = true); }
// Al volver con "atrás" tras cerrar sesión, no mostrar usuario/contraseña
window.addEventListener('pageshow', () => {
  document.querySelectorAll('form[autocomplete="off"] input[name="usuario"], form[autocomplete="off"] input[type="password"]').forEach(i => i.value = '');
});
