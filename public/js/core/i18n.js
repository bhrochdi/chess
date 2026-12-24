'use strict';
/* ===================== Langues du site =====================
   Le français écrit dans index.html, dans les scripts et dans les messages du serveur est à la fois le texte affiché
   par défaut et la clé de sa traduction. Une langue = une ligne de LANGS et un catalogue js/i18n/<code>.js. Un texte
   absent du catalogue reste en français : rien ne casse, et tests/front/check-i18n.mjs le signale.
   Fonctions sans effet sur la page, testées en Node ; le choix de la langue est dans lang.js, la page dans
   core/language.js. */

/* pieces : lettres des pièces dans la notation affichée (le serveur envoie K, Q, R, B, N).
   pages : adresses des pages publiques du serveur dans cette langue (src/Infra/Pages/Language.php) ; sans elles,
   on partage la page française. Une leçon a son propre nom dans chaque langue (`slug` du catalogue).
   offer : la proposition faite, dans sa langue, à qui arrive avec un navigateur réglé sur elle. */
const LANGS = {
  fr: { name: 'Français', locale: 'fr-FR', decimal: ',', pieces: { K: 'R', Q: 'D', R: 'T', B: 'F', N: 'C' } },
  en: { name: 'English', locale: 'en-GB', decimal: '.', pieces: {}, pages: { partie: 'en/game', tournoi: 'en/tournament', lecon: 'en/lesson' },
    offer: { text: 'Le Cercle is also available in English.', yes: 'Switch to English', no: 'Stay in French' } }
};
const SOURCE_LANG = 'fr';
/* Le code peut venir d'une adresse : ?lang=constructor n'est pas une langue. */
const isLang = code => Object.prototype.hasOwnProperty.call(LANGS, code);

let lang = SOURCE_LANG;
let langWords = {};       // texte français → traduction : page et scripts
let langServer = {};      // idem pour les textes du serveur : erreurs, journal d'administration
let serverPatterns = null;

/* Appelée par js/i18n/<code>.js. */
function defineCatalog(code, words, server) {
  if (code !== lang) return;
  langWords = words;
  langServer = server;
  serverPatterns = null;
}

function setLang(code) {
  lang = isLang(code) ? code : SOURCE_LANG;
  langWords = {};
  langServer = {};
  serverPatterns = null;
}

const langInfo = () => LANGS[lang];
const hasWord = (words, key) => Object.prototype.hasOwnProperty.call(words, key);
const fillWords = (text, args) => text.replace(/\{(\d+)\}/g, (all, i) => (i in args ? args[i] : all));

/* Texte dans la langue du site ; {0}, {1}… reçoivent les arguments, que la traduction peut placer ailleurs. Rien
   n'est échappé ici : une valeur insérée dans du HTML passe par esc(), comme partout. */
function tx(text, ...args) {
  return fillWords(hasWord(langWords, text) ? langWords[text] : text, args);
}

/* Singulier ou pluriel selon la langue (0 partie, mais 0 games) ; {n} reçoit le nombre. */
function txn(n, one, many, ...args) {
  const form = new Intl.PluralRules(langInfo().locale).select(n) === 'one' ? one : many;
  return tx(form, ...args).replaceAll('{n}', n);
}

/* Texte reçu du serveur, toujours en français (message d'erreur, phrase du journal d'administration) : traduit tel
   quel, ou d'après un modèle à trous (« Étape {0} : {1} »), dont chaque morceau peut lui-même être un texte connu.
   Plusieurs modèles possibles : celui qui a le plus de texte à lui l'emporte. Plusieurs lignes : une à une. */
