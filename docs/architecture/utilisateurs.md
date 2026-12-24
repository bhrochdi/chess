# Utilisateurs (`src/User/`)

[Architecture](README.md) › Utilisateurs

Des services qui n'utilisent que `Shared` et leur propre dossier. Le dépôt
PDO est `src/Infra/User/PdoUserRepository.php`, le contrôleur
`src/Infra/Http/Api/AuthController.php`, branché par `api/auth.php`.
`Infra\User\UserServices` assemble les services pour `api/auth.php` et
`api/google.php`.

- `AuthService` : inscription, connexion, déconnexion, compte courant, comptes
  invités, prise du rôle d'administrateur par le premier compte, profil
  public, mise à jour de son propre profil et classement (voir [Classement
  Elo](#classement-elo) et [Profil public](#profil-public)).
- `PasswordResetService` : lien « mot de passe oublié » et nouveau mot de passe (voir [Mot de passe
  oublié](#mot-de-passe-oublié)).
- `GoogleLogin` : connexion avec un compte Google (voir [Connexion avec Google](#connexion-avec-google)).
- `UserAdminService` : liste des comptes et opérations d'administration.
- `PresenceService` : battement de présence et liste des joueurs en ligne.
- `RatingService` : mise à jour du classement Elo des deux comptes à la fin
  d'une partie en ligne.

Ports : `UserRepository` (implémenté par `PdoUserRepository`),
`PasswordHasher` (`password_hash` / `password_verify`, dans `Infra`),
`EmailTokens` (`PdoEmailTokens`, une table par usage), `ConfirmationMailer` et
`PasswordResetMailer` (`Infra\Mail\MailConfirmationSender` et
`MailPasswordResetSender`, qui envoient par `Infra\Mail\SiteMail`) : voir
[Confirmation de l'adresse e-mail](#confirmation-de-ladresse-e-mail) et [Mot de
passe oublié](#mot-de-passe-oublié).
`UserFields` porte les règles des champs : pseudo de 2 à 16 caractères
(lettres, chiffres, `-`, `_`), e-mail valide, mot de passe de 6 à 72 octets
(bcrypt ignore les octets suivants).

La migration `400-presence.sql` ajoute `users.last_seen_at`.
`501-nettoyage-utilisateurs.sql` supprime `users.stats`,
`legacy_salt` et `legacy_hash`. `702-confirmation-email.sql` ajoute
`users.email_confirmed_at` et la table `email_confirmations`.
`703-classement-elo.sql` ajoute `users.rating` (1200 par défaut, indexé).
`706-historique-elo.sql` ajoute la table `rating_history` (voir [Courbe Elo](#courbe-elo)).
`710-mot-de-passe-oublie.sql` ajoute la table `password_resets`.
`712-connexion-google.sql` ajoute les tables `google_accounts` et `google_holds`.
`704-profil-public.sql` ajoute `users.bio` (160 caractères maximum) et
`users.avatar_url` (255 caractères maximum), tous deux facultatifs.

## API (`api/auth.php`)

Toutes les actions sont des `POST` JSON `{ "action": "…", … }` ; les erreurs
suivent le [tableau des contrats communs](infrastructure.md#contrats-communs-des-api).

| Action | Paramètres | Accès | Réponse |
|--------|------------|-------|---------|
| `register` | `pseudo`, `email`, `password`, `lang?` | visiteur | `{ user }` ; le premier compte inscrit devient administrateur ; un e-mail de confirmation part ; 429 après trop d'inscriptions (voir plus bas) |
| `confirmEmail` | `token` | tous, sans session | `{ confirmed: true }` ; 422 « Lien de confirmation invalide ou expiré. » |
| `resendConfirmation` | `lang?` | compte inscrit | `{ sent }` ; 409 si l'adresse est déjà confirmée, 429 après 3 envois dans l'heure |
| `login` | `identifiant` (pseudo ou e-mail), `password` | visiteur | `{ user }` ; 429 après trop d'échecs (voir plus bas) |
| `requestPasswordReset` | `identifiant` (pseudo ou e-mail), `lang?` | tous, sans session | `{}`, que le compte existe ou non ; 409 si le site n'envoie pas d'e-mail, 429 après 10 demandes dans l'heure depuis une adresse |
| `resetPassword` | `token`, `password` | tous, sans session | `{ user }`, connecté ; 422 si le lien est inconnu, déjà servi ou échu, 403 si le compte est suspendu |
| `googlePending` | `token` | tous, sans session | `{ pending: { email, exists } }` : ce qui manque à une connexion avec Google ; 422 si le jeton est inconnu ou échu |
| `googleSignUp` | `token`, `pseudo` | tous, sans session | `{ user }`, compte créé et connecté ; mêmes limites que `register` |
| `googleLink` | `token`, `password` | tous, sans session | `{ user }`, compte relié et connecté ; mêmes erreurs et limites que `login`, 409 s'il est déjà relié à un autre compte Google |
| `logout` | | tous | `{}` |
| `me` | | tous | `{ user, google }` : `user` vaut `null` sans session, `google` dit si le site propose la connexion avec Google |
| `guest` | `pseudo?` | visiteur | `{ user }` : compte invité ; 429 après trop de créations (voir plus bas) |
| `claimAdmin` | | compte inscrit | `{ user }` ; 409 si un administrateur existe |
| `list` | | admin | `{ users }` |
| `adminUpdate` | `targetId`, `op`, `role?` | admin ou modérateur (voir [Administration](#administration)) | `{}` |
| `adminEditProfile` | `targetId`, `pseudo?`, `email?`, `bio?`, `avatarUrl?` | admin | `{}` : modifie l'identité ou le profil d'un compte |
| `purgeGuests` | | admin | `{ deleted }` : invités inactifs depuis 30 jours supprimés |
| `heartbeat` | | joueur | `{}` |
| `online` | | tous | `{ players }` : `{ id, pseudo }` vus depuis 70 s |
| `profile` | `id` | tous | `{ user }` : profil public d'un compte ; 404 si inconnu |
| `updateProfile` | `bio?`, `avatarUrl?` | tous (invité compris) | `{ user }` : met à jour son propre profil |
| `leaderboard` | | tous | `{ users }` : les 50 meilleurs comptes par `rating` décroissant |
| `ratingHistory` | `id` | tous | `{ history: { start, points: [{ game, rating, delta, at }] } }` : courbe Elo, 100 dernières parties classées, de la plus ancienne à la plus récente ; 404 si inconnu |

`lang` est la langue de la page (`fr`, `en`), pour l'e-mail que l'action envoie : voir [Langues](langues.md#e-mails).

Règles :

- Une seule erreur de connexion : 403 « Identifiant ou mot de passe
  incorrect. », que le compte existe ou non. Un compte inconnu passe quand même
  par une vérification de hachage, pour que le temps de réponse ne révèle rien.
  La suspension n'est annoncée qu'après un mot de passe correct.
- L'identifiant de session est régénéré à la connexion ; la déconnexion détruit
  la session. Elles seules touchent au cookie : une lecture n'en envoie jamais.
  Une relecture partie juste avant une connexion arrive en effet avec un
  identifiant déjà détruit ; lui répondre par un nouveau cookie remplacerait
  celui de la connexion, et le joueur se retrouverait déconnecté.
- `list` est réservé aux administrateurs, car il donne les e-mails. Le public
  n'a besoin que de `online`.
- Les conflits d'état d'`adminUpdate` répondent 409, les erreurs de saisie 422.
- Deux inscriptions simultanées sur le même pseudo ou le même e-mail
  répondent 409 ; un interblocage MySQL (1213) aussi, avec « Inscription
  simultanée, réessaie. ».

Un compte est `{ id, pseudo, email, provider, role, banned, emailPending,
stats, rating, bio, avatarUrl, createdAt }`.
L'e-mail n'est visible que par son propriétaire et par les administrateurs ; les
autres reçoivent `null`. `rating`, `bio` et `avatarUrl` sont visibles de tous
(c'est le profil public). Aucune réponse ne contient de mot de passe ni de
hachage.

Pour un invité, `pseudo` sert de nom affiché ; `email`, `bio` et `avatarUrl`
valent toujours `null`, et `rating` reste à 1200 : une partie en ligne où l'un
des deux joueurs est invité ne met à jour le classement de personne (voir
[Classement Elo](#classement-elo)).

## Confirmation de l'adresse e-mail

À l'inscription, le compte est créé et connecté tout de suite, puis un e-mail part
avec un lien valable 48 heures : `https://le-cercle.space/?confirmer=<jeton>`.
Tant que ce lien n'a pas été ouvert, `emailPending` vaut `true` : le compte joue,
lit ses messages et discute au salon, mais `Access::confirmedMember()` lui refuse
(403 « Confirme ton adresse e-mail pour utiliser cette fonction. ») l'envoi d'un
message privé et l'inscription ou la désinscription d'un tournoi. Un invité n'a pas
d'adresse : `emailPending` vaut toujours `false` pour lui, mais il n'envoie pas
non plus de message privé ni ne s'inscrit à un tournoi.

- Le jeton fait 48 caractères hexadécimaux (192 bits). Seule son empreinte
  SHA-256 est stockée (`email_confirmations`), avec son échéance ; il sert une
  fois. Un nouveau lien annule le précédent du même compte ; la suppression du
  compte emporte ses jetons (clé étrangère).
- `confirmEmail` ne demande pas de session : le lien s'ouvre souvent dans un
  autre navigateur que celui de l'inscription. Il ne connecte personne.
- Une inscription ne dépend pas de la remise de l'e-mail : si l'envoi échoue, le
  compte existe et « Renvoyer l'e-mail » le redemande. `resendConfirmation`
  répond `{ sent: false }` si le service d'envoi refuse le message. Il est
  limité à 3 envois par heure et par compte (`Throttle`, clé `confirm:<id>`).
- L'e-mail part par la fonction `mail()` de PHP (relais de l'hébergeur, aucun
  identifiant stocké), en texte UTF-8, expéditeur `no-reply@` le domaine du
  site. L'adresse est contrôlée une seconde fois (`FILTER_VALIDATE_EMAIL`) avant
  l'envoi : ni virgule ni chevron ne peuvent ajouter de destinataire.
- Les comptes inscrits avant la migration 702 sont considérés comme confirmés.
- **Désactivation** : `MAIL_CONFIRMATION=off` dans l'environnement, ou
  `'mail_confirmation' => false` dans `api/config.php`. Tout compte inscrit est
  alors confirmé d'emblée et aucun e-mail ne part. Docker
  (`docker-compose.yml`, donc la CI) l'active : le conteneur n'a pas de service
  d'envoi. Par défaut, la confirmation est demandée (hébergement OVH).

Côté navigateur, un bandeau sous la barre du haut l'annonce tant que
`emailPending` est vrai, avec « Renvoyer l'e-mail ». Au démarrage, `main.js`
transmet le paramètre `confirmer` de l'adresse à `confirmEmail`, puis l'efface
de la barre d'adresse (`history.replaceState`).

## Mot de passe oublié

Dans la fenêtre de connexion, « Mot de passe oublié ? » demande un pseudo ou une adresse, et un e-mail part avec un
lien valable une heure : `https://le-cercle.space/#/mot-de-passe/<jeton>`. Ce lien ouvre la fenêtre « Choisis un nouveau
mot de passe. » ; le mot de passe enregistré, le navigateur est connecté. `#/mot-de-passe`, sans jeton, ouvre la demande.

- **Même réponse pour tous** : compte inconnu, invité, compte suspendu, limite par compte atteinte ou envoi refusé
  répondent `{}`, comme un envoi réussi. Un envoi refusé s'inscrit au journal d'erreurs de PHP, sans l'adresse. Le temps
  de réponse n'est pas masqué : l'inscription dit déjà si une adresse est prise.
- **Limites** : 10 demandes par heure et par adresse du client (429), 3 e-mails par heure et par compte (sans le dire).
  Une adresse bloquée par l'administration ne demande rien.
- **Jeton** : comme celui de la confirmation (192 bits, empreinte SHA-256 seule en base, usage unique), dans sa propre
  table, `password_resets` : un lien de confirmation ne change pas un mot de passe. Un nouveau lien annule le précédent.
  Un mot de passe refusé (trop court) ne dépense pas le lien.
- Le jeton est dans le **fragment** de l'adresse, que le navigateur n'envoie à personne : il ne figure dans aucun journal
  d'accès. La page l'efface de la barre d'adresse dès qu'elle l'a lu.
- **Le changement ferme toutes les sessions** du compte (`UserRepository::changePassword` augmente `session_version`),
  confirme l'adresse si elle attendait encore, et lève le blocage des connexions ratées.
- **Base des liens** : le `Host` de la requête est choisi par le client ; un lien bâti dessus mènerait, jeton compris, à
  un autre site. `SiteUrl::forMail()` retient donc `SITE_URL` (environnement) ou `'site_url'` (`api/config.php`), sinon
  `https://le-cercle.space` ; seul un poste de développement (`localhost`, `*.localhost`, `127.0.0.1`) garde son adresse.
  La confirmation d'adresse suit la même règle.
- `MAIL_CONFIRMATION=off` vaut aussi ici : sans service d'envoi, la demande répond 409 et renvoie vers la page Contact.

## Connexion avec Google

« Continuer avec Google », en tête de la fenêtre de connexion, évite un mot de passe de plus. Le navigateur quitte la
page pour `api/google.php?debut=1&lang=<langue>`, qui l'envoie chez Google ; Google le ramène à `api/google.php`, qui le
renvoie à l'application, sur `#/google/<issue>`. C'est le seul point d'entrée en `GET` de l'API : on y navigue.

| Situation au retour | Suite |
|---------------------|-------|
| Compte Google déjà relié | connexion, même si l'adresse a changé chez Google : son identifiant fait foi |
| Adresse inconnue du club | un pseudo à choisir (`googleSignUp`) : compte sans mot de passe, adresse déjà confirmée |
| Adresse d'un compte confirmé, boîte tenue par Google | les deux sont reliés sans rien demander |
| Adresse d'un compte jamais confirmé, ou boîte d'un autre fournisseur | le mot de passe du compte, une seule fois (`googleLink`) |
| Compte suspendu, ou relié à un autre compte Google | refus expliqué (`suspendu`, `autre`) |
| Refus du joueur chez Google, panne, retour inattendu | `annule` ou `echec` : la page le dit, rien n'est créé |

- **Pourquoi un mot de passe parfois** : une adresse jamais confirmée a pu être inscrite au club par quelqu'un d'autre
  que son titulaire, qui garderait son mot de passe sur un compte devenu commun. Et Google vérifie une adresse d'un
  autre fournisseur une fois, pas à chaque connexion : la boîte a pu changer de mains. Google tient la boîte si
  l'adresse finit par `@gmail.com` ou si le jeton porte `hd` (organisation chez Google).
- **Échange** (`Infra\User\GoogleClient`) : OpenID Connect, code d'autorisation et PKCE, portée `openid email` seulement
  (ni nom ni photo). Le jeton d'identité est lu dans la réponse directe de Google, par une liaison TLS vérifiée ; son
  émetteur, son destinataire, son échéance, sa demande d'origine et la vérification de l'adresse sont contrôlés.
- **Cookie `lc_google`** : 10 minutes, `HttpOnly`, `SameSite=Lax`, limité à `/api/google.php`. Il lie le retour au
  navigateur parti ; sans lui, un lien piégé connecterait un joueur au compte d'un autre.
- **Étape en attente** (`google_holds`) : jeton de 192 bits, valable 15 minutes, à usage unique, dont seule l'empreinte
  est en base. Il voyage dans le fragment de l'adresse, que le navigateur n'envoie à personne et que la page efface
  aussitôt. Un pseudo pris ou un mauvais mot de passe ne le dépensent pas.
- **Lien** (`google_accounts`) : un compte Google pour un compte du site, effacé avec lui.
- **Un compte créé avec Google** (`provider = 'google'`) peut se donner un mot de passe par « Mot de passe oublié ? ».
- **Limites** : 60 allers-retours par heure et par adresse du client ; une adresse bloquée par l'administration
  n'entre pas.

Mise en service : créer dans Google Cloud un client OAuth « Application Web », dont l'URI de redirection autorisé est
`<adresse du site>/api/google.php`, puis donner `google_client_id` et `google_client_secret` dans `api/config.php`, ou
`GOOGLE_CLIENT_ID` et `GOOGLE_CLIENT_SECRET` dans l'environnement. Sans eux, le bouton n'apparaît pas. L'adresse du site
vient de `SiteUrl::forMail()`, comme pour les liens des e-mails : la changer coupe la connexion tant qu'elle n'est pas
déclarée chez Google.

## Invités

Un invité est un vrai compte (`provider = 'guest'`) sans e-mail ni mot de passe.
Il sert d'identité serveur pour jouer, discuter et utiliser le jeu local.
Sans pseudo choisi, il s'appelle `Invite_` suivi de 8 caractères hexadécimaux.
Un invité ne peut pas devenir administrateur (`claimAdmin` 403, `promote` 409),
ne peut pas s'inscrire à un tournoi, n'envoie pas de message privé (il lit ceux
qu'il reçoit) et ne peut plus se reconnecter après une
déconnexion. Les invités ne comptent pas pour la règle du premier compte
administrateur.

## Premier administrateur

`register` compte les comptes inscrits sous verrou (`FOR UPDATE`) dans la même
transaction que l'insertion : deux premières inscriptions simultanées ne peuvent
pas devenir administrateurs toutes les deux.

## Présence

Le front envoie `heartbeat` toutes les 25 s ; le serveur écrit
`users.last_seen_at`. `online` renvoie les comptes vus dans les 70 dernières
secondes, triés par pseudo.

## Administration

Trois rôles (`Shared\Role`) : `user`, `moderator` et `admin`. Un modérateur est
un compte inscrit ordinaire (`Member::isModerator()`), `isStaff()` valant vrai
pour un modérateur ou un administrateur. `Access::staff()` (403 « Action
réservée aux administrateurs et modérateurs. ») autorise les deux ;
`Access::admin()` (403 « Action réservée aux administrateurs. ») reste
strictement limité aux administrateurs.

`adminUpdate` accepte `ban`, `unban`, `promote`, `demote`, `delete` et
`setRole`. `ban`/`unban` sont accessibles au modérateur et à l'administrateur ;
les autres opérations restent réservées à l'administrateur. Chaque opération
est inscrite au journal (`admin_log`) dans la même transaction que la
modification :

| Opération | Accès | Phrase du journal | Refus |
|-----------|-------|--------------------|-------|
| `ban` | admin ou modérateur | `Suspension de X` | 409 sur soi-même ; un modérateur ne peut viser qu'un compte `user` (403) |
| `unban` | admin ou modérateur | `Réactivation de X` | un modérateur ne peut viser qu'un compte `user` (403) |
| `promote` | admin | `Rôle de X → admin` | 409 pour un invité |
| `demote` | admin | `Rôle de X → user` | 409 pour le dernier administrateur |
| `delete` | admin | `Suppression du compte X` | 409 sur soi-même |
| `setRole` (`role`) | admin | `Rôle de X → <role>` | 422 rôle inconnu ; 409 pour élever un invité ou rétrograder le dernier administrateur |

Une opération inconnue répond 422 « Opération inconnue. », un compte inconnu
404 « Utilisateur introuvable. ». `setRole` prend un rôle explicite
(`user`, `moderator` ou `admin`) dans le paramètre `role` ; `promote` et
`demote` restent les raccourcis existants vers `admin`/`user`.

`adminEditProfile` (`targetId`, `pseudo?`, `email?`, `bio?`, `avatarUrl?`,
admin uniquement) modifie l'identité ou le profil d'un compte sans passer par
l'intéressé : un paramètre absent (`null`) laisse le champ inchangé, une
chaîne vide efface `bio`/`avatarUrl` (`pseudo`/`email` suivent les mêmes
règles de validation que l'inscription, avec contrôle d'unicité). Journal :
`Profil de X modifié par un administrateur`.

## Classement Elo

`users.rating` démarre à 1200 (`Elo::DEFAULT_RATING`). À la fin d'une partie en
ligne (`GameMode::Online`) entre deux comptes inscrits (ni invité ni partie
locale ou contre l'ordinateur), `RatingService::applyGameResult()` recalcule
les deux classements avec la formule Elo classique (`User\Elo`, `K = 32`,
score attendu logistique) et les écrit en une seule transaction
(`UserRepository::updateRatings`). Une partie nulle entre deux comptes de même
classement ne change rien ; sinon la somme des points échangés est toujours
nulle (ce que vérifie `EloTest`). Si l'un des deux joueurs est invité, ou s'il
s'agit d'une seule et même personne (ne devrait pas arriver), aucun
classement n'est modifié.

Le branchement se fait côté `Infra\Link\GameTournamentServices::gameFinished()`
(déjà appelé par le port `GameEndListener` à la fin de toute partie), qui lit
l'instantané de la partie (`GameService::snapshot`, sans contrôle d'accès) pour
connaître son mode et ses deux joueurs, puis appelle `RatingService` si la
partie était en ligne. Ce choix évite de faire dépendre `src/User` de
`src/Game` (la dépendance irait à l'encontre de la règle d'architecture) et ne
change ni la signature de `GameEndListener`, ni les tests qui l'utilisent.

`leaderboard` (action publique) renvoie les comptes inscrits non invités triés
par `rating` décroissant puis par pseudo, via `UserRepository::topByRating`.

## Courbe Elo

`RatingService::applyGameResult()` écrit, dans la même transaction que les classements, un point par compte
(`UserRepository::recordRating` : partie, classement après la partie, variation, instant) dans `rating_history`
(migration `706-historique-elo.sql` et sa jumelle SQLite ; supprimée avec le compte). Une nulle sans variation y
figure aussi : la courbe compte les parties. Les parties jouées avant la migration n'y sont pas : leur classement
d'alors n'a jamais été conservé, la courbe démarre à la première partie suivante.

`ratingHistory` (publique, comme `leaderboard` : le classement l'est déjà) renvoie les 100 derniers points
(`AuthService::RATING_HISTORY_POINTS`) ; `start` est le classement avant le premier point renvoyé
(`rating - delta`), ou le classement actuel s'il n'y en a aucun. Le dessin (`public/js/core/curve.js`,
SVG sans style ni script en ligne) est sur le profil, le sien comme celui d'un autre joueur : un pas par partie,
graduations rondes, infobulle « 1216 (+16) · date » au survol d'un point.

## Profil public

`bio` (160 caractères maximum, `UserFields::bio`) et `avatarUrl` (URL
`http://` ou `https://`, 255 caractères maximum, `UserFields::avatarUrl`) sont
facultatifs et publics. `profile` (action publique, `id`) renvoie le profil
d'un compte quelconque ; 404 « Utilisateur introuvable. » si l'id est inconnu.
`updateProfile` (tout compte connecté, invité compris) modifie son propre
profil : un paramètre absent laisse le champ inchangé, une chaîne vide
l'efface.

La page (`public/js/views/profile.js`) est la même pour `#/profil` et
`#/joueur/<id>` ; ce qui porte `data-own` (série, Académie, compte) ne se
montre que sur le sien. Elle lit `ratingHistory` et `games` `playerHistory`
([Parties](parties.md)). Un invité n'a ni Elo ni bilan : seules ses parties
s'affichent. Les lignes du classement mènent au profil.

## Statistiques

Les victoires, défaites et nulles d'un compte se calculent à chaque lecture
(port `GameStats`, deux requêtes par réponse) : les parties en ligne terminées
encore en base, plus les résultats des parties purgées, cumulés par compte dans
`archived_stats` (migration `401-statistiques-archivees.sql`). La purge des
parties terminées ne change donc pas les statistiques ; la suppression d'une
partie précise par un administrateur la retire du compte. Les parties locales
et contre l'ordinateur ne comptent pas. La ligne de `archived_stats` part avec
le compte (clé étrangère `ON DELETE CASCADE`).

## Reprise après la connexion

Une action qui demande un compte n'est pas perdue. `requirePseudo(intention)` (un invité suffit) et
`requireAccount(intention)` (compte inscrit) ouvrent la fenêtre avec l'action commencée ; `finishLogin` relit la page
affichée, puis rejoue l'action. Fermer la fenêtre l'oublie.

| Action | Compte demandé | Ce qui reprend |
|--------|----------------|----------------|
| Relever ou créer un défi, écrire dans un salon ou sous une partie | invité | l'action elle-même, réglages et texte compris |
| Problème résolu, « Garder ma série » | inscrit | les coups repartent au serveur, qui les juge et compte le jour |
| Leçon, depuis l'Académie ou sa page publique | inscrit | l'adresse, relue, ouvre la leçon |
| Analyse d'une partie en ligne | inscrit | l'analyse démarre |
| Analyse d'une partie d'invité contre l'ordinateur | inscrit | rien : cette partie reste au compte invité, la fenêtre le dit ; l'accueil s'ouvre |
| Tournoi, message privé | inscrit, adresse confirmée | l'inscription ou la conversation à la connexion ; après une création de compte, la fenêtre annonce qu'il faut d'abord ouvrir le lien reçu par e-mail |

`js/core/intent.js` tient les textes de la fenêtre (pourquoi un compte, ce qui se passe ensuite) et la règle de reprise,
testés par `tests/front/unit/intent.test.js`. Ce n'est qu'un confort d'affichage : le serveur vérifie les droits de
chaque action rejouée, comme de toute autre. « Continuer sans compte » n'apparaît que si un invité peut faire l'action,
et jamais pour quelqu'un qui est déjà invité.

## Côté navigateur

« Promouvoir » n'apparaît pas pour un invité. Comme `list` est réservé aux
administrateurs, le front ne peut pas savoir s'il existe déjà un administrateur :
« Devenir administrateur » reste proposé aux comptes inscrits, et le 409 « Un
administrateur existe déjà. » le masque pour la session.

## Limitation des créations de comptes

Une même adresse crée au plus 30 comptes invités et, comptées à part, 30
inscriptions par heure. Au-delà, `guest` répond 429 « Trop de comptes invités
créés depuis cette connexion. Réessaie plus tard. » et `register` 429 « Trop
d'inscriptions depuis cette connexion. Réessaie plus tard. », sans créer de
compte. La limite est large exprès : les membres d'un club réunis derrière une
même connexion doivent pouvoir s'inscrire le même soir. Une demande refusée
pour sa saisie (pseudo, e-mail, mot de passe) ne compte pas ; une demande
refusée ensuite (pseudo déjà pris) compte. Le contrôle a lieu avant le hachage
du mot de passe. L'adresse est `REMOTE_ADDR`, comme pour la connexion ; sans
adresse connue, rien n'est compté. Le décompte passe par le port
`Shared\Throttle` ([Infrastructure](infrastructure.md)), sous les clés
`guest:<adresse>` et `register:<adresse>`.

## Limitation des tentatives de connexion

Après 5 échecs sur un même compte en 15 minutes, ou 20 depuis une même
adresse, `login` répond 429 « Trop de tentatives de connexion. Réessaie dans
quelques minutes. », même avec le bon mot de passe, jusqu'à la fin de la
fenêtre. Le contrôle a lieu avant la vérification du mot de passe. Un compte
existant est compté par son id : passer du pseudo à l'e-mail ne remet pas le
compteur à zéro. Une connexion réussie efface les échecs du compte, pas ceux
de l'adresse. L'adresse est `REMOTE_ADDR` (aucun mandataire devant
l'application) ; `api/auth.php` la transmet à `AuthController`.

Port `LoginAttempts` (`failuresSince`, `record`, `clear`), implémenté par
`PdoLoginAttempts` sur la table `login_attempts` (migration
`502-tentatives-connexion.sql`). Les clés sont `id:` ou `ip:` suivi de
l'empreinte SHA-256 : ni identifiant ni adresse en clair. Les lignes de plus de
24 h sont effacées à chaque écriture.

## Purge des invités inactifs

`purgeGuests` (administrateurs) supprime les comptes invités sans activité
depuis 30 jours (`last_seen_at`, ou `created_at` s'ils n'ont jamais été vus) et
répond `{deleted}`. Journal : `Purge de N compte(s) invité(s) inactif(s)`, dans
la même transaction. Leurs parties restent, sous « (compte supprimé) » ; une
session qui désigne un compte supprimé est traitée comme déconnectée. Bouton
« Purger les invités inactifs » dans la carte Maintenance.

---

← [Discussions](discussions.md) · [Sommaire](README.md) · [Tournois](tournois.md) →
