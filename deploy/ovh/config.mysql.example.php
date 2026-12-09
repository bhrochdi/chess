<?php

/*
 * Exemple de configuration MySQL distante pour le transfert local vers
 * o2switch. Copier hors du dépôt et remplacer les valeurs par celles fournies
 * dans l'espace client o2switch. Ne jamais versionner le fichier rempli.
 */

return [
    'db_host'    => 'hote-mysql-fourni-par-o2switch',
    'db_port'    => 3306,
    'db_name'    => 'nom-de-la-base',
    'db_user'    => 'utilisateur-mysql',
    'db_pass'    => 'mot-de-passe',
    'db_charset' => 'utf8mb4',
];
