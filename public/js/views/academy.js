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
let acadLastOpened = null;  // dernière leçon ouverte dans l'onglet : l'anneau la remet devant
let acadZoomFrom = null;    // place de la carte de l'anneau choisie : la leçon s'ouvre en zoomant depuis elle
let acadZoomBack = null;    // place de la carte de leçon quittée : la carte de devant de l'anneau en revient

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
  acadLastOpened = id || null;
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
  AS = null; acadKind = null; acadFeedback = ''; acadHintText = ''; acadLastOpened = null;
  if (currentView === 'academie') route(true);
}

/* Ligne « Académie » de la carte profil (comptes inscrits seulement). */
async function refreshAcademySummary() {
  forgetPreviousAccount();
  const el = $('profileAcademy');
  if (!isRegistered()) { el.hidden = true; return; }
  try {
    const s = (await api('academy', 'summary')).summary;
    $('profileAcademyBar').style.flexGrow = s.finished;
    $('profileAcademyRest').style.flexGrow = Math.max(0, s.total - s.finished);
    $('profileAcademyText').innerHTML = s.finished
      ? '<strong>' + s.finished + '</strong> ' + (s.finished > 1 ? 'leçons terminées' : 'leçon terminée') + ' sur ' + s.total
      : 'Aucune leçon terminée. <a href="#/academie">Voir les leçons</a>';
    el.hidden = false;
  } catch (e) { el.hidden = true; }
}

async function refreshAcademie() {
  forgetPreviousAccount();
  if (AS) { renderLesson(); return; }
  /* Retour d'une leçon : la carte de leçon reste affichée jusqu'à ce que l'anneau soit prêt à la reprendre. */
  const showCatalogue = () => {
    $('acadLesson').style.display = 'none';
    $('view-academie').classList.remove('lesson-open');
    $('acadCatalogue').style.display = '';
  };
  if (!acadZoomBack) showCatalogue();
  $('acadError').textContent = '';
  const groups = $('acadGroups');
  if (!isRegistered()) {
    showCatalogue();
    $('acadIntroCard').hidden = false;
    $('acadNoticeText').textContent = currentUser
      ? "Crée un compte pour suivre l'Académie : un compte invité ne garde pas de progression."
      : "Connecte-toi pour suivre l'Académie.";
    $('acadNotice').style.display = '';
    groups.innerHTML = '';
    acadZoomBack = null;
    return;
  }
  $('acadNotice').style.display = 'none';
  $('acadIntroCard').hidden = !!acadKind;   // une catégorie ouverte : l'anneau prend la place du bandeau
  let lessons;
  try { lessons = (await api('academy', 'catalogue')).lessons; }
  catch (e) { showCatalogue(); groups.textContent = e.message; acadZoomBack = null; return; }
  if (AS) return;   // une leçon a été rouverte pendant la lecture du catalogue
  showCatalogue();
  groups.innerHTML = '';
  const kind = ACADEMY_KINDS.find(k => k[0] === acadKind);
  if (kind) groups.appendChild(kindList(kind, lessons.filter(l => l.kind === kind[0])));
  else groups.appendChild(kindCards(lessons));
  const front = groups.querySelector('.ring-card.front');
  if (front && acadZoomBack) zoomBetween(front, acadZoomBack, front.style.transform);
  acadZoomBack = null;
}

/* Zoom d'une carte depuis la place from (DOMRect) jusqu'à la sienne ; base : sa transformation propre (anneau). */
function zoomBetween(el, from, base = '') {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !el.animate) return;
  const to = el.getBoundingClientRect();
  if (!to.width || !from.width) return;
  const dx = (from.left + from.width / 2) - (to.left + to.width / 2);
  const dy = (from.top + from.height / 2) - (to.top + to.height / 2);
  const s = from.width / to.width;
  el.animate([
    { transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(' + s + ') ' + base, opacity: .55 },
    { transform: base || 'none', opacity: 1 }
  ], { duration: 520, easing: 'cubic-bezier(.2, .8, .2, 1)' });
}

/* Icônes des tuiles, du même jeu que celles de la barre : livre, couronne, alerte. */
const ACADEMY_ICONS = {
  cours: '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
  partie: '<path d="M11.562 3.266a.5.5 0 0 1 .876 0L15.39 8.87a1 1 0 0 0 1.516.294L21.183 5.5a.5.5 0 0 1 .798.519l-2.834 10.246a1 1 0 0 1-.956.734H5.81a1 1 0 0 1-.957-.734L2.02 6.02a.5.5 0 0 1 .798-.519l4.276 3.664a1 1 0 0 0 1.516-.294z"/><path d="M5 21h14"/>',
  piege: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>'
};

