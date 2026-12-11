# Prompt : vérifier les aperçus de partage (étape 3 du plan SEO)

À coller dans l'extension Claude pour Chrome, navigateur connecté à Facebook.
Contexte : `docs/plan-actions-seo.md`, étape 3 ; détail technique des balises
dans `docs/architecture/pages-publiques.md`.

L'extension ne publie rien : elle lit, elle teste et elle rapporte. Les trois
vérifications se font sur des outils de test, pas sur des publications.

## Prompt

```
Tu vas vérifier, sans rien publier ni modifier, que les aperçus de partage du site
https://le-cercle.space s'affichent correctement (titre, description, image).
Travaille en lecture seule : ne publie aucun message, ne remplis aucun formulaire
de connexion à ma place, ne saisis aucun mot de passe. Si un outil demande une
connexion que je n'ai pas déjà faite, arrête-toi sur cet outil et dis-le-moi.

1. Choisir les pages à tester (liste dans l'ordre) :
   a. https://le-cercle.space/
   b. https://le-cercle.space/blog
   c. https://le-cercle.space/blog/regles-des-echecs
   d. https://le-cercle.space/blog/ouvertures-pour-debutants
   e. une page de tournoi : ouvre https://le-cercle.space/tournoi, prends le
      premier tournoi listé (/tournoi/<id>) ; s'il n'y en a aucun, note-le et passe.
   f. une page de partie /partie/<id> : prends l'adresse d'une partie publique
      si le site en propose une ; sinon note-le et passe.

2. Facebook (outil officiel, gratuit) :
   - Ouvre https://developers.facebook.com/tools/debug/
   - Pour chaque page de la liste, colle l'adresse, clique sur « Déboguer », puis
     sur « Scrape Again » une fois si l'aperçu semble ancien.
   - Relève : titre (og:title), description (og:description), image (taille
     affichée, aucune erreur), avertissements ou erreurs listés par l'outil.

3. LinkedIn (équivalent, si je suis connecté) :
   - https://www.linkedin.com/post-inspector/ : même relevé pour a, b, c et e.

4. X (Twitter) : l'outil de validation de cartes n'existe plus. Ne tweete rien.
   Vérifie seulement que la page c contient bien dans son code source les balises
   twitter:card, twitter:title, twitter:description et twitter:image (clic droit,
   « Afficher le code source », recherche « twitter: »), et que l'adresse de
   twitter:image s'ouvre dans un onglet et affiche une image.

5. Image dynamique : pour e et f, ouvre l'adresse de la balise og:image
   (de la forme https://le-cercle.space/og/…jpg) dans un onglet. Vérifie qu'une
   image s'affiche, qu'elle ne montre pas de texte coupé, et note ses dimensions
   si le navigateur les donne (attendu : 1200 x 630).

6. Rapport final, sous forme de tableau en français :
   page | outil | titre OK | description OK | image OK | problème constaté
   Puis, en dessous, la liste courte des anomalies à corriger, avec pour chacune
   l'adresse concernée et la capture ou le message d'erreur de l'outil.
   Ne propose pas de modifier le site toi-même : je te donnerai le rapport à
   transmettre à mon développeur.
```

## Après le test

- Aucune anomalie : rien à faire, cocher l'étape 3 du plan.
- Anomalie : transmettre le rapport à Claude Code, qui corrige les balises
  (`og:*`, `twitter:*`) dans `src/Infra/Pages/PageLayout.php` ou
  `public/index.html`, puis envoyer le correctif à OVH et relancer « Scrape Again ».
- WhatsApp n'a pas d'outil de test : envoyer l'adresse à soi-même (« Moi-même »)
  et regarder l'aperçu au bout de quelques secondes.
