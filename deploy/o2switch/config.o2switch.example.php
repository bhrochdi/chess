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
 * la fonction mail() de PHP (expéditeur no-reply@<domaine de la requête>). Sur
 * l'adresse de test <domaine>.<compte>.odns.fr, l'expéditeur serait ce nom-là :
 * mettre 'mail_confirmation' => false le temps des essais si besoin.
 */

return [
    'db_host'    => 'localhost',
    'db_port'    => 3306,
    'db_name'    => '',          // <compte>_lecercle
    'db_user'    => '',          // <compte>_lecercle
    'db_pass'    => '',
    'db_charset' => 'utf8mb4',
];
