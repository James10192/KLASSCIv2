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
