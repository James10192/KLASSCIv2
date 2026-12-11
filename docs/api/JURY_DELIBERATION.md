# API Jury de délibération LMD

Workflow officiel: composition, décisions, signatures, émission du PV, publication et archivage.

## Sécurité et permissions

Toutes les routes `/esbtp/lmd/jurys/*` utilisent `auth`, `admin.access`, `module.lmd.access` et `paywall`.

| Permission | Usage |
|---|---|
| `lmd.jury.view` | Consulter le jury et télécharger un PV accessible |
| `lmd.jury.preside` | Créer le jury et gérer sa composition |
| `lmd.jury.deliberate` | Calculer, modifier et signer les décisions |
| `lmd.jury.publish` | Émettre le PV et publier les décisions |
| `lmd.jury.documents.reconcile` | Réconcilier un PV historique existant |

## Conditions d émission du PV

L émission verrouille transactionnellement le jury, les membres, les décisions, la cohorte, les identités et les feuilles de notes. Elle est refusée lorsque:

- le quorum ou le nombre minimal d assesseurs n est pas atteint;
- un membre présent n a pas signé lorsque la signature est obligatoire;
- une signature existante serait remplacée;
- un étudiant de la cohorte ne possède pas exactement une décision complète et un bulletin cohérent;
- aucune feuille de notes LMD ne couvre le périmètre;
- une feuille du périmètre n est pas au statut `validated`.

Le PDF est rendu depuis le snapshot canonique construit sous verrou. Les collections sont triées. Le snapshot conserve le périmètre, les libellés, les membres, les signatures, les étudiants, les matricules, les décisions, les votes, les observations, les statistiques, les feuilles et le profil de règles LMD.

## Registre documentaire

Chaque document possède une série logique, une version positive, une référence unique, un SHA-256, les versions des règles, du template et du renderer, ainsi qu un journal append-only.

États:

- `valid`: document officiel accessible et vérifiable;
- `revoked`: document révoqué, conservé mais inaccessible;
- `superseded`: document remplacé par une nouvelle version, conservé mais inaccessible;
- `legacy`: PV historique réconcilié, accessible en authentifié, sans snapshot historique inventé et sans vérification publique.

Une seule version `valid` est autorisée par série. Une nouvelle émission après révocation prend la version suivante et référence explicitement le document précédent avec `supersedes_document_id`.

## Endpoints jury

### POST `esbtp.lmd.jurys.membres.signer`

Body: `{ "signature_data": "data:image/png;base64,..." }`.

Le serveur capture dans cet ordre l utilisateur authentifié, l IP et le User-Agent. La ligne membre est verrouillée. Une signature existante ne peut jamais être remplacée.

### POST `esbtp.lmd.jurys.pv.generer`

Permission: `lmd.jury.publish`. Limite: 10 requêtes par minute.

Réponse:

```json
{
  "success": true,
  "pv": {
    "numero": "PV-20252026-PRESENTATION-0001",
    "reference": "DOC-PV-...",
    "version": 1,
    "status": "valid",
    "genere_at": "2026-07-22T10:00:00+00:00",
    "download_url": "/esbtp/lmd/jurys/1/pv/download"
  }
}
```

Le chemin de stockage privé n est jamais exposé.

### GET `esbtp.lmd.jurys.pv-preview`

### GET `esbtp.lmd.jurys.pv-download`

Permission: `lmd.jury.view`. Ces endpoints redirigent vers une URL signée et liée par HMAC, valide cinq minutes. L intégrité et le statut sont contrôlés avant la création de l URL puis avant le stream. Une ancienne URL ne fonctionne plus après révocation ou remplacement.

### POST `esbtp.lmd.jurys.pv-reconcile`

Permission: `lmd.jury.documents.reconcile`. Limite: 5 requêtes par minute.

Cette action valide le fichier PDF historique existant, calcule son SHA-256 et l inscrit avec le statut `legacy`. Elle ne régénère pas le fichier et ne fabrique ni règles ni snapshot historiques.

