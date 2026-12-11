<h1 align="center">
  <img src="docs/img/banniere.png" alt="Le Cercle — plateforme d'échecs en ligne" width="640">
</h1>

<p align="center">
  <a href="https://github.com/bhrochdi/chess/actions/workflows/ci.yml"><img alt="CI" src="https://github.com/bhrochdi/chess/actions/workflows/ci.yml/badge.svg?branch=main"></a>
  <a href="https://github.com/bhrochdi/chess/releases/latest"><img alt="release" src="https://img.shields.io/github/v/release/bhrochdi/chess"></a>
  <a href="https://github.com/bhrochdi/chess/releases"><img alt="downloads" src="https://img.shields.io/github/downloads/bhrochdi/chess/total"></a>
  <img alt="PHP 8.3" src="https://img.shields.io/badge/PHP-8.3-777BB4">
  <img alt="MySQL 8.0" src="https://img.shields.io/badge/MySQL-8.0-4479A1">
  <img alt="JavaScript sans framework" src="https://img.shields.io/badge/JavaScript-sans%20framework-F7DF1E">
  <img alt="Docker" src="https://img.shields.io/badge/Docker-compose-2496ED">
  <img alt="PHPStan niveau 8" src="https://img.shields.io/badge/PHPStan-niveau%208-4F5B93">
  <a href="docs/README.md"><img alt="docs" src="https://img.shields.io/badge/docs-fran%C3%A7ais-0A7BBB"></a>
  <a href="LICENSE"><img alt="licence AGPL-3.0" src="https://img.shields.io/badge/licence-AGPL--3.0-663366"></a>
</p>

<p align="center">
  <a href="#télécharger">Télécharger</a> ·
  <a href="#installation">Installation</a> ·
  <a href="docs/README.md">Documentation</a> ·
  <a href="https://github.com/bhrochdi/chess/releases">Versions</a>
</p>

Le Cercle est le site web d'un club d'échecs, à installer sur son propre
hébergement. Les membres y jouent contre l'ordinateur, à deux sur un même écran
ou en ligne les uns contre les autres ; ils discutent dans des salons ou en
privé, commentent les parties en direct et disputent des tournois. Un
administrateur gère les comptes, les salons, les parties et les tournois.

