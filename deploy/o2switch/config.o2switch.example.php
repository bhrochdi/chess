<?php
/*
 * Le Cercle — configuration de la base sur l'hébergement o2switch (cPanel, MariaDB).
 *
 * Modèle sans valeurs. Le fichier rempli vit sur le serveur seulement :
 *   /home/<compte>/<dossier du domaine>/api/config.php
 * Ne jamais le versionner ni le copier dans build/o2switch/ :
 * deploy/o2switch/deploy.sh n'envoie jamais api/config.php.
 *
 * La base et l'utilisateur se créent dans cPanel (Bases de données MySQL),
 * avec le préfixe imposé du compte : <compte>_lecercle. Le serveur de base est
 * sur la même machine que le site : hôte « localhost ».
 *
 * Confirmation des adresses e-mail : active par défaut, les e-mails partent par
 * la fonction mail() de PHP (expéditeur no-reply@le-cercle.space). Leurs liens
 * mènent à https://le-cercle.space, même depuis l'adresse de test
 * <domaine>.<compte>.odns.fr : y ajouter 'site_url' => 'https://<adresse de test>'
 * le temps des essais, ou couper l'envoi avec 'mail_confirmation' => false.
 */

return [
    'db_host'    => 'localhost',
    'db_port'    => 3306,
    'db_name'    => '',          // <compte>_lecercle
    'db_user'    => '',          // <compte>_lecercle
    'db_pass'    => '',
    'db_charset' => 'utf8mb4',
    // « Continuer avec Google » ; sans ces deux valeurs, le bouton n'apparaît pas (docs/architecture/utilisateurs.md).
    'google_client_id'     => '',
    'google_client_secret' => '',
];
