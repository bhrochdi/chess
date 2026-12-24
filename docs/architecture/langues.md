# Langues

Le site se lit en français ou en anglais. Le français est la langue d'écriture : `index.html`, les scripts et
les messages du serveur sont en français. Les autres langues sont des traductions appliquées par le navigateur au
moment d'afficher. Ni la base ni les règles du jeu ne connaissent la langue du lecteur. Le serveur ne traduit que les
[pages publiques](pages-publiques.md), qui ont une adresse par langue, les [e-mails aux joueurs](#e-mails) et les
[leçons de l'Académie](#leçons-de-lacadémie).

## Principe

**Le texte français est la clé.** `tx('Jouer')` rend « Play » quand la page est en anglais, et « Jouer » sinon.
Un texte sans traduction reste en français : une traduction oubliée se voit, elle ne casse rien.

| Fichier | Rôle |
|---------|------|
| `js/core/i18n.js` | langues proposées (`LANGS`), `tx()`, `txn()`, `txServer()`, `sanText()` ; fonctions sans accès à la page |
| `js/lang.js` | dans `<head>` : lit le choix, pose `<html lang>`, charge le catalogue avant tous les autres scripts |
| `js/i18n/<code>.js` | catalogue d'une langue : textes de la page, puis messages du serveur |
| `js/core/language.js` | traduit `index.html` avant les vues, tient le choix du menu « Plus » et la proposition à l'arrivée |

## Quelle langue s'affiche

1. l'adresse `?lang=en`, qui enregistre ce choix puis disparaît de la barre d'adresse ;
2. le choix gardé dans le `localStorage` de ce navigateur (`lecercle.langue`) ;
3. sinon le français.

La langue du navigateur ne change pas la page d'elle-même : un bandeau propose l'anglais, une seule fois. Les robots
des moteurs de recherche se présentent souvent en anglais ; une bascule automatique leur cacherait le site français.
Changer de langue recharge la page à la même adresse.

## Écrire un texte

```js
tx('Bon retour, {0}', pseudo)                      // {0}, {1}… : valeurs, dans l'ordre voulu par la traduction
txn(count, '{n} partie en cours', '{n} parties en cours') // {n} : le nombre ; « 0 » est singulier en français, pluriel en anglais
sanText('Nf3')                                     // Cf3 en français, Nf3 en anglais
```

- La clé est une chaîne écrite en toutes lettres dans l'appel : ni variable, ni concaténation. Le contrôle la lit
  dans le code.
- Une phrase entière par appel. Des morceaux collés ne se traduisent pas : l'ordre des mots change.
- Dans `index.html`, rien à ajouter : le texte et les attributs `aria-label`, `title`, `placeholder`, `alt` et
  `data-*` affichés sont lus tels quels. Une phrase coupée par des balises garde sa forme, chaque balise devenant un
  repère numéroté : `Problème<1> du jour</1>`. Les éléments sont déplacés, jamais recréés : ils gardent leurs
  identifiants et leurs icônes.
- Une traduction ne contient ni guillemet droit, ni `&`, ni balise : elle peut entrer dans du HTML. Les valeurs
  insérées passent par `esc()`, comme partout.
- Aucune comparaison sur un texte affiché. Pour une erreur du serveur, `ApiError.source` garde le message français et
  `ApiError.message` sa traduction.

## Messages du serveur

Le serveur répond en français, quelle que soit la page. `api.js` passe `error` à `txServer()`, qui cherche le message
exact, puis les modèles à trous (`Étape {0} : {1}`). Un nouveau message d'exception visible sur une page demande donc
une ligne dans la seconde partie de chaque catalogue.

- Les morceaux s'emboîtent : ce qui remplit un trou est traduit à son tour (« Étape 3 : coup « Nf9 » illégal ou inconnu. »).
- Plusieurs modèles possibles : celui qui a le plus de texte à lui l'emporte, quel que soit leur ordre dans le catalogue.
- Un message de plusieurs lignes est traduit ligne par ligne.

**Compte supprimé.** Les réponses donnent ce joueur sous le nom « (compte supprimé) » (`Shared\MemberRef`). `api()` le
traduit partout où il occupe un champ `pseudo` : une vue affiche `pseudo` tel quel, sans s'en occuper. Aucun joueur ne
peut porter ce nom, un pseudo n'ayant ni espace ni parenthèse. Les pages publiques font de même
(`PublicSite::playerName()`). Un fichier PGN garde le nom français.

## Administration

La page d'administration suit les mêmes règles, avec le même catalogue : elle se lit dans la langue du site.

Le journal reste en français dans la base : la page traduit chaque phrase à l'affichage avec `txServer()`, lignes déjà
enregistrées comprises. Un service écrit donc sa phrase en toutes lettres, avec des trous pour les valeurs :

```php
$this->journal->record($admin->id, JournalLine::of('Salon « {0} » renommé « {1} »', $room->name, $name));
```

Changer une phrase laisse les lignes déjà enregistrées sous l'ancienne forme : garder alors les deux dans le catalogue.
Une phrase inconnue du catalogue s'affiche en français.

Les noms de salons et de tournois, et les leçons ouvertes dans l'éditeur, s'affichent tels qu'ils sont écrits : l'éditeur
modifie le texte français des leçons.

## Pages publiques

Le serveur suit la même règle : `Language::tx('Tournois')` (`src/Infra/Pages/Language.php`), avec le texte français pour
clé et l'anglais dans `src/Infra/Pages/words/en.php`. `txn()` a les mêmes formes que dans le navigateur. La clé est
écrite en toutes lettres : `LanguageTest` la lit dans le code et signale une traduction absente, sans usage, aux
`{…}` différents, ou qui contient un caractère interdit. Les questions de l'aide passent par le catalogue de
l'application. Adresses et liens entre les langues : [Pages publiques](pages-publiques.md#en-anglais).

## E-mails

Deux messages vont aux joueurs : la confirmation d'adresse et le mot de passe oublié. Chacun répond à une demande faite
sur une page ouverte : le navigateur joint sa langue (`lang`) à `register`, `resendConfirmation` et
`requestPasswordReset`. Rien n'est gardé en base. Les services de `User` passent ce code au port d'envoi sans
l'interpréter ; `Language::ofCode()` le lit dans `Infra\Mail`, et un code inconnu ou absent donne le français.

Les textes suivent la règle des pages publiques : `$language->tx('…')`, anglais dans `words/en.php`, contrôle par
`LanguageTest`. Un paragraphe par appel ; le lien reste hors des textes. Il rouvre l'application dans la langue du
message (`/?lang=en&confirmer=…`, `/?lang=en#/mot-de-passe/…`), même dans un autre navigateur.

Le message du formulaire de contact est lu par l'équipe du club : il reste en français, avec le texte du visiteur tel
qu'il l'a écrit.

## Leçons de l'Académie

Les leçons sont en base, en français. `src/Infra/Academy/words/en.php` en donne l'anglais, leçon par leçon : `slug`, son nom
dans l'adresse de sa page anglaise, et `texts`, chaque texte français (titre, résumé, étapes, indices) suivi de sa
traduction. `TranslatedLessons` l'applique à la lecture ; les positions, les coups et la progression sont les mêmes.

L'application joint sa langue (`lang`) aux actions de lecture de `api/academy.php` ; un code inconnu ou absent donne le
français. Les pages publiques lisent les mêmes textes.

- **Un texte modifié par l'administration** n'est plus dans le fichier : il s'affiche en français, les autres restant
  traduits. Sa traduction est à refaire dans `words/en.php`.
- **Une leçon créée par l'administration** est en français pour tous, et n'a pas de page anglaise. Le catalogue anglais le
  dit alors en tête (`#acadFrench`). Pour la traduire, ajouter son identifiant, un `slug` et ses textes.
- Un `slug` publié ne change plus : c'est une adresse connue des moteurs de recherche.

`TranslatedLessonsTest` lit les leçons des migrations et échoue si un texte n'a pas de traduction, si une traduction ne sert
plus, ou si un coup, une case, un nombre ou une pièce diffère du français. Il ne voit pas les leçons écrites en ligne.

## Vocabulaire anglais

Anglais britannique (« colour », « analyse »), ton direct, « you ». Un même mot du site garde la même traduction partout,
aide et e-mails compris :

| Français | Anglais | À ne pas employer |
|---|---|---|
| pseudo | username | nickname |
| s'inscrire au site, à un tournoi | sign up, join | enter (sur un bouton) |
| suivre une partie | watch ; « spectator mode » | follow |
| feuille de partie | scoresheet | move list |
| classement Elo, classement du club | rating, ranking | |
| classement d'un tournoi | standings (« Ranking » en titre dans l'application, qui n'a qu'une clé « Classement ») | |
| cours (famille de leçons) | basics ; « Lesson 1 of 10 » pour une leçon | course |
| ouvrir un droit (compte, e-mail confirmé) | unlock | open |
| {0} contre {1} | {0} vs {1} | against (hors d'une phrase) |

## Contrôle

`node tests/front/check-i18n.mjs`, lancé aussi par la CI (cible `jscheck`), échoue si :

- un texte d'`index.html`, d'un appel `tx()` ou `txn()`, d'un message du serveur ou du journal n'a pas de traduction ;
- une traduction de la page ne sert plus ;
- une phrase du journal est assemblée à la main au lieu de passer par `JournalLine::of()` ;
- les `{…}` ou les repères `<1>` diffèrent de ceux de la clé, ou un caractère interdit s'y trouve.

`tests/front/unit/i18n.test.js` couvre les fonctions ; `admin-words.test.js`, avec le vrai catalogue, les phrases du journal
et les messages emboîtés de l'éditeur de leçons. Dans `tests/front/smoke.mjs`, le scénario « anglais » parcourt la
proposition, une partie, le choix gardé, le retour au français, puis une leçon, de sa page anglaise à l'Académie ;
l'administration en anglais est une étape du scénario principal, qui a le compte administrateur.

## Ajouter une langue

1. Une ligne dans `LANGS` (`js/core/i18n.js`) : nom, réglage régional, séparateur décimal, lettres des pièces, phrase
   de la proposition, et `pages` si le serveur a des pages dans cette langue.
2. `node tests/front/check-i18n.mjs --manquants <code>` écrit en JSON les textes à traduire.
3. Le fichier `js/i18n/<code>.js`, sur le modèle de `en.js`. Le menu et le contrôle le prennent en compte d'eux-mêmes.
4. Pour des pages publiques et des e-mails : un cas de `Language`, ses adresses, `words/<code>.php`, les articles et la règle
   d'adresse des serveurs. Sans cette étape, les liens mènent à l'application traduite (`data-app-href`) et les e-mails
   partent en français.
5. Pour les leçons : `src/Infra/Academy/words/<code>.php` et son code dans `TranslatedLessons`. Sans cette étape, elles
   restent en français.

Limites : `txn()` connaît deux formes, singulier et pluriel ; une langue qui en a davantage (russe, polonais, arabe)
demanderait de l'étendre. Une langue écrite de droite à gauche demanderait aussi une feuille de style adaptée.

## Ce qui reste en français

- une leçon écrite ou modifiée par l'administration, jusqu'à sa traduction ;
- les balises de partage de `/` et le manifeste ;
- l'e-mail du formulaire de contact, les noms de salons et ce qu'écrivent les joueurs.

---

← [Pages publiques](pages-publiques.md) · [Sommaire](README.md) · [Sécurité et tests](securite-et-tests.md) →
