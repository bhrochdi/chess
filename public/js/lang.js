'use strict';
/* Langue du site, choisie avant le premier affichage (comme theme.js). Le français est servi à qui n'a rien choisi :
   c'est la langue d'index.html et celle que lisent les moteurs de recherche. Le choix se fait dans le menu « Plus »,
   par la proposition faite à l'arrivée (core/language.js) ou par une adresse ?lang=en, et reste dans ce navigateur. */

const LANG_PREF_KEY = 'lecercle.langue';

function readLangPref() {
  try {
    const code = localStorage.getItem(LANG_PREF_KEY);
    return isLang(code) ? code : null;
  } catch (e) { return null; }
}

function saveLangPref(code) {
  try { localStorage.setItem(LANG_PREF_KEY, code); } catch (e) { /* choix non gardé */ }
}

(() => {
  const params = new URLSearchParams(location.search);
  const asked = params.get('lang');
  if (asked !== null) {
    if (isLang(asked)) saveLangPref(asked);
    params.delete('lang');
    const rest = params.toString();
    history.replaceState(history.state, '', location.pathname + (rest ? '?' + rest : '') + location.hash);
  }
  setLang(isLang(asked) ? asked : readLangPref() || SOURCE_LANG);
  document.documentElement.lang = lang;
  if (lang === SOURCE_LANG) return;
  /* La page attend sa traduction (styles.css) plutôt que de s'afficher en français un instant. En dernier recours,
     elle se montre au bout du chargement. */
  document.documentElement.classList.add('translating');
  window.addEventListener('load', () => document.documentElement.classList.remove('translating'));
  /* Écrit ici, le catalogue est chargé avant les scripts qui suivent : tx() répond dès leur première ligne. */
  document.write('<script src="js/i18n/' + lang + '.js"><\/script>');
})();
