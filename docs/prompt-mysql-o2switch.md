# Prompt : une base MySQL o2switch pour le site hébergé chez OVH ?

À coller dans Claude sur le web (extension Claude pour Chrome), navigateur déjà
connecté à l'espace client OVH et au cPanel o2switch.

Contexte : le site https://le-cercle.space tourne sur le mutualisé OVH avec
SQLite (voir `docs/architecture/infrastructure.md`). Le migrateur
`bin/migrate-sqlite-to-mysql.php` permet de passer à MySQL. La question est de
savoir si le PHP d'OVH peut joindre une base MySQL hébergée chez o2switch.

L'extension ne fait que lire et rapporter : elle n'ouvre aucun accès distant et
ne modifie rien. Le test de connexion réel (un script PHP envoyé sur OVH, puis
supprimé) se fait ensuite depuis Claude Code, à partir de son rapport.

## Prompt

```
Tu vas vérifier, sans rien modifier, si un site PHP hébergé sur le mutualisé OVH
peut se connecter à une base MySQL hébergée chez o2switch.

Règles :
- Lecture seule : ne crée, ne modifie et ne supprime rien (aucune base, aucun
  utilisateur, aucun hôte autorisé, aucun réglage), ne valide aucun formulaire.
- Ne saisis aucun mot de passe et ne recopie dans ta réponse aucun mot de passe,
  aucune clé, aucun jeton. Si une page demande une connexion que je n'ai pas
  déjà faite, arrête-toi sur cette page et dis-le-moi.
- Pour chaque affirmation, indique sa source : page de l'espace client (avec son
  chemin dans le menu) ou URL d'une documentation officielle. Si tu ne trouves
  pas de source, écris « non vérifié ».

Ce que je sais déjà :
- Site : le-cercle.space, hébergement web mutualisé OVH, cluster129
  (ftp.cluster129.hosting.ovh.net), PHP 8.3, aucun accès SSH.
- o2switch : offre mutualisée avec cPanel.

1. Côté OVH (espace client, onglet Web Cloud > Hébergements > le-cercle.space) :
   a. Relève l'offre exacte de l'hébergement et son centre de données.
   b. Relève l'adresse IP de sortie du cluster (IPv4 et IPv6) : c'est l'adresse
      que verra o2switch. Croise avec la page de documentation OVH qui liste les
      adresses IP des clusters mutualisés.
   c. Cherche dans la documentation OVH si le mutualisé autorise les connexions
      sortantes vers le port 3306 (ou un autre port) d'un serveur externe, et
      s'il existe un pare-feu sortant ou une liste de ports autorisés.
   d. Note si OVH propose une option « base de données » (Web Cloud Databases ou
      SQL privé) incluse ou payante avec cette offre, et son prix.

2. Côté o2switch (cPanel) :
   a. Ouvre la section « Bases de données MySQL distantes » (ou « Remote MySQL »)
      sans rien y ajouter : dis si elle existe, ce qu'elle demande (adresse IP,
      plage, nom d'hôte, joker %) et quels hôtes y figurent déjà.
   b. Relève le nom d'hôte et le port MySQL à utiliser depuis l'extérieur, la
      version du serveur (MySQL ou MariaDB, numéro exact) et si les connexions
      chiffrées (TLS) sont proposées.
   c. Cherche dans la documentation et la FAQ o2switch si l'accès MySQL distant
      est autorisé pour un site hébergé ailleurs, s'il y a un pare-feu à ouvrir
      (outil d'autorisation d'IP, ticket au support) et des limites (connexions
      simultanées, requêtes par heure).
   d. Relève l'emplacement du centre de données o2switch.

3. Rapport final, en français :
   - Verdict : « possible », « possible sous conditions » ou « impossible »,
     avec la raison principale.
   - Les étapes exactes à faire (côté OVH et côté o2switch), sans les faire.
   - Les valeurs relevées : IP de sortie OVH, hôte, port et version MySQL
     o2switch, TLS oui ou non.
   - Les risques : latence entre les deux centres de données (le site fait
     plusieurs requêtes SQL par appel, avec un rafraîchissement toutes les
     2,5 secondes pendant une partie), mot de passe en clair sans TLS,
     dépendance à deux hébergeurs.
   - Les points « non vérifié ».
```

## Après le rapport

Si le verdict est favorable, Claude Code peut faire le test réel : autoriser
l'IP de sortie d'OVH dans le cPanel o2switch (vous le faites, ou vous l'y
autorisez), envoyer sur OVH un script PHP temporaire protégé par un jeton qui
tente `fsockopen` puis une connexion PDO et mesure la latence, puis supprimer ce
script. Les identifiants de la base o2switch ne sont jamais versionnés.
