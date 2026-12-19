# Registre des diplômes et sessions de jury

Les routes web du registre utilisent le préfixe `/esbtp/diplomes`, une session authentifiée, le contrôle d’accès de l’établissement et la permission `diplomes.view`. Les écritures exigent un jeton CSRF. Les requêtes AJAX de listes portent l’en-tête `X-Requested-With: XMLHttpRequest`. Les liens « Charger plus » conservent les filtres. Les mêmes routes servent une page complète sans JavaScript.

## Parcours

| Verbe et chemin | Permission supplémentaire | Effet |
|---|---|---|
| GET / | — | File. Filtres `q` par début du matricule, du diplôme ou de la référence, `session_id`, `etudiant_id`, `statut` parmi `pret`, `a_verifier`, `correction`, `non_admis`. 20 lignes par curseur. |
| GET sessions | — | 20 sessions par curseur. `q` filtre la référence ou la promotion. |
| GET sessions/nouvelle | diplomes.create | Formulaire préremplissable avec `classe_id` et `annee_universitaire_id`. |
| POST sessions | diplomes.create | Crée la session avec référence unique, date, promotion, type de jury, année, diplôme, spécialité et classe facultatives. Accepte un scan signé facultatif. |
| GET sessions/{session} | — | 25 candidats par page, bulletins BTS ou LMD indicatifs, accès à la saisie individuelle. |
| GET sessions/{session}/imprimer | diplomes.create | Projet PDF marqué BROUILLON d’après le modèle PV publié. N’approuve aucune décision. |
| POST sessions/{session}/scan | diplomes.create | Dépôt unique de la pièce signée, sous verrou. |
| GET sessions/{session}/preuve | diplomes.create ou diplomes.approve | Consultation du scan signé, journalisée. |
| GET dossiers/nouveau | diplomes.create | Accepte `session_id`, `matricule` ou `etudiant_id`. Sans session, reprise historique. |
| POST dossiers | diplomes.create | Saisie par matricule. Le dossier reste à vérifier en l’absence d’une identité unique ou d’une pièce. |
| GET dossiers/{dossier} | — | Fiche, blocage, actions autorisées, historique. |
| GET dossiers/{dossier}/modifier | diplomes.create | Correction si aucune attestation valide ne subsiste. |
| PUT dossiers/{dossier} | diplomes.create | Motif et révision obligatoires. La correction annule l’approbation précédente. |
| GET dossiers/{dossier}/justificatif | diplomes.create ou diplomes.approve | Consultation de la preuve individuelle ou du scan partagé. |
| POST dossiers/{dossier}/controle | diplomes.approve | Valide ou renvoie en correction. |
| GET dossiers/{dossier}/historique | — | 10 événements par curseur. Avec AJAX et `Accept: application/json`, renvoie les fragments `html` et `actions`. |

Les formulaires de dépôt utilisent `multipart/form-data` et le champ `preuve`. Le serveur accepte PDF, JPEG et PNG jusqu’à 12 Mo, sous réserve des limites PHP et du serveur HTTP. La pièce est privée, séparée par instance et contrôlée par empreinte SHA-256. Le scan signé déposé sur une session ne peut être écrasé. La pièce d’un dossier historique peut être remplacée en correction avec conservation de la trace.

## Décision et approbation

Les champs de saisie sont `matricule`, `decision`, `diplome`, `specialite`, `mention` et `page_pv`. La décision vaut `en_attente`, `admis`, `ajourne`, `refuse` ou `reporte`. Sans session, `annee` et `date_jury` au format AAAA-MM-JJ sont requises et `reference_pv` est facultative. Avec session, l’année, la date et la référence proviennent du PV. La page doit être renseignée avant validation.

Une saisie ouvre un dossier `a_verifier`. Un contrôle exige la `revision` courante. L’action `retour` exige un `motif` et place le dossier en `correction`. La correction renvoie le dossier dans la file. L’action `valider` exige `compare=1` et le sceau `controle` fourni sur la fiche. Ce dernier lie l’identité, la décision et la pièce affichées à la révision examinée. L’acteur ne peut avoir saisi ou corrigé le dossier ni déposé le scan commun. Aucune validation n’est possible avant la date du jury.

La validation fige les données du dossier dans `donnees_approuvees`. Seul un dossier `valide` avec admission et preuve conforme peut être émis. Le contrôle de fichier est refait côté serveur avant émission. Toute attestation valide bloque la modification. Les opérations d’émission, d’annulation et de remplacement ont leurs propres permissions. Aucun document n’est créé automatiquement par le registre.

## Historique

- 18 décembre 2026 — Création des routes privées du registre, du dépôt des preuves, des décisions et du contrôle par la direction. Aucun changement incompatible avec les routes précédentes.
