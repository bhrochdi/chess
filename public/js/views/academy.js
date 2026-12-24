'use strict';
/* ============================================================
   VUE ACADÉMIE — leçons pas à pas (api/academy.php) : le catalogue (#/academie, #/academie/<genre>), ouvert à tous,
   et une leçon (#/lecon/<id>), qui se suit avec un compte inscrit.
   Le serveur tient les leçons, vérifie les réponses et la progression ;
   cette vue affiche l'étape reçue et envoie les intentions du membre.
============================================================ */
let AS = null;              // étape affichée, telle que le serveur la décrit
let academyBusy = false;    // requête en cours : une seule à la fois, l'échiquier attend
let acadFeedback = '';
let acadRight = false;      // acadFeedback salue une bonne réponse
let acadHintText = '';
let acadLessons = null;     // dernier catalogue reçu pour le compte affiché
let acadKind = null;        // genre de l'adresse : la liste ouverte sur téléphone
let acadWanted = null;      // leçon de l'adresse ; null : le catalogue
let acadOwner = null;       // compte à qui appartiennent la leçon et le catalogue affichés
let acadScroll = 0;         // hauteur où le catalogue a été quitté pour une leçon

/* L'échiquier des parties n'accepte un coup que sur une partie « playing » : une question ouverte en est une. */
const academyBoard = ServerBoard($('acadBoard'), {
  getGame: () => AS && Object.assign({}, AS, { status: AS.legalMoves.length ? 'playing' : 'open' }),
  flipped: () => !!AS && AS.orientation === 'black',
  canMove: () => !!AS && AS.legalMoves.length > 0 && !academyBusy,
  onMove: uci => academyRequest('answer', { index: AS.index, uci })
});

/* #/academie et #/academie/<genre> : le catalogue ; un genre inconnu ramène à la page entière. */
defineRoute('academie', ([kind]) => {
  const k = LESSON_KINDS.find(x => x.id === kind);
  if (kind && !k) { go('/academie', true); return; }
  const back = currentView === 'academie' && acadWanted ? acadScroll : null;
  AS = null; acadWanted = null; acadFeedback = ''; acadHintText = '';
  acadKind = k ? k.id : null;
  showView('academie', k ? k.label : undefined);
  refreshAcademie();
  if (back !== null) window.scrollTo(0, back);   // retour d'une leçon : la liste là où elle a été quittée
});

/* #/lecon/<id> : la leçon, rouverte à l'étape où le membre l'a laissée. Sans compte, le catalogue la met en avant.
   #/lecon/<id>/compte, le bouton de sa page publique : la fenêtre du compte s'ouvre aussitôt. */
defineRoute('lecon', ([id, then]) => {
  if (id && then === 'compte') {
    setRoute('/lecon/' + encodeURIComponent(id));
    if (!isRegistered()) requireAccount({ kind: 'lesson' });
  }
  if (!acadWanted) acadScroll = currentView === 'academie' ? window.scrollY : 0;
  const same = currentView === 'academie' && acadWanted === id;
  showView('academie');
  if (!same) window.scrollTo(0, 0);
  acadWanted = id || null;
  if (AS && AS.lessonId === id) { renderLesson(); return; }
  AS = null; acadFeedback = ''; acadHintText = '';
  if (!isRegistered() || !id) { refreshAcademie(); return; }
  if (!acadLessons) $('acadCatalogue').hidden = true;   // arrivée par un lien : la leçon vient, pas de page de passage
  academyRequest('open', {}, id);
});

/* Après un changement de compte, oublie la leçon et le catalogue du précédent ; l'adresse affichée est relue
   pour le nouveau compte (vrai si elle l'a été). */
function forgetPreviousAccount() {
  const id = currentUser ? currentUser.id : null;
  if (id === acadOwner) return false;
  acadOwner = id;
  AS = null; acadLessons = null; acadKind = null; acadWanted = null; acadFeedback = ''; acadHintText = '';
  $('acadFeatured').hidden = true;
  $('acadNote').textContent = tx('Chargement des leçons…');
  delete $('acadGroups').dataset.kind;          // les listes attendent le catalogue du nouveau compte
  if (currentView !== 'academie') return false;
  route(true);
  return true;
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
      ? txn(s.finished, '{0} leçon terminée sur {1}', '{0} leçons terminées sur {1}', '<strong>' + s.finished + '</strong>', s.total)
      : tx('Aucune leçon terminée.') + ' <a href="#/academie">' + tx('Voir les leçons') + '</a>';
    el.hidden = false;
  } catch (e) { el.hidden = true; }
}

/* Catalogue du compte affiché ; une réponse arrivée après un changement de compte est ignorée. */
async function loadLessons() {
  const owner = acadOwner;
  const lessons = (await api('academy', 'catalogue')).lessons;
  if (owner === acadOwner) acadLessons = lessons;
}

