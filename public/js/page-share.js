'use strict';
/* Pages publiques : le bouton « Copier le lien » (les autres boutons de partage sont de simples liens). */
document.addEventListener('click', event => {
  const button = event.target.closest('button[data-copy]');
  if (!button) return;
  const done = ok => {
    const label = button.textContent;
    button.textContent = ok ? 'Lien copié' : 'Copie impossible';
    setTimeout(() => { button.textContent = label; }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(button.dataset.copy).then(() => done(true), () => done(false));
  } else {
    done(false);
  }
});
