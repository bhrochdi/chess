'use strict';

/* La mesure est indépendante de la session du joueur. Un échec ne bloque jamais le jeu. */
(() => {
  const box = $('cookiePanel');
  const status = $('cookieStatus');
  const edit = $('cookieEdit');
  const yes = $('cookieYes');
  const no = $('cookieNo');
  let allowed = null;
  let revision = 0;

  function show() {
    box.hidden = false;
    $('cookieLater').textContent = allowed === null ? tx('Continuer sans choisir') : tx('Fermer sans modifier');
    $('cookieDetails').open = allowed !== null;
    status.textContent = allowed === null ? '' :
      (allowed ? tx('Mesure actuellement activée.') : tx('Mesure actuellement désactivée.'));
  }

  async function count() {
    if (allowed !== true) return;
    const screen = innerWidth < 680 ? 'mobile' : innerWidth < 1024 ? 'tablet' : 'desktop';
    try { await api('cookies', 'visit', { screen }); } catch { /* Aucun suivi de remplacement. */ }
  }

  async function choose(value) {
    ++revision;
    yes.disabled = no.disabled = true;
    try {
      await api('cookies', 'choose', { allowed: value });
      allowed = (await api('cookies', 'status')).allowed;
      if (allowed !== value) {
        status.textContent = tx('Le navigateur n’a pas enregistré ton choix. Vérifie tes paramètres de cookies.');
        return;
      }
      box.hidden = true;
      edit.textContent = tx('Gérer les cookies');
      edit.focus({ preventScroll: true });
      if (allowed) count();
    } catch {
      status.textContent = tx('Choix non enregistré. Réessaie ou vérifie ta connexion.');
    } finally {
      yes.disabled = no.disabled = false;
    }
  }

  edit.addEventListener('click', () => {
    ++revision;
    show();
    no.focus();
  });
  $('cookieLater').addEventListener('click', () => {
    ++revision;
    box.hidden = true;
    edit.focus({ preventScroll: true });
  });
  yes.addEventListener('click', () => choose(true));
  no.addEventListener('click', () => choose(false));
  api('cookies', 'status').then(r => {
    if (revision) return;
    allowed = r.allowed;
    if (allowed === null) show();
    else if (allowed) count();
  }).catch(() => { if (!revision) show(); });
})();
