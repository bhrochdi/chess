'use strict';

function notifyClub(message) {
  $('clubNotice').hidden = false;
  $('clubNoticeText').textContent = message;
}
$('clubNoticeClose').addEventListener('click', () => { $('clubNotice').hidden = true; });

// La navigation au clavier reste dans le dialogue ; la fermeture rend le focus à son déclencheur.
for (const overlay of document.querySelectorAll('.overlay')) {
  let trigger;
  const controls = () => Array.from(overlay.querySelectorAll('button:not(:disabled),input:not(:disabled),a[href]'))
    .filter(el => el.getClientRects().length);
  new MutationObserver(() => {
    if (overlay.classList.contains('show')) {
      trigger = document.activeElement;
      if (!overlay.contains(trigger)) controls()[0]?.focus();
    } else if (!document.querySelector('.overlay.show') && trigger?.isConnected &&
        (overlay.contains(document.activeElement) || document.activeElement === document.body)) {
      trigger.focus({ preventScroll: true });
    }
  }).observe(overlay, { attributes: true, attributeFilter: ['class'] });
  overlay.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      const close = overlay.querySelector('#authClose,#confirmNo,#endClose');
      if (close) { event.preventDefault(); close.click(); }
    }
    if (event.key !== 'Tab') return;
    const buttons = controls();
    const edge = event.shiftKey ? buttons[0] : buttons.at(-1);
    if (document.activeElement === edge) {
      event.preventDefault();
      (event.shiftKey ? buttons.at(-1) : buttons[0])?.focus();
    }
  });
}

/* ===================== Modales communes ===================== */
function askPromotion(color) {
  return new Promise(resolve => {
    const box = $('promoChoices');
    box.innerHTML = '';
    const NAMES = { Q:'Dame', R:'Tour', B:'Fou', N:'Cavalier' };
    for (const t of ['Q','R','B','N']) {
      const b = document.createElement('button');
      b.append(pieceSymbol(color, t));
      b.setAttribute('aria-label', NAMES[t]);
      b.addEventListener('click', () => {
        $('promoOverlay').classList.remove('show');
        resolve(t);
      });
      box.appendChild(b);
    }
    $('promoOverlay').classList.add('show');
  });
}
$('endClose').addEventListener('click', () => $('endOverlay').classList.remove('show'));
$('endRegister').addEventListener('click', () => { $('endOverlay').classList.remove('show'); openAuth('register', { kind: 'guestGame' }); });

let confirmResolve = null;
function askConfirm(title, text) {
  return new Promise(resolve => {
    confirmResolve = resolve;
    $('confirmTitle').textContent = title;
    $('confirmText').textContent = text;
    $('confirmOverlay').classList.add('show');
  });
}
$('confirmYes').addEventListener('click', () => { $('confirmOverlay').classList.remove('show'); if (confirmResolve) { confirmResolve(true); confirmResolve = null; } });
$('confirmNo').addEventListener('click', () => { $('confirmOverlay').classList.remove('show'); if (confirmResolve) { confirmResolve(false); confirmResolve = null; } });

