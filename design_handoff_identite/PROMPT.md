# Prompt Claude Code — appliquer l'identité « Le Cercle » (encre & violet)

> Copier ce dossier dans le dépôt sous `design_handoff_identite/`, puis coller le texte ci-dessous dans Claude Code.

---

Tu travailles sur le dépôt **LeCercle** (PHP + JS vanilla, sans build). Objectif : remplacer l'habillage actuel (4 thèmes commutables bois / clair / marbre / nocturne, polices à empattements, dégradés, grain) par **une identité unique, moderne et plate** : « encre & violet ». Les fichiers de référence sont dans `design_handoff_identite/` :

- `tokens.css` : toutes les couleurs, polices, rayons et ombres (variables `--lc-*`). C'est la source de vérité, n'invente aucune autre couleur.
- `logo.svg` (fond clair), `logo-blanc.svg` (fond encre), `logo-marque.svg` (icône carrée / favicon).

## Règles absolues

1. **Ne modifie pas la logique** : moteur d'échecs, IA, appels API, PHP, SQL.
2. **Conserve tous les `id`, `data-*` et noms de classes** lus par le JS : `.view`, `.active`, `.show`, `.item`, `.actions`, `.primary`, `.danger`, `.sq`, `.light`, `.dark`, `.lastmove`, `.selected`, `.in-check`, `.move-hint`, `.capture-hint`, `.piece-w`, `.piece-b`, `.clock`, `.running`, `.flag`, `.who`, `.num`, `.ply`, `.latest`, `.pick`, `.msg`, `.sys`, `.from`, `.me`, `.th`, `.badge`, `.outcome.win/.loss/.draw`, `.toolbar`, `.list`, `.history`, `.chatlog`, `.chatinput`, `.stat-card`, `.admin-table`, `.role-badge`, `.ban-badge`, `[data-cap]`, `[data-score]`, `[data-view]`, `[data-empty]`.
3. Le JS écrit des styles en ligne avec `var(--check)`, `var(--gold)`, `var(--gold-deep)`, `var(--gold-bright)`, `var(--muted)`, `var(--panel-edge)` (voir `tournament-view.js`, `local.js`, `online.js`, `index.html`). **Garde ces noms comme alias** vers les nouveaux jetons (voir étape 3) plutôt que de toucher au JS.
4. Pas de dégradés, pas de textures ni de bruit, pas de `backdrop-filter`, pas d'émoji dans l'interface. Les transitions sont sobres (120 ms sur `background`, `border-color`, `color`).

## Phase 1 : le thème (un commit)

### 1. Fichiers
- Copie `design_handoff_identite/tokens.css` vers `public/css/tokens.css`.
- Copie les trois SVG vers `public/img/`. Utilise `logo-marque.svg` comme favicon.

### 2. `public/index.html` (`<head>` et en-tête)
- Supprime `<script src="js/theme-init.js">`, le `<script src="js/theme-switcher.js">` et l'attribut `data-theme` de `<html>`. Supprime ensuite les fichiers `theme-init.js` et `theme-switcher.js`. Laisse `design_handoff_themes/` en archive, sans le charger.
- Remplace les deux `<link>` Google Fonts par un seul :
  `https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap`
- Charge `css/tokens.css` **avant** `css/styles.css`.
- Remplace le contenu de `<header>` (le bloc `.theme-switch`, le `h1` avec ♞, le `p` et la `.rule`) par une **barre supérieure collante**, hauteur `var(--lc-nav-h)` (60 px), fond `var(--lc-nav)`, `padding: 0 24px`, en flex. Elle contient de gauche à droite :
  - la marque : le SVG de `logo-blanc.svg` en ligne à 30 px, puis le mot « le » en Bricolage 500 couleur `--lc-text-on-nav` suivi de « cercle » en Bricolage 700 blanc, 20 px, `letter-spacing: -0.03em` ;
  - le `<nav>` existant, **déplacé dans le header** avec ses boutons et leurs `data-view`, `id` et badges intacts. Ajoute une icône SVG Lucide 16 px en ligne avant chaque libellé (`house`, `cpu`, `swords`, `coffee`, `mail`, `trophy`, `shield`) et retire « ⚙ » du bouton admin ;
  - un espace flexible, puis le nombre de joueurs en ligne (petit point `--lc-succes-500` + chiffre en Geist Mono, couleur `--lc-text-on-nav`) et une pastille utilisateur (avatar rond 30 px fond `--lc-violet-500` avec initiales, puis le pseudo). Si ces infos n'existent pas déjà dans le DOM, mets des emplacements avec un `id`, sans brancher de JS.
