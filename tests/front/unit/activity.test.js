const headers = [], listeners = {};
Object.assign(globalThis, {
  document: { hidden: false },
  window: { addEventListener(name, fn) { listeners[name] = fn; } },
  fetch: async (url, init) => {
    headers.push(init.headers);
    return {ok:true, json:async () => ({ok:true})};
  },
});
loadScript('public/js/core/api.js');

test('Le polling seul ne maintient pas la connexion', async () => {
  await api('auth', 'heartbeat');
  listeners.keydown();
  await api('cookies', 'status');
  await api('auth', 'heartbeat');
  await api('auth', 'heartbeat');
  assertEqual(headers.map(h => h['X-LC-Active'] || ''), ['', '', '1', '']);
});
