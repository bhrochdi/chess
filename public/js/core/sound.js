'use strict';
/* ===================== Sons =====================
   Synthétisés par Web Audio : aucun fichier à charger, rien à ouvrir dans la CSP. Les navigateurs n'autorisent
   le son qu'après un geste sur la page : le contexte audio n'est créé qu'au premier clic ou à la première
   touche, et un son demandé avant reste muet. Le choix « sons coupés » est gardé dans ce navigateur.
   Quels sons jouer se décide ailleurs (gameSoundCues, dans game-state.js) : ce fichier ne fait que les jouer. */

const SOUND_PREF_KEY = 'lecercle.son';
const LOW_TIME_MS = 10000;          // signal quand la pendule du joueur passe sous 10 s
const NOTIFY_GAP_MS = 3000;         // deux notifications rapprochées n'en font qu'une
let soundOn = readSoundPref();
let audioCtx = null;
let audioOut = null;                // entrée commune : volume général, puis compresseur
let noiseBuffer = null;
let lastNotifyAt = 0;
const lowTimeWarned = new Set();    // « partie:couleur » déjà signalés

function readSoundPref() {
  try { return localStorage.getItem(SOUND_PREF_KEY) !== 'off'; } catch (e) { return true; }
}

/* Crée le contexte audio (au premier geste, sons activés) ou le relance s'il a été suspendu. */
function unlockAudio() {
  if (!soundOn) return;
  if (!audioCtx) {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return;
    try { audioCtx = new Ctx(); } catch (e) { return; }
    const comp = audioCtx.createDynamicsCompressor();
    comp.connect(audioCtx.destination);
    audioOut = audioCtx.createGain();
    audioOut.gain.value = 0.8;
    audioOut.connect(comp);
    noiseBuffer = audioCtx.createBuffer(1, Math.round(audioCtx.sampleRate * 0.08), audioCtx.sampleRate);
    const data = noiseBuffer.getChannelData(0);
    for (let i = 0; i < data.length; i++) data[i] = Math.random() * 2 - 1;
  }
  if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => { /* prochain geste */ });
}
document.addEventListener('pointerup', unlockAudio, true);
document.addEventListener('keydown', unlockAudio, true);

/* Note : oscillateur à freq (Hz), glissant vers freqEnd s'il est donné, de t à t + dur (horloge du contexte). */
function tone(t, freq, dur, vol, type = 'sine', freqEnd = null) {
  const o = audioCtx.createOscillator(), g = audioCtx.createGain();
  o.type = type;
  o.frequency.setValueAtTime(freq, t);
  if (freqEnd) o.frequency.exponentialRampToValueAtTime(freqEnd, t + dur);
  g.gain.setValueAtTime(0.0001, t);
  g.gain.exponentialRampToValueAtTime(vol, t + 0.008);
  g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
  o.connect(g).connect(audioOut);
  o.start(t);
  o.stop(t + dur + 0.02);
}

/* Pièce posée sur le bois : souffle bref filtré autour de freq, sur un choc sourd. */
function knock(t, vol, freq) {
  const src = audioCtx.createBufferSource(), f = audioCtx.createBiquadFilter(), g = audioCtx.createGain();
  src.buffer = noiseBuffer;
  f.type = 'bandpass';
  f.frequency.value = freq;
  f.Q.value = 1.4;
  g.gain.setValueAtTime(vol, t);
  g.gain.exponentialRampToValueAtTime(0.0001, t + 0.05);
  src.connect(f).connect(g).connect(audioOut);
  src.start(t);
  src.stop(t + 0.07);
  tone(t, 190, 0.07, vol * 0.8, 'sine', 90);
}

const SOUNDS = {
  move: t => knock(t, 0.5, 1700),
  capture: t => { knock(t, 0.7, 2300); knock(t + 0.035, 0.45, 1500); },
  castle: t => { knock(t, 0.5, 1700); knock(t + 0.11, 0.45, 1500); },
  check: t => { knock(t, 0.55, 1900); tone(t + 0.05, 880, 0.18, 0.12, 'triangle'); },
  promote: t => { knock(t, 0.5, 1700); tone(t + 0.05, 659.25, 0.12, 0.1, 'triangle'); tone(t + 0.13, 987.77, 0.2, 0.1, 'triangle'); },
  start: t => { tone(t, 523.25, 0.22, 0.14); tone(t + 0.12, 783.99, 0.35, 0.14); },
  win: t => [523.25, 659.25, 783.99, 1046.5].forEach((f, i) => tone(t + i * 0.1, f, 0.4, 0.12)),
  loss: t => [392, 311.13, 261.63].forEach((f, i) => tone(t + i * 0.14, f, 0.45, 0.12)),
  draw: t => { tone(t, 523.25, 0.3, 0.12); tone(t + 0.16, 523.25, 0.4, 0.1); },
  end: t => { tone(t, 659.25, 0.3, 0.12); tone(t + 0.16, 523.25, 0.45, 0.12); },
  lowtime: t => { tone(t, 1046.5, 0.09, 0.05, 'square'); tone(t + 0.16, 1046.5, 0.09, 0.05, 'square'); },
  notify: t => { tone(t, 987.77, 0.12, 0.1); tone(t + 0.09, 1318.5, 0.22, 0.1); }
};
/* Sons longs : un temps de silence les sépare du son précédent. */
const CHIMES = new Set(['start', 'win', 'loss', 'draw', 'end']);

/* Joue les sons nommés à la suite (« move », « capture »… voir SOUNDS) ; muet si coupé ou avant tout geste. */
function playSounds(cues) {
  if (!soundOn || !audioCtx || !cues.length) return;
  const now = Date.now();
  if (cues.includes('notify')) {
    if (now - lastNotifyAt < NOTIFY_GAP_MS) cues = cues.filter(c => c !== 'notify');
    else lastNotifyAt = now;
  }
  let t = audioCtx.currentTime + 0.01;
  cues.forEach((cue, i) => {
    if (i) t += CHIMES.has(cue) ? 0.4 : 0.2;
    try { SOUNDS[cue](t); } catch (e) { /* son perdu, rien d'autre */ }
  });
}
const playSound = cue => playSounds([cue]);

/* Pendule du camp col à ms : un signal par partie et par camp quand elle passe sous LOW_TIME_MS. */
function warnLowTime(gameId, col, ms) {
  if (ms === null || ms <= 0 || ms > LOW_TIME_MS) return;
  const key = gameId + ':' + col;
  if (lowTimeWarned.has(key)) return;
  lowTimeWarned.add(key);
  playSound('lowtime');
}

/* -------- Bouton de la barre supérieure : sons activés ou coupés -------- */
function renderSoundButton() {
  const b = $('btnSound');
  b.setAttribute('aria-pressed', String(soundOn));
  b.title = soundOn ? 'Sons activés (cliquer pour les couper)' : 'Sons coupés (cliquer pour les activer)';
}
$('btnSound').addEventListener('click', () => {
  soundOn = !soundOn;
  try { localStorage.setItem(SOUND_PREF_KEY, soundOn ? 'on' : 'off'); } catch (e) { /* choix non gardé */ }
  renderSoundButton();
  if (soundOn) { unlockAudio(); playSound('move'); }
});
renderSoundButton();
