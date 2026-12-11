# Préparation des visuels Nouveautés — #2013 (non publiée)

Source : captures Chromium isolées, données de démonstration. Aucun accès authentifié au tenant ni mesure LWS. Candidat 0929082b65a1957e610edd835e2aba2825944c76, run 48586438996 / artefact 16426340644. Avant : c0718f3, arbre identique à la base f7e78b7, run 48415942794 / artefact 16340412240. Copies binaires de James10192/klassci-landing@19b533846cb4f6321173c578915e36510a142dc3 ; mêmes empreintes Git vérifiées. Le pack est mobile (390 × 844, DPR 1 ; écart au standard DPR 2). Ne pas présenter comme une preuve du tenant.

| Fichier sous `public/images/nouveautes/2026-12/` | Blob Git | Octets |
|---|---|---:|
| classe-telephone-apres-ci-0929082.webp | 5da24f9959974bf1187f455ff564a8f4164a2ef4 | 11624 |
| doublons-telephone-apres-ci-0929082.webp | 8cc890e0ddee5fce0d03ed0d25cbd6ab9195e01a | 19490 |
| export-etudiants-telephone-apres-ci-0929082.webp | 883fda53ae1677c6de7b92c9b9071657194f9e5b | 24494 |
| reinscription-diagnostic-telephone-apres-ci-0929082.webp | 2a9b413e644d00fce4bc8e00b28aab664d184cea | 27396 |
| reinscription-selection-telephone-apres-ci-0929082.webp | cd0a6db84fc9ef4972014b39d5d1e7ef52264456 | 15724 |
| reinscription-selection-telephone-avant-ci-c0718f3.webp | 816ad0917b63eecb27552cd85cbb525cfebd7653 | 15672 |

## Affectation prévue dans la fenêtre Nouveautés

| Entrée | Permission à contrôler avec les routes et rôle réel | Capture |
|---|---|---|
| Inscrire un étudiant : choix de la classe et places disponibles | inscriptions.create | classe-telephone-apres-ci-0929082.webp |
| Inscription : correspondances de doublons plus lisibles | inscriptions.create | doublons-telephone-apres-ci-0929082.webp |
| Exporter les dossiers étudiants | students.view | export-etudiants-telephone-apres-ci-0929082.webp |
| Réinscription groupée : sélectionner les dossiers | students.view et droits métier de réinscription | reinscription-selection-telephone-avant-ci-c0718f3.webp / reinscription-selection-telephone-apres-ci-0929082.webp |
| Diagnostic de réinscription | droits métier de réinscription à vérifier | reinscription-diagnostic-telephone-apres-ci-0929082.webp |

La seule paire avant/après sélectionnée est à état comparable ; les autres sont des vues après seules. Ne pas inventer d'avant. Captures ordinateur à compléter. Privilégier les captures réelles sur presentation si disponibles.

## Activation différée

Ne pas modifier la clé whatsNew.v, le contenu actif resources/data/nouveautes.php, le registre docs/nouveautes-en-attente.md ou publier le changelog sur cette branche. Après audit Composer vert (#2024), revue et fusion #2013, déploiement puis recette tenant, vérifier la sélection visuelle avec le mainteneur. Rattacher les visuels Landing à #64 et effectuer sa validation. Ensuite préparer la PR Nouveautés avec les entrées et permissions confirmées, chemins images stables, nouvelle clé whatsNew.v à la date réelle de publication, trailer Changelog-public du SHA effectivement publié, et solder uniquement les lignes du registre réellement livrées. Aucune propagation aux écoles avant les gates applicables.


## Solde documentaire — 11 décembre 2026

Landing #64 fusionnée au SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195 ; Vercel production `dpl_2sxSjqVNkKjaJ3FVfa92Z2Venfgv` READY, alias klassci.com et www.klassci.com. Le navigateur web de l’agent ne permet pas de contrôler directement le rendu public. CI sur 9f836d0 : Laravel 48761079785, sécurité 48761079814, hygiène 48761123845 PASS ; test ciblage Nouveautés PASS. Les illustrations sont celles de CI, pas des captures tenant.

| Ligne historique | Entrée interne (regroupement) |
|---|---|
| 2026-12-10 · #2012 · Grille des informations personnelles sur une, deux ou trois colonnes selon l'écran, sans rangées inutilement vides. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Recherche dans les listes premium sans doublons visuels (nationalités notamment), insensible aux accents, message explicite si aucun résultat. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Pied de fenêtre compact sur mobile et action de retrait du parent alignée avec son titre, même en présence d'une saisie non enregistrée. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Matricule lisible intégralement dans son champ et actions de vérification accessibles sur petit écran. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Les listes premium suivent la cascade niveau, filière et classe, sans réinitialiser les valeurs ou les droits de saisie. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Sélecteurs des fragments initialisés avec leurs options et libellés, en-tête étudiant plus compact sur téléphone. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Historique des inscriptions organisé en cartes lisibles et suppression des boutons de sauvegarde redondants dans le formulaire embarqué. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-10 · #2012 · Carte de doublon lisible et actions adaptées ; recette visuelle avec résultats réels simulés et protection des textes affichés. | Inscription : vérifier les doublons |
| 2026-12-10 · #2012 · Cartes compactes, recherche de filières sur tous les écrans et sélection clavier/tactile des contrôles. | Exporter / Réinscription groupée |
| 2026-12-10 · #2012 · Sélecteurs premium, champs, cartes et confirmations dans les fenêtres étudiant et inscription. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-09 · #2010 · Préservation du statut d’affectation et des observations lorsque ces champs ne sont pas transmis lors d’une mise à jour. | Modification d’une inscription : préserver les informations |
| 2026-12-09 · #2010 · Retour au profil depuis l’inscription sans quitter l’édition rapide, avec protection de la saisie. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-09 · #2010 · Plein écran mobile sans marge résiduelle et espace de travail stable entre les onglets d’édition rapide. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-09 · #2010 · Vérification de capacité et transfert rattachés au formulaire et à la classe sélectionnée. | Inscription : choisir la classe et confirmer le transfert |
| 2026-12-09 · #2010 · Sélection de classe : synchronisation du dialogue de transfert et de la capacité, liste étudiant allégée. | Inscription : choisir la classe et confirmer le transfert |
| 2026-12-09 · #2010 · Recherche de parents existants sur tout le répertoire, tri serveur et chargement par pages dans l’édition étudiant. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-09 · #2004 · Nouvelle inscription : sélection de classe, confirmation de transfert et doublons adaptés au téléphone ; tableau de classes conservé sur ordinateur. | Inscription : choisir la classe et confirmer le transfert |
| 2026-12-09 · #2009 · Édition rapide étudiant et inscriptions sans iframe, accès direct sur téléphone et enregistrement AJAX. | Dossiers étudiants : édition rapide et sélecteurs premium |
| 2026-12-09 · #2009 · Export et réinscription groupée adaptés au téléphone, recherche des filières et actions tactiles ; bureau conservé. | Exporter / Réinscription groupée |

Les détails sont regroupés par bénéfice dans les deux langues ; aucun comparatif distinct n'est disponible pour l’édition rapide. Le mainteneur a confirmé la validation des écrans vus directement sur presentation (#2012 commentaire 7606190530). La capture réelle ou visual-check du tenant, avec périmètre et SHA installé, reste à documenter avant propagation ; y inclure le modal Nouveautés du candidat final. Ne pas utiliser ce solde comme une dérogation au garde de déploiement.
