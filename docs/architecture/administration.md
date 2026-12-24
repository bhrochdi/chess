# Administration (`src/Admin/`)

[Architecture](README.md) › Administration

`AdminService` donne le journal et le tableau de bord, en lecture seule et
réservés aux administrateurs (`api/admin.php`) :

| Action | Réponse |
|--------|---------|
| `journal` | `{ entries }` : 200 entrées `{ actor: { id, pseudo }, action, at }`, les plus récentes d'abord |
| `dashboard` | `{ counts }` : `accounts`, `online` (vus depuis 70 s), `open`, `playing`, `finished` (parties en ligne), `roomMessages` |

La page (`#/admin`, réservée aux administrateurs) montre le tableau de bord et
six tuiles, une par sujet, avec une ligne chiffrée tirée des réponses déjà
chargées (`public/js/core/admin-topics.js`) :

| Tuile | Adresse | Contenu | Ligne de la tuile |
|-------|---------|---------|-------------------|
| Comptes | `#/admin/comptes` | Utilisateurs | nombre de comptes |
| Parties | `#/admin/parties` | Parties | parties en cours, défis ouverts |
| Salons | `#/admin/salons` | Salons, Modération des salons | nombre de salons |
| Tournois | `#/admin/tournois` | Tournois | nombre de tournois |
| Leçons de l'Académie | `#/admin/lecons` | Leçons | nombre de leçons et de brouillons |
| Journal et maintenance | `#/admin/journal` | Journal, Maintenance | date de la dernière action |

Une tuile ouvre son sujet seul, sous un lien « ← Administration » ; une
adresse de sujet inconnue ramène à `#/admin`. La ligne du journal donne une
date plutôt qu'un total, l'API n'en renvoyant que les 200 dernières entrées.

Le sujet « Comptes » (tuile Utilisateurs) montre, en plus des opérations déjà
décrites, le classement Elo de chaque compte et permet de le nommer ou de le
retirer du rôle de modérateur (`setRole`, voir [Administration des
comptes](utilisateurs.md#administration)), ainsi que de modifier son pseudo,
son e-mail, sa présentation et son avatar (`adminEditProfile`). Ces actions
restent réservées aux administrateurs côté serveur ; un modérateur n'a pas
accès à la page `#/admin`, seules `ban`/`unban` lui sont ouvertes côté API.

La page se lit dans la langue du site. Le journal est enregistré en français, une
phrase par action écrite avec `Shared\JournalLine` ; la page la traduit à
l'affichage ([Langues](langues.md#administration)).

Ports : `JournalReader` et `DashboardCounts`, implémentés dans
`src/Infra/Admin/`. Les écritures d'administration restent dans leur module
(`Game`, `Chat`, `Tournament`, `User`, `Academy`), qui journalise lui-même :
le sujet « Leçons de l'Académie » de la page d'administration écrit par
`LessonEditor` (voir [Académie](academie.md#éditeur-des-leçons)). La
maintenance purge les parties terminées et les invités inactifs ; une
sauvegarde se fait avec `mysqldump`.

---

← [Tournois](tournois.md) · [Sommaire](README.md) · [Sécurité et tests](securite-et-tests.md) →
