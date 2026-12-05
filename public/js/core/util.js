'use strict';

/* ===================== Utilitaires ===================== */
const $ = id => document.getElementById(id);
const GLYPH = { w: { K:'♔', Q:'♕', R:'♖', B:'♗', N:'♘', P:'♙' }, b: { K:'♚', Q:'♛', R:'♜', B:'♝', N:'♟'.replace('♟','♞'), P:'♟' } };
GLYPH.b.N = '♞';
const EN2FR = { K:'R', Q:'D', R:'T', B:'F', N:'C' };
const sanFr = san => san.replace(/[KQRBN]/g, ch => EN2FR[ch]);
const esc = t => { const d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
const fmtTime = ts => new Date(ts).toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
const fmtClock = sec => {
  if (sec == null) return '—';
  sec = Math.max(0, Math.ceil(sec));
  const m = Math.floor(sec / 60), s = sec % 60;
  return m + ':' + String(s).padStart(2, '0');
};

/* Le fou garde son symbole Unicode dans le texte, mais son dessin ne dépend pas
   de la police du navigateur. Même silhouette sur le plateau, en prise et en promotion. */
function pieceSymbol(color, type) {
  const glyph = GLYPH[color][type];
  if (type !== 'B') return glyph;

  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 48 48');
  svg.setAttribute('class', color === 'w' ? 'bishop bishop-white' : 'bishop');
  svg.setAttribute('role', 'img');
  svg.setAttribute('aria-label', color === 'w' ? 'Fou blanc' : 'Fou noir');
  svg.innerHTML = `<desc></desc>
    <circle cx="24" cy="6.5" r="2.8"/>
    <path d="M17 29C9 22 17 15 24 9C31 15 39 22 31 29Z"/>
    <path d="M17 29H31L30 33H18Z"/>
    <path d="M18 33H30C31 37 36 36 39 39L40 42H8L9 39C12 36 17 37 18 33Z"/>
    <path class="bishop-detail" d="M30 15L23 23M17.5 29H30.5M18.5 33H29.5"/>`;
  svg.firstElementChild.textContent = glyph;
  return svg;
}