function txServer(message) {
  if (hasWord(langServer, message)) return langServer[message];
  if (message.includes('\n')) return message.split('\n').map(txServer).join('\n');
  if (!serverPatterns) {
    const own = key => key.replace(/\{\d+\}/g, '').length;
    serverPatterns = Object.keys(langServer).filter(key => key.includes('{0}')).sort((a, b) => own(b) - own(a)).map(key => ({
      match: new RegExp('^' + key.split(/\{\d+\}/).map(s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('([\\s\\S]+?)') + '$'),
      text: langServer[key]
    }));
  }
  for (const { match, text } of serverPatterns) {
    const found = match.exec(message);
    if (found) return fillWords(text, found.slice(1).map(txServer));
  }
  return message;
}

/* Coup en notation algébrique (SAN) du serveur, avec les lettres de pièces de la langue : Nf3 → Cf3. */
const sanText = san => san.replace(/[KQRBN]/g, ch => langInfo().pieces[ch] || ch);

/* Langue à proposer, ou null : la première langue du navigateur que le site parle, si ce n'est pas celle affichée.
   Une langue déjà choisie ici (stored) ferme la question. */
function langToOffer(browserLangs, stored) {
  if (stored) return null;
  const known = browserLangs.map(l => l.toLowerCase().split('-')[0]).find(isLang);
  return known && known !== lang ? known : null;
}

/* ---------- Textes d'index.html ----------
   Une phrase coupée par des balises se traduit d'un bloc : « Clique sur <1>Rejoindre</1>. » Les numéros suivent
   l'ordre des éléments ; la traduction les garde, dans l'ordre qui lui convient. <2/> tient la place d'un élément
   sans texte à lui (icône, champ). */
const INLINE_TAGS = new Set(['a', 'abbr', 'b', 'code', 'em', 'i', 'kbd', 'small', 'span', 'strong', 'sub', 'sup']);
const SKIPPED_TAGS = new Set(['script', 'style', 'svg', 'noscript']);
const TEXT_ATTRIBUTES = ['aria-label', 'title', 'placeholder', 'alt', 'data-empty', 'data-title', 'data-tile', 'data-tile-sub'];
const HAS_LETTER = /\p{L}/u;

const isText = node => node.nodeType === 3;
const isElement = node => node.nodeType === 1;
const inlineText = node => (isText(node) ? node.nodeValue.trim() !== ''
  : isElement(node) && INLINE_TAGS.has(node.localName) && Array.from(node.childNodes).some(inlineText));

/* Texte d'une suite de nœuds, balises numérotées ; elements reçoit les éléments, dans l'ordre de leurs numéros. */
function markedText(nodes, elements) {
  return nodes.map(node => {
    if (isText(node)) return node.nodeValue;
    if (!isElement(node)) return '';
    const n = elements.push(node);
    return inlineText(node) ? '<' + n + '>' + markedText(Array.from(node.childNodes), elements) + '</' + n + '>' : '<' + n + '/>';
  }).join('');
}

/* Parcourt la page : onText({ parent, nodes, key, elements }) pour chaque phrase, onAttribute(élément, nom, texte). */
function walkPage(el, onText, onAttribute) {
  if (SKIPPED_TAGS.has(el.localName)) return;
  for (const name of TEXT_ATTRIBUTES) {
    const value = el.getAttribute(name);
    if (value && HAS_LETTER.test(value)) onAttribute(el, name, value);
  }
  const children = Array.from(el.childNodes);
  let elements = [];
  if (children.some(node => isText(node) && inlineText(node))) {
    /* Une icône ou une pastille au bord ne fait pas partie de la phrase. */
    const spoken = children.map(inlineText);
    const nodes = children.slice(spoken.indexOf(true), spoken.lastIndexOf(true) + 1);
    const key = markedText(nodes, elements).replace(/[ \t\r\n]+/g, ' ').trim();
    if (HAS_LETTER.test(key)) onText({ parent: el, nodes, key, elements });
    else elements = [];
  }
  const taken = new Set(elements);
  const visit = node => {
    if (!isElement(node)) return;
    if (!taken.has(node) || !inlineText(node)) { walkPage(node, onText, onAttribute); return; }
    /* Déjà dans la phrase : restent ses attributs et ce qu'il contient d'opaque. */
    for (const name of TEXT_ATTRIBUTES) {
      const value = node.getAttribute(name);
      if (value && HAS_LETTER.test(value)) onAttribute(node, name, value);
    }
    Array.from(node.childNodes).forEach(visit);
  };
  children.forEach(visit);
}

/* « Clique sur <1>Rejoindre</1>. » → ['Clique sur ', { n: 1, parts: ['Rejoindre'] }, '.'] ; null si les balises sont
   mal fermées. */
function parseMarked(text) {
  const root = { parts: [] };
  const open = [root];
  for (const [piece, empty, start, end] of text.matchAll(/<(\d+)\/>|<(\d+)>|<\/(\d+)>|[^<]+|</g)) {
    const here = open[open.length - 1];
    if (empty) here.parts.push({ n: +empty, parts: null });
    else if (start) {
      const child = { n: +start, parts: [] };
      here.parts.push(child);
      open.push(child);
    } else if (end) {
      if (here.n !== +end) return null;
      open.pop();
    } else here.parts.push(piece);
  }
  return open.length === 1 ? root.parts : null;
}

/* Numéros de balises d'un texte, triés : la traduction doit avoir exactement ceux de sa clé. */
const markNumbers = text => (text.match(/<\d+\/?>/g) || []).sort().join('');
