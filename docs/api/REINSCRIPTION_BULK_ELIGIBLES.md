# API interne — éligibles aux réinscriptions groupées

## GET /esbtp/reinscription/bulk/eligibles

Route nommée `esbtp.reinscription.bulk-eligibles`. Session authentifiée, paywall, même accès que le tableau de bord des réinscriptions et permission `inscriptions.create`. Retour JSON : `students`, tableau de lignes `{id, matricule, nom_complet, classe, telephone, email, fiche_complete}`. Sélection et sérialisation canoniques dans `BulkReinscriptionService`. Pas de mutation, pas de cache persistant. Un refus de permission retourne 403.

## Historique

- 2026-12-01 : route interne additive destinée au chargement différé du modal du tableau de bord ; aucun changement du contrat de la route existante de la liste des étudiants.
