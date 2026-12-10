# API du pilotage académique

Ces routes JSON alimentent le centre `/esbtp/pilotage-academique`. Elles utilisent la session Laravel, le jeton CSRF et les permissions académiques. Elles ne constituent pas une API publique.

## Lecture

`GET /esbtp/pilotage-academique/data`

Filtres : `year_id`, `period`, `system`, `class_id`.

La réponse contient notamment `summary`, `classes`, `alerts`, `sheets`, `students`, `actor_activity`, `scope` et `freshness`. `actor_activity.actors` expose les compteurs `notes_entered`, `notes_updated`, `notes_touched`, `subjects_count`, `classes_count` et `sheets_completed` calculés depuis les notes et fiches réelles.

## Couverture des notes (bandeau embarqué)

`GET /esbtp/pilotage-academique/classes/{classe}/couverture`

Paramètres : `annee_universitaire_id`, `periode`, `recalculer` (facultatif).

- Lecture : `academic_health.view` ou `academic_health.view_own`, sans activation du module Pilotage.
- Périmètre : `academic_pilotage.view_all` ou `academic_sheets.view` pour le périmètre global ; sinon classes autorisées selon les affectations et activités académiques.
- Un acteur hors périmètre reçoit HTTP 403 avant toute lecture du cache. Le droit `view_own` seul ne donne pas accès aux notes chiffrées ni à leurs auteurs.
- Le recalcul forcé exige en plus `academic_health.recalculate` ; limitation de fréquence inchangée.
- Le tableau de bord conserve ses propres permissions.

## Synchronisation

`POST /esbtp/pilotage-academique/synchronize`

- Avec `class_id` : recalcule les alertes, les snapshots étudiants et le snapshot de la classe.
- Sans `class_id` et avec un périmètre global : traite un lot borné de snapshots obsolètes.
- Sans `class_id` et avec un périmètre restreint : retourne `422` et demande une classe autorisée.

La réponse contient `ok`, `message`, `filters`, `sync` et `failures`. Les réponses partielles utilisent le statut `207`.

## Alertes

`POST /esbtp/academic-alerts/{alert}/transition`

Body :

```json
{
  "status": "acknowledged",
  "reason": "Contrôle lancé avec le responsable de saisie."
}
```

Transitions autorisées :

- `open -> acknowledged|dismissed`
- `acknowledged -> in_progress|resolved|dismissed`
- `in_progress -> resolved|dismissed`

Une transition interdite retourne `422` avec le code `academic_pilotage.invalid_transition` et `details.allowed_transitions`. Le détecteur peut résoudre automatiquement une alerte devenue absente. Cette résolution système crée un événement `auto_resolved` sans acteur humain.

## Historique

- 2026-12-09 : le bandeau de couverture devient accessible indépendamment du module Pilotage ; périmètre et permission de recalcul inchangés. Aucun changement de format de réponse.

- 2026-07-14 : ajout de la synchronisation globale bornée, du graphe de transitions, de la réconciliation automatique des alertes et des métriques d'activité des correcteurs.


### Lecture individuelle de réinscription et performance SQL

Le détail AJAX réutilise l'élection du dossier source sans calcul financier. Les requêtes de couverture comparent la date d'évaluation à la borne exclusive de demain (journée locale incluse), sans envelopper la colonne dans DATE(). Les matières attendues sont indexées en mémoire par ID ; les évaluations dont la matière manque ne déclenchent pas une seconde recherche d'une relation déjà chargée avec les suppressions douces. Les plans EXPLAIN sur les données des écoles restent à mesurer ; aucun index supplémentaire n'est ajouté à l'aveugle.
