# Recette technique — unicité des résultats BTS (#2002)

Le diagnostic est exclusivement en lecture : aucune correction, suppression, migration ou tâche planifiée.

```bash
php artisan resultats:audit-unicite --annee=ID_ANNEE --classe=ID_CLASSE --json
php artisan resultats:audit-unicite --annee=ID_ANNEE --json
```

Remplacer les identifiants par ceux de la base locale de recette. Commencer par une classe, puis une année. Code 0 : aucune clé exacte en double dans le périmètre ; code 1 : doublons ; code 2 : périmètre invalide. Les compteurs portent sur les lignes visibles du modèle (non supprimées, non archivées). Aucun nom, matricule, identifiant étudiant ni note individuelle n'est émis. Les groupes contradictoires diffèrent par moyenne ou coefficient ; ce n'est pas une preuve de concordance de toutes les autres colonnes. Un zéro n'est pas une absence.

Limites : diagnostic de la clé stockée seulement (pas de regroupement des alias de période, ni preuve de l'absence de doublon futur). Un périmètre sans données et un périmètre sans doublon ont tous deux zéro doublon. La commande ne remplace ni la contrainte d'unicité ni une revue métier des conflits. Une requête agrégée, sans hydratation ni N+1, plus validation du périmètre ; coût du plan SQL à mesurer sur une copie de recette avant toute utilisation sur un mutualisé. Ne pas exécuter en masse sur les écoles clientes.

Les fixtures de doublons utilisent une table temporaire legacy isolée sur la connexion de test, sans retirer la contrainte de la vraie table. La migration générée par Artisan (run 48336071117, job 148417845188) ajoute un discriminant virtuel et un index unique actif ; elle refuse les doublons sans les corriger. MySQL/MariaDB : l'ALTER TABLE peut verrouiller la table, tester durée et espace sur copie avant production. Exécuter le diagnostic par année avant migration, suspendre les écritures pendant la fenêtre de maintenance. Le rollback retire seulement la nouvelle contrainte et la colonne calculée ; il ne réécrit aucune moyenne. Tester les deux moteurs et les écritures concurrentes avant diffusion. Aucun effacement de l'historique. Générer la migration via Artisan, tester les deux moteurs et les writers, puis appliquer seulement après résolution explicite des conflits, sauvegarde et recette.

### Concurrence SQL sur les deux moteurs

`ResultatsConcurrenceSqlTest` copie le schéma exact de `esbtp_resultats` avec `CREATE TABLE ... LIKE` dans une table de test distincte, sans FK ni données réelles. Deux connexions indépendantes vérifient qu'une insertion non validée verrouille la clé, qu'une deuxième insertion reçoit 1205 (attente bornée), puis 1062 après commit du premier, et qu'un rollback libère la clé. La table est supprimée en `finally`. Ce test prouve le comportement de l'index sous concurrence InnoDB, pas l'absence de deadlocks des parcours Laravel complets. Il est exécuté sur la matrice MariaDB 10.11 / MySQL 8.0.

### Retour de classe

Les chemins d'affectation de classe et de changement rapide prennent le verrou étudiant avant l'inscription. La restauration des résultats porte sur l'année du dossier et refuse avant mutation toute clé à restaurer qui possède plusieurs lignes non supprimées (archives entre elles ou ligne active), y compris les alias reconnus de période. Aucun choix de moyenne, aucune normalisation destructive ni réactivation de soft-delete. Lecture groupée des lignes d'un dossier, mise à jour par lots de 100 identifiants, transaction appelante obligatoire. Les autres politiques de notes/bulletins et le transfert direct sans retour restent inchangés ; l'ordre des verrous de tous les autres appelants et le coût réel LWS restent à auditer.

### Audit des périodes (précontrôle complémentaire)

```bash
php artisan resultats:audit-unicite --annee=ID_ANNEE --classe=ID_CLASSE --periodes --json
```

Mode volontairement distinct : la commande sans `--periodes` conserve son contrat JSON exact. La projection SQL reconnaît les semestres 1 à 14 (préfixes S/semester/semestre, zéro initial, espaces ordinaires, tirets et underscores) et les alias annuels. Une écriture inconnue, y compris un séparateur non reconnu, est signalée et non assimilée. Les comparaisons des variantes sont binaires ; aucune collation ne décide quelle moyenne conserver. Les groupes normalisés incluent les doublons exacts ; les groupes alias en sont un sous-ensemble. Les lignes non canoniques incluent les alias isolés ; les inconnues sont comptées séparément. Code 1 si l'un de ces problèmes existe, code 0 sinon. Le total actif distingue un périmètre vide d'un périmètre propre. Une seule requête agrégée additionnelle dans ce mode (pas de modèles par résultat, aucun identifiant ni note individuelle exportés). Les tests existants sont exécutés dans la matrice SQL ; mesurer le plan sur copie LWS avant d'élargir d'une classe à une année. Ne pas déduire du diagnostic que l'index actuel bloque les alias : normalisation des données et garde des writers restent à traiter, aucun UPDATE ni changement de migration dans ce lot.

### Écritures protégées contre les alias

La saisie individuelle/groupée, la suppression manuelle, la CLI et Nanan, le recalcul et la persistance de bulletin réutilisent la projection de période métier dans leur lecture verrouillée. Une ligne active non canonique bloque le geste concerné (recalcul journalisé et non rejoué) ; les doublons sont refusés. Aucun changement automatique de période et aucun effacement. Les soft-deletes non canoniques ne sont pas réactivés lors de la génération. La lecture reste bornée aux dossiers et matières concernés, sans requête supplémentaire ; l'expression sur la période réduit cependant les possibilités d'utilisation de l'index exact, EXPLAIN et durée LWS à mesurer. L'index ne garantit toujours que l'unicité exacte, et les autres writers, valeurs inconnues et la correction des données historiques restent à traiter avant propagation.

### Régularisation locale d'un dossier (simulation obligatoire)

Sur une copie de recette, après sauvegarde, et après audit global, simuler un seul dossier :

```bash
php artisan resultats:normaliser-periodes --etudiant=ID --classe=ID --annee=ID
```

La sortie JSON ne contient que les compteurs, le statut et l'empreinte SHA-256 de l'état actif. La simulation ne modifie rien. Une période inconnue ou un groupe normalisé de plusieurs lignes bloque tout le dossier, même si les moyennes sont égales. Après revue explicite et fenêtre de maintenance sans écritures concurrentes, l'opérateur autorisé SSH peut appliquer le plan :

```bash
php artisan resultats:normaliser-periodes --etudiant=ID --classe=ID --annee=ID --appliquer --empreinte=EMPREINTE_SIMULEE --acteur=ID_SUPERADMIN --motif='Référence du dossier de régularisation validé'
```

L'identité superAdmin est déclarée par l'opérateur SSH et vérifiée comme rôle existant ; elle ne constitue pas une authentification Maker-Checker. Le verrou étudiant et les résultats actifs sont relus avant comparaison de l'empreinte. Aucun conflit ni plan périmé n'est appliqué. Une seule lecture groupée, au plus 500 lignes actives par dossier (501 entraîne un refus), écritures Eloquent seulement pour les alias isolés ; seules période, updated_by et horodatage technique sont modifiés, événements conservés et journal de motif après transaction. Les résultats archivés/supprimés et autres années restent intacts. Les bulletins et documents publiés ne sont ni recalculés ni modifiés par la commande : vérifier séparément les conséquences métier avant toute régularisation réelle. Ce n'est pas une commande de masse, ni un arbitrage de valeurs contradictoires, ni une preuve de l'absence de nouveaux alias. Ne jamais exécuter sur une école sans autorisation, sauvegarde et précontrôle. L'index inter-alias et l'audit des autres writers restent à livrer.

### Préparation de la contrainte inter-alias

Prototype exclusivement CI, sur table isolée `CREATE TABLE ... LIKE esbtp_resultats`, sans données ni FK réelles : une colonne virtuelle `periode_metier_active VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` vaut la période canonique si la ligne est active, NULL sinon (ou si inconnue) ; index unique sur étudiant/classe/matière/année/période métier. L'index exact existant demeure le rempart pour les périodes inconnues. Les tests couvrent alias, annualité, semestres distincts, archives et soft-delete, réactivation conflictuelle et deux connexions concurrentes. La projection utilise un CASE simple, sans répétition du nettoyage dans chacune des branches. Le workflow génère temporairement le squelette de migration via Artisan et le supprime avant les tests ; le fichier définitif ne sera intégré qu'après lecture du squelette et validation du prototype sur MySQL/MariaDB. Aucun DDL sur une instance cliente. Préflight global et refus sans modification nécessaires avant installation finale ; EXPLAIN/temps ALTER sur copie LWS requis.

### Migration inter-alias définitive (candidat)

Squelette Artisan récupéré depuis le job 148821376496 : `2026_12_10_013406_enforce_unique_normalized_active_esbtp_resultats.php`. Migration additive : précontrôle global des groupes actifs de période reconnue, arrêt avant DDL si un conflit existe, puis un ALTER pour la colonne virtuelle et l'index. L'expression V1 est figée dans le fichier de migration pour ne pas dépendre de changements futurs du code applicatif. Aucun UPDATE, aucune suppression et aucun choix de moyenne. Les alias isolés restent stockés comme avant ; la régularisation reste explicite. Les périodes inconnues ne sont pas assimilées entre elles et restent sous l'index exact ; elles doivent être traitées avant diffusion, même si elles n'empêchent pas ce DDL. Le rollback supprime uniquement le nouvel index et la nouvelle colonne. Le test de concurrence copie désormais le schéma réellement migré ; la fixture legacy isolée conserve les cas de conflits préexistants. Ne pas lancer la migration sur une école avant sauvegarde, audit exact et normalisé de toutes les années, résolution explicite des conflits, suspension des écritures et mesure sur copie. L'indexation de la lecture applicative par la nouvelle colonne est une optimisation distincte à mesurer ; les lectures actuelles conservent leur garde compatible legacy. Aucun déploiement réel.

### Lectures et bilan de recalcul après migration

Le scope `periodeMetier` utilise la colonne générée `periode_metier_active` et conserve l'égalité exacte (historiques pertinents et compatibilité collation). Le CASE n'est plus dans les lectures verrouillées MySQL/MariaDB ; pas de probe de schéma ni requête supplémentaire. Les soft-deletes non canoniques restent exclus de la réactivation. L'OR peut limiter l'utilisation complète de l'index : EXPLAIN sur copie LWS reste obligatoire. La migration doit précéder le démarrage des workers et la remise en ligne ; rollback code avant retrait de la colonne. Fixtures legacy de writers avec projection sans index unique, fixtures de préflight sans projection. Le recalcul synchrone récupère le retour du même handle, refuse explicitement alias/doublon et remonte l'échec au bilan ; la file asynchrone ne rejoue pas un refus métier. Le diagnostic API partage une lecture au lieu de deux. Le CLI Artisan --dry-run liste toujours le périmètre, pas les issues ; sélection exhaustive des alias hors du périmètre des évaluations à compléter. Tests budget de lecture/absence de CASE et refus CLI sync/queue ajoutés à la matrice deux moteurs.

### Chemins secondaires et sélection des alias isolés

La sélection des moyennes à recalculer utilise la même projection SQL active, y compris sans évaluation, et exclut les alias annuels. Les résultats inconnus non annuels restent dans le périmètre non filtré et l'audit des périodes demeure obligatoire. Le seed BTS TC réutilise la lecture verrouillée des résultats ; un alias ou doublon annule sa transaction (notes et bulletins compris). La fusion ECUE détecte les collisions sur une période reconnue même si les chaînes diffèrent ; le retrait explicite d'une moyenne en collision et son recalcul sont désormais dans une même transaction sous verrou étudiant. En cas d'échec du recalcul, le retrait est annulé ; le statut laissé faute de notes reste distinct. L'identité et le périmètre de la ligne sont revérifiés sous verrou. La fusion globale reste une opération de maintenance, pas une preuve de concurrence sûre avec tous les writers ; les recherches existantes par ligne de fusion ne sont pas multipliées mais la durée de la transaction de retrait doit être mesurée. Les tests couvrent l'alias isolé sans note, l'annualité, le seed atomique et le retrait refusé sur canonique non normalisée. CI et mesures LWS requises.