- Retire les émoji des titres et boutons : ℹ️ 💬 ☕ ✉️ 🏆 ⚙ 🧹 ♟ ⚔ 👁 ➤. Les boutons « envoyer » (➤) deviennent une icône Lucide `send`. Laisse le texte tel quel.

### 3. `public/css/styles.css` : réécriture complète
Supprime tout : le `:root` bois, les 4 blocs `:root[data-theme=…]`, les ajustements par thème, `.theme-switch`, `body::before` (grain), `.rule`, les `::before` de texture des cases. Écris ensuite une seule feuille qui suit ces règles.

**Alias de compatibilité** (en tête de fichier) :
```css
:root {
  --check: var(--lc-danger-500);
  --gold: var(--lc-violet-600);
  --gold-bright: var(--lc-violet-700);
  --gold-deep: var(--lc-violet-300);
  --muted: var(--lc-text-muted);
  --panel-edge: var(--lc-border);
  --green: var(--lc-succes-600);
}
```

**Base**
- `body` : fond `--lc-page`, texte `--lc-text-body`, `font-family: var(--lc-font)`, 14 px, interligne 1.5, `padding: 0`. Les `.view` font au plus `var(--lc-max)` de large, avec `padding: 32px 24px 56px`.
- Titres de page et de section : `var(--lc-font-titre)`, 600 à 700, `letter-spacing: -0.02em`. `.card h2` passe à 18 px, couleur `--lc-text-strong`, sans majuscules et sans le filet `::after`.
- `label.opt` et petites étiquettes : 11,5 px, 600, majuscules, `letter-spacing: .06em`, couleur `--lc-text-muted`.
- Données (pendules, scores, dates, notation, compteurs) : `var(--lc-font-mono)` avec `font-variant-numeric: tabular-nums`.

**Surfaces**
- `.card` : fond `--lc-card`, bordure `1px solid var(--lc-border)`, `border-radius: var(--lc-r-l)` (20 px), `padding: 20px 22px`, `box-shadow: var(--lc-ombre)`.
- `.list .item` : fond transparent, sans bordure, `border-radius: var(--lc-r-m)`, `padding: 9px 12px` ; au survol, fond `--lc-gris-50`. Le `.dot` est un point de 8 px `--lc-succes-500`, sans halo.
- Gouttières : 24 px entre les cartes (`.grid2`, `.stack`).

**Contrôles**
- `button` (par défaut, secondaire) : hauteur 36 px, `padding: 0 16px`, `border-radius: var(--lc-r-pill)`, bordure `1.5px solid var(--lc-border-strong)`, fond `--lc-card`, couleur `--lc-ink-700`, 600, 13,5 px ; au survol, fond `--lc-gris-50`.
- `button.primary` : fond `--lc-primary`, texte blanc, sans bordure ; au survol `--lc-primary-hover`.
- `button.danger` : fond `--lc-card`, bordure `--lc-danger-100`, texte `--lc-danger-600` ; au survol, fond `--lc-danger-50`.
- `:disabled` : opacité 0,45, curseur `not-allowed`, pas d'effet de survol.
- `input`, `select` : hauteur 40 px, `padding: 0 16px`, forme pilule, bordure `1.5px solid var(--lc-border-strong)`, fond blanc, texte `--lc-text-strong`. Au focus : bordure `--lc-accent` et `box-shadow: var(--lc-focus)`, sans contour. Garde la flèche du `select` (SVG) en `--lc-gris-500`.
- `:focus-visible` (boutons, cases) : `outline: 2px solid var(--lc-accent); outline-offset: 2px`.
- `.auth-tabs` devient un **interrupteur segmenté** : piste `--lc-gris-100` en pilule avec `padding: 4px` ; boutons sans bordure ; l'onglet `.active` a un fond blanc, `box-shadow: var(--lc-ombre-pop)` et le texte `--lc-ink-800`.

