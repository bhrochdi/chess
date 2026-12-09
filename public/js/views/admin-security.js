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
    title.textContent = 'Source ' + row.source.slice(0, 10) + (row.own ? ' · ton réseau' : '');
    const info = document.createElement('p');
    info.className = 'small';
    info.textContent = row.recent + ' en 15 min · ' + row.failures + ' en 24 h' +
      (row.lastAt ? ' · dernier échec le ' + new Date(row.lastAt).toLocaleString('fr-FR') : '');
    text.append(title, info);
    const state = document.createElement('span');
    state.className = 'security-state ' + (blocked ? 'blocked' : alert ? 'alert' : '');
    state.textContent = blocked ? 'Bloquée jusqu’au ' + new Date(row.until).toLocaleString('fr-FR') :
      row.recent >= automaticLimit ? 'Seuil automatique atteint' : alert ? 'À examiner' : 'Sous le seuil';
    item.append(text, state);
    if (blocked || (alert && !row.own)) {
      const button = adminBtn(blocked ? 'Débloquer' : 'Bloquer 1 h', () => changeSource(row, button), blocked ? '' : 'danger');
      item.append(button);
    }
    list.append(item);
  }
}

function renderAudience(audience) {
  const box = $('audienceBars');
  const total = audience.mobile + audience.tablet + audience.desktop;
  box.replaceChildren();
  for (const [key, label] of [['mobile', 'Mobile'], ['tablet', 'Tablette'], ['desktop', 'Ordinateur']]) {
    const row = document.createElement('div');
    const bar = document.createElement('progress');
    bar.max = total || 1;
    bar.value = audience[key];
    bar.setAttribute('aria-label', label);
    row.append(label, bar, String(audience[key]));
    box.append(row);
  }
}

async function refreshSecurity(message = '') {
  if (!isAdmin()) return;
  const request = ++securityRequest;
  const user = currentUser;
  $('securityRefresh').disabled = true;
  $('securityStatus').textContent = 'Actualisation…';
  try {
    const data = await api('security', 'dashboard');
    if (request !== securityRequest || currentUser !== user || !isAdmin()) return;
    securityReport = data;
    $('securityStats').innerHTML = statCard(Number(data.recent), 'Échecs · 15 min') +
      statCard(Number(data.failures), 'Échecs · 24 h') + statCard(Number(data.distinctSources), 'Sources · 24 h') +
      statCard(Number(data.blocked), 'Blocages manuels actifs');
    $('securityHelp').textContent = 'Les 30 sources les plus actives et tous les blocages en cours. À examiner dès ' +
      data.minFailures + ' échecs en 24 h. Limite automatique de ' + data.automaticLimit + ' échecs par source en 15 min.';
    renderSecuritySources();
    renderAudience(data.audience);
    $('securityData').hidden = false;
    $('securityStatus').textContent = message + 'Mis à jour à ' + fmtTime(data.at);
  } catch (e) {
    if (request !== securityRequest) return;
    if (e.status === 403) { location.reload(); return; }
    securityReport = null;
    $('securityData').hidden = true;
    $('securityStatus').textContent = message + 'Données indisponibles. ' + e.message;
  } finally {
    if (request === securityRequest) $('securityRefresh').disabled = false;
  }
}

async function changeSource(row, button) {
  const block = row.until === null;
  const ok = await askConfirm((block ? 'Bloquer' : 'Débloquer') + ' la source ' + row.source.slice(0, 10) + ' ?',
    block ? 'Tous les joueurs du même réseau seront concernés pendant une heure. Les sessions ouvertes restent actives.' :
      'Les limites automatiques de connexion restent en vigueur.');
  if (!ok || !isAdmin() || !button.isConnected) return;
  button.disabled = true;
  try {
    await api('security', 'block', { source: row.source, blocked: block });
    await refreshSecurity(block ? 'Source bloquée. ' : 'Blocage levé. ');
    await reloadSecurityJournal();
  } catch (e) { alert(e.message); }
  finally { button.disabled = false; }
}

async function revokeSessions(user) {
  const ok = await askConfirm('Déconnecter ' + user.pseudo + ' ?', 'Toutes ses sessions seront fermées dès la prochaine requête. Son mot de passe restera valable.');
  if (!ok || !isAdmin()) return;
  try {
    await api('security', 'revoke', { targetId: user.id });
    await reloadSecurityJournal();
    alert('Sessions révoquées pour ' + user.pseudo + '.');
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