### POST `esbtp.lmd.jurys.publier`

Permission: `lmd.jury.publish`.

Le document archivé est contrôlé par `assertValidAndIntact`. Les décisions sont ensuite projetées vers les bulletins avec `LmdDecisionProjectionService`, puis le jury passe à `publie` dans la même transaction.

## Endpoint public de vérification

### POST `/verifier-document-officiel`

Body:

```json
{
  "reference": "DOC-PV-...",
  "code": "CODE_FORT_IMPRIME_SUR_LE_PV"
}
```

Deux limites indépendantes sont appliquées: une par IP et une par référence, toutes IP confondues. Le code brut n est jamais stocké ni journalisé.

Une référence inconnue, un code incorrect, un document altéré, révoqué, remplacé ou legacy renvoient la même réponse:

```json
{ "valid": false }
```

Une vérification réussie ne renvoie que `valid`, `reference`, `document_type` et `issued_at`. Aucune note, identité étudiante, empreinte, chemin ou snapshot n est exposé.

## Numérotation

Format: `PV-{ANNEE}-{TENANT}-{SEQ4}`.

La table `esbtp_pv_sequences` porte une séquence distincte par tenant et année universitaire. L initialisation tient compte des numéros déjà présents. L incrément utilise un verrou de ligne et trois tentatives transactionnelles.

## Journal append-only

Événements principaux: `issued`, `downloaded`, `verified`, `revoked`, `superseded`, `reconciled`, `integrity_failed`.

## Revue et calcul avec référence approuvée

Toutes les routes suivantes nécessitent `lmd.jury.deliberate` et le périmètre du jury ; le jeton n'est jamais transmis en query string.

| Route nommée | Contrat |
|---|---|
| GET `esbtp.lmd.jurys.decisions.references` | `avant` (version facultative), 25 résultats par page, `suivant`, `reference_epinglee`; sans maquette JSON |
| POST `esbtp.lmd.jurys.decisions.revue-reference` | `reference_id`, `approval_id`, `empreinte`; revue sans écriture, synthèse complète, première page, jeton chiffré valable 10 min |
| POST `esbtp.lmd.jurys.decisions.revue-reference.page` | `jeton`, `page`; `lignes`, `total`, `page`, `suivant`; 25 dossiers au plus, cache temporaire chiffré |
| POST `esbtp.lmd.jurys.decisions.auto` | `confirmed: true`, `jeton_revue` pour la politique approuvée; paramètres libres de référence interdits; retour décisions, statistiques, readiness et statut |

Une référence épinglée exclut le repli sur les réglages courants. La confirmation recalcule la cohorte sous verrou et refuse tout écart avec l'empreinte revue (422), jeton invalide/expiré/hors compte (409), permission absente (403). Un dossier incomplet bloque le calcul approuvé entier. La trace du jury ne certifie pas la provenance de génération du bulletin. Les réponses de revue et d'application sont `Cache-Control: no-store`.

L'émission, la rectification et la publication retournent désormais un objet `jury` avec `id`, `status`, `statut`, `locked`, `pv_numero`, `pv_genere`, `publie_at`; la rectification retourne aussi `decisions` et `stats`. La publication d'un PV sous référence approuvée revérifie la preuve, les ECUE et la concordance des décisions verrouillées avec le snapshot scellé avant toute projection vers les bulletins. En cas de divergence, réponse 422 avec `reasons`, aucune projection. Les PV historiques sans preuve approuvée conservent leur parcours.

## Rectification d'un PV sous référence approuvée

POST `esbtp.lmd.jurys.pv-revoir-rectification` : permission publication, et délibération pour un PV approuvé ; séparation des tâches contrôlée. Retour `requise: false` pour le parcours historique, sinon `requise: true`, `version_pv`, `effectif`, `recalculees`, `derogations_a_revoir` (anciennes décisions, nouveaux calculs, notes effectives actuelles) et `jeton` valable 10 minutes, lié au compte, au jury, à l'ID de document et à l'usage rectification. Aucune écriture de décision lors de la revue.

