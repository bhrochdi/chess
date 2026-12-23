'use strict';
/* ===================== Menus de la barre du haut =====================
   Un bouton ouvre un panneau : le compte (profile.js) et « Plus ». Le panneau se referme sur un lien ou une
   action, un clic ailleurs, Échap, le focus qui en sort au clavier, et à chaque changement de page. Un
   interrupteur (role="switch") le laisse ouvert : on voit le réglage changer. */
function setupMenu(wrap, button, panel) {
  const close = focusButton => {
    if (panel.hidden) return;
    panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    if (focusButton) button.focus();
  };
  button.addEventListener('click', () => {
    if (!panel.hidden) { close(); return; }
    panel.hidden = false;
    button.setAttribute('aria-expanded', 'true');
  });
  document.addEventListener('click', e => {
    const item = e.target.closest('.menu-item');
    if (!wrap.contains(e.target) || (item && item.getAttribute('role') !== 'switch')) close();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) close(true); });
  /* Sans élément d'arrivée (clic de Safari sur un bouton, focus parti hors de la page), focusout ne dit rien :
     la perte de focus de la fenêtre couvre le second cas. */
  wrap.addEventListener('focusout', e => { if (e.relatedTarget && !wrap.contains(e.relatedTarget)) close(); });
  window.addEventListener('blur', () => close());
  window.addEventListener('hashchange', () => close());
  return close;
}

/* focusButton : le focus revient au bouton (fermeture au clavier). */
const closeAccountMenu = setupMenu($('topUser'), $('accountBtn'), $('accountMenu'));
setupMenu($('topMore'), $('moreBtn'), $('moreMenu'));
