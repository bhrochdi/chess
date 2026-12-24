'use strict';
/* ============================================================
   MESSAGERIE PRIVÉE (#/club/messages/<pseudo>) — api/direct-messages.php
============================================================ */
let dmPeer = null;           // { id, pseudo }
let dmLastId = null;         // dernier message affiché : null avant la première réponse, 0 pour une conversation vide
let dmUnreadKnown = null;    // { userId, total } : non-lus au passage précédent ; une hausse sonne
let dmUnread = 0;            // nombre affiché par la pastille de la rubrique (0 si masquée)

const dmPath = peerPseudo => '/club/messages/' + encodeURIComponent(peerPseudo);

/* Rubrique Messages du Club : la conversation avec peer ; sans peer, la conversation ouverte reste. */
function showMessages(peer) {
  if (peer && !(dmPeer && dmPeer.pseudo.toLowerCase() === peer.toLowerCase())) openThread(peer);
  else if (!peer && dmPeer) showDmRoute();
  renderDmState();
  refreshThreads();
}

/* Ce que la rubrique montre : la connexion à un visiteur, une invitation à écrire tant qu'il n'y a pas de
   conversation, sinon la liste et la conversation ouverte. */
let dmThreadCount = null;    // null avant la première réponse
function renderDmState() {
  const talks = !!currentUser && (!!dmPeer || dmThreadCount > 0);
  $('dmVisitor').hidden = !!currentUser;
  $('dmNew').hidden = !currentUser;
  $('dmEmpty').hidden = !currentUser || talks || dmThreadCount === null;
  $('dmLayout').hidden = !talks;
}
$('dmLogin').addEventListener('click', () => openAuth('login', { kind: 'message' }));

/* L'adresse, la rubrique Messages et l'onglet Club mènent à la conversation ouverte, avec le pseudo
   tel que le serveur l'écrit. */
function showDmRoute() {
  const path = dmPeer ? dmPath(dmPeer.pseudo) : '/club/messages';
  document.querySelector('#clubNav a[data-club="messages"]').setAttribute('href', '#' + path);
  if (inClub('messages')) { setRoute(path); rememberClubPath(); }
}

/* Changement de compte (déconnexion, connexion d'un autre compte) : rien de la messagerie du compte précédent
   ne reste à l'écran, ni dans les liens vers le Club. */
function resetMessages() {
  dmPeer = null;
  dmLastId = null;
  dmUnreadKnown = null;
  dmUnread = 0;
  dmThreadCount = null;
  $('dmThreads').innerHTML = '';
  $('dmLog').innerHTML = '';
  $('dmTitle').textContent = tx('Choisis une conversation');
  $('dmInput').value = '';
  $('dmInput').disabled = true;
  $('dmSend').disabled = true;
  $('dmBadge').hidden = true;
  renderDmState();
  showDmRoute();
  document.querySelector('.mainnav a[data-nav="club"]').setAttribute('href', '#/club');
  renderClubBadge();
}

async function refreshThreads() {
  if (!currentUser) return;
  let data;
  try { data = await api('direct-messages', 'threads'); } catch (e) { return; }
  if (!currentUser) return;
  if (dmUnreadKnown && dmUnreadKnown.userId === currentUser.id && data.unreadTotal > dmUnreadKnown.total) playSound('notify');
  dmUnreadKnown = { userId: currentUser.id, total: data.unreadTotal };
  dmThreadCount = data.threads.length;
  renderDmState();
  const box = $('dmThreads');
  box.innerHTML = '';
  for (const t of data.threads) {
    const b = document.createElement('button');
    b.className = 'th' + (dmPeer && t.peer.id === dmPeer.id ? ' active' : '');
    b.innerHTML = '<span><strong>' + esc(t.peer.pseudo) + '</strong><br><span class="small">' +
      esc(String(t.last.text).slice(0, 28)) + '</span></span>' +
      (t.unread ? '<span class="badge">' + t.unread + '</span>' : '');
    b.addEventListener('click', () => go(dmPath(t.peer.pseudo)));
    box.appendChild(b);
  }
  const badge = $('dmBadge');
  dmUnread = data.unreadTotal > 0 && !inClub('messages') ? data.unreadTotal : 0;
  if (dmUnread) { badge.textContent = dmUnread > 9 ? '9+' : dmUnread; badge.hidden = false; }
  else badge.hidden = true;
  renderClubBadge();
}
setInterval(() => { if (!document.hidden && currentUser) refreshThreads(); }, 8000);

/* Ouvre la conversation avec peerPseudo ; si ce joueur n'existe pas, l'adresse revient à la conversation
   précédente. */
async function openThread(peerPseudo) {
  if (!requirePseudo({ kind: 'message', name: peerPseudo })) return;   // l'adresse, relue, rouvre la conversation
  try { dmPeer = (await api('direct-messages', 'open', { pseudo: peerPseudo })).peer; }
  catch (e) {
    notifyClub(e.message);
    showDmRoute();
    return;
  }
  showDmRoute();
  dmLastId = null;
  renderDmState();
  $('dmTitle').textContent = tx('Conversation avec {0}', dmPeer.pseudo);
  /* Le serveur refuse l'envoi à un invité (403) : le champ le dit au lieu d'attendre l'erreur. */
  const guest = !isRegistered();
  $('dmInput').disabled = guest;
  $('dmSend').disabled = guest;
  $('dmInput').placeholder = guest ? tx('Crée un compte pour écrire en privé.') : tx('Message privé…');
  await refreshDm();
  refreshThreads();
}

async function refreshDm() {
  if (!dmPeer || !currentUser) return;
  const peerId = dmPeer.id;
  let res;
  try { res = await api('direct-messages', 'conversation', dmLastId === null ? { peerId } : { peerId, known: dmLastId }); } catch (e) { return; }
  if (res.unchanged || !dmPeer || dmPeer.id !== peerId) return;
  const newest = res.messages.length ? res.messages[res.messages.length - 1] : null;
  const last = newest ? newest.id : 0;
  if (last === dmLastId) return;
  /* Message reçu dans la conversation ouverte (pas au premier affichage, ni pour ses propres envois). */
  if (dmLastId !== null && newest && newest.author.id !== (currentUser && currentUser.id)) playSound('notify');
  dmLastId = last;
  renderChatLog($('dmLog'), chatEntries(res.messages));
}
setInterval(() => { if (!document.hidden && inClub('messages') && dmPeer) refreshDm(); }, 3000);

$('dmNewBtn').addEventListener('click', () => {
  const v = $('dmNewPeer').value.trim();
  if (v) { $('dmNewPeer').value = ''; go(dmPath(v)); }
});
$('dmSend').addEventListener('click', sendDm);
$('dmInput').addEventListener('keydown', e => { if (e.key === 'Enter') sendDm(); });
async function sendDm() {
  if (!dmPeer || !requirePseudo({ kind: 'message', name: dmPeer.pseudo })) return;
  const v = $('dmInput').value.trim();
  if (!v) return;
  $('dmInput').value = '';
  /* Message refusé : le texte revient dans le champ. */
  try { await api('direct-messages', 'send', { peerId: dmPeer.id, text: v }); } catch (e) { if (!$('dmInput').value) $('dmInput').value = v; notifyClub(e.message); }
  await refreshDm();
}
