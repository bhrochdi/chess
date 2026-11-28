<?php
/*
 * Le Cercle — configuration de la base sur l'hébergement mutualisé OVH.
 *
 * Copier ce fichier vers « api/config.php » dans le paquet (build/ovh/api/),
 * puis reprendre les valeurs affichées par l'espace client OVH :
 * Hébergements → votre hébergement → Bases de données.
 *
 * Ne jamais versionner le fichier rempli.
 */

return [
    'db_host'    => 'nomdelabase.mysql.db', // « Adresse du serveur »
    'db_port'    => 3306,
    'db_name'    => 'nomdelabase',          // « Nom de la base »
    'db_user'    => 'nomdelabase',          // « Utilisateur » (le même nom chez OVH)
    'db_pass'    => '',                     // mot de passe choisi à la création
    'db_charset' => 'utf8mb4',
];