/* Le catalogue déjà reçu s'affiche tout de suite, puis le serveur le remet à jour. */
async function refreshAcademie() {
  if (forgetPreviousAccount()) return;
  if (AS) { renderLesson(); return; }
  $('acadLesson').hidden = true;
  $('acadCatalogue').hidden = false;
  $('view-academie').classList.remove('lesson-open');
  $('acadError').textContent = '';
  if (acadLessons) renderCatalogue();
  try { await loadLessons(); }
  catch (e) { if (!acadLessons) { $('acadError').textContent = e.message; $('acadNote').textContent = ''; } return; }
  if (!AS && acadLessons) renderCatalogue();
}

function renderCatalogue() {
  const member = isRegistered();
  const wanted = acadWanted && acadLessons.find(l => l.id === acadWanted);
  /* Adresse d'une leçon qui n'existe pas : le catalogue la remplace. */
  if (acadWanted && !wanted && !member) { go('/academie', true); return; }
  if (wanted) setTitle(wanted.title);
  const done = acadLessons.filter(l => l.status === 'termine').length;
  $('acadTotal').textContent = acadLessons.length;
  $('acadNote').textContent = member
    ? (done ? txn(done, 'Ta progression : {n} leçon terminée sur {0}.', 'Ta progression : {n} leçons terminées sur {0}.', acadLessons.length)
      : tx('Ta progression s’enregistre à chaque étape : tu peux quitter une leçon et la reprendre plus tard.'))
    : tx('La première étape de chaque leçon est ouverte à tous. La suite se joue avec un compte gratuit, qui garde ta progression.')
      + (currentUser ? ' ' + tx('Un compte invité ne la garderait pas.') : '');
  renderFeatured(wanted ? { lesson: wanted, why: '', action: tx('Ouvrir la leçon') } : suggestedLesson(acadLessons), member);
  const shown = acadKind || LESSON_KINDS[0].id;
  $('acadGroups').dataset.kind = shown;
  for (const k of LESSON_KINDS) {
    const mine = lessonsOf(acadLessons, k.id);
    const tab = document.querySelector('#acadTabs [data-kind="' + k.id + '"]');
    tab.textContent = k.tab + ' · ' + mine.length;
    if (k.id === shown) tab.setAttribute('aria-current', 'true'); else tab.removeAttribute('aria-current');
    const col = document.querySelector('#acadGroups [data-kind="' + k.id + '"]');
    col.querySelector('.acad-count').textContent = kindCount(acadLessons, k.id, member);
    const rows = mine.map(l => lessonRow(l, member)).join('') || '<li class="small">' + tx('Aucune leçon pour l’instant.') + '</li>';
    const list = col.querySelector('ol');
    if (list.dataset.rows !== rows) { list.innerHTML = rows; list.dataset.rows = rows; }   // inchangée : le focus reste sur sa ligne
  }
}

/* Où mène une leçon : à son étape pour un membre ; sinon à sa page publique, qui montre la première. */
const lessonHref = (l, member) => (member ? '#/lecon/' : '/lecon/') + encodeURIComponent(l.id);

function lessonRow(l, member) {
  const state = lessonState(l);
  return '<li><a href="' + lessonHref(l, member) + '"><span>' + esc(l.title) + '</span>' +
    (state ? '<span class="acad-state' + (l.status === 'termine' ? ' done' : '') + '">' + state + '</span>' : '') +
    '<svg class="ic" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" ' +
    'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a></li>';
}

/* La leçon mise en avant, avec sa position : celle de l'adresse, sinon celle que propose suggestedLesson(). */
function renderFeatured(pick, member) {
  $('acadFeatured').hidden = !pick;
  if (!pick) return;
  const l = pick.lesson;
  $('acadFeaturedWhy').textContent = [pick.why, kindLabel(l.kind)].filter(Boolean).join(' · ');
  $('acadFeaturedTitle').textContent = l.title;
  $('acadFeaturedText').textContent = l.summary;
  $('acadFeaturedSteps').textContent = lessonState(l) || txn(l.steps, '{n} étape', '{n} étapes');
  /* Sans compte, à l'adresse d'une leçon : le compte d'abord, la première étape en second. */
  const invited = !member && l.id === acadWanted;
  $('acadFeaturedLink').textContent = invited ? tx('Lire la première étape') : pick.action;
  $('acadFeaturedLink').href = lessonHref(l, member);
  $('acadFeaturedLink').classList.toggle('primary', !invited);
  $('acadLogin').hidden = !invited;
  renderMiniBoard($('acadFeaturedBoard'), l.fen, l.orientation === 'black');
}

