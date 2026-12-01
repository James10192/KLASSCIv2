<?php

return [
    // Mode incident opt-in : remplace les INSERT de traces_lentes par un
    // journal local borne. Ne pas activer APP_DEBUG pour profiler.
    'file_mode' => env('TRACES_LENTES_FICHIER', false),
    'duration_ms' => (int) env('PERF_DUREE_MS', 1000),
    'sql_ms' => (int) env('PERF_SQL_MS', 500),
    'query_count' => (int) env('PERF_REQUETES', 100),
    'single_query_ms' => (int) env('PERF_SQL_UNITAIRE_MS', 250),
    'repetition_count' => (int) env('PERF_REPETITIONS', 10),
    'sample_percent' => (int) env('PERF_ECHANTILLON_PCT', 0),
    // 0 conserve les horaires historiques ; choisir une minute distincte
    // sur chaque instance partageant le même quota de ressources.
    'backup_minute' => (int) env('PERF_SAUVEGARDE_MINUTE', 0),
    // Décalage des tâches de maintenance différables, distinct des sauvegardes.
    'maintenance_minute' => (int) env('PERF_MAINTENANCE_MINUTE', 0),
    // Désactivation explicite seulement : OPTIMIZE TABLE est une maintenance
    // potentiellement coûteuse, pas une tâche métier ni une sauvegarde.
    'weekly_optimize_database' => env('PERF_OPTIMISATION_DB_HEBDOMADAIRE', true),
    // Opt-in : un seul export groupé de bulletins en cours par instance.
    'serialiser_exports_bulletins' => env('PERF_SERIALISER_EXPORTS_BULLETINS', false),
    // 0 = historique sans verrou ; attente bornée à 5 s pour les PDF identiques.
    'pdf_cache_lock_wait_seconds' => (int) env('PERF_PDF_CACHE_LOCK_WAIT_SECONDS', 0),
];
