# Annonces dues aux écoles


Chaque ligne commençant par `- ` est un changement visible déjà fusionné, dont
l'entrée de la fenêtre « Nouveautés » (`resources/data/nouveautes.php`) et le
changelog public (klassci-landing, FR + EN) restent à écrire.

On ajoute la ligne dans la PR de la fonctionnalité ; on la retire dans celle qui
écrit l'entrée, captures avant / après prises sur presentation. Tant qu'une
ligne reste ouverte, `git push origin presentation:<école>` est refusé
(`.githooks/pre-push`, via `bin/garde-nouveautes.sh registre`).

Format : `- AAAA-MM-JJ · #PR · ce que l'école voit de changé`

## Ouvertes

- 2026-12-10 · #2012 · Grille des informations personnelles sur une, deux ou trois colonnes selon l'écran, sans rangées inutilement vides.

- 2026-12-10 · #2012 · Recherche dans les listes premium sans doublons visuels (nationalités notamment), insensible aux accents, message explicite si aucun résultat.

- 2026-12-10 · #2012 · Pied de fenêtre compact sur mobile et action de retrait du parent alignée avec son titre, même en présence d'une saisie non enregistrée.

- 2026-12-10 · #2012 · Matricule lisible intégralement dans son champ et actions de vérification accessibles sur petit écran.

- 2026-12-10 · #2012 · Les listes premium suivent la cascade niveau, filière et classe, sans réinitialiser les valeurs ou les droits de saisie.

- 2026-12-10 · #2012 · Sélecteurs des fragments initialisés avec leurs options et libellés, en-tête étudiant plus compact sur téléphone.

- 2026-12-10 · #2012 · Historique des inscriptions organisé en cartes lisibles et suppression des boutons de sauvegarde redondants dans le formulaire embarqué.

- 2026-12-10 · #2012 · Carte de doublon lisible et actions adaptées ; recette visuelle avec résultats réels simulés et protection des textes affichés.

- 2026-12-10 · #2012 · Cartes compactes, recherche de filières sur tous les écrans et sélection clavier/tactile des contrôles.

- 2026-12-10 · #2012 · Sélecteurs premium, champs, cartes et confirmations dans les fenêtres étudiant et inscription.

- 2026-12-09 · #2010 · Préservation du statut d’affectation et des observations lorsque ces champs ne sont pas transmis lors d’une mise à jour.

- 2026-12-09 · #2010 · Retour au profil depuis l’inscription sans quitter l’édition rapide, avec protection de la saisie.

- 2026-12-09 · #2010 · Plein écran mobile sans marge résiduelle et espace de travail stable entre les onglets d’édition rapide.

- 2026-12-09 · #2010 · Vérification de capacité et transfert rattachés au formulaire et à la classe sélectionnée.

- 2026-12-09 · #2010 · Sélection de classe : synchronisation du dialogue de transfert et de la capacité, liste étudiant allégée.

- 2026-12-09 · #2010 · Recherche de parents existants sur tout le répertoire, tri serveur et chargement par pages dans l’édition étudiant.

- 2026-12-09 · #2004 · Nouvelle inscription : sélection de classe, confirmation de transfert et doublons adaptés au téléphone ; tableau de classes conservé sur ordinateur.

- 2026-12-09 · #2009 · Édition rapide étudiant et inscriptions sans iframe, accès direct sur téléphone et enregistrement AJAX.

- 2026-12-09 · #2009 · Export et réinscription groupée adaptés au téléphone, recherche des filières et actions tactiles ; bureau conservé.


Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.
