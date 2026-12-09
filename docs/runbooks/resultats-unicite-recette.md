# Recette technique — unicité des résultats BTS (#2002)

Le diagnostic est exclusivement en lecture : aucune correction, suppression, migration ou tâche planifiée.

```bash
php artisan resultats:audit-unicite --annee=ID_ANNEE --classe=ID_CLASSE --json
php artisan resultats:audit-unicite --annee=ID_ANNEE --json
```

Remplacer les identifiants par ceux de la base locale de recette. Commencer par une classe, puis une année. Code 0 : aucune clé exacte en double dans le périmètre ; code 1 : doublons ; code 2 : périmètre invalide. Les compteurs portent sur les lignes visibles du modèle (non supprimées, non archivées). Aucun nom, matricule, identifiant étudiant ni note individuelle n'est émis. Les groupes contradictoires diffèrent par moyenne ou coefficient ; ce n'est pas une preuve de concordance de toutes les autres colonnes. Un zéro n'est pas une absence.

Limites : diagnostic de la clé stockée seulement (pas de regroupement des alias de période, ni preuve de l'absence de doublon futur). Un périmètre sans données et un périmètre sans doublon ont tous deux zéro doublon. La commande ne remplace ni la contrainte d'unicité ni une revue métier des conflits. Une requête agrégée, sans hydratation ni N+1, plus validation du périmètre ; coût du plan SQL à mesurer sur une copie de recette avant toute utilisation sur un mutualisé. Ne pas exécuter en masse sur les écoles clientes.

La suite de test reproduit les doublons autorisés par le schéma historique ; après ajout de la contrainte, adapter cette fixture à un schéma legacy isolé et conserver un test réel de refus concurrent. Aucun effacement de l'historique. Générer la migration via Artisan, tester les deux moteurs et les writers, puis appliquer seulement après résolution explicite des conflits, sauvegarde et recette.
