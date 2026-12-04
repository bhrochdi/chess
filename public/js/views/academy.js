'use strict';
/* ============================================================
   VUE ACADÉMIE — leçons pas à pas (api/academy.php) : catégories (#/academie), leçons d'une catégorie
   (#/academie/<catégorie>) et leçon ouverte (#/lecon/<id>)
   Le serveur tient les leçons, vérifie les réponses et la progression ;
   cette vue affiche l'étape reçue et envoie les intentions du membre.
============================================================ */
let AS = null;              // étape affichée, telle que le serveur la décrit
let academyBusy = false;    // requête en cours : boutons et échiquier attendent
let acadFeedback = '';
let acadHintText = '';
let acadKind = null;        // catégorie ouverte ; null : les trois cartes
let acadOwner = null;       // compte à qui appartiennent la leçon et la catégorie affichées

const ACADEMY_KINDS = [
  ['cours', 'Cours', 'Mats types, tactiques et règles à connaître.'],
  ['partie', 'Parties de maîtres', 'Des parties célèbres, commentées coup par coup.'],
  ['piege', 'Pièges', "Les pièges d'ouverture, et comment les éviter."]
];

/* L'échiquier des parties n'accepte un coup que sur une partie « playing » : une question ouverte en est une. */
const academyBoard = ServerBoard($('acadBoard'), {
  getGame: () => AS && Object.assign({}, AS, { status: AS.legalMoves.length ? 'playing' : 'open' }),
  flipped: () => !!AS && AS.orientation === 'black',
  canMove: () => !!AS && AS.legalMoves.length > 0 && !academyBusy,
  onMove: uci => academyRequest('answer', { index: AS.index, uci })
});

/* #/academie et #/academie/<catégorie> : le catalogue ; une catégorie inconnue ramène aux trois cartes. */
defineRoute('academie', ([kind]) => {
  const k = ACADEMY_KINDS.find(x => x[0] === kind);
  if (kind && !k) { go('/academie', true); return; }
  AS = null; acadFeedback = ''; acadHintText = '';
  acadKind = k ? k[0] : null;
  showView('academie', k ? k[1] : undefined);
  refreshAcademie();
});

/* #/lecon/<id> : la leçon, rouverte à l'étape où le membre l'a laissée. */
defineRoute('lecon', ([id]) => {
  showView('academie');
  if (AS && AS.lessonId === id) { renderLesson(); return; }
  AS = null; acadFeedback = ''; acadHintText = '';
  if (isRegistered() && id) academyRequest('open', {}, id);
  else refreshAcademie();
});

/* Après un changement de compte, oublie la leçon et la catégorie du précédent ; l'adresse affichée est relue
   pour le nouveau compte. */
function forgetPreviousAccount() {
  const id = currentUser ? currentUser.id : null;
  if (id === acadOwner) return;
  acadOwner = id;
  AS = null; acadKind = null; acadFeedback = ''; acadHintText = '';
  if (currentView === 'academie') route(true);
}

/* Ligne « Académie » de la carte profil (comptes inscrits seulement). */
async function refreshAcademySummary() {
  forgetPreviousAccount();
  const el = $('profileAcademy');
  if (!isRegistered()) { el.hidden = true; return; }
  try {
    const s = (await api('academy', 'summary')).summary;
    el.textContent = 'Académie : ' + s.finished + (s.finished > 1 ? ' leçons terminées' : ' leçon terminée') + ' sur ' + s.total;
    el.hidden = false;
  } catch (e) { el.hidden = true; }
}

async function refreshAcademie() {
  forgetPreviousAccount();
  if (AS) { renderLesson(); return; }
  $('acadLesson').style.display = 'none';
  $('acadCatalogue').style.display = '';
  $('acadError').textContent = '';
  const groups = $('acadGroups');
  if (!isRegistered()) {
    $('acadNoticeText').textContent = currentUser
      ? "Crée un compte pour suivre l'Académie : un compte invité ne garde pas de progression."
      : "Connecte-toi pour suivre l'Académie.";
    $('acadNotice').style.display = '';
    groups.innerHTML = '';
    return;
  }
  $('acadNotice').style.display = 'none';
  let lessons;
  try { lessons = (await api('academy', 'catalogue')).lessons; }
  catch (e) { groups.textContent = e.message; return; }
  groups.innerHTML = '';
  const kind = ACADEMY_KINDS.find(k => k[0] === acadKind);
  if (kind) groups.appendChild(kindList(kind, lessons.filter(l => l.kind === kind[0])));
  else groups.appendChild(kindCards(lessons));
}

/* Les trois catégories, chacune avec sa progression. */
function kindCards(lessons) {
  const grid = document.createElement('div');
  grid.className = 'acad-kinds';
  for (const [kind, label, blurb] of ACADEMY_KINDS) {
    const mine = lessons.filter(l => l.kind === kind);
    const done = mine.filter(l => l.status === 'termine').length;
    const b = document.createElement('button');
    b.className = 'acad-kind';
    b.innerHTML = '<span class="acad-kind-title">' + esc(label) + '</span>' +
      '<span class="acad-kind-blurb">' + esc(blurb) + '</span>' +
      '<span class="acad-kind-count">' + done + ' / ' + mine.length + (done > 1 ? ' terminées' : ' terminée') + '</span>';
    b.addEventListener('click', () => go('/academie/' + kind));
    grid.appendChild(b);
  }
  return grid;
}

