'use strict';
/* ===================== Langue de la page =====================
   Traduit index.html avant que les vues ne le lisent, puis tient le choix de la langue : menu « Plus » et proposition
   à l'arrivée. Changer de langue recharge la page à la même adresse. */

/* Remplace une phrase par sa traduction. Les éléments sont déplacés, jamais recréés : leurs identifiants et leur
   contenu opaque (icônes, champs) restent. */
function translateSentence({ parent, nodes, key, elements }) {
  const text = tx(key);
  if (text === key) return;
  const parts = parseMarked(text);
  if (!parts || markNumbers(text) !== markNumbers(key)) return;
  const edge = (node, at) => (isText(node) && /\s/.test(node.nodeValue.at(at)) ? ' ' : '');
  const before = edge(nodes[0], 0), after = edge(nodes[nodes.length - 1], -1);
  const next = nodes[nodes.length - 1].nextSibling;
  const build = list => list.map(part => {
    if (typeof part === 'string') return document.createTextNode(part);
    const el = elements[part.n - 1];
    if (part.parts) el.replaceChildren(...build(part.parts));
    return el;
  });
  const built = build(parts);
  nodes.forEach(node => node.remove());
  for (const node of [before, ...built, after]) {
    if (node) parent.insertBefore(typeof node === 'string' ? document.createTextNode(node) : node, next);
  }
}

if (lang !== SOURCE_LANG) {
  const sentences = [], attributes = [];
  for (const root of [document.querySelector('title'), document.body]) {
    walkPage(root, s => sentences.push(s), (...a) => attributes.push(a));
  }
  for (const [el, name, value] of attributes) el.setAttribute(name, tx(value));
  sentences.forEach(translateSentence);
  /* Une page publique du serveur : la même dans cette langue (data-en-href), sinon la vue de l'application, traduite. */
  document.querySelectorAll('[data-app-href], [data-' + lang + '-href]').forEach(a => {
    a.href = a.dataset[lang + 'Href'] || a.dataset.appHref;
  });
}
document.documentElement.classList.remove('translating');

/* L'adresse porte le choix : il vaut même si ce navigateur ne garde rien. */
function changeLang(code) {
  saveLangPref(code);
  const params = new URLSearchParams(location.search);
  params.set('lang', code);
  location.assign(location.pathname + '?' + params + location.hash);
}

$('langChoice').replaceChildren(...Object.entries(LANGS).map(([code, { name }]) => {
  const button = document.createElement('button');
  button.type = 'button';
  button.lang = code;
  button.textContent = name;
  button.setAttribute('aria-pressed', String(code === lang));
  button.addEventListener('click', () => { if (code !== lang) changeLang(code); });
  return button;
}));

(() => {
  const code = langToOffer(navigator.languages || [navigator.language], readLangPref());
  const offer = code && LANGS[code].offer;
  if (!offer) return;
  $('langBanner').lang = code;
  $('langBannerText').textContent = offer.text;
  $('langBannerYes').textContent = offer.yes;
  $('langBannerNo').textContent = offer.no;
  $('langBanner').hidden = false;
  $('langBannerYes').addEventListener('click', () => changeLang(code));
  $('langBannerNo').addEventListener('click', () => { saveLangPref(lang); $('langBanner').hidden = true; });
})();
