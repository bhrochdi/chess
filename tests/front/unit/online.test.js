// Deux parties et des réponses dont le test choisit l'ordre d'arrivée.
const clicks = new Map();
const pending = [];
let confirmResign;
Object.assign(globalThis, {
  currentUser: { id: 'alice' }, currentView: 'online',
  $: id => ({ style: {}, addEventListener: (event, fn) => clicks.set(id + ':' + event, fn) }),
  document: { addEventListener() {} },
  addEventListener() {},
  defineRoute() {}, ServerBoard: () => ({ clearSel() {} }),
  setInterval: () => 1, clearInterval() {}, playSounds() {},
  askConfirm: () => new Promise(resolve => { confirmResign = resolve; }),
  api: (resource, action, data) => {
    if (resource === 'game-comments') return Promise.resolve({ unchanged: true });
    return new Promise((resolve, reject) => pending.push({ action, id: data.id, resolve, reject }));
  }
});
loadScript('public/js/views/online.js');
renderOnline = () => {};
const playing = id => ({ id, moves: [], status: 'playing', version: '0' });
async function receive(request, id) {
  request.resolve({ game: playing(id) });
  await Promise.resolve();
}

async function openReady(id) {
  closeOnlineGame(false);
  openOnlineGame(id);
  await receive(pending.shift(), id);
}

test('une lecture tardive ne remplace pas la partie nouvellement ouverte', async () => {
  openOnlineGame('A');
  const a = pending.shift();
  openOnlineGame('B');
  await receive(pending.shift(), 'B');
  await receive(a, 'A');
  assertEqual(OR.id, 'B');
});

test('une ancienne écriture ne remplace pas le plateau et ne libère pas la requête en cours', async () => {
  await openReady('B');
  const old = onlineRequest('offerDraw');
  const offer = pending.shift();
  openOnlineGame('C');
  await receive(pending.shift(), 'C');
  const current = onlineRequest('move', { uci: 'e2e4', ply: 0 });
  const move = pending.shift();
  await receive(offer, 'B');
  await old;
  assertEqual([move.id, OR.id, onlineBusy], ['C', 'C', true]);
  await receive(move, 'C');
  await current;
});

test('un conflit tardif ne relit pas la nouvelle partie', async () => {
  await openReady('C');
  const old = onlineRequest('move');
  const move = pending.shift();
  openOnlineGame('D');
  await receive(pending.shift(), 'D');
  move.reject({ status: 409 });
  await old;
  assertEqual([OR.id, pending.length], ['D', 0]);
});

test('une confirmation d’abandon ne suit pas le joueur sur un autre plateau', async () => {
  await openReady('D');
  const dialog = clicks.get('btnResign:click')();
  openOnlineGame('E');
  await receive(pending.shift(), 'E');
  confirmResign(true);
  await dialog;
  assertEqual([OR.id, pending.length], ['E', 0]);
});

test('retirer un défi attend sa lecture et empêche une nouvelle requête pendant le retrait', async () => {
  openOnlineGame('defi');
  const read = pending.shift();
  const refresh = onlinePage.refresh;
  const cancelled = cancelChallenge('defi', onlinePage);
  confirmResign(true);
  await Promise.resolve();
  syncOnline();
  assertEqual(pending.length, 0);
  await receive(read, 'defi');
  await refresh;
  const cancel = pending.shift();
  assertEqual([cancel.action, cancel.id], ['cancel', 'defi']);
  syncOnline();
  assertEqual(pending.length, 0);
  cancel.resolve({});
  assertEqual(await cancelled, true);
});
