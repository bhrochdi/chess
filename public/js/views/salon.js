'use strict';
/* ============================================================
   SALONS (#/club/salons) — lecture et envoi (api/rooms.php)
============================================================ */
let salonRoomId = 'general';
let salonLastId = null;      // dernier message affiché du salon actif
let salonSeenId = null;      // dernier message vu dans le sous-onglet Salons (badge) : 0 pour un salon vide, null sans référence
let salonMessages = [];      // derniers messages reçus du salon actif
let salonKnown = null;       // leur dernier identifiant, renvoyé au serveur : null avant la première réponse, 0 pour un salon vide
let salonUnread = 0;         // nombre affiché par la pastille du sous-onglet (0 si masquée)

function populateSalonSelector(rooms) {
  if (!rooms.some(r => r.id === salonRoomId)) salonRoomId = rooms.some(r => r.id === 'general') ? 'general' : (rooms[0] ? rooms[0].id : 'general');
  const sel = $('salonRoomSel');
  sel.innerHTML = '';
  for (const r of rooms) {
    const o = document.createElement('option');
    o.value = r.id;
    o.textContent = r.name;
    if (r.id === salonRoomId) o.selected = true;
    sel.appendChild(o);
  }
  const active = rooms.find(r => r.id === salonRoomId);
  $('salonDesc').textContent = active ? active.description : '';
}

async function refreshSalon() {
  try {
    populateSalonSelector((await api('rooms', 'list')).rooms);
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
  }
  if (inClub('salons')) salonSeenId = last;
  else if (salonSeenId !== null) updateSalonBadge(messages.filter(m => m.id > salonSeenId).length);
  else salonSeenId = last;
  $('salonOnline').textContent = '· ' + (await onlinePlayers()).length + ' en ligne';
}

function updateSalonBadge(n) {
  const b = $('salonBadge');
  salonUnread = n > 0 && !inClub('salons') ? n : 0;
  if (salonUnread) { b.textContent = n > 9 ? '9+' : n; b.hidden = false; }
  else b.hidden = true;
  renderClubBadge();
}
/* Relu dans le sous-onglet Salons, et sur l'accueil pour que la pastille du Club y reste à jour. */
setInterval(() => { if (!document.hidden && (inClub('salons') || currentView === 'play')) refreshSalon(); }, 3000);

/* Changement de salon : on repart d'une base propre (pas de faux badge). */
$('salonRoomSel').addEventListener('change', e => {
  salonRoomId = e.target.value;
  salonLastId = null;
  salonSeenId = null;
  salonMessages = [];
  salonKnown = null;
  $('salonLog').innerHTML = '';
  updateSalonBadge(0);
  refreshSalon();
});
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
