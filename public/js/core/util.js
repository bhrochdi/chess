'use strict';

/* ===================== Utilitaires ===================== */
const $ = id => document.getElementById(id);
const GLYPH = { w: { K:'♔', Q:'♕', R:'♖', B:'♗', N:'♘', P:'♙' }, b: { K:'♚', Q:'♛', R:'♜', B:'♝', N:'♟'.replace('♟','♞'), P:'♟' } };
GLYPH.b.N = '♞';
const esc = t => { const d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
const fmtTime = ts => new Date(ts).toLocaleTimeString(langInfo().locale, { hour:'2-digit', minute:'2-digit' });
const fmtClock = sec => {
  if (sec == null) return '—';
  if (sec > 0 && sec < 10) {
    const tenths = Math.ceil(sec * 10);
    return '0:' + String(Math.floor(tenths / 10)).padStart(2, '0') + langInfo().decimal + tenths % 10;
  }
  sec = Math.max(0, Math.ceil(sec));
  const m = Math.floor(sec / 60), s = sec % 60;
  return m + ':' + String(s).padStart(2, '0');
};

/* Chrono ascendant (partie sans pendule) : temps de réflexion déjà écoulé, en m:ss (h:mm:ss au-delà d'une
   heure). Pas de dixièmes de seconde ici : ils signalaient l'approche d'une chute de drapeau, qui n'existe
   pas pour un chrono ascendant. */
const fmtElapsed = sec => {
  if (sec == null) return '—';
  sec = Math.max(0, Math.floor(sec));
  const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
};

/* Pièces dessinées en SVG (grille 48 × 48) plutôt qu'avec la police du navigateur, dont le dessin
   varie d'un système à l'autre. Le col et le socle sont communs ; piece-svg-detail trace les filets. */
const PIECE_BASE = `<path d="M17 29H31L30 33H18Z"/>
    <path d="M18 33H30C31 37 36 36 39 39L40 42H8L9 39C12 36 17 37 18 33Z"/>`;
const PIECE_SHAPES = {
  P: `<circle cx="24" cy="13" r="6.5"/>
    <path d="M21 19Q18 22 18 25L20 27Q20 32 16 35H32Q28 32 28 27L30 25Q30 22 27 19Z"/>
    <path d="M16 35H32Q36 36 37 41H11Q12 36 16 35Z"/>
    <path class="piece-svg-detail" d="M17 37H31"/>`,
  N: `<path d="M12 33Q13 27 20 22L14 24L8 22L10 17L18 10L20 4L24 8L29 6
    Q39 14 37 26L35 34H13Z"/><path d="M13 34H35L39 41H9Z"/>
    <path class="piece-svg-detail" d="M27 12Q33 16 32 24M17 37H33M12 20L14 19M19 15L21 14"/>`,
  R: `<path d="M11 8H17V13H21V8H27V13H31V8H37V18L32 22H16L11 18Z"/>
    <path d="M17 22H31L32 33H16Z"/><path d="M15 33H33L37 37L39 42H9L11 37Z"/>
    <path class="piece-svg-detail" d="M14 17H34M14 37H34"/>`,
  Q: `<path d="M10 13L18 20L17 9L24 18L31 9L30 20L38 13L32 29H16Z"/>
    <g><circle cx="9" cy="12" r="2"/><circle cx="17" cy="8" r="2"/>
    <circle cx="24" cy="6" r="2.5"/><circle cx="31" cy="8" r="2"/><circle cx="39" cy="12" r="2"/></g>
    <path d="M24 9L21 15L24 18L27 15Z"/>` + PIECE_BASE + `
    <path class="piece-svg-detail" d="M16 25Q24 23 32 25M17 29H31M19 33H29"/>`,
  B: `<circle cx="24" cy="6.5" r="2.8"/>
    <path d="M17 29C9 22 17 15 24 9C31 15 39 22 31 29Z"/>` + PIECE_BASE + `
    <path class="piece-svg-detail" d="M30 15L23 23M17.5 29H30.5M18.5 33H29.5"/>`,
  K: `<circle cx="24" cy="9.3" r="2.8"/>
    <path d="M17 29C11 25 9.5 18.5 13.5 15.5C17 13 21.5 15 24 19.5C26.5 15 31 13 34.5 15.5C38.5 18.5 37 25 31 29Z"/>
    <path d="M24 24C20.5 20 20.5 16 22 13.5C23 12.2 25 12.2 26 13.5C27.5 16 27.5 20 24 24Z"/>` + PIECE_BASE + `
    <path class="piece-svg-detail" d="M15 24.5C20.5 22.8 27.5 22.8 33 24.5M17.5 29H30.5M18.5 33H29.5"/>`,
};
const PIECE_NAMES = { P: tx('Pion'), N: tx('Cavalier'), B: tx('Fou'), R: tx('Tour'), Q: tx('Dame'), K: tx('Roi') };
const PIECE_LABELS = {
  w: { P: tx('Pion blanc'), N: tx('Cavalier blanc'), B: tx('Fou blanc'), R: tx('Tour blanche'), Q: tx('Dame blanche'), K: tx('Roi blanc') },
  b: { P: tx('Pion noir'), N: tx('Cavalier noir'), B: tx('Fou noir'), R: tx('Tour noire'), Q: tx('Dame noire'), K: tx('Roi noir') }
};
const pieceTemplates = new Map();

/* Symbole d'une pièce : texte Unicode, ou dessin SVG pour celles de PIECE_SHAPES. Le SVG garde le
   symbole Unicode dans <desc>. Même silhouette sur le plateau, en prise et en promotion. */
function pieceSymbol(color, type) {
  const glyph = GLYPH[color][type];
  const shape = PIECE_SHAPES[type];
  if (!shape) return glyph;
  const template = pieceTemplates.get(glyph);
  if (template) return template.cloneNode(true);

  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 48 48');
  svg.setAttribute('class', color === 'w' ? 'piece-svg piece-svg-white' : 'piece-svg');
  svg.setAttribute('role', 'img');
  svg.setAttribute('aria-label', PIECE_LABELS[color][type]);
  svg.innerHTML = '<desc></desc>' + shape.replace(/>\s+</g, '><');
  svg.firstElementChild.textContent = glyph;
  pieceTemplates.set(glyph, svg);
  return svg.cloneNode(true);
}
