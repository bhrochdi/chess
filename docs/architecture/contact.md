# Contact (`src/Contact/`)

[Architecture](README.md) › Contact

Formulaire de contact : un visiteur, un invité ou un membre écrit à l'équipe du
club. Le message part par e-mail vers `contact@le-cercle.space` ; **rien n'est
gardé en base**. Le module n'utilise que `Shared` et son propre dossier.

- `ContactService` : valide le message, limite le débit, le remet au port
  d'envoi.
- `ContactTopic` : sujets proposés (`question`, `compte`, `bug`, `tournoi`,
  `partenariat`, `autre`) et leur libellé.
- `ContactMessage` : message validé, prêt à partir.
- Port `ContactMailer`, implémenté par `Infra\Mail\MailContactSender` :
  `mail()` de PHP, comme l'e-mail de confirmation
  ([Utilisateurs](utilisateurs.md#confirmation-de-ladresse-e-mail)). Expéditeur
  `no-reply@<domaine du site>`, destinataire `contact@le-cercle.space`,
  `Reply-To` : le nom et l'adresse du visiteur, pour lui répondre directement.
  Objet : `[Le Cercle] <sujet> — <nom>`.

Contrôleur `src/Infra/Http/Api/ContactController.php`, branché par
`api/contact.php`. Vue `public/js/views/contact.js` (`#/contact`), liée depuis
le pied de page et la fin de la FAQ.

## API (`api/contact.php`)

| Action | Paramètres | Accès | Réponse |
|--------|------------|-------|---------|
| `send` | `name`, `email`, `topic`, `message`, `website` (facultatif) | tous, sans session | `{ sent }` : faux si le service d'envoi a refusé le message ; 422 si un champ est invalide ; 429 au-delà des limites |

## Règles

- Nom : 2 à 80 caractères, ramené à une ligne (retours à la ligne et
  caractères de contrôle remplacés par une espace) : il finit dans un en-tête.
- E-mail : `FILTER_VALIDATE_EMAIL`, 160 caractères au plus ; refuse virgules,
  chevrons et retours à la ligne, qui ouvriraient d'autres destinataires.
- Message : 10 à 5000 caractères, fins de ligne ramenées à `\n`, caractères de
  contrôle retirés (hors tabulation).
- `website` est un champ piège, invisible pour un humain. Rempli, la réponse
  est celle d'un envoi réussi (`{ sent: true }`), sans envoi ni décompte.
- Débit, par le port `Shared\Throttle`
  ([Infrastructure](infrastructure.md)) sur une heure : 5 messages par
  adresse du client (clé `contact:<adresse>`), 60 pour tout le site (clé
  `contact:site`), qui borne la boîte de réception face à des envois venus de
  partout. Les messages invalides ne sont pas comptés.

Aucune table : la limite de débit réutilise `throttle_hits`.
