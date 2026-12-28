# Harmonisation des jurys LMD

## Mise en service sur une instance de recette

1. Appliquer les migrations d’harmonisation du 28 décembre 2026 et synchroniser le registre des permissions avec le processus habituel de l’établissement. Vérifier les 14 entrées `lmd.harmonisation.*` et les droits réellement accordés avant activation.
2. Donner `module.lmd.access`, `lmd.harmonisation.view` et `lmd.harmonisation.configure` au compte de paramétrage. Ouvrir les harmonisations depuis les jurys LMD ou via `/esbtp/lmd/harmonisation`. Le module est désactivé par défaut. Conserver pour le premier essai les codes anonymes, le PV signé obligatoire et la validation par une autre personne.
3. Rattacher chaque intervenant au jury de classe comme membre ou par affectation complémentaire. Cette dernière ne compte pas dans le quorum. Le droit `all` étend le périmètre à tous les jurys de classe. Les droits portent sur un jury entier, y compris ses différentes UE.
4. Avec `rules`, associer les types réels d’évaluation aux composantes TD, CM et TP. Les correspondances sont vides à l’origine. Vérifier les seuils, les plafonds et les pondérations sur un dossier connu avant de traiter une promotion.

## Séance

Les noms courts de permissions ci-dessous ont le préfixe `lmd.harmonisation.`. Les écrans utilisent la session web authentifiée et les protections CSRF du portail.

- **Semestre** — Exporter le support avec `export`. Joindre le PV signé en PDF de 10 Mo au maximum et sa référence avec `enter`. Simuler puis saisir les propositions avec `propose` ou `enter`. Examiner les dérogations séparément avec `override`.
- **Excel** — Conserver les références du classeur généré. Utiliser une composante par ligne de matière. Avec `import`, prévisualiser, corriger toutes les erreurs puis confirmer le même fichier. Les propositions restent en brouillon.
- **Séance annuelle** — Vérifier les présences et le quorum. Ouvrir la vue salle sur le deuxième écran avec `project`. Projeter uniquement cette fenêtre. Prendre la main, envoyer la sélection ou le dossier, mettre en pause avant de changer de jury et céder la main si nécessaire. Le mode nominatif exige aussi `identity`. La navigation s’appuie sur les filières et les jurys de classe.
- **Décision** — Avec `validate`, revoir ensemble toutes les propositions d’un étudiant. Une modification de séance ou de calcul peut produire un conflit HTTP 409. Actualiser et comparer avant de reprendre. Les notes d’origine restent conservées. Réserver les justificatifs et annexes à `audit`. Le droit `issue` permet l’émission du PV. La publication reste une opération distincte.

## Rectification et recette avant ouverture

Une cohorte déjà publiée reste verrouillée. Archiver les pièces initiales et passer par « Dépublier pour modifier » pour la cohorte concernée. Contrôler les calculs, le PV rectificatif, le motif et la nouvelle version avant republication.

Effectuer un essai sur deux établissements aux règles différentes, dont un désactivé. Contrôler le transfert entre deux postes, la coupure réseau, le vidéoprojecteur réel, l’impression, la rectification après publication et la vue étudiante. Vérifier également le parcours BTS. En cas de suspension, désactiver le module dans les paramètres et conserver les pièces ainsi que le journal.

## Départements académiques

Appliquer aussi la migration `2026_12_28_163000_create_lmd_departements.php`. Synchroniser les permissions puis ouvrir **LMD → Départements académiques**. Chaque année démarre sans regroupement. La filière continue à servir de libellé de classement en l’absence d’activation.

1. Choisir une année universitaire. Créer des départements ou reprendre les périmètres d’une année précédente. La reprise laisse les responsables à désigner. La correspondance avec un département existant ou une UFR est facultative et explicite.
2. Rattacher un domaine, une mention ou un parcours. Un rattachement précis l’emporte sur une règle générale. L’exclusion retire le département concerné. Deux rattachements positifs au même niveau provoquent un refus. Une classe sans parcours identifiable reste à rattacher.
3. Désigner les responsables et leurs usages. Activer, examiner les changements puis confirmer. Un changement concurrent impose de refaire l’aperçu. Les jurys déjà rattachés et engagés conservent leur affectation figée.
4. Ouvrir **Suivi pédagogique** pour consulter les UE, les statistiques ou les résultats individuels publiés. Ces habilitations agissent dans le suivi départemental. Les droits préexistants des autres modules restent indépendants. Contrôler notamment les permissions globales déjà accordées.
5. Dans **Harmonisation des notes**, filtrer la synthèse puis choisir le jury de référence et les destinataires de la même année et du même département. La diffusion conserve les correspondances des évaluations et impose de traiter les brouillons avant confirmation.

Toutes les opérations exigent un compte actif, l’accès au module LMD et la permission de consultation des départements. Les suffixes suivants complètent le préfixe `lmd.departements.`.

| Permission | Portée |
|---|---|
| view | Accès aux départements autorisés |
| manage | Configuration annuelle de l’établissement |
| assign | Affectation des responsables dans l’établissement |
| all | Tous les départements actifs, pour les opérations déjà permises |
| pedagogie | Maquette du parcours et UE des semestres de la classe |
| resultats | Bulletins publiés, nom, moyenne et crédits |
| statistiques | Moyennes par semestre et synthèse des jurys habilités |
| export | Classeur de synthèse avec la permission d’export des harmonisations |
| distribute | Diffusion des conditions avec la permission de gestion des règles du jury |

Une affectation ne confère pas les permissions d’action. Chaque usage doit aussi être coché pour le responsable, sauf portée globale. Un membre ou opérateur directement rattaché à un jury conserve cette habilitation indépendamment du département. Aucun responsable ajouté par cette interface ne compte automatiquement dans le quorum.

Lors de la confirmation de la configuration départementale, les projections de l’année concernée sont suspendues. Prévenir les pilotes avant de confirmer. La reprise est explicite. Un transfert vers une personne pilotant déjà une autre séance est refusé jusqu’à l’arrêt de celle-ci.
