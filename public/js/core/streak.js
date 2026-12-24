'use strict';
/* ============================================================
   SÉRIE — ce que l'écran dit du problème du jour et de la série. Le serveur juge et compte (src/Puzzle/) ; ici, la
   semaine à dessiner et les phrases. Sans DOM, testé en Node.

   Un état : { day, side, mateIn, solved, registered, streak }. solved : résolu aujourd'hui, compté ou non ;
   streak : { current, best } d'un compte inscrit, sinon null.
============================================================ */
const WEEK_DAYS = [tx('lundi'), tx('mardi'), tx('mercredi'), tx('jeudi'), tx('vendredi'), tx('samedi'), tx('dimanche')];

const daysText = n => txn(n, '{n} jour', '{n} jours');

/* La semaine du jour donné, du lundi au dimanche. Les jours résolus sont ceux de la série en cours, qui finit
   aujourd'hui, ou hier tant que le problème du jour n'est pas résolu. */
function streakWeek(state) {
  const today = (new Date(state.day + 'T00:00:00Z').getUTCDay() + 6) % 7;
  const length = state.streak ? state.streak.current : state.solved ? 1 : 0;
  const last = state.solved ? today : today - 1;
  return WEEK_DAYS.map((name, i) => ({ name, done: i <= last && i > last - length, today: i === today }));
}

const puzzleGoal = state =>
  tx('{0} jouent et font mat en {1}.', state.side === 'w' ? tx('Les Blancs') : tx('Les Noirs'), state.mateIn);

/* Le titre : la consigne, puis le résultat. onHome : l'accueil rappelle d'abord la série à garder. */
function puzzleTitle(state, onHome) {
  const current = state.streak ? state.streak.current : 0;
  if (state.solved) return current > 1 ? tx('{0} jours de suite\u00a0!', current) : current ? tx('Ta série commence.') : tx('Résolu\u00a0! Mat en {0}.', state.mateIn);
  return onHome && current ? tx('Garde ta série : {0}.', daysText(current)) : puzzleGoal(state);
}

function streakNote(state) {
  if (!state.registered || !state.streak) {
    return state.solved ? tx('Pas encore gardée : avec un compte gratuit, ce jour comptera.')
      : tx('Avec un compte gratuit, chaque jour résolu s’ajoute à ta série.');
  }
  const next = daysText(state.streak.current + 1);
  if (state.solved) return tx('Reviens demain pour la porter à {0} : le prochain problème arrive cette nuit.', next);
  return state.streak.current ? tx('Résous le problème d’aujourd’hui pour la porter à {0}.', next)
    : tx('Résous le problème d’aujourd’hui pour commencer une série.');
}
