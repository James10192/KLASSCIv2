# Audit de la chronologie académique

Depuis la racine de **chaque instance** après contrôle de la connexion à sa base, exécuter en période creuse avec un compte SQL en lecture seule.

```sh
php artisan klassci:audit-chronologie --summary
php artisan klassci:audit-chronologie --severity=critical --format=json
```

La sortie JSON contient une ligne par constat puis un bilan final. Avec `--summary`, seul le bilan est produit. Les niveaux acceptés sont critical, high et warning. Le code de succès indique que la lecture est terminée, même en présence de constats. Restreindre la diffusion des identifiants techniques.

La commande compare les dates calendaires strictes et utilise uniquement une année courante unique et valide comme référence administrative. Deux périodes qui partagent une borne peuvent correspondre à une transition volontaire. Une classe sans année peut être réutilisée. Le contrôle du workflow signale les dossiers à examiner même si des preuves historiques existent ailleurs. Un repère de groupe permet de retrouver les autres inscriptions du même étudiant sur la même année. Une spécialisation peut expliquer une multiplicité. Aucun constat ne décide du droit d’impression.

Le coût prévu comprend une lecture du calendrier, des lots de 500 inscriptions avec jointure sur la classe et une agrégation des doublons. Aucune requête par étudiant. Sur MySQL et MariaDB de recette, mesurer le temps, les lectures et la mémoire et examiner le plan de cette agrégation avant toute proposition d’index. Les lectures sont successives, donc revérifier les cas lors de saisies concurrentes.

## Consommateurs à contrôler

| Zone | Risque observé ou contrôle restant |
|---|---|
| ESBTPEtudiantController | Les API getInscriptions et les lectures par created_at peuvent présenter les imports avant les années récentes. Vérifier si chaque appelant attend un journal de saisie ou un parcours. |
| ESBTPEtudiant | La relation inscription utilise latest sur l’année configurée. Tester les doubles dossiers avant de modifier le contrat. |
| ESBTPInscription | precedantAnnee trie sur la date puis l’identifiant. Contrôler les transferts et redoublements à dates identiques. |
| EligibiliteReinscription | Garder la cible explicite, les contrôles de dossier source et la tolérance financière propre à l’école. |
| Certificats et résultats | Vérifier le parcours avec les moyennes BTS, LMD, les zéros, bulletins, relevés et crédits CECT. |
| Effectifs, tableaux de bord et exports | Comparer les agrégats sur une année sélectionnée avec et sans préinscriptions. |
| Paiements et reliquats | Conserver le rattachement comptable du versement, y compris après bascule. |
| API, CLI et Nanan Connect | Recenser les paramètres implicites et tester l’isolation entre instances. |

Ces vérifications transversales restent à exécuter sur une base anonymisée. La commande ne modifie aucun consommateur.
