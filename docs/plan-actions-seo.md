# Plan d'actions manuelles : référencement, partage et audience

Ce que le code ne peut pas faire à votre place. Les pages publiques, le sitemap,
le blog et le partage sont en ligne ; il reste des démarches sur des comptes
externes. Détail technique : `docs/architecture/pages-publiques.md`.

## 1. Google Search Console (à faire en premier)

1. Ouvrir <https://search.google.com/search-console> et ajouter une propriété.
2. Choisir **Domaine** (`le-cercle.space`) : la vérification se fait par un
   enregistrement DNS **TXT** à ajouter dans la zone DNS OVH
   (Web Cloud → Noms de domaine → `le-cercle.space` → Zone DNS → Ajouter une
   entrée TXT, avec la valeur donnée par Google). Aucune modification du code.
3. Variante sans accès DNS : propriété **Préfixe d'URL** avec la balise HTML.
   Donner le code `content="…"` : une ligne `<meta name="google-site-verification">`
   s'ajoute alors à `public/index.html` et à `src/Infra/Pages/PageLayout.php`.
4. Une fois la propriété vérifiée : **Sitemaps** → envoyer
   `https://le-cercle.space/sitemap.xml`. Statut attendu : « Réussite ».
5. **Inspection de l'URL** : tester `https://le-cercle.space/`, `/blog` et un
   article, puis « Demander une indexation ». L'indexation prend de quelques
   jours à quelques semaines ; rien à faire de plus.
6. Après une mise en ligne qui crée ou refait des pages : renvoyer le sitemap,
   puis demander l'indexation des adresses nouvelles, dans l'ordre d'importance
   (Google limite le nombre de demandes par jour). Après la refonte de décembre
   2026, demander, dans cet ordre :
   1. `/`, `/probleme`, `/en/puzzle` ;
   2. `/blog/mat-en-2-coups-exercices`, `/blog/pieges-d-ouverture-aux-echecs`,
      `/blog/tactique-fourchette-clouage-enfilade` ;
   3. `/en/blog/mate-in-2-chess-puzzles`, `/en/blog/chess-opening-traps`,
      `/en/blog/chess-tactics-fork-pin-skewer` ;
   4. `/lecon`, `/en/lesson`, `/tournoi`, `/en/tournament` ;
   5. les leçons, dix par jour au plus, en commençant par celles que les articles
      citent. Le sitemap amène les autres sans demande.

## 2. Bing Webmaster Tools (5 minutes)

<https://www.bing.com/webmasters> → importer la propriété depuis Search Console,
puis envoyer le même sitemap. Bing alimente aussi DuckDuckGo et Ecosia.

## 3. Vérifier les aperçus de partage

- Facebook : <https://developers.facebook.com/tools/debug/> avec l'adresse d'un
  article du blog, puis d'une page `/partie/<id>` ou `/tournoi/<id>` ; « Scrape
  Again » après toute modification.
- WhatsApp : envoyer l'adresse à soi-même ; l'aperçu apparaît au bout de
  quelques secondes (l'image dynamique pèse environ 90 Ko, sous la limite
  d'environ 300 Ko).
- X : coller l'adresse dans un brouillon de message.

À noter : ces aperçus n'ont pas pu être vérifiés depuis les outils de
développement, seulement les balises (`og:*`, `twitter:*`) et l'image.

## 4. Donner des pages à indexer

- Créer au moins un **tournoi** avec date de début : la page `/tournoi/<id>`
  publie alors les données structurées « Event » que Google peut afficher.
- Publier régulièrement : chaque article ajouté à `content/blog/` (fichier
  `.html` + entrée dans `catalogue.json`) entre automatiquement dans le sitemap.
  Le relier à un article existant : les tests refusent un article que rien ne cite.
- **Leçons, problème du jour et articles se citent entre eux.** Avant d'écrire un
  nouvel article, regarder dans Search Console les recherches qui affichent déjà
  une page du site, et répondre à l'une d'elles.

## 5. Présenter le dépôt GitHub

Le README mène au site. L'adresse affichée à côté du dépôt se règle à part :
`gh repo edit bhrochdi/chess --homepage https://le-cercle.space`.

## 6. Faire connaître le site (sans spam)

- **Reddit** : r/echecs (francophone), r/chess en anglais pour les tournois.
  Lire les règles de chaque communauté avant de publier ; la plupart limitent
  l'autopromotion (souvent environ 10 % du contenu). Apporter quelque chose :
  un article du blog, une analyse, un tournoi ouvert, pas seulement un lien.
- **Facebook** : groupes d'échecs francophones et clubs locaux ; demander
  l'accord des administrateurs, publier avec le lien de la page (l'aperçu est
  généré tout seul).
- **Discord** : serveurs d'échecs francophones ; présentation dans le salon
  prévu, jamais de messages privés non sollicités.
- **Clubs et écoles** : un lien depuis le site d'un club local vaut plus que
  vingt messages de réseaux sociaux (c'est le signal que Google valorise).

## 7. Mettre à jour l'hôte virtuel WampServer (poste de développement)

Le vhost `le-cercle.localhost` doit contenir la règle `AliasMatch` des pages
publiques, `FallbackResource` et les trois lignes `Rewrite…` (voir README,
section WampServer), sans quoi `/blog`, `/tournoi/…` et `/sitemap.xml` renvoient
une erreur en local. Docker est déjà à jour.

## 8. Mesure d'audience Plausible (préparée, désactivée)

Rien n'est envoyé à Plausible tant que `PLAUSIBLE_DOMAIN` est vide dans
`public/js/analytics.js`. La mesure interne du site (cookies.js, avec le choix
du visiteur) continue de fonctionner seule.

Coût : environ 9 $ par mois pour 10 000 pages vues, essai gratuit de 30 jours
sans engagement. À activer quand le trafic le justifie, par exemple après les
premières publications. Procédure :

1. Créer le compte sur <https://plausible.io> et ajouter le site `le-cercle.space`.
2. Dans `public/js/analytics.js`, renseigner `PLAUSIBLE_DOMAIN = 'le-cercle.space'`.
3. Élargir la politique de sécurité (CSP) à ces trois endroits, sans quoi le
   navigateur bloque le script :
   - `deploy/ovh/public.htaccess` et `docker/php/apache-site.conf` :
     `script-src 'self' https://plausible.io` et
     `connect-src 'self' https://plausible.io` ;
   - `api/pages.php` (pages publiques) : `script-src 'self' https://plausible.io`
     et ajouter `connect-src 'self' https://plausible.io`.
   Reporter la même chose dans l'hôte virtuel Wamp du README.
4. Mettre à jour `docs/securite-et-cookies.md` et la politique de
   confidentialité du site (un sous-traitant de plus, sans cookie).
5. Déployer (`php deploy/ovh/package.php`, envoi de `public/`, `api/` et des
   `.htaccess`) et vérifier dans le tableau de bord Plausible que la visite
   apparaît.

Respect de la vie privée : le chargeur ignore les visiteurs qui envoient « Do Not
Track » et ne s'exécute pas en local. Plausible ne pose pas de cookie et ne
conserve pas d'identifiant de visiteur.
