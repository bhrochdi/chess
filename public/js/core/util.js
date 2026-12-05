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

/* Pièces dessinées en SVG (grille 48 × 48) plutôt qu'avec la police du navigateur, dont le dessin
   varie d'un système à l'autre. Le col et le socle sont communs ; piece-svg-detail trace les filets. */
const PIECE_BASE = `<path d="M17 29H31L30 33H18Z"/>
    <path d="M18 33H30C31 37 36 36 39 39L40 42H8L9 39C12 36 17 37 18 33Z"/>`;
const PIECE_SHAPES = {
  B: `<circle cx="24" cy="6.5" r="2.8"/>
    <path d="M17 29C9 22 17 15 24 9C31 15 39 22 31 29Z"/>` + PIECE_BASE + `
    <path class="piece-svg-detail" d="M30 15L23 23M17.5 29H30.5M18.5 33H29.5"/>`,
  K: `<path d="M22.6 2.5H25.4V5.2H28.1V8H25.4V12.5H22.6V8H19.9V5.2H22.6Z"/>
    <path d="M17 29C11 25 9.5 18.5 13.5 15.5C17 13 21.5 15 24 19.5C26.5 15 31 13 34.5 15.5C38.5 18.5 37 25 31 29Z"/>
    <path d="M24 24C20.5 20 20.5 16 22 13.5C23 12.2 25 12.2 26 13.5C27.5 16 27.5 20 24 24Z"/>` + PIECE_BASE + `
    <path class="piece-svg-detail" d="M15 24.5C20.5 22.8 27.5 22.8 33 24.5M17.5 29H30.5M18.5 33H29.5"/>`,
};
const PIECE_NAMES = { B: 'Fou', K: 'Roi' };

/* Symbole d'une pièce : texte Unicode, ou dessin SVG pour celles de PIECE_SHAPES. Le SVG garde le
   symbole Unicode dans <desc>. Même silhouette sur le plateau, en prise et en promotion. */
function pieceSymbol(color, type) {
  const glyph = GLYPH[color][type];
  const shape = PIECE_SHAPES[type];
  if (!shape) return glyph;

  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 48 48');
  svg.setAttribute('class', color === 'w' ? 'piece-svg piece-svg-white' : 'piece-svg');
  svg.setAttribute('role', 'img');
  svg.setAttribute('aria-label', PIECE_NAMES[type] + (color === 'w' ? ' blanc' : ' noir'));
  svg.innerHTML = '<desc></desc>' + shape;
  svg.firstElementChild.textContent = glyph;
  return svg;
}