**Échiquier**
- `.board-wrap` : sans fond, cadre ni ombre (padding 0). `.board` : sans bordure, `border-radius: var(--lc-r-m)`, `overflow: hidden`.
- `.sq.light` : `--lc-plateau-clair`. `.sq.dark` : `--lc-plateau-fonce`. Supprime les textures.
- `.lastmove::after` : `inset: 0`, fond `var(--lc-coup)`, sans contour.
- `.selected` : `box-shadow: inset 0 0 0 3px var(--lc-accent)`.
- `.move-hint::before` : point centré de 26 %, couleur `oklch(0.2 0.03 285 / 0.28)`. `.capture-hint::before` : anneau `inset: 6%`, bordure de 4 px de la même couleur.
- `.in-check` : fond superposé `var(--lc-echec)`, sans pulsation.
- Coordonnées `.ranks` / `.files` : Geist Mono 10 px 600, `--lc-text-subtle`.
- **Pièces** : la maquette affiche les pièces blanches comme un glyphe **plein** blanc, avec le glyphe **contour** posé par-dessus en `--lc-gris-900`, et les pièces noires comme un glyphe plein `--lc-gris-900`. Dans `server-board.js` (fonction `render`, et l'équivalent dans `local.js` s'il construit son propre plateau), remplace `sq.textContent = GLYPH…` par un `<span class="pc">`. Pour les blancs, il contient deux spans superposés en `display: grid; grid-area: 1/1` : le glyphe plein (♚♛♜♝♞♟) en blanc et le glyphe contour (♔♕♖♗♘♙) en encre. Ajoute `\uFE0E` après chaque glyphe pour éviter le rendu en émoji. Garde les classes `.piece-w` et `.piece-b` sur la case. Taille : `calc(var(--cell) * .74)`. Police : `var(--lc-font-pieces)`. Pas de `text-shadow`. C'est la **seule** modification JS autorisée.

**Pendules et partie**
- `.clock` : forme pilule, fond `--lc-gris-100`, texte `--lc-text-strong`, Geist Mono 24 px 600, `padding: 10px 18px`, centré, sans bordure. `.who` passe en Geist 11,5 px `--lc-text-muted`.
- `.clock.running` : fond `--lc-ink-800`, texte blanc ; le `.who` est en `--lc-text-on-nav`.
- `.clock.flag` : fond `--lc-danger-500`, texte blanc.
- `.captures` : glyphes 15 px `--lc-gris-700` ; `.score` en Geist Mono 12 px 600 `--lc-text-muted` (sans italique).
- `.scoresheet` : **plus de papier**. C'est désormais une `.card` blanche normale, avec `h2` comme les autres.
- `.movelist` : Geist Mono 13,5 px. `.num` en `--lc-text-subtle`. `.ply` en pilule (`padding: 4px 12px`). `.ply.pick:hover` en fond `--lc-gris-100`. `.ply.latest` en fond `--lc-violet-100`, texte `--lc-violet-700`, 600.
- `.replaybar` : filet supérieur `--lc-border`, boutons ronds de 34 px.

**Discussions et modales**
- `.msg .from` : 600, `--lc-text-strong`. `.from.me` : `--lc-violet-600`. `.time` : Geist Mono 11,5 px `--lc-text-subtle`. `.msg.sys` : `--lc-text-muted`, sans italique.
- `.threads .th` : sans bordure, fond transparent, rayon `--lc-r-m`. `.th.active` : fond `--lc-violet-50` et texte `--lc-violet-700`. `.badge` (nav et fils de discussion) : pilule `--lc-violet-500`, texte blanc, Geist Mono 11 px 600, hauteur 18 px.
- `.overlay` : `oklch(0.16 0.03 285 / 0.5)`, sans flou. `.modal` : fond blanc, sans bordure, `border-radius: var(--lc-r-l)`, `box-shadow: var(--lc-ombre-pop)`, `padding: 28px`. `h3` en Bricolage 22 px 700.
- `.promo-choices button` : 68 px, `border-radius: var(--lc-r-m)`, fond `--lc-gris-50`.

