<?php
/*
 * Le Cercle — exemple de configuration de la base de données.
 *
 * Copier ce fichier vers « config.php » dans le même dossier, puis
 * adapter les identifiants à ton installation WampServer.
 *
 *   copy api\config.example.php api\config.php
 *
 * IMPORTANT : config.php contient les identifiants et n'est JAMAIS
 * versionné (il est ignoré par git via .gitignore).
 */

return [
    'db_host'    => '127.0.0.1',
    'db_port'    => 3306,
    'db_name'    => 'le_cercle',
    'db_user'    => 'root',
    'db_pass'    => '',          // mot de passe MySQL (vide par défaut sur WampServer)
    'db_charset' => 'utf8mb4',
    // WampServer n'a pas de service d'envoi d'e-mail : sans cette ligne, un compte inscrit reste
    // « adresse à confirmer » (ni messages privés, ni tournois). En production, l'omettre.
    'mail_confirmation' => false,
    // Adresse du site dans les liens des e-mails, si ce n'est ni https://le-cercle.space ni un poste local :
    // 'site_url' => 'https://club.exemple.fr',
    // « Continuer avec Google » : identifiants d'un client OAuth « Application Web » (docs/architecture/utilisateurs.md).
    // Sans eux, le bouton n'apparaît pas.
    // 'google_client_id'     => '',
    // 'google_client_secret' => '',
];

/*
 * Sans serveur MySQL, la base peut tenir dans un fichier SQLite, créé avec
 * ses tables à la première requête. Le placer hors de TOUTE racine web (sous
 * WampServer, pas dans c:/wamp64/www/, que « localhost » sert en entier) :
 *
 * return [
 *     'db_driver' => 'sqlite',
 *     'db_path'   => 'c:/wamp64/data/le-cercle.sqlite',
 * ];
 *
 * Hébergement mutualisé OVH : voir deploy/ovh/config.ovh.example.php.
 */
