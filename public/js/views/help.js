'use strict';
/* ============================================================
   AIDE — guide et questions fréquentes (contenu statique de index.html)
============================================================ */

/* #/aide/<section> (liens du sommaire) : la section #aide-<section>, le haut de l'aide sinon. Le focus la suit,
   pour que la lecture au clavier ou au lecteur d'écran reprenne là. */
defineRoute('aide', ([section]) => {
  showView('aide');
  const target = section && $('aide-' + section);
  if (!target) { window.scrollTo(0, 0); return; }
  target.scrollIntoView({ block: 'start' });
  target.focus({ preventScroll: true });
});

/* Texte comparable : minuscules, sans accents. */
const foldText = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

/* Garde les questions dont la question ou la réponse contient chacun des mots saisis. Quand il en reste trois
   au plus, elles s'ouvrent : la réponse cherchée est sous les yeux. */
function filterFaq() {
  const words = foldText($('faqSearch').value).split(/\s+/).filter(Boolean);
  const items = [...document.querySelectorAll('#faqList .faq-item')];
  const hits = items.filter(item => words.every(w => foldText(item.textContent).includes(w)));
  for (const item of items) item.hidden = !hits.includes(item);
  if (words.length && hits.length <= 3) hits.forEach(item => { item.open = true; });
  $('faqEmpty').hidden = hits.length > 0;
}
$('faqSearch').addEventListener('input', filterFaq);

$('homeHelp').addEventListener('click', () => go('/aide'));
