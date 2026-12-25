'use strict';
/* ============================================================
   VUE TOURNOIS (utilisateur) — liste (#/tournois) et page d'un tournoi (#/tournoi/<id>), api/tournaments.php
============================================================ */
let tournSel = null;

/* #/tournois : la liste ; #/tournoi/<id> : la page de ce tournoi, sans la liste. */
function showTournaments(id) {
  tournSel = id || null;
  showView('tournois');
  $('tournListCard').hidden = !!tournSel;
  $('tournDetailCard').hidden = true;
  $('tournDetail').innerHTML = '';
  refreshTournois();
}
defineRoute('tournois', () => showTournaments(null));
defineRoute('tournoi', ([id]) => showTournaments(id));

/* Relit la page affichée : la liste, ou le tournoi ouvert. */
async function refreshTournois() {
  if (tournSel) { await renderTournDetail(); return; }
  let list;
  try { list = (await api('tournaments', 'list')).tournaments; } catch (e) { return; }
  const box = $('tournList');
  box.innerHTML = '';
  for (const t of list) {
    const item = document.createElement('div'); item.className = 'item';
    item.innerHTML = '<span><strong>' + esc(t.name) + '</strong> ' + statusChip(t.status) + '<br><span class="small">' + formatLabelTourn(t.format) + ' · ' +
      tcLabelTourn(t.tc) + ' · ' + txn(t.playerCount, '{n} inscrit', '{n} inscrits') + '</span></span>';
    const b = document.createElement('button');
    b.textContent = tx('Voir');
    b.addEventListener('click', () => go('/tournoi/' + encodeURIComponent(t.id)));
    item.appendChild(b);
    box.appendChild(item);
  }
  $('tournEmpty').hidden = list.length > 0;
}

async function renderTournDetail() {
  const card = $('tournDetailCard'), box = $('tournDetail');
  const id = tournSel;
  let T;
  try { T = (await api('tournaments', 'get', { id })).tournament; }
  catch (e) {
    /* Tournoi supprimé, ou adresse fausse : la liste le remplace. Une autre erreur attend la relecture. */
    if (e.status === 404 && tournSel === id && currentView === 'tournois') go('/tournois', true);
    return;
  }
  if (tournSel !== id) return;      // un autre tournoi a été ouvert entre-temps
  if (currentView === 'tournois') setTitle(T.name);
  card.hidden = false; box.innerHTML = '';
  box.appendChild(tournamentHeader(T, 'h1'));
  if (T.status === 'inscriptions') {
    const bar = document.createElement('div'); bar.className = 'tourn-bar';
    if (!T.registrationOpen) {
      bar.innerHTML = '<span class="small">' + tx('Les inscriptions sont fermées.') + '</span>';
    } else {
      const b = document.createElement('button');
      b.className = T.registered ? 'danger' : 'primary';
      b.textContent = T.registered ? tx('Me désinscrire') : tx('M\'inscrire');
      b.addEventListener('click', () => tournamentRegistration(T.id, T.registered ? 'unregister' : 'register', T.name));
      bar.appendChild(b);
    }
    box.appendChild(bar);
  }
  if (T.myPairing && T.myPairing.gameId) {
    const bar = document.createElement('div'); bar.className = 'tourn-bar';
    const b = document.createElement('button'); b.className = 'primary';
    b.textContent = tx('Jouer ma partie (ronde {0})', T.myPairing.round);
    b.addEventListener('click', () => enterOnlineGame(T.myPairing.gameId));
    bar.appendChild(b);
    box.appendChild(bar);
  }
  const shareBox = document.createElement('div');
  renderShare(shareBox, { url: sharePageUrl('tournoi', T.id), text: tx('Rejoins le tournoi « {0} » sur Le Cercle', T.name), label: tx('Partager ce tournoi') });
  box.appendChild(shareBox);
  renderTournamentBody(box, T, (round, p, row) => {
    if (!p.gameId) return;
    const b = document.createElement('button');
    b.textContent = p.result ? tx('Revoir') : tx('Suivre');
    b.addEventListener('click', () => enterOnlineGame(p.gameId));
    row.appendChild(b);
  });
}

async function tournamentRegistration(id, action, name) {
  if (!requireAccount({ kind: 'tournament', name, run: () => tournamentRegistration(id, action, name) })) return;
  try { await api('tournaments', action, { id }); } catch (e) { notifyClub(e.message); }
  refreshTournois();
}
setInterval(() => { if (currentView === 'tournois' && !document.hidden) refreshTournois(); }, 6000);
