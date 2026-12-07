# API CLI — diagnostic MySQL

`GET /api/cli/performance/mysql?jours=7` : jeton personnel Sanctum (pas une session web) portant **cli:read et cli:admin**. Limite spécifique 2 appels/minute, en plus de la limite CLI globale. Fenêtre entière 1–90 jours, défaut 7. Réponse `{success:true,data:{instance,fenetre,tables,plans}}`, identique au JSON Artisan `performance:mysql`. `tables` : présence, index ordonnés ; `plans` : trois EXPLAIN estimés. Pas de SELECT métier exécuté, aucune requête arbitraire, aucune mutation. 401 non authentifié, 403 abilities, 422 validation, 429 limite, 503 indisponibilité. Pas de cache HTTP. Lancer une école à la fois hors pic. Ne pas interpréter les estimations comme des mesures. Les traces restent sur `GET /api/cli/traces/lentes` (cli:read), voir [contrat](CLI_TRACES_LENTES.md).

## Historique
- Novembre 2026 : création additive, aucun changement de contrat historique.

## Extension facultative BTS (rétrocompatible)
Ajouter `annee`, `classe`, `etudiant` (trois IDs entiers positifs ensemble), et éventuellement `semestre=semestre1|semestre2` (défaut semestre1). Sans eux les trois plans historiques sont inchangés. Avec eux : `contexte_academique` et cinq plans supplémentaires dans `plans` (inscriptions_classe, notes_bts, moyennes_bts, absences_manuelles_bts, presences_bts_fenetre). Aucun contrôle d'existence ne lit les lignes métier. Choisir les IDs réels d'une classe BTS déjà résolue pour ce semestre ; les présences utilisent la fenêtre de jours, pas toute l'année académique. Scénario un étudiant, une classe, sans recherche ni résolution TC/spécialité ni lectures eager-load. Une ancienne version serveur ignore ces options ; vérifier la présence du contexte avant toute comparaison. Pas de breaking change.
