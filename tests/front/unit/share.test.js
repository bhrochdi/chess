// Liens de partage (js/core/share.js) : adresses pures, sans page ni réseau.
globalThis.location = { origin: 'https://le-cercle.space' };
loadScript('public/js/core/share.js');

test('l’adresse publique d’une partie ou d’un tournoi', () => {
  assertEqual(sharePageUrl('partie', 'g1a2b'), 'https://le-cercle.space/partie/g1a2b');
  assertEqual(sharePageUrl('tournoi', 'a b/c'), 'https://le-cercle.space/tournoi/a%20b%2Fc');
});

test('en anglais, on partage la page anglaise', () => {
  setLang('en');
  try {
    assertEqual(sharePageUrl('partie', 'g1a2b'), 'https://le-cercle.space/en/game/g1a2b');
    assertEqual(sharePageUrl('tournoi', 't1'), 'https://le-cercle.space/en/tournament/t1');
  } finally { setLang('fr'); }
});

test('les trois adresses de partage encodent le texte et le lien', () => {
  const urls = shareLinkUrls('https://le-cercle.space/partie/g1', 'Je te défie & toi ?');
  assertEqual(urls.whatsapp, 'https://wa.me/?text=Je%20te%20d%C3%A9fie%20%26%20toi%20%3F%20https%3A%2F%2Fle-cercle.space%2Fpartie%2Fg1');
  assertEqual(urls.facebook, 'https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fle-cercle.space%2Fpartie%2Fg1');
  assertEqual(urls.x, 'https://x.com/intent/post?text=Je%20te%20d%C3%A9fie%20%26%20toi%20%3F&url=https%3A%2F%2Fle-cercle.space%2Fpartie%2Fg1');
});