**Statuts et administration**
- `.outcome.win` : `--lc-succes-600`. `.loss` : `--lc-danger-600`. `.draw` : `--lc-gris-500`.
- `.stat-card` : fond `--lc-gris-50`, sans bordure, `border-radius: var(--lc-r-m)`. `.n` en Bricolage 28 px 700 `--lc-text-strong`. `.l` en étiquette.
- `.admin-table th` : étiquette `--lc-text-muted`, filet `--lc-border`. `td` : filet `--lc-gris-100`.
- `.role-badge` : pilule `--lc-violet-50` / `--lc-violet-700`. `.ban-badge` : pilule `--lc-danger-50` / `--lc-danger-600`.
- `.dangerzone` : bordure `1.5px dashed var(--lc-danger-100)`, rayon `--lc-r-m`.

**Navigation**
- `nav button` : hauteur 36 px, `padding: 0 14px`, forme pilule, sans bordure, fond transparent, texte `--lc-text-on-nav` 500 13,5 px, icône et texte espacés de 8 px, sans majuscules et sans le soulignement `::after`. Au survol, texte blanc.
- `nav button.active` : fond `rgba(255,255,255,.12)`, texte blanc, 600.
- Le `nav` peut défiler horizontalement sans barre visible (`scrollbar-width: none`).

**Responsive**
- Sous 1080 px, masque le compteur en ligne et le pseudo de la barre.
- Sous 760 px, n'affiche que les icônes de la nav (libellés dans un `<span>` masqué).
- Sous 820 px, conserve l'empilement existant (`.grid2`, `.dm-layout` et `.side` passent en pleine largeur).
- Ajoute `white-space: nowrap` à toutes les pastilles et à tous les petits boutons.
- Respecte `prefers-reduced-motion`.

### 4. Vérifications de fin de phase 1
- `grep -ri "data-theme\|theme-switch\|Cormorant\|Spectral\|Newsreader\|Hanken\|Jost\|Space Grotesk\|linear-gradient\|radial-gradient" public/` ne doit rien renvoyer.
- Le mot `gold` ne doit plus apparaître que dans le bloc d'alias.
- Ouvre chaque vue (accueil, jeu local et IA, partie en ligne, salon, messages, tournois, administration) et chaque modale (connexion, promotion, fin de partie, confirmation). Contrôle :
  - aucun texte illisible et aucun reste de l'ancien thème ;
  - un contraste texte/fond d'au moins 4,5:1 ;
  - un focus clavier visible ;
  - un rendu correct à 1280 px, 900 px et 390 px.
- Déroule `docs/TESTS-MANUELS.md` : le comportement ne doit pas changer.
- Commit : `style: identité encre & violet, suppression des thèmes commutables`.

## Phase 2 : mise en page de la maquette (commit séparé, après validation de la phase 1)
Garde chaque `<select>` et chaque `id` existants comme source de vérité. Les nouveaux contrôles se contentent de modifier `select.value` et de déclencher `change`.
1. **Accueil, « créer une partie »** : remplace l'affichage des selects `#newTc` et `#newColor` par des tuiles. La cadence a 5 tuiles en grille `repeat(auto-fill, minmax(118px, 1fr))` : valeur en Bricolage 26 px 700, type (blitz, rapide…) en 12,5 px. La couleur a 3 boutons pilule (♔ blancs, ♔♚ aléatoire, ♚ noirs). Tuile active : bordure `1.5px solid var(--lc-accent)` et fond `--lc-violet-50`. Masque visuellement les selects (sans `display: none`, pour l'accessibilité).
2. **Jeu local** : même traitement pour `#localMode` (interrupteur segmenté : deux joueurs, ou ordinateur débutant, club ou maître) et pour `#localTc`.
3. **Carte profil** : fond `--lc-ink-800`, texte blanc. Si les stats V/N/D sont disponibles côté client, ajoute une barre empilée de 8 px (succès, `--lc-ink-400`, danger) et trois compteurs en Bricolage 26 px.
- Commit : `feat(ui): tuiles de cadence et carte profil`.

Ne fais rien d'autre que ce qui est décrit. Si un point est ambigu ou risque de casser un comportement, arrête-toi et pose la question.
