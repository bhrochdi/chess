'use strict';
/* ===================== Tuiles de choix =====================
   Habillage d'un <select> masqué visuellement : il reste la source de vérité, et le contrôle que lisent le
   clavier et les lecteurs d'écran. Chaque <option> donne une tuile (data-tile, data-tile-sub,
   data-tile-glyph) dans le conteneur [data-tiles-for="<id du select>"]. Un clic règle select.value et
   déclenche « change », exactement comme un choix fait dans la liste. */

/* Remet la tuile active en accord avec select.value, après une affectation faite par programme
   (qui ne déclenche pas « change »). */
function syncChoiceTiles(sel) {
  const box = document.querySelector('[data-tiles-for="' + sel.id + '"]');
  if (!box) return;
  for (const tile of box.children) tile.classList.toggle('active', tile.dataset.value === sel.value);
}

document.querySelectorAll('[data-tiles-for]').forEach(box => {
  const sel = $(box.dataset.tilesFor);
  const span = (cls, text) => {
    const s = document.createElement('span');
    s.className = cls;
    s.textContent = text;
    return s;
  };
  for (const o of sel.options) {
    const tile = document.createElement('button');
    tile.type = 'button';
    tile.className = 'tile';
    tile.tabIndex = -1;                 // au clavier, le choix se fait dans le <select>
    tile.dataset.value = o.value;
    tile.title = o.textContent;
    if (o.dataset.tileGlyph) tile.appendChild(span('tile-glyph', o.dataset.tileGlyph));
    tile.appendChild(span('tile-val', o.dataset.tile || o.textContent));
    if (o.dataset.tileSub) tile.appendChild(span('tile-sub', o.dataset.tileSub));
    tile.addEventListener('click', () => {
      if (sel.value === o.value) return;      // même option : la liste ne déclencherait rien non plus
      sel.value = o.value;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
    box.appendChild(tile);
  }
  box.setAttribute('aria-hidden', 'true');    // doublon visuel du <select>, déjà annoncé
  sel.addEventListener('change', () => syncChoiceTiles(sel));
  syncChoiceTiles(sel);
});
