# Report ciblé de l’unicité des résultats

Pour une base saine, conserver le parcours normal. En cas de conflit confirmé par les audits, sauvegarder la base et isoler les écritures avant bascule. Exécuter les opérations séparément pour chaque instance.

1. Contrôler la liste complète avec `php artisan migrate:status`. Identifier les deux migrations enforce_unique_active_esbtp_resultats et enforce_unique_normalized_active_esbtp_resultats.
2. Lancer `php artisan resultats:preparer-lecture --force` pour installer uniquement la projection virtuelle. Ne pas poursuivre en cas d’échec.
3. Lancer `php artisan migrate --force` avec une option `--path=database/migrations/fichier.php` par migration indépendante vérifiée. Ne jamais passer une liste vide. Pour ce lot, les quatre migrations concernent les versions, les approbations et les preuves du jury et des bulletins.
4. Contrôler les migrations restantes et la lecture par période. Les deux index restent à installer. Les écritures concurrentes restent exposées aux doublons. Éviter toute migration globale tant que les conflits persistent.
5. Faire arbitrer les résultats par la scolarité. Pour chaque année, exécuter `php artisan resultats:audit-unicite --annee=ID --json` puis ajouter `--periodes`. Après résolution, vérifier les migrations en attente puis exécuter `php artisan migrate --force` et contrôler les deux index.

En cas de retour à la version antérieure, laisser la colonne virtuelle additive en place. Ne pas lancer de rollback global, ne jamais inscrire manuellement les contraintes dans la table des migrations.
