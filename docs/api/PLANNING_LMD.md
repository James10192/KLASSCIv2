# Planning LMD et année universitaire

Ces routes web utilisent la session de l’établissement. La lecture exige `lmd.planning.view`. La modification exige `lmd.planning.edit` et un jeton CSRF.

## Lecture

Sur `GET /esbtp/lmd/planning`, `GET /esbtp/lmd/planning/partial` et `GET /esbtp/lmd/planning/volumes`, transmettre `annee_universitaire_id` ou son alias `annee_id` avec l’identifiant de l’année. Sans valeur explicite, la page utilise l’année de travail de l’établissement. La sélection ne change pas l’année globale.

L’actualisation partielle transmet le nom de l’année dans `annee_name` et le rendu des examens dans `examens`. Le calcul des volumes sépare les planifications actives de chaque année.

## Écriture

Pour `PATCH /esbtp/lmd/planifications/{ecueId}` et `POST /esbtp/lmd/planifications/bulk-update`, conserver la même année que celle de la liste dans le contexte de la modification. Une année inactive reste consultable.

## Historique

### 2026-12-18

**Changement incompatible** pour les clients qui envoyaient deux identifiants d’année contradictoires, une année inconnue ou une année inactive en écriture. Ces demandes sont refusées avec le statut 422 en JSON. Les appels sans paramètre continuent d’utiliser l’année de travail.