/* Envoie une action sur la leçon ouverte (ou sur lessonId) et affiche l'étape renvoyée. */
async function academyRequest(action, payload = {}, lessonId = AS && AS.lessonId) {
  if (academyBusy || !lessonId) return;
  academyBusy = true;
  acadFeedback = '';
  acadRight = false;
  try {
    const body = await api('academy', action, Object.assign({ lessonId }, payload));
    if (action === 'hint') {
      acadHintText = body.hint;
    } else {
      const wasFinished = !!AS && AS.finished;
      if (!AS || body.step.index !== AS.index) acadHintText = '';
      if (action === 'answer') {
        acadRight = body.correct;
        acadFeedback = acadRight ? tx('Bravo, c\'est le bon coup !') : tx('Ce n\'est pas le coup attendu.');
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
  /* L'adresse a changé pendant la requête : la réponse ne sert plus, et la leçon demandée entre-temps s'ouvre. */
  if (lessonId !== acadWanted) {
    AS = null; acadFeedback = ''; acadHintText = '';
    if (acadWanted && currentView === 'academie') await academyRequest('open', {}, acadWanted);
    return;
  }
  academyBoard.clearSel();
  if (AS) {
    renderLesson();
    /* Ouverte par un lien : le catalogue donne sa place parmi les autres et la leçon suivante. */
    if (!acadLessons) loadLessons().then(() => { if (AS) renderLesson(); }, () => {});
  } else {
    const message = acadFeedback;
    acadFeedback = '';
    refreshAcademie();
    $('acadError').textContent = message;
  }
}

function renderLesson() {
  $('acadCatalogue').hidden = true;
  $('acadLesson').hidden = false;
  $('view-academie').classList.add('lesson-open');
  const s = AS;
  if (currentView === 'academie') setTitle(s.title);
  const place = acadLessons && lessonPlace(acadLessons, s.lessonId);
  const question = s.kind === 'question' && !s.solved;
  const last = s.index === s.count - 1;
  $('acadPlace').textContent = place ? place.text : tx('Académie');
  $('acadTitle').textContent = s.title;
  $('acadBar').innerHTML = Array.from({ length: s.count }, (_, i) =>
    '<li' + (i < s.index || s.finished ? ' class="done"' : i === s.index ? ' class="now"' : '') + '></li>').join('');
  $('acadStep').textContent = tx('Étape {0} sur {1}', s.index + 1, s.count) + (s.finished ? ' · ' + tx('leçon terminée') : '');
  $('acadText').textContent = s.text;
  $('acadText').classList.toggle('ask', question);
  $('acadMoves').textContent = s.moves.map(sanText).join(' ');
  $('acadHintText').textContent = acadHintText ? tx('Indice : {0}', acadHintText) : '';
  $('acadHintText').hidden = !acadHintText;
  $('acadFeedback').textContent = acadFeedback || (question ? tx('Joue ton coup sur l’échiquier.') : '');
  $('acadFeedback').classList.toggle('ok', !!acadFeedback && acadRight);
  $('acadFeedback').classList.toggle('ko', !!acadFeedback && !acadRight);
  /* Un seul bouton principal : l'étape suivante, puis, la leçon terminée, la leçon suivante. */
  $('acadNext').textContent = s.canAdvance && last ? tx('Terminer la leçon') : tx('Étape suivante');
  $('acadNext').hidden = !(s.canAdvance || (!last && !question));
  const follow = s.finished && last ? place && place.next : null;
  $('acadNextLesson').hidden = !follow;
  if (follow) {
    $('acadNextLesson').textContent = tx('Leçon suivante : {0}', follow.title);
    $('acadNextLesson').href = '#/lecon/' + encodeURIComponent(follow.id);
  }
  $('acadPrev').hidden = s.index === 0;
  $('acadHint').hidden = !question;
  $('acadSolution').hidden = !s.solutionAvailable;
  $('acadRestart').hidden = !s.finished;
  $('acadBack').href = '#/academie' + (place ? '/' + place.kind : '');
  academyBoard.render();
}

/* Changer de liste depuis l'adresse d'une leçon laisse la page à la même hauteur. */
$('acadTabs').addEventListener('click', () => { acadScroll = window.scrollY; });
$('acadPrev').addEventListener('click', () => academyRequest('step', { index: AS.index - 1 }));
$('acadNext').addEventListener('click', () =>
  AS.canAdvance ? academyRequest('advance', { index: AS.index }) : academyRequest('step', { index: AS.index + 1 }));
$('acadHint').addEventListener('click', () => academyRequest('hint', { index: AS.index }));
$('acadSolution').addEventListener('click', () => academyRequest('solution', { index: AS.index }));
$('acadRestart').addEventListener('click', () => academyRequest('restart'));
/* L'adresse de la leçon, relue après la connexion, l'ouvre. */
$('acadLogin').addEventListener('click', () => requireAccount({ kind: 'lesson' }));
