# API interne — éligibles aux réinscriptions groupées

## GET /esbtp/reinscription/bulk/eligibles

Route nommée `esbtp.reinscription.bulk-eligibles`. Session authentifiée, paywall, même accès que le tableau de bord des réinscriptions et permission `inscriptions.create`. Retour JSON : `students`, tableau de lignes `{id, matricule, nom_complet, classe, telephone, email, fiche_complete}`. Sélection et sérialisation canoniques dans `BulkReinscriptionService`. Pas de mutation, pas de cache persistant. Un refus de permission retourne 403.

## POST /esbtp/reinscription/api/bulk-execute

Route nommée `esbtp.reinscription.api.bulk-execute`. La mutation exige explicitement `inscriptions.create`, en plus de l'accès au module et du CSRF de session. Même permission que les boutons des deux pages. Limite existante : 10 appels/minute, 100 dossiers/appel. Les règles d'éligibilité, de dérogation et les transactions par étudiant restent inchangées. Les réponses 403 (permission manquante), 422 (validation ou aucun succès) et 200 (au moins un succès) sont conservées ou explicitées.

## Historique

- 2026-12-01 : restriction de sécurité du POST : les clients qui n'ont que l'accès général au module doivent obtenir `inscriptions.create` avant toute écriture. Aucun changement de schéma JSON ou des routes de lecture.

- 2026-12-01 : route interne additive destinée au chargement différé du modal du tableau de bord ; aucun changement du contrat de la route existante de la liste des étudiants.
