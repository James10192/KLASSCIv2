# Raccordement générique — préparation lots 3 et 4 (#1954)

Branche empilée sur la PR #1955. Ne pas fusionner dans la branche du catalogue ni activer le mode avant la couverture complète. Le mode `prise_en_charge` reste absent de l'enum et des formulaires publics. Les nouveaux services sont préparatoires, sans appel depuis un parcours de production.

- Rattachement explicite sous transaction : organisme actif verrouillé, pas de mass assignment du FK, aucun changement du statut ; une correction vers un mode classique efface le rattachement. Un avoir hérite du parent. Les droits, le verrou d'écriture du paiement et les règles Maker-Checker restent obligatoires dans chaque point d'entrée.
- Projection courante : sélection groupée des seuls modes de prise en charge et avoirs validés des parents validés ; allocations exclusives de la catégorie directe ; montants en centimes, attente séparée, catégorie 0 non imputée, anciens modes résolus par code de reprise y compris sans FK. Aucun montant d'arriéré inclus. Aucun écran consomme encore cette projection.
- À compléter avant activation : instantané du libellé des nouveaux reçus (migration générée Artisan ou mécanisme durable après audit), garde des parcours desktop/mobile et CLI, idempotence incluant financeur, admissions #1951, correction de mode, agrégats reliquats et documents. L'enum et la config devront être alignées ensemble en dernière étape.
- Tests SQL ciblés sur le dernier SHA ; aucun résultat supposé avant exécution. 

Projection des reliquats ajoutée : quatre lectures au maximum visées, avoirs agrégés par parent et inscription, réservations distinctes, aucun mélange avec frais courants. Résolution historique explicitement limitée aux deux anciens modes même après extension future de l'enum. Tests de recette à confirmer. Aucun consommateur existant modifié.

## Libellé historique des reçus

Migration produite par Artisan (run 47808408278, job 146592208144), colonne nullable 180 caractères. La saisie fige le nom sous le verrou du financeur ; renommer/archiver ne réécrit aucun reçu. Une correction autorisée conservant le même financeur conserve le libellé, un changement de mode l'efface. Lecture sans relation et sans requête supplémentaire. Pas de backfill de noms rétrospectifs ; les anciens libellés mairie/conseil restent canoniques. PDF deux exemplaires et aperçu utilisent la même méthode. Les avoirs et les exports doivent encore adopter explicitement le libellé parent avant activation du mode. Tests SQL et A4 ajoutés, exécution du nouveau SHA à confirmer.

## Export détaillé

Le même libellé documentaire est désormais utilisé dans les deux exports Excel, le CSV de repli et le PDF détaillé ; sélection explicite de la colonne snapshot dans la requête bornée. Test de relecture SQL puis instantané scalaire sur un paiement générique après renommage. Le test précédent échouait car le fixture ne renseignait pas les FK obligatoires : utilise désormais factory()->pour($inscription). Aucun changement des calculs ni du mode autorisé. Les avoirs et les filtres par financeur restent à raccorder.

## Écritures de caisse et reliquats (mode désactivé)

Le store partagé PC/mobile et l'action de reliquat raccordent le financeur dans leur transaction ; validation stricte de l'ID, permission de caisse, attente conservée et clé de reliquat liée au financeur. Le garde spécifique utilise une configuration **false** sans variable d'environnement, à ne pas activer avant couverture de tous les parcours et agrégats. Les options publiques restent inchangées. Le contrôle de doublon temporel de caisse existant distingue désormais le financeur générique ; son atomicité générale reste à traiter dans #1954 avant activation. Tests HTTP caisse et action reliquat ajoutés. Aucun droit ni accès nouveau en production, ni modification de l'enum. Recette SQL à confirmer.

## Corrections et avoirs

Édition sous verrou du paiement et nouvelle vérification de son état et des verrous comptables ; permission de caisse vérifiée lorsque le mode générique est impliqué, refus pour reliquat ou versement déjà traité, conservation du snapshot si même organisme, effacement en cas de sortie du mode. Le modèle refuse un nouveau mode générique incomplet sans lecture SQL. Avoir et remboursement héritent du FK et du snapshot du parent sous son verrou, y compris après archivage. L'agrégation reste déterminée par le parent, pas par le mode de l'avoir. Tests HTTP/SQL et non-régression ajoutés. Les écritures directes Query Builder, autres parcours, formulaires premium et mesures LWS restent à auditer avant activation.

## Sérialisation du store de caisse PC/mobile

Le store prend un verrou de ligne sur l'inscription avant toute lecture métier du solde ou recherche du doublon. La transaction couvre les allocations et l'écriture ; les notifications sont émises après commit. Les retours de refus et de rejeu libèrent le verrou, sans annuler une transaction englobante. Le doublon exclut avoirs, reliquats et écritures rejetées. Pas de verrou global, de changement de mode ni de migration. La contention par inscription et le verrou de numérotation existant doivent être mesurés sur LWS ; les autres parcours et un essai réellement concurrent sur deux connexions restent à valider. Tests de contrat SQL et HTTP ajoutés.

## Correction du règlement validé

Le point d'entrée dédié ModeReglementController verrouille le versement avant de vérifier statut et période. Le mode générique n'est accepté que sous le garde existant et avec droit de correction plus droit de caisse compatible. Le service commun rattache ou efface le financeur sans changer montant, date, reçu ni statut ; le rejeu conserve le snapshot, y compris archivé. Une correction qui touche un financeur avec un avoir déjà émis est refusée et orientée vers la réconciliation : aucune réécriture automatique des avoirs historiques. Les options de bureau/mobile restent inchangées jusqu'au lot UI. Tests HTTP ajoutés, recette SQL à confirmer.

## Sélecteurs de la caisse ordinaire

Recherche AJAX limitée à 30 résultats plus la sélection active, permission de caisse compatible et garde false côté serveur. Aucun droit CRUD catalogue ajouté. Sélecteur premium commun PC/mobile, requêtes annulables, recherche différée, sélection conservée si active ; le mode classique n'envoie aucun organisme. Ancien choix desktop restauré seulement s'il est actif. Tests HTTP du garde, rendu et archivage ; recette navigateur et autres formulaires restent à faire.

## Dialogue des reliquats

Sélecteur premium sous garde, recherche serveur bornée et réponses obsolètes ignorées. FormData ne transmet le financeur que pour le mode générique ; conservation de la clé de rejeu existante. Lecture du détail net validé et attente par financeur avec résolution groupée des noms même archivés ; ancien payload conservé et aucun surcoût de projection lorsque le garde est fermé. Le libellé agrégé utilise le nom courant du catalogue, pas le snapshot de reçu. Recette SQL et navigateur à confirmer.

## Socle Maker-Checker admissions

Le service de préinscription générique réserve un seul versement en attente sous verrou workflow et rattache le financeur par le service commun. Le circuit canonique ValiderPaiement contrôle le checker sous verrou paiement et complète le jalon paid_at dans la même transaction ; e-mail/outbox et WhatsApp après validation. Aucun mode générique ajouté au contrôleur/formulaire admission. Les modes historiques conservent leurs règles ; rejet, annulation, édition/suppression, deux ordres d'étapes et activation après pièces restent à raccorder et éprouver avant ouverture publique. Ne pas activer le garde global. Tests de service en cours de recette.
