'use strict';
/* -------- Partage : WhatsApp, Facebook, X et copie du lien --------
   On partage l'adresse d'une page publique du serveur (/partie/<id>, /tournoi/<id>, et leurs adresses anglaises) :
   c'est elle qui porte le titre et l'image d'aperçu, que le fragment « #/ » de l'application ne peut pas porter. */

/* Adresse publique d'une partie ou d'un tournoi : « partie » ou « tournoi » et l'identifiant. */
function sharePageUrl(kind, id) {
  const pages = langInfo().pages || {};
  return location.origin + '/' + (pages[kind] || kind) + '/' + encodeURIComponent(id);
}

/* Les trois adresses de partage d'un lien accompagné d'un texte. */
function shareLinkUrls(url, text) {
  return {
    whatsapp: 'https://wa.me/?text=' + encodeURIComponent(text + ' ' + url),
    facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url),
    x: 'https://x.com/intent/post?text=' + encodeURIComponent(text) + '&url=' + encodeURIComponent(url)
  };
}

/* Copie, et le dit sur le bouton pendant deux secondes. */
async function copyLink(button, url) {
  let shown = tx('Copie impossible');
  try { await navigator.clipboard.writeText(url); shown = tx('Lien copié'); } catch (_) { /* presse-papiers refusé */ }
  button.textContent = shown;
  setTimeout(() => { button.textContent = tx('Copier le lien'); }, 2000);
}

/* Remplit `box` avec la rangée de boutons ; remplace son contenu s'il y en avait une. */
function renderShare(box, { url, text, label }) {
  const urls = shareLinkUrls(url, text);
  box.innerHTML = '';
  const row = document.createElement('div');
  row.className = 'share';
  row.setAttribute('role', 'group');
  row.setAttribute('aria-label', label);
  row.innerHTML = '<span class="share-label">' + esc(label) + '</span>' +
    [['WhatsApp', urls.whatsapp], ['Facebook', urls.facebook], ['X', urls.x]].map(([name, href]) =>
      '<a class="share-link" href="' + esc(href) + '" target="_blank" rel="noopener noreferrer" aria-label="' + tx('Partager sur {0}', name) + '">' + name + '</a>'
    ).join('');
  const copy = document.createElement('button');
  copy.type = 'button';
  copy.className = 'share-link';
  copy.textContent = tx('Copier le lien');
  copy.addEventListener('click', () => copyLink(copy, url));
  row.appendChild(copy);
  box.appendChild(row);
}
