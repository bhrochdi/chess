'use strict';
/* -------- Leçons de l'Académie : liste et éditeur, réservés aux administrateurs — api/academy.php --------
   Le serveur rejoue chaque leçon : il convertit les coups saisis, refuse un coup illégal et renvoie
   les positions de chaque étape. Ici, on saisit du texte et on dessine ce qu'il renvoie. */

const LESSON_START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
const PREVIEW_DELAY_MS = 600;

let lessonEd = null;        // { id, status } de la leçon ouverte ; id null pour une nouvelle
let previewTimer = null;
let previewSeq = 0;         // seule la réponse au dernier aperçu demandé est dessinée
let lessonEdits = 0;        // compte les modifications, pour savoir si la leçon a changé depuis l'enregistrement
let lessonNote = null;      // « Leçon enregistrée. » : reste au-dessus des avertissements jusqu'à la modification suivante

/* ---------- Liste, sur la page d'administration ---------- */

async function refreshAdminLessons() {
  try {
    renderAdminLessons((await api('academy', 'adminList')).lessons);
  } catch (e) {
    $('admLessons').innerHTML = '<p class="small">' + esc(e.message) + '</p>';
  }
}

async function lessonAdmin(action, payload) {
  try { await api('academy', action, payload); }
  catch (e) { alert(e.message); }
  refreshAdminLessons();
}

function renderAdminLessons(lessons) {
  adminCounts.lessons = lessons.length;
  adminCounts.drafts = lessons.filter(l => l.status !== 'published').length;
  renderAdminTiles();
  const root = $('admLessons');
  root.innerHTML = '';
  for (const { id: kind, label } of LESSON_KINDS) {
    const rows = lessons.filter(l => l.kind === kind);
    const block = document.createElement('div');
    block.innerHTML = '<h3>' + esc(label) + ' <span class="small">' + rows.length + '</span></h3>' +
      '<div style="overflow-x:auto"><table class="admin-table"><thead><tr>' +
      [tx('Titre'), tx('Étapes'), tx('État'), tx('Actions')].map(name => '<th>' + name + '</th>').join('') +
      '</tr></thead><tbody></tbody></table></div>';
    const tb = block.querySelector('tbody');
    if (!rows.length) tb.innerHTML = '<tr><td colspan="4" class="small">' + tx('Aucune leçon.') + '</td></tr>';
    for (const l of rows) {
      const tr = document.createElement('tr');
      tr.innerHTML = '<td><strong>' + esc(l.title) + '</strong></td><td class="small">' + l.steps + '</td>' +
        '<td>' + (l.status === 'published' ? '<span class="small">' + tx('Publiée') + '</span>' : '<span class="role-badge">' + tx('BROUILLON') + '</span>') + '</td>';
      const td = document.createElement('td');
      td.className = 'actions';
      td.appendChild(adminBtn('↑', () => lessonAdmin('move', { lessonId: l.id, direction: 'up' })));
      td.appendChild(adminBtn('↓', () => lessonAdmin('move', { lessonId: l.id, direction: 'down' })));
      td.appendChild(adminBtn(tx('Modifier'), () => go('/admin/lecon/' + encodeURIComponent(l.id))));
      if (l.status !== 'published') {
        td.appendChild(adminBtn(tx('Supprimer'), () => {
          if (confirm(tx('Supprimer la leçon « {0} » ?', l.title))) lessonAdmin('delete', { lessonId: l.id });
        }, 'danger'));
      }
      tr.appendChild(td);
      tb.appendChild(tr);
    }
    root.appendChild(block);
  }
}

$('admLessonNew').addEventListener('click', () => go('/admin/lecon/nouvelle'));

/* ---------- Éditeur ---------- */

/* #/admin/lecon/<id> ou #/admin/lecon/nouvelle (route « admin », admin.js). */
async function openLessonEditor(id) {
  if (!isAdmin()) { go('/admin', true); return; }
  clearTimeout(previewTimer);
  if (id === 'nouvelle') {
    lessonEd = { id: null, status: 'draft' };
    fillLessonEditor({ title: '', kind: 'cours', orientation: 'white', summary: '', fen: LESSON_START,
      steps: [{ type: 'explication', text: '', play: '', accept: '', hint: '', reply: '' }] });
    $('lessonEdHeading').textContent = tx('Nouvelle leçon');
    showView('admin-lecon', tx('Nouvelle leçon'));
    return;
  }
  try {
    const { lesson } = await api('academy', 'adminGet', { lessonId: id });
    lessonEd = { id: lesson.id, status: lesson.status };
    fillLessonEditor(lesson);
    $('lessonEdHeading').textContent = lesson.title;
    showView('admin-lecon', lesson.title);
  } catch (e) {
    alert(e.message);
    go('/admin', true);
  }
}

