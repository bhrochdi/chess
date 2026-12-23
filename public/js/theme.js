'use strict';
/* Le choix mémorisé est appliqué dans <head>. Les deux palettes sont dans tokens.css. */

const THEME_PREF_KEY = 'lecercle.theme';

function readThemePref() {
  try { return localStorage.getItem(THEME_PREF_KEY) === 'nuit' ? 'nuit' : 'clair'; } catch (e) { return 'clair'; }
}

function applyTheme(theme) {
  const bar = document.querySelector('meta[name="theme-color"]');
  if (bar) bar.content = theme === 'nuit' ? '#121419' : '#f8f3ed';
  document.documentElement.dataset.theme = theme;
  const button = document.getElementById('btnTheme');
  if (button) button.setAttribute('aria-checked', String(theme === 'nuit'));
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
