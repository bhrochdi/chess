'use strict';
/* Pages publiques : le bouton « Copier le lien » (les autres boutons de partage sont de simples liens). Ses textes,
   dans la langue de la page, viennent du serveur. */
document.addEventListener('click', event => {
  const button = event.target.closest('button[data-copy]');
  if (!button) return;
  const done = ok => {
    const label = button.textContent;
    button.textContent = ok ? button.dataset.copied : button.dataset.failed;
    setTimeout(() => { button.textContent = label; }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(button.dataset.copy).then(() => done(true), () => done(false));
  } else {
    done(false);
  }
});
