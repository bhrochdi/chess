<?php
/*
 * Le Cercle — configuration de la base sur l'hébergement mutualisé OVH.
 *
 * Copier ce fichier vers « api/config.php » dans le paquet (build/ovh/api/).
 *
 * SQLite (offre sans base de données) : rien d'autre à faire. La base est un
 * fichier rangé à côté du dossier www/, jamais servi par le site :
 * /home/<compte>/lecercle-data/le-cercle.sqlite. Le dossier, le fichier et les
 * tables se créent à la première visite.
 *
 * Confirmation des adresses e-mail : active par défaut, les e-mails partent par
 * la fonction mail() de PHP, relayée par OVH (expéditeur no-reply@le-cercle.space).
 * Pour la couper : 'mail_confirmation' => false.
 *
 * Ne jamais versionner le fichier rempli.
 */

return [
    'db_driver' => 'sqlite',
    // api/config.php est dans www/api/ : deux dossiers plus haut, la racine du compte.
    'db_path'   => dirname(__DIR__, 2) . '/lecercle-data/le-cercle.sqlite',
];

/*
 * MySQL (offre avec base de données) : remplacer le tableau ci-dessus par les
 * valeurs de l'espace client (Hébergements → Bases de données), puis importer
 * build/ovh-base.sql dans phpMyAdmin.
 *
 * return [
 *     'db_host'    => 'nomdelabase.mysql.db',
 *     'db_port'    => 3306,
 *     'db_name'    => 'nomdelabase',
 *     'db_user'    => 'nomdelabase',
 *     'db_pass'    => '',
 *     'db_charset' => 'utf8mb4',
 * ];
 */
