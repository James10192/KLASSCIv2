# API CLI — diagnostic MySQL

`GET /api/cli/performance/mysql?jours=7` : jeton personnel Sanctum (pas une session web) portant **cli:read et cli:admin**. Limite spécifique 2 appels/minute, en plus de la limite CLI globale. Fenêtre entière 1–90 jours, défaut 7. Réponse `{success:true,data:{instance,fenetre,tables,plans}}`, identique au JSON Artisan `performance:mysql`. `tables` : présence, index ordonnés ; `plans` : trois EXPLAIN estimés. Pas de SELECT métier exécuté, aucune requête arbitraire, aucune mutation. 401 non authentifié, 403 abilities, 422 validation, 429 limite, 503 indisponibilité. Pas de cache HTTP. Lancer une école à la fois hors pic. Ne pas interpréter les estimations comme des mesures. Les traces restent sur `GET /api/cli/traces/lentes` (cli:read), voir [contrat](CLI_TRACES_LENTES.md).

## Historique
- Novembre 2026 : création additive, aucun changement de contrat historique.
