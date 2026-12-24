'use strict';

let securityRequest = 0;
let securityReport = null;

function clearSecurity() {
  ++securityRequest;
  securityReport = null;
  $('securityData').hidden = true;
  $('securityRefresh').disabled = false;
  $('securityFilter').value = 'all';
}

function renderSecuritySources() {
  if (!securityReport || !isAdmin()) return;
  const { sources, minFailures, automaticLimit } = securityReport;
  const filter = $('securityFilter').value;
  const list = $('securityList');
  list.replaceChildren();
  for (const row of sources) {
    const blocked = row.until !== null;
    const alert = row.failures >= minFailures;
    if ((filter === 'blocked' && !blocked) || (filter === 'risk' && (!alert || blocked))) continue;
    const item = document.createElement('div');
    item.className = 'item security-row';
    const text = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = tx('Source {0}', row.source.slice(0, 10)) + (row.own ? ' · ' + tx('ton réseau') : '');
    const info = document.createElement('p');
    info.className = 'small';
    info.textContent = tx('{0} en 15 min · {1} en 24 h', row.recent, row.failures) +
      (row.lastAt ? ' · ' + tx('dernier échec le {0}', new Date(row.lastAt).toLocaleString(langInfo().locale)) : '');
    text.append(title, info);
    const state = document.createElement('span');
    state.className = 'security-state ' + (blocked ? 'blocked' : alert ? 'alert' : '');
    state.textContent = blocked ? tx('Bloquée jusqu’au {0}', new Date(row.until).toLocaleString(langInfo().locale)) :
      row.recent >= automaticLimit ? tx('Seuil automatique atteint') : alert ? tx('À examiner') : tx('Sous le seuil');
    item.append(text, state);
    if (blocked || (alert && !row.own)) {
      const button = adminBtn(blocked ? tx('Débloquer') : tx('Bloquer 1 h'), () => changeSource(row, button), blocked ? '' : 'danger');
      item.append(button);
    }
    list.append(item);
  }
}

function renderAudience(audience) {
  const box = $('audienceBars');
  const total = audience.mobile + audience.tablet + audience.desktop;
  box.replaceChildren();
  for (const [key, label] of [['mobile', tx('Mobile')], ['tablet', tx('Tablette')], ['desktop', tx('Ordinateur')]]) {
    const row = document.createElement('div');
    const bar = document.createElement('progress');
    bar.max = total || 1;
    bar.value = audience[key];
    bar.setAttribute('aria-label', label);
    row.append(label, bar, String(audience[key]));
    box.append(row);
  }
}

/* done : la phrase qui dit ce qui vient d'être fait, montrée devant l'heure de mise à jour. */
async function refreshSecurity(done = '') {
  if (!isAdmin()) return;
  const request = ++securityRequest;
  const user = currentUser;
  $('securityRefresh').disabled = true;
  $('securityStatus').textContent = tx('Actualisation…');
  try {
    const data = await api('security', 'dashboard');
    if (request !== securityRequest || currentUser !== user || !isAdmin()) return;
    securityReport = data;
    $('securityStats').innerHTML = statCard(Number(data.recent), tx('Échecs · 15 min')) +
      statCard(Number(data.failures), tx('Échecs · 24 h')) + statCard(Number(data.distinctSources), tx('Sources · 24 h')) +
      statCard(Number(data.blocked), tx('Blocages manuels actifs'));
    $('securityHelp').textContent = tx('Les 30 sources les plus actives et tous les blocages en cours. À examiner dès {0} échecs en 24 h. Limite automatique de {1} échecs par source en 15 min.',
      data.minFailures, data.automaticLimit);
    renderSecuritySources();
    renderAudience(data.audience);
    $('securityData').hidden = false;
    $('securityStatus').textContent = [done, tx('Mis à jour à {0}', fmtTime(data.at))].join(' ').trim();
  } catch (e) {
    if (request !== securityRequest) return;
    if (e.status === 403) { location.reload(); return; }
    securityReport = null;
    $('securityData').hidden = true;
    $('securityStatus').textContent = [done, tx('Données indisponibles.'), e.message].join(' ').trim();
  } finally {
    if (request === securityRequest) $('securityRefresh').disabled = false;
  }
}

async function changeSource(row, button) {
  const block = row.until === null;
  const name = row.source.slice(0, 10);
  const ok = await askConfirm(block ? tx('Bloquer la source {0} ?', name) : tx('Débloquer la source {0} ?', name),
    block ? tx('Tous les joueurs du même réseau seront concernés pendant une heure. Les sessions ouvertes restent actives.') :
      tx('Les limites automatiques de connexion restent en vigueur.'));
  if (!ok || !isAdmin() || !button.isConnected) return;
  button.disabled = true;
  try {
    await api('security', 'block', { source: row.source, blocked: block });
    await refreshSecurity(block ? tx('Source bloquée.') : tx('Blocage levé.'));
    await reloadSecurityJournal();
  } catch (e) { alert(e.message); }
  finally { button.disabled = false; }
}

async function revokeSessions(user) {
  const ok = await askConfirm(tx('Déconnecter {0} ?', user.pseudo),
    tx('Toutes ses sessions seront fermées dès la prochaine requête. Son mot de passe restera valable.'));
  if (!ok || !isAdmin()) return;
  try {
    await api('security', 'revoke', { targetId: user.id });
    await reloadSecurityJournal();
    alert(tx('Sessions révoquées pour {0}.', user.pseudo));
  } catch (e) { alert(e.message); }
}

async function reloadSecurityJournal() {
  const user = currentUser;
  try {
    const result = await api('admin', 'journal');
    if (currentUser === user && isAdmin()) renderAdminLog(result.entries);
  } catch { /* Journal relu à la prochaine ouverture de l’administration. */ }
}

$('securityFilter').addEventListener('change', renderSecuritySources);
$('securityRefresh').addEventListener('click', () => refreshSecurity());