Il tourne sur un hébergement PHP/MySQL ordinaire (WampServer, Apache ou
Docker), ou sans serveur de base de données sur un fichier SQLite (offre
d'hébergement mutualisé sans base), sans framework ni service tiers à
configurer : aucun compte à créer ailleurs, aucune clé d'API. Seules les
polices de caractères sont chargées depuis Google Fonts.

Le serveur est l'arbitre : coups légaux, pendule, résultats, appariements et
droits d'administration sont décidés en PHP. Le navigateur affiche l'état reçu
et transmet les actions du joueur ; modifier le JavaScript de sa page ne permet
pas de tricher.

Le Cercle est un logiciel libre, sous [licence AGPL-3.0](#licence).

## Ce qu'il fait

- **Jeu local** contre l'ordinateur (débutant, club, maître) ou à deux sur un
  écran, avec pendule, annulation de coup, échiquier retournable et export PGN.
  La partie reprend après un rechargement.
- **Parties en ligne** : défis ouverts, pendule tenue par le serveur, nulle,
  abandon, spectateurs et commentaires en direct sous la partie. Chaque joueur
  retrouve ses parties terminées et les revoit coup par coup.
- **Discussions** : salons thématiques avec badge de non-lus, messages privés.
- **Tournois** toutes rondes, élimination directe ou système suisse. Chaque
  rencontre est une partie en ligne, et son résultat s'inscrit au classement
  dès la fin de la partie.
- **Académie** (comptes inscrits) : leçons pas à pas en trois catégories,
  cours, parties de maîtres commentées et pièges d'ouverture. Aux questions, le
  joueur cherche le coup sur l'échiquier, avec indice et solution ; sa
  progression est enregistrée sur son compte.
- **Comptes** : inscription, connexion par pseudo ou e-mail, accès invité en un
  clic depuis l'accueil, menu du compte sous l'avatar (profil et statistiques
  calculées à partir des parties, administration), nombre de joueurs en ligne
  dans la barre.
- **Administration** : comptes (suspension, rôles, suppression), salons,
  parties, tournois, purges, et un journal de chaque action.
- **Sons** : coups, prises, échecs, début et fin de partie, pendule sous
  10 secondes, nouveaux messages privés. Ils sont synthétisés par le navigateur
  (aucun fichier audio) et un bouton de la barre supérieure les coupe.
- **Aide** intégrée : guide (premiers pas, jeu, règles et notation, cadences,
  discussions, tournois, sons) et questions fréquentes avec recherche.
- **Une adresse par page** : le bouton Retour du navigateur fonctionne, et une
  partie ou un tournoi se partage par son lien.
- Interface en français, adaptée au téléphone (les six sections dans une
  barre en bas de l'écran), deux thèmes : le salon de nuit, par défaut, et le salon de jour,
  clair (jetons dans `public/css/tokens.css`).

Le rôle de chaque fonction et les règles que le serveur garantit sont décrits
cas par cas dans [docs/architecture/cas-d-utilisation.md](docs/architecture/cas-d-utilisation.md).

## Télécharger

Chaque version publiée est sur la page des
[versions](https://github.com/bhrochdi/chess/releases), avec l'archive des
sources ; la dernière est
[ici](https://github.com/bhrochdi/chess/releases/latest). Chaque pull request
fusionnée dans `main` publie une version : son étiquette `semver:major`,
`semver:minor` ou `semver:patch` choisit le numéro (`patch` sans étiquette), et
`semver:none` n'en publie pas. Pour la
version en cours de développement, cloner le dépôt :

```
git clone https://github.com/bhrochdi/chess.git
```

## Installation

### Docker

PHP 8.3, Apache et MySQL 8.0 dans deux conteneurs :

```
cp .env.example .env                              # puis adapter les identifiants
cp api/config.docker.example.php api/config.php
docker compose up -d --build
docker compose run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer web composer install
docker compose run --rm web php bin/migrate.php
```

Ouvrir `http://localhost:8080/`. Le premier compte inscrit devient
administrateur.

Un volume MySQL créé par une ancienne version n'a pas la base des tests
d'intégration ; la créer une fois :

```
docker compose exec db sh /docker-entrypoint-initdb.d/02-test-database.sh
```

### WampServer

1. Créer la base :
   ```
   c:/wamp64/bin/mysql/<version>/bin/mysql.exe -u root -p -e "CREATE DATABASE IF NOT EXISTS le_cercle CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   ```
2. Configuration :
   ```
   copy api\config.example.php api\config.php   # puis adapter les identifiants
   ```
   WampServer n'envoie pas d'e-mail : ajouter `'mail_confirmation' => false` au
   tableau de `config.php` pour que les comptes inscrits soient confirmés d'emblée
   (sinon ils restent « adresse à confirmer », sans messages privés ni tournois).
   Voir [Utilisateurs](docs/architecture/utilisateurs.md#confirmation-de-ladresse-e-mail).
3. Dépendances et tables :
   ```
   composer install --no-dev
   php bin/migrate.php        # « Appliquée : … » puis, aux appels suivants, « Base à jour. »
   ```
4. Hôte virtuel Apache (menu WampServer → Apache → `httpd-vhosts.conf`) : la
   racine web est `public/` et `api/` est servi sous `/api`. Rien d'autre du
   dépôt (`src/`, `vendor/`, `sql/`…) n'est accessible. Les lignes `Header`
   posent les en-têtes de sécurité de la page (module `mod_headers`, actif par
   défaut sous WampServer) ; les mêmes figurent dans `docker/php/apache-site.conf`.
   Le bloc `FilesMatch` fait revérifier la page, les scripts et les styles à
   chaque visite : après une mise à jour, le navigateur prend les nouveaux
   fichiers sans rechargement forcé.
   ```
   <VirtualHost *:80>
       ServerName le-cercle.localhost
       DocumentRoot "c:/wamp64/www/le-cercle/public"
       Alias /api "c:/wamp64/www/le-cercle/api"
       AliasMatch "^/(sitemap\.xml|(blog|tournoi|lecon|aide|partie)(/[A-Za-z0-9_-]+)?/?|og/[a-z]+/[A-Za-z0-9_-]+\.jpg)$" "c:/wamp64/www/le-cercle/api/pages.php"
       <Directory "c:/wamp64/www/le-cercle/public">
           Options -Indexes
           Require all granted
           Header always set Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
           Header always set X-Content-Type-Options "nosniff"
           Header always set X-Frame-Options "DENY"
           Header always set Referrer-Policy "same-origin"
           Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
           <FilesMatch "\.(html|js|css)$">
               Header set Cache-Control "no-cache"
           </FilesMatch>
       </Directory>
       <Directory "c:/wamp64/www/le-cercle/api">
           Options -Indexes
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
   La ligne `AliasMatch` mène les pages publiques (`/tournoi`, `/lecon`, `/aide`) et `/sitemap.xml`
   à `api/pages.php`. Redémarrer Apache, puis ouvrir `http://le-cercle.localhost/`. Servi en
   HTTPS, le site pose un cookie de session « Secure » de lui-même.

Une mise à jour se limite à récupérer le code puis relancer
`php bin/migrate.php`.

### Hébergement mutualisé OVH (sans SSH, avec ou sans base MySQL)

Le mutualisé n'accepte ni hôte virtuel ni commande : `deploy/ovh/` fournit un
`.htaccess` racine qui reproduit l'hôte virtuel (seuls `public/` et `/api`
servis, HTTPS imposé), un `.ovhconfig` (PHP 8.3) et le script qui construit
le paquet à envoyer par FTP :

```
php deploy/ovh/package.php            # build/ovh/ (+ build/ovh-base.sql pour MySQL)
copy deploy\ovh\config.ovh.example.php build\ovh\api\config.php
```

Envoyer le contenu de `build/ovh/` dans le dossier racine du domaine
(`www/`). Par défaut, la base est un fichier SQLite rangé dans
`/home/<compte>/lecercle-data/`, hors de `www/` : le site le crée, avec ses
tables, à la première visite, et le met à niveau de lui-même après chaque mise
à jour du code. Avec une offre qui inclut MySQL, remplir la variante MySQL de
`config.php` et importer `build/ovh-base.sql` dans phpMyAdmin.

SQLite sert aussi ailleurs (`'db_driver' => 'sqlite'`, `'db_path' => …` dans
`api/config.php`, voir `api/config.example.php`) ; le fichier doit rester hors
de toute racine web.

#### Transférer les données SQLite d'OVH vers MySQL

Le transfert s'effectue depuis un poste PHP 8.3 qui peut joindre MySQL distant.
Il crée le schéma MySQL, puis copie les lignes dans une transaction. Il refuse
une source SQLite qui n'est pas à jour ou une cible contenant déjà des données.

1. Mettre temporairement le site OVH en maintenance, puis télécharger le fichier
   SQLite configuré dans `www/api/config.php` (par défaut
   `/home/<compte>/lecercle-data/le-cercle.sqlite`). En garder une copie intacte.
2. Dans cPanel o2switch, créer une base et un utilisateur MySQL dédié, leur
   accorder les privilèges nécessaires, puis autoriser temporairement l'adresse
   IP publique du poste depuis lequel le transfert sera lancé. Utiliser le nom
   d'hôte et le port indiqués par o2switch ; ne pas ouvrir l'accès à tous les
   hôtes.
3. Copier `deploy/ovh/config.mysql.example.php` hors du dépôt, par exemple dans
   `C:\Users\<vous>\o2switch.php`, et y renseigner les identifiants. Le fichier
   rempli ne doit jamais être envoyé au dépôt.
4. Depuis la racine du dépôt, lancer :

   ```
   php bin/migrate-sqlite-to-mysql.php --source="C:\chemin\le-cercle.sqlite" --target-config="C:\Users\<vous>\o2switch.php"
   ```

   Confirmer en tapant `TRANSFERER`. Le script affiche le nombre de lignes
   copiées par table et annule la copie si une vérification échoue.
5. Si les nombres sont corrects, mettre la même configuration MySQL dans
   `www/api/config.php` sur OVH, et autoriser également l'adresse IP sortante
   du serveur OVH dans l'accès distant o2switch. Retirer ensuite l'IP du poste
   de la liste d'accès, tester le site, puis désactiver la maintenance.

Ne pas importer `build/ovh-base.sql` en plus : le script applique lui-même les
migrations. Conserver la sauvegarde SQLite jusqu'à validation complète du site.

### Domaine et partage des liens

Le titre, la description et la carte de partage sont servis dans `public/index.html`.
Pour une installation sur un autre domaine, adapter les URL absolues de ce fichier,
de `public/robots.txt` (le plan du site est généré, voir `docs/architecture/pages-publiques.md`). Les vues utilisent des fragments
d’URL et partagent la même page d’accueil canonique.

## Structure du projet

```
public/                   racine web : index.html, css/, js/ (affichage seulement)
  js/core/                noyau partagé : client d'API, échiquier, lecture FEN, compte, présence, sons
  js/views/               une vue par fichier : jouer (accueil, en ligne), ordinateur et à deux,
                          partie, regarder, club (salons, messages, joueurs), tournois, académie,
                          aide, compte (menu, profil), administration
api/                      points d'entrée PHP, servis sous /api : auth, games, rooms,
                          direct-messages, game-comments, tournaments, academy, admin, health
src/
  Chess/                  domaine d'échecs en PHP pur : règles, SAN, fin de partie, IA
  Game/                   parties : coups, pendule, ordinateur, nulle, PGN
  Chat/                   salons, messages privés, commentaires de partie
  Tournament/             appariements, classements, cycle de vie d'un tournoi
  Academy/                leçons de l'Académie, réponses, progression des membres
  User/                   comptes, connexion, invités, présence
  Admin/                  journal et tableau de bord
  Shared/                 ports communs : horloge, session, transactions, exceptions
  Infra/                  PDO, HTTP, session PHP, horloge système, liens entre modules
sql/migrations/           migrations numérotées, seule source du schéma
bin/migrate.php           applique les migrations
tests/                    Unit/, Integration/, http/, front/
docker/                   image PHP/Apache, hôte Apache, pile du test de fumée
docs/                     architecture, plan de test manuel, bannière
```

## Tests

Le PHP se teste dans Docker, depuis la racine du dépôt :

```
D="docker compose run --rm --no-deps --user $(id -u):$(id -g) -e COMPOSER_HOME=/tmp/composer web"
$D composer install          # une seule fois, sur un clone neuf
$D composer test             # tests unitaires PHPUnit
$D composer test:slow        # IA niveau maître
$D composer test:coverage    # rapport HTML dans build/coverage
$D composer lint             # PHP-CS-Fixer (PER-CS 2.0) puis PHPStan niveau 8

DI="docker compose run --rm --user $(id -u):$(id -g) -e COMPOSER_HOME=/tmp/composer web"
$DI composer test:integration   # contre MySQL, base le_cercle_test
$D -e DB_DRIVER=sqlite composer test:integration   # mêmes tests sur SQLite, sans MySQL

tests/http/smoke.sh http://localhost:8080   # contrôle HTTP de l'application démarrée
node tests/front/unit/run.mjs               # calculs du front
tests/front/smoke.sh                        # test de fumée navigateur (Playwright, pile Docker dédiée)
```

La CI GitHub Actions lance les mêmes contrôles en quatre tâches (`lint`,
`test`, `front`, `integration`), construites comme cibles de
`docker/php/Dockerfile` :

```
docker build -f docker/php/Dockerfile --target lint .
docker build -f docker/php/Dockerfile --target test .
docker build -f docker/php/Dockerfile --target jstest .
docker build -f docker/php/Dockerfile --target jscheck .
```

Ce que les tests automatiques ne couvrent pas se vérifie à la main avec
[docs/TESTS-MANUELS.md](docs/TESTS-MANUELS.md).

## Documentation

L'index complet est dans [docs/README.md](docs/README.md).

| Document | Pour |
|---|---|
| [Architecture](docs/architecture/README.md) | cas d'utilisation, organisation du code, API et règles de chaque module |
| [Plan de test manuel](docs/TESTS-MANUELS.md) | vérifier l'application servie avant une livraison |
| [Contribuer](CONTRIBUTING.md) | signaler un bug, proposer une modification, conventions |

## Contribuer

Les tickets et les pull requests sont bienvenus ; lire d'abord
[CONTRIBUTING.md](CONTRIBUTING.md). Les problèmes de sécurité passent par
[SECURITY.md](SECURITY.md), pas par un ticket public. Chacun suit le
[code de conduite](CODE_OF_CONDUCT.md).

En bref : commentaires, commits et documentation en français, identifiants en
anglais ; Conventional Commits ; requêtes préparées partout ; identifiants
jamais versionnés (`api/config.php`, `.env`) ; pas de modification du moteur
(`src/Chess/`) sans tests de non-régression, perft compris.

## Licence

Le Cercle est un logiciel libre, distribué sous la licence
[GNU Affero General Public License, version 3 ou ultérieure](LICENSE)
(AGPL-3.0-or-later).

Chacun peut l'utiliser, l'étudier, le modifier et le redistribuer. En
contrepartie, qui fait tourner une version modifiée sur un site accessible à
d'autres personnes doit leur donner accès au code source de cette version,
sous la même licence : les améliorations apportées par un club qui héberge sa
propre copie reviennent à tous.
