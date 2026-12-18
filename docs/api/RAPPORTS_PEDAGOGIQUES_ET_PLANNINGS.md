# Rapports pédagogiques et filtres des emplois du temps

## Rapports

Les routes web GET `/esbtp/rapports/{type}`, `/esbtp/rapports/{type}/pdf` et `/esbtp/rapports/{type}/pdf/preview` acceptent `annee`, identifiant entier positif. Les types sont `rentree`, `trimestre` et `annuel`. Chacun exige sa permission `reports.academic.{type}`. Sans paramètre, le rapport utilise l’année courante. En son absence les indicateurs sont indisponibles. Une année introuvable donne une réponse 404.

Les inscriptions validées sont actives, finalisées et non supprimées. Le rapprochement distingue les dossiers actifs, les dossiers non finalisés et les étudiants distincts. Les classes comptées ont une inscription validée. Les enseignants sont planifiés sur une séance de l’année. Le tableau annuel regroupe les inscriptions et évaluations par classe. Le solde agrégé requiert `finance.unpaid_count.view`. Aucun montant individuel ou collectif n’est transmis.

## Emplois du temps

Les routes GET `/esbtp/emploi-temps` et `/esbtp/emploi-temps/refresh` acceptent les filtres indépendants `is_active` et `is_current` (0 ou 1), ainsi que `period_status` (`current`, `expired`, `upcoming`). Les bornes de la période sont inclusives. Les fragments HTML `html_indicateurs` et `html_bulk` accompagnent les cartes et le tableau dans la réponse AJAX.

## Historique

### 2026-12-18

**Changement incompatible de sémantique** pour les consommateurs qui déduisaient l’activation des dates. Le filtre d’activation repose sur le drapeau stocké. Le filtre calendaire utilise désormais `period_status`. Les rapports utilisent le périmètre de la liste des inscriptions validées.