POST `esbtp.lmd.jurys.pv-rectify` : `motif` (12–1000 caractères), `jeton_rectification` obligatoire pour le PV approuvé, `votes` contenant exactement les dossiers obsolètes (`etudiant_id`, `decision`, `motif` de 5–1000 caractères, `vote_resultat` canonique). 403 si permission ou séparation des tâches, 409 si PV ou jeton différent/expiré, 422 si divergence ou votes incomplets. Le serveur relit le PV courant sous verrou, réexécute la revue et émet le rectificatif dans une même transaction ; aucune modification implicite des votes historiques.

La rectification d'un jury déjà publié projette également les nouvelles décisions vers les bulletins dans la transaction d'émission, avant rendu du PDF. Le jury reste publié. Les bulletins conformes ne sont pas réécrits. Les références de bulletin incohérentes bloquent la transaction.

Avant première émission, la revue de référence retourne aussi `derogations_a_revoir` : anciennes décisions, nouvelles propositions et notes effectives pour les seuls votes obsolètes. Ces dossiers sont comptés dans `a_revoir`, pas comme décisions finales. La confirmation `decisions.auto` accepte `votes` avec les mêmes champs et validations que le rectificatif ; les votes doivent couvrir exactement les dossiers obsolètes et ne sont acceptés qu'avec le jeton de revue. Aucun repli ou vote implicite.

## Jury annuel multi-références

Les routes existantes sont étendues sans breaking change semestriel. GET `decisions.references` retourne `annuel: true`, `groupes` (semestre, références, suivant) pour un jury annuel de classe ; pagination `semestre` + `avant` par groupe (25 références). POST `decisions.revue-reference` accepte `references` (liste exacte de deux objets semestre, reference_id, approval_id, empreinte), renvoie les dossiers paginés et le jeton annuel. POST `decisions.revue-reference.page` utilise le jeton annuel ; POST `decisions.auto` accepte le jeton et les nouveaux votes requis pour les seules dérogations annuelles obsolètes (aucune référence libre). Les votes concordants sont conservés sans écriture ; les dossiers obsolètes sont présentés avec les ECUE actuels identifiés par semestre. Un vote manquant ou surnuméraire annule la transaction. Les mêmes permissions, throttles et CSRF s'appliquent ; projection compacte chiffrée, no-store. La confirmation exige un jeton authentifié `calcul_annuel`, lié à l'acteur et au jury, valable 10 minutes. Les deux références et l'empreinte sont relues dans la transaction de confirmation. Aucun repli vers le calcul courant après confirmation annuelle. La garde d'émission et de publication rejoue les deux preuves, exige une feuille validée par semestre, et refuse une divergence ou une cohorte mixte. La rectification annuelle utilise les routes existantes de revue et de confirmation du PV, avec un rejeu annuel dédié et le jeton lié au document courant. Les deux références doivent rester celles du PV scellé ; pas de repli sur une référence unique ni sur les réglages courants. Les décisions doivent être verrouillées et la cohorte inchangée ; votes concordants conservés, votes obsolètes renouvelés explicitement, projection terminale selon le contrat existant si jury publié. Aucun changement du contrat semestriel.

La route PATCH `decisions.override` valide la décision, le motif (5–1000 caractères) et le résultat de vote optionnel canonique, puis appelle le service transactionnel existant. Retour 403 sans permission, 422 si garde métier ou données invalides ; projection de la décision, statistiques et readiness sans cache. Une dérogation annuelle sous deux références exige un dossier déjà calculé et concordant, le quorum et un résultat de vote canonique obligatoire. Si les sources ont changé, la revue annuelle et un nouveau vote explicite sont nécessaires. Après émission, seul le parcours transactionnel de rectification annuelle avec revue et jeton du document permet de modifier les décisions.

## Génération numérique sous référence approuvée (socle interne)

