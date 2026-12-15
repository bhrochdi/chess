# Formulaire de contact : refus des champs invalides et champ piège, sans faire partir de vrai message.
contact_ok='"name":"Smoke","email":"smoke@exemple.fr","topic":"question","message":"Contrôle HTTP du formulaire."'
expect_api 422 /api/contact.php '{"action":"send","name":"Smoke","email":"pas-une-adresse","topic":"question","message":"Contrôle HTTP du formulaire."}' 'Adresse e-mail invalide.'
expect_api 422 /api/contact.php '{"action":"send","name":"Smoke","email":"smoke@exemple.fr","topic":"spam","message":"Contrôle HTTP du formulaire."}' 'Choisis un sujet.'
expect_api 422 /api/contact.php '{"action":"send","name":"Smoke","email":"smoke@exemple.fr","topic":"question","message":"court"}' 'Ton message doit compter'
expect_api 422 /api/contact.php '{"action":"send","name":"Smoke","email":"smoke@exemple.fr","topic":"question"}' 'Paramètre « message » manquant ou invalide.'
# Champ piège rempli : réponse d'un envoi réussi, aucun e-mail envoyé ni compté.
expect_api 200 /api/contact.php "{\"action\":\"send\",$contact_ok,\"website\":\"http://spam.example\"}" '{"ok":true,"sent":true}'
expect_api 400 /api/contact.php '{"action":"inconnue"}' 'Action inconnue.'
