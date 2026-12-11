'use strict';
/* ===================== Thème clair ou sombre =====================
   Chargé dans <head>, juste après les feuilles css/nocturne.css (id nightCss) et css/jour.css
   (id dayCss) : le choix gardé dans ce navigateur est appliqué avant le premier affichage, sans éclair
   de l'autre thème. Sombre par défaut. Chaque thème active sa feuille et désactive l'autre ; toutes
   deux ne font que redéfinir l'habillage de styles.css. La couleur de la barre du navigateur
   (meta theme-color) suit. Le bouton de la barre supérieure (btnTheme) n'existe pas encore à ce
   stade : il est branché quand la page est lue. */

const THEME_PREF_KEY = 'lecercle.theme';

function readThemePref() {
  try { return localStorage.getItem(THEME_PREF_KEY) === 'clair' ? 'clair' : 'nuit'; } catch (e) { return 'nuit'; }
}

function applyTheme(theme) {
  const sheet = document.getElementById('nightCss');
  if (sheet) sheet.disabled = theme !== 'nuit';
  const day = document.getElementById('dayCss');
  if (day) day.disabled = theme === 'nuit';
  const bar = document.querySelector('meta[name="theme-color"]');
  if (bar) bar.content = theme === 'nuit' ? '#17111e' : '#f1e7da';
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
