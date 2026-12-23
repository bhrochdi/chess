'use strict';
/* ============================================================
   VUE TOURNOIS (utilisateur) — liste (#/tournois) et page d'un tournoi (#/tournoi/<id>), api/tournaments.php
============================================================ */
let tournSel = null;

/* #/tournois : la liste ; #/tournoi/<id> : la page de ce tournoi, sans la liste. */
function showTournaments(id) {
  tournSel = id || null;
  showView('tournois');
  $('tournListCard').style.display = tournSel ? 'none' : '';
  $('tournDetailCard').style.display = 'none';
  $('tournDetail').innerHTML = '';
  refreshTournois();
}
defineRoute('tournois', () => showTournaments(null));
defineRoute('tournoi', ([id]) => showTournaments(id));

/* Relit la page affichée : la liste, ou le tournoi ouvert. */
async function refreshTournois() {
  $('tournLoginHint').style.display = currentUser ? 'none' : '';
  if (tournSel) { await renderTournDetail(); return; }
  let list;
  try { list = (await api('tournaments', 'list')).tournaments; } catch (e) { return; }
  const box = $('tournList');
  box.innerHTML = '';
  for (const t of list) {
    const item = document.createElement('div'); item.className = 'item';
    item.innerHTML = '<span><strong>' + esc(t.name) + '</strong> <span class="small">· ' +
      statutLabelTourn(t.status) + ' · ' + t.playerCount + ' inscrits · ' + tcLabelTourn(t.tc) + '</span></span>';
    const b = document.createElement('button');
    b.textContent = 'Voir';
    b.addEventListener('click', () => go('/tournoi/' + encodeURIComponent(t.id)));
    item.appendChild(b);
    box.appendChild(item);
  }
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
  card.style.display = ''; box.innerHTML = '';
  box.appendChild(tournamentHeader(T));
  const shareBox = document.createElement('div');
  shareBox.style.margin = '8px 0';
  renderShare(shareBox, { url: sharePageUrl('tournoi', T.id), text: 'Rejoins le tournoi « ' + T.name + ' » sur Le Cercle', label: 'Partager ce tournoi' });
  box.appendChild(shareBox);
  if (T.status === 'inscriptions') {
    const bar = document.createElement('div'); bar.className = 'toolbar'; bar.style.margin = '8px 0';
    if (!T.registrationOpen) {
      bar.innerHTML = '<span class="small">Les inscriptions sont fermées.</span>';
    } else {
      const b = document.createElement('button');
      b.className = T.registered ? 'danger' : 'primary';
      b.textContent = T.registered ? 'Me désinscrire' : "M'inscrire";
      b.addEventListener('click', () => tournamentRegistration(T.id, T.registered ? 'unregister' : 'register', T.name));
      bar.appendChild(b);
    }
    box.appendChild(bar);
  }
  if (T.myPairing && T.myPairing.gameId) {
    const bar = document.createElement('div'); bar.style.margin = '8px 0';
    const b = document.createElement('button'); b.className = 'primary';
    b.textContent = 'Jouer ma partie (ronde ' + T.myPairing.round + ')';
    b.addEventListener('click', () => enterOnlineGame(T.myPairing.gameId));
    bar.appendChild(b);
    box.appendChild(bar);
  }
  renderTournamentBody(box, T, (round, p, row) => {
    if (!p.gameId) return;
    const b = document.createElement('button');
    b.textContent = p.result ? 'Revoir' : 'Suivre';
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