/* Les trois catégories, en tuiles comme celles de Jouer, chacune avec sa progression. */
function kindCards(lessons) {
  const section = document.createElement('section');
  section.setAttribute('aria-labelledby', 'acadKindsTitle');
  section.innerHTML = '<h2 class="section-title" id="acadKindsTitle">Catégories</h2>';
  const grid = document.createElement('div');
  grid.className = 'play-tiles';
  for (const [kind, label, blurb] of ACADEMY_KINDS) {
    const mine = lessons.filter(l => l.kind === kind);
    const done = mine.filter(l => l.status === 'termine').length;
    const a = document.createElement('a');
    a.className = 'play-tile acad-kind';
    a.href = '#/academie/' + kind;
    a.innerHTML = '<span class="play-tile-ic"><svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" ' +
      'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" ' +
      'focusable="false">' + ACADEMY_ICONS[kind] + '</svg></span>' +
      '<span class="play-tile-name">' + esc(label) + '</span>' +
      '<span class="play-tile-sub">' + esc(blurb) + '</span>' +
      '<span class="acad-count">' + done + ' / ' + mine.length + (done > 1 ? ' terminées' : ' terminée') + '</span>';
    grid.appendChild(a);
  }
  section.appendChild(grid);
  return section;
}

/* Les leçons d'une catégorie, debout sur un anneau de cartes (js/core/lesson-ring.js), avec le bouton de retour
   aux catégories sous la carte de devant. */
function kindList([, label], lessons) {
  const card = document.createElement('div');
  card.className = 'card acad-group';
  const title = document.createElement('h2');
  title.textContent = label;
  const back = document.createElement('button');
  back.className = 'acad-back';
  back.textContent = '← Retour aux catégories';
  back.addEventListener('click', () => go('/academie'));
  card.appendChild(title);
  if (!lessons.length) {
    const empty = document.createElement('p');
    empty.className = 'small';
    empty.textContent = "Aucune leçon pour l'instant.";
    card.append(empty, back);
    return card;
  }
  LessonRing(card, lessons, {
    start: ringStart(lessons, acadLastOpened),
    label: 'Leçons : ' + label,
    onOpen: id => {
      acadLastOpened = id;
      acadZoomFrom = card.querySelector('.ring-card.front').getBoundingClientRect();
      go('/lecon/' + encodeURIComponent(id));
    },
    footer: back
  });
  return card;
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
  $('view-academie').classList.add('lesson-open');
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
  $('acadFeedback').classList.toggle('ko', !!acadFeedback && !/^Bravo/.test(acadFeedback));
  $('acadProgress').style.width = Math.round((s.finished ? s.count : s.index + 1) / s.count * 100) + '%';
  const last = s.index === s.count - 1;
  const next = $('acadNext');
  next.textContent = s.canAdvance && last ? 'Terminer' : 'Suivant ▶';
  next.disabled = academyBusy || !(s.canAdvance || (!last && (s.kind === 'explication' || s.solved)));
  $('acadPrev').disabled = academyBusy || s.index === 0;
  $('acadHint').style.display = question ? '' : 'none';
  $('acadSolution').style.display = s.solutionAvailable ? '' : 'none';
  $('acadRestart').style.display = s.finished ? '' : 'none';
  document.querySelector('.acad-tools').hidden = !(question || s.solutionAvailable || s.finished);
  academyBoard.render();
  if (acadZoomFrom) { zoomBetween(document.querySelector('.acad-card'), acadZoomFrom); acadZoomFrom = null; }
}

$('acadPrev').addEventListener('click', () => academyRequest('step', { index: AS.index - 1 }));
$('acadNext').addEventListener('click', () =>
  AS.canAdvance ? academyRequest('advance', { index: AS.index }) : academyRequest('step', { index: AS.index + 1 }));
$('acadHint').addEventListener('click', () => academyRequest('hint', { index: AS.index }));
$('acadSolution').addEventListener('click', () => academyRequest('solution', { index: AS.index }));
$('acadRestart').addEventListener('click', () => academyRequest('restart'));
$('acadBack').addEventListener('click', () => {
  acadZoomBack = document.querySelector('.acad-card').getBoundingClientRect();
  goBack('/academie');
});
/* L'adresse, relue après la connexion, rouvre la leçon ou les catégories. */
$('acadLogin').addEventListener('click', () => requireAccount({ kind: acadLastOpened && routeParts()[0] === 'lecon' ? 'lesson' : 'academy' }));
