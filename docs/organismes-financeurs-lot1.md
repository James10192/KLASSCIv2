# Organismes financeurs — lot 1 (#1954)

## Contrat du schéma à générer avec Artisan

Exécuter dans le clone Laravel, depuis la branche de travail, **avant** de raccorder les parcours :

```sh
php artisan make:migration create_esbtp_organismes_financeurs_table
php artisan make:migration add_organisme_financeur_id_to_esbtp_paiements_table
php artisan make:migration rattacher_organismes_financeurs_historiques
```

Renseigner ensuite les fichiers **générés** par Artisan (pas de migration manuelle).

- esbtp_organismes_financeurs : id bigint unsigned, nom string(180), code string(80) unique et stable, categorie string(120) nullable (donnée configurable), email nullable, telephone nullable, adresse nullable, responsable nullable, observations text nullable, is_active bool par défaut true, timestamps. Index (is_active, nom, id). Aucun hard-delete métier.
- esbtp_paiements : organisme_financeur_id bigint unsigned nullable ; FK restrictive et index. Ne pas modifier le type, le montant, le statut, le reçu, les dates ou le mode des versements existants à ce stade.
- Un troisième fichier généré par Artisan effectue le rattachement historique idempotent. Créer les deux organismes génériques de reprise (pas de ville inventée). Utiliser un code stable unique ; ne pas écraser les noms ou attributs déjà configurés. Figer les alias historiques dans la migration elle-même. Écritures par lots bornés, uniquement pour les lignes non rattachées, aucun N+1, y compris paiements soft-deleted pour préserver l'historique. Ne pas rattacher arbitrairement un avoir sans parent ; la ventilation suit le parent. Vérifier les comptes et montants nets avant/après, toutes années et statuts. Conserver les modes historiques jusqu'à ce que tous les consommateurs comprennent le nouveau mode générique. Ne pas déduire un organisme d'une référence libre. Ne pas toucher au module bourses avant son lot.
- Rétrocompatibilité : le code actuel continue d'accepter les anciens modes pendant la transition. Aucune option générique en caisse avant validation de tous les chemins serveur et des agrégats.
- La migration de schéma ne doit pas être annulée destructivement si des paiements sont rattachés ; prévoir une stratégie de rollback compatible avec les anciennes lectures et sauvegarde préalable.
- Respecter les règles d'instance isolée, journal d'audit, CSRF et permissions. La désactivation doit verrouiller la même ligne que la saisie. Le service de sélection refuse un appel hors transaction, afin que le verrou ne soit pas libéré avant l'écriture. Le code stable est immutable après création. Les anciens reçus conserveront leur libellé historique (instantané d'affichage à définir lors du raccordement).
- Tests attendus : catalogue vide et volumineux, recherche, permissions, archivage, validation d'organisme actif, rattachement idempotent, mode historique et avoir parent, montant/statut/reçu inchangés, budget SQL et recette MariaDB/MySQL.

## État du lot

Modèle audité, service de lecture paginée et recherche active, résolution legacy pure et tests unitaires préparés. **Migrations générées** par Artisan sur runner GitHub isolé, run 47801810242, job 146569497318 ; trois squelettes récupérés puis complétés. Aucun appel du catalogue depuis la production et aucune permission ni option nouvelle exposée avant schéma et tests. Le lot attend les tests SQL et la recette avant livraison.

## Préparation du lot 2 (historique, avant les routes HTTP)

Mutations du service : créer, modifier les champs autorisés et définir le statut actif sous verrou transactionnel partagé avec l'encaissement. Le code stable ne peut pas être modifié et la suppression via une instance Eloquent est interdite (aucun delete de masse ne doit être introduit). L'unicité du code est imposée par la future contrainte SQL, y compris pour les archives. Le statut ne passe pas par le payload de modification ; les futures routes vérifieront les permissions dédiées avant les mutations. Les validations de données sont testées sans schéma ; les tests transactionnels/audit et de concurrence attendent les migrations Artisan. Aucun appel depuis les routes ni nouvelle permission activée.

## Preuve de génération et stratégie de reprise

Run : https://github.com/James10192/KLASSCIv2/actions/runs/47801810242 ; artefact Artisan 16051752591. Les trois noms et squelettes proviennent du runner. Backfill : scan borné par clé primaire des seuls encaissements non rattachés, normalisation figée et stricte, créations génériques seulement lorsqu'un historique correspondant existe, transactions par lot ; aucun changement des montants, statuts, dates ou modes. Les avoirs restent rattachés via le parent pour les futurs agrégats. Exécuter avant exposition et hors écritures concurrentes des anciens modes (fenêtre de maintenance). Rollback applicatif compatible sans retrait du schéma ; rollback de schéma interdit si le catalogue contient des données. Tests et mesures SQL en attente.

Tests SQL ciblés : `tests/Feature/Finances/OrganismesFinanceursTest.php` vérifie la reprise idempotente y compris soft-delete, attente, avoir parent, conservation du catalogue configuré et des écritures, et le budget d'une requête pour la lecture groupée. Le parcours reconnaît aussi les natures NULL comme les scopes canoniques de paiement.

## Catalogue HTTP (lot 2)

Routes web autonomes avec permission de consultation et droit de mutation spécifique, CSRF, throttling, aucun droit ordinaire accordé par défaut. Recherche et pagination AJAX avec repli HTML, formulaires et statut explicite, aucune suppression ni exposition du mode générique. Recette SQL du SHA 68ae05b : 12 tests, 79 assertions et compilation Blade réussis sur MariaDB 10.11 et MySQL 8.0 (run 47805085005). Une dépréciation PHPUnit. Recette navigateur réelle et CI de la consolidation restent à confirmer.

## Consolidation sans réécriture

Le contrôle des annonces par commit refuse le correctif 68ae05b (changement visible sans ligne ajoutée au registre dans ce commit). Le lot est consolidé depuis presentation 1eaa12c, en conservant tous les fichiers applicatifs et tests à l'identique. L'ancien historique reste accessible dans #1955. Aucun contrôle désactivé. Le registre couvre la fonctionnalité et les corrections d'interface. Les preuves SQL du précédent SHA ne remplacent pas la CI du nouveau SHA.

## Contrôle premium et consolidation finale

Sélecteur de statut `x-au-select` (écoute du change natif), filtre catégorie exact et repli sans JS par radio. Le garde de performance exige le ticket dans le troisième champ du trailer ; la consolidation précédente #1971 échouait sur ce format, non sur les tests. Vérifier les deux gardes sur le nouveau SHA, sans modifier leurs scripts.