function kindList([, label], lessons) {
  const section = document.createElement('section');
  section.className = 'acad-group';
  const back = document.createElement('button');
  back.className = 'acad-back';
  back.textContent = '← Toutes les catégories';
  back.addEventListener('click', () => go('/academie'));
  const title = document.createElement('h3');
  title.textContent = label;
  const list = document.createElement('div');
  list.className = 'list';
  for (const l of lessons) list.appendChild(lessonItem(l));
  section.append(back, title, list);
  return section;
}

function lessonItem(l) {
  const item = document.createElement('div');
  item.className = 'item';
  const status = l.status === 'termine' ? 'Terminée'
    : l.status === 'en-cours' ? 'En cours · étape ' + Math.min(l.stepReached + 1, l.steps) + '/' + l.steps
    : 'Nouveau · ' + l.steps + ' étapes';
  item.innerHTML = '<span><strong>' + esc(l.title) + '</strong> <span class="small acad-status">' + esc(status) + '</span>' +
    '<span class="small acad-summary">' + esc(l.summary) + '</span></span>';
  const b = document.createElement('button');
  b.textContent = l.status === 'termine' ? 'Revoir' : l.status === 'en-cours' ? 'Continuer' : 'Commencer';
  b.addEventListener('click', () => go('/lecon/' + encodeURIComponent(l.id)));
  item.appendChild(b);
  return item;
}

/* Envoie une action sur la leçon ouverte (ou sur lessonId) et affiche l'étape renvoyée. */
async function academyRequest(action, payload = {}, lessonId = AS && AS.lessonId) {
  if (academyBusy || !lessonId) return;
  academyBusy = true;
  acadFeedback = '';
  if (AS) renderLesson();
  try {
    const body = await api('academy', action, Object.assign({ lessonId }, payload));
    if (action === 'hint') {
      acadHintText = body.hint;
    } else {
      const wasFinished = !!AS && AS.finished;
      if (!AS || body.step.index !== AS.index) acadHintText = '';
      if (action === 'answer') {
        acadFeedback = body.correct ? 'Bravo, c\'est le bon coup !' : 'Ce n\'est pas le coup attendu.';
      }
      AS = body.step;
      if (AS.finished && !wasFinished) refreshAcademySummary();
    }
  } catch (e) {
    /* Leçon inconnue (adresse fausse) : le catalogue la remplace. */
    if (action === 'open' && e.status === 404 && currentView === 'academie') { go('/academie', true); return; }
    acadFeedback = e.message;
  } finally {
    academyBusy = false;
  }
  academyBoard.clearSel();
  if (AS) renderLesson();
  else { $('acadError').textContent = acadFeedback; acadFeedback = ''; }
}

function renderLesson() {
  $('acadCatalogue').style.display = 'none';
  $('acadLesson').style.display = '';
  const s = AS;
  if (currentView === 'academie') setTitle(s.title);
  const question = s.kind === 'question' && !s.solved;
  $('acadStep').textContent = 'Étape ' + (s.index + 1) + ' / ' + s.count + (s.finished ? ' · leçon terminée' : '');
  $('acadTitle').textContent = s.title;
  $('acadText').textContent = s.text;
  $('acadMoves').textContent = s.moves.map(sanFr).join(' ');
  $('acadHintText').textContent = acadHintText ? 'Indice : ' + acadHintText : '';
  $('acadHintText').style.display = acadHintText ? '' : 'none';
  $('acadFeedback').textContent = acadFeedback || (question ? 'Joue ton coup sur l\'échiquier.' : '');
  $('acadFeedback').classList.toggle('ok', /^Bravo/.test(acadFeedback));
  const last = s.index === s.count - 1;
  const next = $('acadNext');
  next.textContent = s.canAdvance && last ? 'Terminer' : 'Suivant ▶';
  next.disabled = academyBusy || !(s.canAdvance || (!last && (s.kind === 'explication' || s.solved)));
  $('acadPrev').disabled = academyBusy || s.index === 0;
  $('acadHint').style.display = question ? '' : 'none';
  $('acadSolution').style.display = s.solutionAvailable ? '' : 'none';
  $('acadRestart').style.display = s.finished ? '' : 'none';
  academyBoard.render();
}

$('acadPrev').addEventListener('click', () => academyRequest('step', { index: AS.index - 1 }));
$('acadNext').addEventListener('click', () =>
  AS.canAdvance ? academyRequest('advance', { index: AS.index }) : academyRequest('step', { index: AS.index + 1 }));
$('acadHint').addEventListener('click', () => academyRequest('hint', { index: AS.index }));
$('acadSolution').addEventListener('click', () => academyRequest('solution', { index: AS.index }));
$('acadRestart').addEventListener('click', () => academyRequest('restart'));
$('acadBack').addEventListener('click', () => goBack('/academie'));
$('acadLogin').addEventListener('click', openAuth);