`LMDBulletinService::genererSousReferenceApprouvee` exige la permission de génération et les identifiants/empreinte explicites d'une approbation du périmètre. Le moteur isolé utilise les règles numériques conservées (pondération, acquisition, seconde session). Il refuse une composition opérationnelle divergente, un dossier incomplet ou un contrôle de sources partiel ; l'échec annule la génération entière. La trace interne porte la référence vérifiée uniquement pour les notes effectives et crédits, sans certifier les mentions, rangs, textes ou présentation. Aucun réglage du tenant modifié. La génération ordinaire ne reçoit pas cette marque. Le parcours individuel existant accepte une sélection explicite `reference` (reference_id, approval_id, empreinte). Le catalogue paginé est disponible sur GET bulletins/select?references=1 avec classe_id, annee_universitaire_id et semestre. Le précontrôle refuse la génération provisoire ; l'écriture revérifie l'inscription active sous verrou, la préparation et l'approbation. Rangs et statistiques ordinaires recalculés une seule fois, sans certification de ces indicateurs. La tâche groupée existante accepte aussi `reference` et conserve les trois valeurs dans ses paramètres JSON ; le lancement exige une cohorte prête et refuse `seulement_prets` et tout motif provisoire. Une demande incompatible avec la tâche active retourne 409, même si elle est ordinaire. L'identité de la sélection compare strictement les valeurs après tri des clés, sans dépendre de la normalisation JSON de MySQL. Les droits du demandeur et l'approbation sont revérifiés à chaque tranche, les inscriptions et la préparation à chaque écriture ; les écritures et le curseur de la tranche sont transactionnels. Les tranches antérieures restent acquises en cas d'échec ultérieur : le lot entier n'est pas atomique. Les erreurs métier individuelles sont visibles dans le bilan. Rangs/statistiques ordinaires à la conclusion, sans certification de ces indicateurs. La route groupée synchrone continue de refuser `reference` ; seul le parcours par tâche la prend en charge. Les conflits avec les autres writers et les durées réelles des tranches restent à mesurer. Les revues et décisions approuvées reprennent la marque uniquement si son périmètre, son approbation, ses agrégats et les contrôles actuels concordent ; un jury annuel exige deux semestres vérifiés. La garde du PV rejoue cette preuve ; le PDF précise le périmètre numérique (notes et crédits), distinct des mentions/rangs. Une génération ordinaire ou une référence différente n’est jamais certifiée rétroactivement.

## Historique

### 2026-12-11

- Rectification annuelle sous deux références du PV scellé : réutilisation du cycle officiel, rejeu annuel, verrouillage et renouvellement explicite des votes obsolètes.

- Votes annuels avant première émission : conservation des votes concordants, renouvellement motivé des votes obsolètes, détail des ECUE par semestre, garde PV renforcée.

- Rétablissement et test HTTP de la décision manuelle : validation, service et réponse canonique ; garde annuelle conservée.

### 2026-12-10

- Extension AJAX des routes de revue et confirmation au jury annuel, sélection et pagination par semestre, preuve annuelle dédiée.

- Socle interne de confirmation annuelle, garde PV/publication multi-références et refus explicite de la rectification via le parcours semestriel. Pas d'endpoint annuel à cette étape.
- Revue de référence, confirmation et consultation paginée, preuve de calcul et garde de publication.
- Réponses AJAX enrichies pour le cycle du PV. Breaking change métier : une publication sous référence approuvée incohérente exige un rectificatif ; aucun repli automatique. Les anciens contrats de réponse sont conservés.

### 2026-07-22

- Ajout du registre documentaire officiel versionné.
- Ajout du snapshot canonique et du rendu PV depuis ce snapshot.
- Ajout des contrôles transactionnels d émission.
- Ajout des URLs signées avec HMAC et du contrôle centralisé d intégrité.
- Ajout de la vérification publique non énumérante.
- Ajout de la réconciliation explicite des PV historiques.
- Ajout de la publication atomique vers les bulletins LMD.
- Breaking change: un PV révoqué ou remplacé devient inaccessible, y compris avec une ancienne URL signée.