function fillLessonEditor(lesson) {
  $('lessonEdTitle').value = lesson.title;
  $('lessonEdKind').value = lesson.kind;
  $('lessonEdOrientation').value = lesson.orientation;
  $('lessonEdSummary').value = lesson.summary;
  $('lessonEdFen').value = lesson.fen;
  $('lessonEdSteps').innerHTML = '';
  lesson.steps.forEach(s => $('lessonEdSteps').appendChild(stepBlock(s)));
  renumberSteps();
  showLessonMessages([], []);
  syncLessonButtons();
  schedulePreview(0);
}

function stepBlock(step) {
  const card = document.createElement('div');
  card.className = 'card lesson-step';
  card.innerHTML =
    '<div class="lesson-step-head"><h3></h3>' +
    '<select data-f="type" aria-label="' + tx('Type d\'étape') + '"><option value="explication">' + tx('Explication') + '</option>' +
    '<option value="question">' + tx('Question') + '</option></select><span class="toolbar"></span></div>' +
    '<div class="lesson-step-body"><div class="lesson-step-fields">' +
    '<label>' + tx('Texte') + '<textarea data-f="text" rows="3"></textarea></label>' +
    '<label>' + tx('Coups joués en début d\'étape, en notation anglaise (1.e4 e5 2.Nf3)') + '<input type="text" data-f="play"></label>' +
    '<div class="lesson-step-question">' +
    '<label>' + tx('Coups acceptés, le premier sert à la suite (Qh5 Bc4)') + '<input type="text" data-f="accept"></label>' +
    '<label>' + tx('Indice') + '<input type="text" data-f="hint" maxlength="300"></label>' +
    '<label>' + tx('Réponse de l\'adversaire, facultative (Nc6)') + '<input type="text" data-f="reply"></label>' +
    '</div></div><div class="lesson-step-board"><div class="board mini"></div>' +
    '<p class="lesson-step-caption small" aria-live="polite"></p></div></div>';
  for (const f of ['type', 'text', 'play', 'accept', 'hint', 'reply']) card.querySelector('[data-f="' + f + '"]').value = step[f] || '';
  const tools = card.querySelector('.toolbar');
  tools.appendChild(adminBtn('↑', () => { card.previousElementSibling?.before(card); renumberSteps(); schedulePreview(0); }));
  tools.appendChild(adminBtn('↓', () => { card.nextElementSibling?.after(card); renumberSteps(); schedulePreview(0); }));
  tools.appendChild(adminBtn(tx('Retirer'), () => {
    if ($('lessonEdSteps').children.length > 1) { card.remove(); renumberSteps(); schedulePreview(0); }
  }, 'danger'));
  card.querySelector('[data-f="type"]').addEventListener('change', () => showQuestionFields(card));
  // L'échiquier joue pour le dernier champ de coups touché ; tout autre champ le remet en lecture seule.
  card.addEventListener('focusin', e => {
    const f = e.target.dataset?.f;
    if (!f) return;
    if (f in BOARD_TARGETS) card.dataset.target = f; else delete card.dataset.target;
    renderStepBoard(card);
  });
  showQuestionFields(card);
  return card;
}

function showQuestionFields(card) {
  card.querySelector('.lesson-step-question').hidden = card.querySelector('[data-f="type"]').value !== 'question';
}

function renumberSteps() {
  [...$('lessonEdSteps').children].forEach((c, i) => { c.querySelector('h3').textContent = tx('Étape {0}', i + 1); });
}

function collectLesson() {
  return {
    title: $('lessonEdTitle').value,
    kind: $('lessonEdKind').value,
    orientation: $('lessonEdOrientation').value,
    summary: $('lessonEdSummary').value,
    fen: $('lessonEdFen').value.trim(),
    steps: [...$('lessonEdSteps').children].map(card => {
      const step = {};
      for (const f of ['type', 'text', 'play', 'accept', 'hint', 'reply']) step[f] = card.querySelector('[data-f="' + f + '"]').value;
      return step;
    })
  };
}

/* Textes déjà dans la langue de la page ; une erreur à plusieurs lignes en donne autant. */
function showLessonMessages(errors, warnings) {
  const ul = $('lessonEdMsgs');
  ul.innerHTML = errors.flatMap(m => m.split('\n')).map(m => '<li class="error">' + esc(m) + '</li>').join('') +
    warnings.map(m => '<li>' + esc(m) + '</li>').join('');
}

/* edits : nombre de modifications à l'envoi. Un aperçu encore en route redessine les messages : il garde la note,
   sauf si la leçon a été modifiée entre-temps. */
function noteLesson(note, warnings, edits) {
  if (edits === lessonEdits) lessonNote = note;
  showLessonMessages([], [note, ...warnings]);
}

function syncLessonButtons() {
  const saved = !!(lessonEd && lessonEd.id);
  $('lessonEdStatus').hidden = !saved;
  $('lessonEdTest').hidden = !saved;
  $('lessonEdStatus').textContent = lessonEd && lessonEd.status === 'published' ? tx('Dépublier') : tx('Publier');
}

