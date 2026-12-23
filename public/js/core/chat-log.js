'use strict';

/* Les fils sont redessinés à chaque relève : seuls les messages arrivés depuis le dernier dessin du même fil
   (ceux qui suivent le dernier déjà affiché) glissent en place. Un redessin pendant leur entrée la poursuit. */
const MSG_IN_MS = 380;   // durée de msg-in (styles.css)
const chatKey = m => (m.from || '') + '|' + (m.ts || '') + '|' + m.text;

/* Un défi se propose en message : l'adresse d'une partie ou d'un tournoi du site, et elle seule, devient un lien, qui
   s'ouvre dans l'application. html est déjà échappé ; rien d'autre n'y devient cliquable. */
function linkGames(html, origin) {
  return html.split(origin).reduce((done, rest) => {
    const m = /^\/(partie\/g|tournoi\/t)([0-9a-f]{12})(?![0-9a-z])/.exec(rest);
    return done + (m ? '<a href="#' + m[0] + '">' + origin + m[0] + '</a>' + rest.slice(m[0].length) : origin + rest);
  });
}

function renderChatLog(el, log) {
  const lastShown = el.dataset.lastKey;
  const seen = lastShown ? log.findIndex(m => chatKey(m) === lastShown) : -1;
  if (seen >= 0 && seen < log.length - 1) el.newMsgs = { keys: new Set(log.slice(seen + 1).map(chatKey)), at: Date.now() };
  el.dataset.lastKey = log.length ? chatKey(log[log.length - 1]) : '';
  const since = el.newMsgs ? Date.now() - el.newMsgs.at : Infinity;
  el.innerHTML = '';
  log.forEach(m => {
    const d = document.createElement('div');
    if (m.sys) {
      d.className = 'msg sys';
      d.textContent = '— ' + m.text;
    } else {
      d.className = 'msg';
      d.innerHTML = '<span class="from' + (m.from === pseudo ? ' me' : '') + '">' + esc(m.from || '?') +
        '</span><span class="time">' + fmtTime(m.ts) + '</span><br>' + linkGames(esc(m.text), location.origin);
    }
    if (since < MSG_IN_MS && el.newMsgs.keys.has(chatKey(m))) {
      d.classList.add('msg-new');
      d.style.animationDelay = -since + 'ms';
    }
    el.appendChild(d);
  });
  el.scrollTop = el.scrollHeight;
}

/* Messages du serveur { author: { pseudo }, text, createdAt } au format de renderChatLog. */
function chatEntries(messages) {
  return messages.map(m => ({ from: m.author.pseudo, text: m.text, ts: m.createdAt }));
}
