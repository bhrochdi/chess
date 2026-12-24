# Sécurité, sessions et cookies

## Mise à jour depuis la version 0.15.0

1. Sauvegarder les fichiers, les paramètres privés et la base. Attendre la fin des parties des invités. Les anciennes sessions sans horodatage deviennent invalides. Un invité ne pourra pas récupérer sa session avec un mot de passe.
2. Appliquer le patch à la racine du dépôt. Tester sur une copie de la base. Conserver la configuration de production et le fichier SQLite hors de la racine publique.
3. **SQLite** applique les migrations 700 et 701 à la première requête qui utilise la base. Vérifier les droits d’écriture du dossier de la base.
4. **MySQL** nécessite les migrations avant la remise en service. Avec un accès en ligne de commande, exécuter `php bin/migrate.php`. Sur OVH sans SSH, si la dernière migration enregistrée est 600, exécuter localement `php deploy/ovh/package.php --depuis=600`, importer une seule fois `build/ovh-base.sql` dans phpMyAdmin, puis transférer le contenu de `build/ovh/` en préservant `api/config.php` et les données. Ne jamais envoyer le script SQL dans le dossier public.
5. Vérifier HTTPS, le domaine et le port vus par PHP, puis tester connexion, refus des cookies, partie, déconnexion et révocation sur deux appareils. Les origines différentes du site sont refusées. La configuration suppose que le serveur voit l’adresse réelle du client, comme pour les limites de connexion existantes. Avec un mandataire, configurer les adresses de confiance au niveau du serveur avant d’utiliser le blocage.
6. En cas de retour en arrière, arrêter les requêtes. Restaurer les fichiers et la base à partir de sauvegardes cohérentes et invalider les anciennes sessions PHP du site. L’ancien code ignore la version des sessions révoquées.

## Que voit l’administration ?

**Administration → Sécurité et sessions** affiche les échecs d’authentification des 15 dernières minutes et des 24 dernières heures. Les refus intervenus avant la vérification du mot de passe ne sont pas comptés. Les lignes par identifiant sont exclues pour éviter un double comptage. Actualiser pour obtenir une nouvelle photographie.

Le panneau présente les 30 sources les plus actives et tous les blocages manuels encore en vigueur. Une source est une empreinte pseudonymisée du réseau vu par le serveur. Elle ne désigne pas forcément une personne. Seul un alias dérivé est affiché. Une adresse partagée peut concerner tout un club.

- Après 5 échecs sur 24 h, un administrateur peut bloquer une autre source pendant une heure. Les connexions par mot de passe, inscriptions et créations d’invités sont alors refusées. Les sessions déjà établies restent valables.
- Débloquer lève la mesure manuelle et conserve les limites automatiques de 5 échecs par identifiant et 20 par adresse sur 15 minutes. Une entrée expirée est ignorée immédiatement et supprimée au prochain blocage.
- Dans **Utilisateurs**, « Déconnecter » révoque toutes les sessions d’un autre compte inscrit à la prochaine requête authentifiée. En cas de vol de mot de passe, suspendre aussi le compte et organiser un changement de mot de passe avant réactivation. La révocation seule permet une nouvelle connexion.
- Le journal d’administration conserve l’auteur, la date et l’action. Les blocages, déblocages et révocations par l’admin sont enregistrés dans la même transaction que la modification. Les messages d’exceptions internes sont exclus des journaux de l’application.

## Sessions

Le cookie de session PHP est nécessaire à la connexion. Il est inaccessible au JavaScript, limité au navigateur, marqué SameSite=Lax et Secure en HTTPS. L’identifiant change à la connexion. Seules la connexion et la déconnexion modifient ce cookie. Les sessions expirent côté serveur après 30 minutes d’inactivité ou 12 heures au total. Les clics, frappes et défilements signalent uniquement une activité, sans transmettre le contenu des interactions. Le polling seul ne prolonge pas la connexion. La durée du stockage PHP de l’hébergeur peut raccourcir ces délais.

Un compte inscrit peut choisir **Mon compte → Déconnecter tous mes appareils**. Un changement de rôle ou de suspension invalide aussi les anciennes sessions. Aucun identifiant de session n’est affiché dans le panneau. Une requête déjà en cours n’est pas annulée.

## Cookies et audience

La mesure est désactivée par défaut. Le visiteur peut accepter, refuser, continuer sans choisir ou retirer son accord via **Gérer les cookies** en bas de page. Le choix reste propre au navigateur.

| Cookie | Rôle | Durée |
| --- | --- | --- |
| PHPSESSID par défaut | Session du joueur | Session du navigateur, avec limites serveur |
| lc_audience | Accord ou refus explicite, sans identifiant | 180 jours |
| lc_visit | Valeur fixe 1 après accord, pour limiter les doubles comptages | 30 minutes |

L’API vérifie le choix avant de compter une visite au chargement de la page. Les trois catégories correspondent à une largeur inférieure à 680 pixels, de 680 à 1023 pixels ou d’au moins 1024 pixels. Ces tailles ne permettent pas de reconnaître exactement le type d’appareil. Les compteurs sont indicatifs et ne mesurent pas des visiteurs uniques. Les onglets simultanés peuvent compter plusieurs fois.

La table d’audience conserve uniquement la date UTC, la catégorie et le total. Le tableau affiche sept jours, aujourd’hui compris. Les agrégats de plus de trente jours sont supprimés à la prochaine écriture. Le retrait efface le témoin de visite et arrête les prochains comptages, sans déduire les visites passées des totaux. La protection contre les abus réutilise une empreinte de la source, limitée à 60 comptages par heure. Les tables de limitation purgent les entrées de plus de 24 h au prochain enregistrement. Les journaux du serveur web et leurs durées de conservation dépendent de l’hébergeur.

### Plausible (préparé, désactivé)

`public/js/analytics.js` peut charger la mesure Plausible, qui ne pose aucun cookie et ne garde aucun
identifiant de visiteur. Il est livré inactif (domaine vide) et n'agit pas tant que la CSP n'autorise pas
`plausible.io`. Une fois activé, il ignore les visiteurs qui envoient « Do Not Track » et les hôtes locaux ;
la politique de confidentialité doit alors citer ce sous-traitant. Procédure : `docs/plan-actions-seo.md`.

## Limites et exploitation

Le panneau ne surveille pas tout le trafic réseau et ne détecte pas à lui seul une extraction de données. Les protections de l’application complètent la surveillance OVH, les correctifs PHP et serveur, des sauvegardes chiffrées et vérifiées, les permissions minimales en base et une protection anti-DDoS adaptée. Sur une installation neuve, créer le premier administrateur avant de rendre l’inscription accessible. Vérifier la politique de confidentialité et les durées de conservation selon les obligations applicables au site.
