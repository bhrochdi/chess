'use strict';
/* ===================== Thème clair ou sombre =====================
   Chargé dans <head>, juste après la feuille css/nocturne.css (id nightCss) : le choix gardé dans ce
   navigateur est appliqué avant le premier affichage, sans éclair de l'autre thème. Sombre par défaut.
   Le thème clair désactive simplement la feuille du salon de nuit, qui ne fait que redéfinir l'habillage
   de styles.css. Le bouton de la barre supérieure (btnTheme) n'existe pas encore à ce stade : il est
   branché quand la page est lue. */

const THEME_PREF_KEY = 'lecercle.theme';

function readThemePref() {
  try { return localStorage.getItem(THEME_PREF_KEY) === 'clair' ? 'clair' : 'nuit'; } catch (e) { return 'nuit'; }
}

function applyTheme(theme) {
  const sheet = document.getElementById('nightCss');
  if (sheet) sheet.disabled = theme !== 'nuit';
  document.documentElement.dataset.theme = theme;
  const button = document.getElementById('btnTheme');
  if (button) {
    const dark = theme === 'nuit';
    button.setAttribute('aria-pressed', String(dark));
    button.title = dark ? 'Thème sombre (cliquer pour passer en clair)' : 'Thème clair (cliquer pour passer en sombre)';
  }
}

applyTheme(readThemePref());

document.addEventListener('DOMContentLoaded', () => {
  const button = document.getElementById('btnTheme');
  if (!button) return;
  applyTheme(readThemePref());
  button.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'nuit' ? 'clair' : 'nuit';
    try { localStorage.setItem(THEME_PREF_KEY, next); } catch (e) { /* choix non gardé */ }
    applyTheme(next);
  });
});
