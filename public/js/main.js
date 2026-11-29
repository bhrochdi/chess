'use strict';

/* ===================== Démarrage ===================== */
(async function boot() {
  await loadSession();
  if (pseudo) { heartbeat(); refreshThreads(); }
  startRouting();     // vue de l'adresse d'arrivée, l'accueil par défaut
  refreshSalon();     // pastille du salon, quelle que soit la vue
})();
