# Navbar web authentifiée

## GET /navbar/summary

Même garde web/auth que les trois endpoints historiques. Réponse JSON privée, non stockable (`Cache-Control: private, no-store`). Les données et les permissions sont recalculées pour l'utilisateur courant ; aucun cache partagé.

```json
{
  "notifications": {"notifications": [], "unread_count": 0},
  "messages": {"messages": [], "unread_count": 0},
  "quick_actions": {"actions": []}
}
```

Les trois sous-objets ont le même contrat que GET /navbar/notifications, GET /navbar/messages et GET /navbar/quick-actions. Les routes historiques et les mutations restent disponibles. Le layout fait un seul appel au chargement puis après les actions qui actualisaient déjà la navbar. Les actualisations sont sérialisées : une seule lecture en cours et une actualisation suivante regroupant les demandes reçues pendant cette lecture. Une réponse devenue obsolète n'est pas rendue. Aucune relance spontanée après erreur, aucun changement de contrat serveur.

## Historique

- Nouveau GET /navbar/summary : addition rétrocompatible, aucune suppression de route.

## Recette performance et incident hébergement

- Vérifier sur presentation : étudiant, enseignant, caissier et administration ; desktop et mobile, notifications non lues, messages, actions autorisées, marquage/suppression, badge mobile. Sans authentification, la route doit refuser l'accès.
- Onglet Network : une requête summary au chargement, aucune des trois anciennes routes GET depuis le layout ; pas de relance automatique sur HTTP 429/503.
- Recherche RDV : saisie rapide, effacement, 1–2 caractères (validation explicite toujours possible), filtres, Entrée, historique, pagination, recherche par nom, téléphone, référence et faute de frappe. Simuler HTTP 429/503 et confirmer que les résultats précédents restent affichés sans rechargement automatique.
- Lancer `php artisan test tests/Feature/RendezVous/RechercheRdvTest.php`, `php artisan test tests/Feature/Navbar/ActionsRapidesSelonLesDroitsTest.php`, `php artisan test tests/Feature/Mobile/NavbarMobileShellTest.php` dans l'environnement de recette configuré, jamais sur la base de production.
- Lors du déploiement habituel, régénérer les caches routes/vues selon le processus de l'instance. Aucune migration ni modification d'environnement requise.
- Comparer avant/après sur une fenêtre de fréquentation comparable : volume des routes navbar et RDV, p50/p95 des réponses réussies, nombre et proportion des 429 signalés MySQL, snapshots CPU/MySQL par instance. Ne pas extrapoler une baisse du nombre de requêtes HTTP en baisse identique de CPU ou SQL.
- Si la surcharge subsiste : relever les requêtes lentes et les plans EXPLAIN des SELECT sur une copie de recette ; vérifier les index existants avant toute migration. Auditer les cron et workers de toutes les instances, les listes d'inscriptions/étudiants, les PDF et les traitements de masse. Aucun test de charge sur une production déjà saturée.

- Novembre 2026 : sérialisation des actualisations navbar côté navigateur, badge zéro cohérent, restauration RDV robuste aux valeurs d'URL invalides. Tests Node exécutés dans Laravel CI. Vérifier desktop/mobile, plusieurs mutations rapprochées et historique RDV sur presentation.
