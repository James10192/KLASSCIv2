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

Modèle audité, service de lecture paginée et recherche active, résolution legacy pure et tests unitaires préparés. **Migration non générée** : le connecteur GitHub n'a pas de terminal Artisan et le runtime local n'a ni clone accessible ni Composer. Aucun appel du catalogue depuis la production et aucune permission ni option nouvelle exposée avant schéma et tests. Le lot ne peut pas être déclaré livrable en l'état.

## Préparation du lot 2 (non exposée)

Mutations du service : créer, modifier les champs autorisés et définir le statut actif sous verrou transactionnel partagé avec l'encaissement. Le code stable ne peut pas être modifié et la suppression via une instance Eloquent est interdite (aucun delete de masse ne doit être introduit). L'unicité du code est imposée par la future contrainte SQL, y compris pour les archives. Le statut ne passe pas par le payload de modification ; les futures routes vérifieront les permissions dédiées avant les mutations. Les validations de données sont testées sans schéma ; les tests transactionnels/audit et de concurrence attendent les migrations Artisan. Aucun appel depuis les routes ni nouvelle permission activée.
