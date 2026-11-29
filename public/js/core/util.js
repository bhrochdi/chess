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