/* À chaque modification. Aperçu : envoyé après une pause de frappe, jamais à chaque touche. */
function schedulePreview(delay = PREVIEW_DELAY_MS) {
  lessonEdits++;
  lessonNote = null;
  clearTimeout(previewTimer);
  previewTimer = setTimeout(runPreview, delay);
}

async function runPreview() {
  const seq = ++previewSeq;
  let preview;
  try {
    preview = (await api('academy', 'preview', { lesson: collectLesson() })).preview;
  } catch (e) {
    if (seq === previewSeq) showLessonMessages([e.message], []);
    return;
  }
  if (seq !== previewSeq) return;
  [...$('lessonEdSteps').children].forEach((card, i) => {
    card._preview = preview.steps[i];
    card._waiting = false;
    renderStepBoard(card);
  });
  showLessonMessages(preview.errors.map(txServer), [...(lessonNote ? [lessonNote] : []), ...preview.warnings.map(txServer)]);
}

/* Champ de coups que l'échiquier d'une étape remplit : position jouée, coups légaux, écriture et légende. */
const BOARD_TARGETS = {
  play: { fen: s => s.fen, legal: s => s.legal, mode: 'append', caption: tx('Jouer : coups de l\'étape') },
  accept: { fen: s => s.fen, legal: s => s.legal, mode: 'append', caption: tx('Jouer : coups acceptés') },
  reply: { fen: s => s.replyFen, legal: s => s.replyLegal, mode: 'replace', caption: tx('Jouer : réponse de l\'adversaire') }
};

function renderStepBoard(card) {
  const el = card.querySelector('.board');
  const caption = card.querySelector('.lesson-step-caption');
  const s = card._preview;
  const flipped = $('lessonEdOrientation').value === 'black';
  caption.textContent = '';
  if (!s) {
    // Aperçu en erreur : la dernière position reçue reste affichée, grisée et sans coup à jouer.
    if (card._shown) renderMiniBoard(el, card._shown.fen, flipped, card._shown.lastMove);
    el.classList.add('stale');
    return;
  }
  card._shown = s;
  const target = BOARD_TARGETS[card.dataset.target];
  const fen = target && target.fen(s);
  if (!target || !fen || card._waiting) {
    renderMiniBoard(el, s.fen, flipped, s.lastMove);
    el.classList.toggle('stale', !!card._waiting);
    return;
  }
  const legal = target.legal(s);
  const field = card.querySelector('[data-f="' + card.dataset.target + '"]');
  renderMiniBoard(el, fen, flipped, fen === s.fen ? s.lastMove : null, {
    legal,
    onMove: uci => {
      field.value = appendMove(field.value, legal[uci], target.mode);
      card._waiting = true;   // rien à jouer avant la position suivante, donnée par le serveur
      renderStepBoard(card);
      schedulePreview(0);
    }
  });
  caption.textContent = target.caption;
}

/* « input » suffit, listes déroulantes comprises : « change » arrive en quittant le champ, donc aussi en cliquant sur
   Enregistrer, sans rien de neuf à relire. */
$('view-admin-lecon').addEventListener('input', () => schedulePreview());

$('lessonEdAddStep').addEventListener('click', () => {
  const card = stepBlock({ type: 'explication' });
  $('lessonEdSteps').appendChild(card);
  renumberSteps();
  card.querySelector('textarea').focus();
  schedulePreview(0);
});

$('lessonEdSave').addEventListener('click', async () => {
  const edits = lessonEdits;
  try {
    const lesson = collectLesson();
    const res = lessonEd.id
      ? await api('academy', 'update', { lessonId: lessonEd.id, lesson })
      : await api('academy', 'create', { lesson });
    const isNew = !lessonEd.id;
    lessonEd = { id: res.lesson.id, status: res.lesson.status };
    syncLessonButtons();
    setTitle(res.lesson.title);
    $('lessonEdHeading').textContent = res.lesson.title;
    noteLesson(tx('Leçon enregistrée.'), res.warnings.map(txServer), edits);
    if (isNew) setRoute('/admin/lecon/' + encodeURIComponent(res.lesson.id));
  } catch (e) {
    showLessonMessages([e.message], []);
  }
});

$('lessonEdStatus').addEventListener('click', async () => {
  const edits = lessonEdits;
  try {
    const next = lessonEd.status === 'published' ? 'draft' : 'published';
    const { lesson } = await api('academy', 'setStatus', { lessonId: lessonEd.id, status: next });
    lessonEd.status = lesson.status;
    syncLessonButtons();
    noteLesson(lesson.status === 'published' ? tx('Leçon publiée.') : tx('Leçon repassée en brouillon.'), [], edits);
  } catch (e) {
    showLessonMessages([e.message], []);
  }
});

$('lessonEdTest').addEventListener('click', () => go('/lecon/' + encodeURIComponent(lessonEd.id)));
