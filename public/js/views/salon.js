'use strict';
/* ============================================================
   SALONS (#/club/salons) — lecture et envoi (api/rooms.php)
============================================================ */
let salonRoomId = 'general';
let salonLastId = null;      // dernier message affiché du salon actif
let salonSeenId = null;      // dernier message vu dans la rubrique Salons (badge) : 0 pour un salon vide, null sans référence
let salonMessages = [];      // derniers messages reçus du salon actif
let salonKnown = null;       // leur dernier identifiant, renvoyé au serveur : null avant la première réponse, 0 pour un salon vide
let salonUnread = 0;         // nombre affiché par la pastille de la rubrique (0 si masquée)

/* Liste des salons : redessinée seulement si elle change, pour ne pas prendre le focus toutes les 3 s. */
let salonRoomsKey = '';
function renderRooms(rooms) {
  if (!rooms.some(r => r.id === salonRoomId)) salonRoomId = rooms.some(r => r.id === 'general') ? 'general' : (rooms[0] ? rooms[0].id : 'general');
  const key = JSON.stringify([salonRoomId, rooms]);
  if (key === salonRoomsKey) return;
  salonRoomsKey = key;
  const focused = $('salonRooms').contains(document.activeElement);
  $('salonRooms').replaceChildren(...rooms.map(r => {
    const li = document.createElement('li'), b = document.createElement('button');
    b.type = 'button';
    b.textContent = '# ' + r.name;
    if (r.id === salonRoomId) b.setAttribute('aria-current', 'true');
    b.addEventListener('click', () => openRoom(r.id));
    li.appendChild(b);
    return li;
  }));
  if (focused) $('salonRooms').querySelector('[aria-current]')?.focus();
  const active = rooms.find(r => r.id === salonRoomId);
  $('salonName').textContent = active ? active.name : tx('Salon');
  $('salonDesc').textContent = active ? active.description : '';
  $('salonInput').placeholder = active ? tx('Écrire dans {0}…', active.name) : tx('Écrire au salon…');
}

async function refreshSalon() {
  try {
    renderRooms((await api('rooms', 'list')).rooms);
    const roomId = salonRoomId;
    const res = await api('rooms', 'messages', salonKnown === null ? { roomId } : { roomId, known: salonKnown });
    if (roomId !== salonRoomId) return;
    if (!res.unchanged) {
      salonMessages = res.messages;
      salonKnown = salonMessages.length ? salonMessages[salonMessages.length - 1].id : 0;
    }
  } catch (e) { return; }
  const messages = salonMessages;
  const last = messages.length ? messages[messages.length - 1].id : 0;
  if (last !== salonLastId) {
    salonLastId = last;
    renderChatLog($('salonLog'), chatEntries(messages));
    $('salonEmpty').hidden = messages.length > 0;
  }
  if (inClub('salons')) salonSeenId = last;
  else if (salonSeenId !== null) updateSalonBadge(messages.filter(m => m.id > salonSeenId).length);
  else salonSeenId = last;
}

function updateSalonBadge(n) {
  const b = $('salonBadge');
  salonUnread = n > 0 && !inClub('salons') ? n : 0;
  if (salonUnread) { b.textContent = n > 9 ? '9+' : n; b.hidden = false; }
  else b.hidden = true;
  renderClubBadge();
}
/* Relu dans la rubrique Salons, et sur l'accueil pour que la pastille du Club y reste à jour. */
setInterval(() => { if (!document.hidden && (inClub('salons') || currentView === 'play')) refreshSalon(); }, 3000);

/* Changement de salon : on repart d'une base propre (pas de faux badge). */
function openRoom(id) {
  salonRoomId = id;
  salonLastId = null;
  salonSeenId = null;
  salonMessages = [];
  salonKnown = null;
  $('salonLog').innerHTML = '';
  updateSalonBadge(0);
  refreshSalon();
}
$('salonSend').addEventListener('click', sendSalon);
$('salonInput').addEventListener('keydown', e => { if (e.key === 'Enter') sendSalon(); });
async function sendSalon() {
  const v = $('salonInput').value.trim();
  if (!v || !requirePseudo({ kind: 'chat', run: sendSalon })) return;
  $('salonInput').value = '';
  /* Message refusé (envoi trop rapide, salon archivé…) : le texte revient dans le champ. */
  try { await api('rooms', 'send', { roomId: salonRoomId, text: v }); } catch (e) { if (!$('salonInput').value) $('salonInput').value = v; notifyClub(e.message); }
  refreshSalon();
}
