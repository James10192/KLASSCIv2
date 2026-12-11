# API des retours d'annonces MailPulse (KLASSCI)

## Endpoint

`POST /api/v1/mailpulse/announcement-events` — réception d'événements uniquement. **Cet endpoint ne renvoie jamais de courriel.** Ce n'est pas le webhook Resend directement : MailPulse doit valider Resend et signer un événement de corrélation avant toute activation. L'implémentation du relais est suivie dans `mailpulse#62`.

## Authentification

Headers : `X-MailPulse-Timestamp` (secondes Unix), `X-MailPulse-Signature` (hex HMAC-SHA256 du texte brut `timestamp + "." + corps JSON` avec `MAILPULSE_ANNOUNCEMENT_WEBHOOK_SECRET`). Fenêtre de cinq minutes ; secret distinct par instance, hors de Git, signature comparée en temps constant. Sans secret, le serveur répond 401.

## Corps JSON

```json
{
  "external_reference": "klassci-annonce-12-courriel-581",
  "message_id": "mailpulse-message-id",
  "state": "delivered",
  "occurred_at": "2026-10-29T12:30:00+00:00"
}
```

- `external_reference`, `message_id` et `state` sont obligatoires ; `message_id` est l'ID interne MailPulse, pas Resend (191 caractères au maximum).
- `state` : `delivered`, `delivery_delayed`, `bounced`, `failed`, `complained`, `suppressed`.
- `occurred_at` est facultatif ; s'il est absent, l'heure de réception est utilisée et ne doit pas être présentée comme l'heure de Resend.
- Le corps signé doit correspondre aux deux identifiants de la ligne existante de **l'instance** en cours. Une différence retourne HTTP 202 sans modifier quoi que ce soit et sans confirmer l'existence d'un autre message.
- Les callbacks dupliqués, retardés et concurrents n'altèrent pas une ligne déjà `delivered` ou `failed`. Les délais restent transitoires et ne déclenchent pas de réémission.
- Validation invalide : HTTP 422, signature invalide : HTTP 401, résultat conforme : HTTP 200.

## Format de webhook MailPulse v1

L'endpoint accepte désormais l'enveloppe standard des webhooks de l'organisation MailPulse : `event_id`, `type`, `tenant_id` (organisation), `created_at` et `data.message` avec `id`, `channel=email`, `status`, `external_tenant_id`, `recipient.type=email`, `recipient.value` et `metadata` (`source=klassci`, `workflow_event=announcement_email`, `external_reference`). L'horodatage fournisseur `data.occurred_at` est facultatif. Types pris en charge : `message.delivered`, `message.delivery_delayed`, `message.failed`, `message.bounced`, `message.complained`, `message.suppressed`.

La signature standard est `mailpulse-signature: v1=<HMAC_SHA256>` (plusieurs signatures séparées par virgules possibles durant la rotation). Le contrat historique en hex brut reste compatible. Le secret du webhook MailPulse d'une instance doit correspondre à `MAILPULSE_ANNOUNCEMENT_WEBHOOK_SECRET` de cette instance. Code école `app.tenant_code` réel et distinct de la valeur par défaut `default` obligatoire pour le format standard ; si `MAILPULSE_EXTERNAL_ORGANIZATION_ID` est configuré, l'organisation doit également correspondre. La ligne en base doit correspondre à la référence, au message **et à l'adresse e-mail exacte** ; aucune réponse ne révèle l'existence d'un destinataire d'une autre instance. Les événements ne peuvent pas provoquer de nouvelle soumission.

## Rapprochement sans renvoi par clé historique

Lorsque la requête d'envoi a pu être acceptée mais que KLASSCI a perdu l'ID MailPulse, le synchroniseur exécute uniquement `GET /api/v1/messages/by-idempotency-key?key=<reference>&tenant=<code_etablissement>` avec la clé API de l'envoi initial. Le résultat doit correspondre à l'instance, la référence, l'adresse du destinataire et au message exact avant toute mise à jour SQL conditionnelle. Une réponse `404`, un problème réseau, une rotation de clé ou un autre destinataire laissent l'e-mail **en quarantaine**, sans nouvelle soumission. Le code `default` ne peut pas effectuer cette recherche. L'API est introduite par MailPulse PR #64 ; ne pas activer ce chemin avant déploiement de cette API.

## Rapprochement concurrent et destinataire immuable

Les deux voies de lecture (par `mailpulse_message_id` ou par clé d'idempotence) capturent le contexte du destinataire **avant** l'appel réseau. Leur mise à jour SQL utilise un `compare-and-set` exigeant la même annonce, la même adresse e-mail, la même référence d'envoi, le même message fournisseur et un statut non terminal. Une nouvelle valeur de destinataire/référence ou un webhook plus récent rend la lecture obsolète : **aucune livraison ni erreur n'est alors ajoutée aux compteurs**, et aucun second e-mail n'est envoyé.

Le job vérifie également l'adresse et la référence figée juste avant le `POST` réseau. Si le destinataire a changé pendant la préparation du gabarit, il met la ligne en quarantaine sous le code `pre_submission_context_changed` sans appeler MailPulse. Cette quarantaine n'est **pas** un échec confirmé de Resend et ne rend pas l'e-mail éligible à une relance aveugle.

## Lecture des tentatives v3 (préparation, aucune relance)

Le client GET accepte les références `klassci-v3-<tenant>-annonce-<id>-courriel-<id>-essai-<N>` (N >= 2, entiers sûrs JavaScript, établissement exact). L'ancien worker, les callbacks historiques et le CRON historique restent exclus de ces références. MailPulse #67 ajoute `message.pre_dispatch_failure` ; KLASSCI le lit en booléen strict, `null` s'il manque ou si le type est invalide, et ne considère jamais une preuve positive sur un statut autre que `failed`. Le GET doit toujours correspondre au tenant et à la référence. La preuve de non-soumission ne permet pas à elle seule de relancer : journal par essai, destinataire exact, permission, suppression, contrôle du POST fournisseur et activation explicite restent requis. Un 404 ne prouve rien. Aucune nouvelle route POST ni migration dans ce lot.

## Journal de tentatives — schéma dormant

Le fichier de migration `2026_11_02_173048_create_esbtp_annonce_email_attempts_table.php` est repris du scaffold Artisan (Actions 41491784776). Les identifiants historiques annonce/livraison et référence sont distincts des liens FK vivants, qui deviennent NULL lors d'un effacement physique. La suppression normale (soft-delete) reste inchangée. Les événements ne disparaissent pas en cascade avec une tentative ; une purge explicite devra supprimer les événements puis les tentatives selon une politique autorisée. Un worker futur doit exiger des liens vivants cohérents et une annonce active, et ne jamais reconstruire une adresse à partir d'un historique. Le schéma ne duplique pas l'adresse en clair ; l'empreinte HMAC nullable est réservée à un futur service avec clé dédiée, rotation et politique de purge documentées. Pas de backfill, aucune collecte nouvelle active, aucun job ni route de relance. La politique de conservation, la purge bornée, la gestion des clés et la recette multi-moteurs restent obligatoires avant activation. Les empreintes et identifiants restent potentiellement des données personnelles.

## Réservation interne du premier essai v3

`RelanceCourrielsAnnonce::reserver` prépare uniquement l'essai 2. Elle exige une référence v2 exacte, une preuve GET positive et cohérente, une annonce active, une adresse valide non supprimée et un état local non soumis. La lecture distante précède la transaction ; les lignes annonce/livraison sont relues sous verrou, puis le journal est écrit atomiquement (essai 1 prouvé, essai 2 réservé, deux événements). Le parent reste inchangé, aucun job ni POST. Les répétitions du même acteur/token sont idempotentes ; un autre token ne crée pas un nouvel essai. Le flag `MAILPULSE_ANNOUNCEMENT_RETRY_RESERVATION_ENABLED` reste OFF, aucune route ne l'utilise. La clé dédiée `MAILPULSE_ANNOUNCEMENT_ATTEMPT_KEY` doit être 32 octets encodés en base64 ; `MAILPULSE_ANNOUNCEMENT_ATTEMPT_KEY_ID` identifie la version (1–32 caractères ASCII alphanumériques, tiret ou underscore). Empreinte HMAC contextualisée par école, annonce et livraison. Ne pas réutiliser APP_KEY ni le secret webhook. La rotation, la purge et le contrôle de l'empreinte par le worker restent à implémenter ; une réservation n'est pas une autorisation d'expédition. L'essai 3+ sera traité avec le rapprochement v3. Permissions, quota et récupération restent obligatoires avant ouverture d'une route.

## Identité durable d'un refus terminal

Pour le canal email, seul un HTTP 422 avec `dispatch.state=failed`, `message.status=failed` et un `message.id` textuel valide fournit un identifiant durable d'échec. Le champ `id` de premier niveau et l'identifiant HTTP ne sont jamais substitués. Le worker conserve cette identité par CAS sur référence, destinataire, numéro de prise, statut et absence de preuve concurrente. Un code de non-soumission sans ID reste en `awaiting_dispatch` pour rapprochement par GET ; aucun renvoi. Une preuve GET indépendante, strictement positive et corrélée reste requise avant réservation v3. Aucun reclassement de l'historique ni nouvelle émission.

## Concurrence du worker historique

Le compteur `attempts` existant sert de fence : prise initiale, frontière HTTP et écritures de résultat contrôlent le contexte exact et le numéro de prise. Un ancien worker ne peut pas modifier une nouvelle prise même si la référence et le destinataire sont identiques. La remise en file d'un 429/local pacing ne s'effectue que si son CAS gagne. La quarantaine de changement d'adresse reste limitée à la même prise et référence. Le callback Laravel `failed()` (instance recréée sans snapshot de `handle`) devient strictement diagnostique : aucun SQL, aucune relance, journalisation de l'identifiant local et du type d'exception sans texte d'erreur. Le synchroniseur existant met en quarantaine les prises `processing` expirées par petits lots ; `awaiting_dispatch` est déjà protégé. Un job épuisé en `retrying` conserve le motif réel : seule la reprise locale `local_rate_limit` strictement contrôlée par `annonces:recuperer-file` est disponible (simulation par défaut), les autres motifs exigent un diagnostic, sans réémission automatique. Aucun balayage des `retrying` par âge : un Retry-After légitime peut durer jusqu'à 3600 secondes et le retard de file est variable. Ce changement ne prétend pas résoudre la récupération de tous les jobs épuisés. Aucun changement de schéma ou d'appels réseau.

## Worker v3 dormant — frontière unique

`EnvoyerTentativeAnnonceCourriel` reprend uniquement un essai 2 réservé. Deux flags OFF par défaut (`MAILPULSE_ANNOUNCEMENT_RETRY_RESERVATION_ENABLED` et `MAILPULSE_ANNOUNCEMENT_RETRY_DISPATCH_ENABLED`) ; aucun producteur, aucune route, aucun scheduler. Revalide annonce active, identité v2/v3, liens vivants, empreinte HMAC/version, prédécesseur et preuve GET actuelle, suppression locale. Même rendu/charge que le worker historique via `CourrielAnnonce::chargePourMailPulse`, avec `retry_of` additionnel. Rendu et GET hors transaction ; ordre des verrous annonce/livraison/prédécesseur/tentative. La frontière atomique écrit les deux états awaiting_dispatch et l'événement avant le POST ; la référence agrégat v3 isole désormais l'ancien rail. Tous les retours POST, y compris acceptation, 429 et exception, restent incertains jusqu'au rapprochement v3 à implémenter. Aucun renvoi automatique après frontière, aucun ID HTTP enregistré ; le callback failed est diagnostique. Une réservation refusée reste réservée pour diagnostic, sans émission. Ne pas activer avant synchronisation/webhook v3, récupération, droits, quota et conservation/rotation. Test simulé seulement.

## Rapprochement interne v3

`RapprocherTentativeAnnonceCourriel::rapprocher(id)` lit exclusivement par référence exacte et tenant, vérifie l'empreinte/version, les liens vivants, l'identité fournisseur déjà connue et la cohérence journal/agrégat. Le GET précède les verrous livraison puis tentative ; les deux snapshots sont comparés intégralement, et les changements de statut/ID/dates et l'événement sont écrits dans la même transaction. Un 404, une adresse différente ou une preuve contradictoire ne déclenchent ni écriture métier ni renvoi. Un retard ne régresse pas vers sent et une remise exige une date ISO horodatée ; les relectures identiques ne créent pas d'événement. Le service ne traite que les tentatives actives, ne délivre aucune autorisation d'essai suivant et n'est appelé par aucun scheduler/route. Rotation des clés, webhooks terminaux (notamment plainte après remise), index et budget de la future pagination, diagnostic des orphelins et activation restent à traiter. Aucun POST dans ce service.

## Intégration bornée au CRON existant

Le flag indépendant `MAILPULSE_ANNOUNCEMENT_RETRY_RECONCILE_ENABLED` (OFF par défaut) autorise uniquement les lectures v3, même si la réservation et l'émission sont coupées. Le CRON existant garde son maximum de 60 candidats et son seuil d'admission de 45 s, partagés entre historique et v3 par fusion de deux pages bornées, priorité à la date la plus ancienne et ordre stable. Le délai réseau n'est pas un timeout strict global : une lecture déjà engagée peut dépasser le seuil (transport existant avec retries). L'index `reconcile_due_at,id` et une date de prochaine consultation séparée évitent d'écrire les horodatages métier sur un 404. CAS avant le GET, rotation de 5 minutes, aucun renvoi, arrêt global sur refus bloquant, compteur CLI distinct. Les tentatives terminales effacent la date de polling, fenêtre automatique de 30 jours depuis la frontière. Les anciennes tentatives hors fenêtre restent incertaines et exigent un diagnostic dédié. La migration de création est encore non fusionnée : ajout de colonne/index sans nouvelle migration. EXPLAIN cible et tests de charge non effectués. Webhooks, rotation de clés et diagnostic v3 restent requis avant activation.

## Webhooks v3 authentifiés

Le même endpoint vérifie la signature avant routage. v3 n'accepte que l'enveloppe standard avec organisation configurée et exacte, identifiant d'événement et destinataire ; le format historique reste inchangé. Le flag de rapprochement indépendant gouverne les mutations v3. Verrous livraison puis tentative, référence courante, HMAC/version, ID fournisseur et dates cohérentes, événement unique `(attempt_id, provider_event_id)`. Un retard ancien ne régresse pas, aucun échec générique n'écrase une remise ; rebond/plainte/suppression de la tentative courante peuvent bloquer l'adresse après remise en conservant la date de livraison. Les doublons et événements sans effet ne créent pas de nouvel audit. Aucune requête réseau, aucun job. Les événements d'une ancienne tentative ne mutent jamais la livraison courante : conservation autonome des suppressions historiques après changement de tentative/adresse et gestion des événements arrivés avant la frontière ou hors périmètre restent à traiter avant activation. La rotation de clé et la recette croisée restent requises.

## Suppressions historiques journalisées

Une preuve de suppression vérifiée en webhook ou GET conserve une empreinte HMAC distincte (`announcement-suppression-v1`, tenant, adresse normalisée) dans le journal. Index clé/version et empreinte, pas de nouvelle copie d'adresse. Les signaux tardifs v2 journalisés ou v3 non courants exigent un ID MailPulse durable déjà connu et l'empreinte contextualisée exacte ; ils ajoutent une preuve autonome sans toucher au statut ni aux dates de la livraison courante, y compris après changement d'adresse. Le parcours v2 ordinaire reste en place. Le contrôle de blocage des workers et la simulation CLI utilisent cette preuve même lorsque le rapprochement est coupé ; lecture indexée en lot de 200 pour la CLI. Pas de backfill des anciens messages non journalisés. Limite : clé active unique, rotation et politique de rétention/purge à finaliser AVANT activation ; ne pas changer la clé ni supprimer les preuves en production sans procédure. Le signal fournisseur reste déterminant, aucune levée automatique. Aucun POST.

## Rotation contrôlée et fraîcheur des preuves

`MAILPULSE_ANNOUNCEMENT_ATTEMPT_PREVIOUS_KEYS` : objet JSON des anciennes versions et clés base64 canoniques de 32 octets (maximum 4 anciennes + active). Aucun secret dans Git, journaux ou DB, aucun fallback APP_KEY. Les nouvelles réservations utilisent la clé active ; worker, GET et webhook vérifient la version exacte du journal. Les empreintes de suppression liées à une ancienne tentative gardent sa version (dérivation d'index pour une identité déjà vérifiée, pas de nouvelle réservation). Identifiants de version comparés avec collation binaire dans le schéma de création non fusionné : une variante de casse ne remplace pas une ancienne clé. Recherche indexée par version sur pages de 200 ; absence d'une clé qui protège encore une suppression ou registre invalide interrompt le contrôle au lieu d'inventer un rebond ou de laisser passer l'adresse. Avant rotation : couper les nouveaux envois, vérifier sauvegarde protégée et inventaire des versions, conserver l'ancienne dans le registre, activer la nouvelle puis redémarrer les workers et reconstruire la config cache, vérifier lecture et blocage. Ne jamais réutiliser un ID, retirer une clé ou purger une preuve sans procédure validée ; en cas de compromission maintenir envois coupés, réconcilier les suppressions auprès de MailPulse avant reprise. Politique juridique de rétention et purge explicite restent à valider ; aucune purge automatique. Réservation et frontière worker refusent une preuve dont le GET + attente SQL dépassent 30 s (horloge monotone) ; contrôle des flags et clé active sous verrou lors de réservation. Aucun nouveau réseau/CRON. Coût SQL de couverture des versions et recherche jusqu'à 5 clés à mesurer sur LWS.

## Producteur SQL interne v3

`RelanceCourrielsAnnonce::programmer` réserve et insère le job `EnvoyerTentativeAnnonceCourriel` dans `jobs`, queue annonces, au sein de la même transaction que les deux tentatives et les événements. Flag `MAILPULSE_ANNOUNCEMENT_RETRY_ENQUEUE_ENABLED` OFF, exige également réservation/dispatch/rapprochement actifs et queue database locale (`driver=database`, table jobs, connexion DB courante, `after_commit=false`). Dispatch explicite `beforeCommit` et identifiant de job numérique requis, sinon rollback. Aucun transport dans la transaction. La méthode de réservation seule reste interne pour les tests ; ne pas l'exposer à un opérateur. Aucun producteur public ou CRON ajouté ; l'appelant futur doit vérifier permission/quota. Test de vraie insertion SQL et rollback externe, rejet de configuration incompatible, déduplication de token UUID normalisé. La reprise des réservations sans job et le diagnostic d'épuisement restent à implémenter, sans replay après frontière. Aucun changement d'infrastructure.

## Récupération explicite des réservations v3

`recuperer(annonce, livraison, tentative, acteur)` reste interne, sans route ni CRON. Une seule récupération après deux heures de réservation inactive, acteur original, contexte/empreinte/prédécesseur vérifiés, flags actifs. La génération de queue passe à 2 (initiale 1, réservation seule 0) et le job + audit sont insérés atomiquement. Le worker compare sa génération avant réseau et sous les verrous de frontière. Un ancien job encore en file devient inerte : ne pas déduire sa disparition d'un ID SQL, Laravel peut le réinsérer. Aucun balayage de payloads, aucune suppression de job, aucune nouvelle tentative métier ou nouvelle référence. La récupération ne constitue pas une preuve fournisseur : le worker doit relire celle-ci et refuser après frontière. Le producteur vérifie en plus l'instance effective DatabaseQueue et son objet connexion identique à DB::connection(), transaction active et ID positif. Test rollback, ancien job, acteur, délai, répétition. Le seuil 2 h et une récupération sont un choix conservateur ; une réservation toujours bloquée exige diagnostic explicite. La simulation/CLI et les droits effectifs du futur appelant restent à raccorder.

## Historique

- 2026-12-11 — Compatibilité GET v3 et champ additif `pre_dispatch_failure`, sans activation. Ancien fournisseur compatible (preuve inconnue).

- 2026-10-30 — Les états `delivered`, `delivery_delayed` et `sent` confirmés par MailPulse effacent les anciens codes internes de résultat indéterminé lorsqu'ils sont effectivement enregistrés, sans toucher aux preuves d'erreur terminale.
- 2026-10-30 — Protection contre les modifications de destinataire ou de référence pendant l'appel fournisseur : SQL CAS sur le contexte exact, compteurs uniquement après écriture effective ; arrêt avant HTTP et quarantaine immédiate si le contexte a changé. Aucune nouvelle réémission.
- 2026-10-30 — Lecture seule d'une soumission inconnue par clé d'idempotence et contrôle de l'adresse (MailPulse #64), sans aucune relance.
- 2026-10-30 — Réception des webhooks MailPulse standard v1 en plus du legacy, avec corrélation multi-tenant et adresse.
- 2026-10-29 — **Breaking change par rapport à l'ébauche non activée** : `message_id` devient obligatoire et doit correspondre à la ligne `mailpulse_message_id`. Mise à jour SQL conditionnelle pour éviter le déclassement sur replay/race ; horodatage fournisseur facultatif.
- Initial — endpoint HMAC interne KLASSCI, réservé à une future passerelle MailPulse.

## Déploiement sécurisé

Ne pas publier de secrets ni relancer l'annonce historique ; garder le relais désactivé tant que l'adaptateur fournisseur, l'isolation tenant/organisation, les tests de replay et les vérifications cron/queue ne sont pas approuvés. Les campagnes utilisent aussi un polling de secours sur les identifiants MailPulse connus.

## Références tenant-qualifiées (v2, 30/10/2026)

Les envois **jamais tentés** utilisent `klassci-v2-<TENANT_CODE>-annonce-<annonce_id>-courriel-<delivery_id>` pour éviter la collision d'idempotence entre établissements (même si leurs identifiants SQL locaux sont identiques et qu'une organisation MailPulse est mutualisée). Le code tenant doit être réel et conforme au format accepté. La clé est **figée avant le pacing et avant la requête HTTP** dans `esbtp_annonce_email_deliveries.mailpulse_request_id`, puis conservée à l'identique lors des retours fournisseur, des interruptions et du rapprochement en lecture seule.

Les envois historiques déjà tentés et sans repère v2 gardent `klassci-annonce-<annonce_id>-courriel-<delivery_id>`. Aucun renumérotage des idempotency keys, aucun `POST` de récupération. Un repère v2 ne correspondant pas à `TENANT_CODE` produit une quarantaine sans envoi ni consultation sous l'autre identité.

La réception HMAC de l'événement accepte les deux formats. Sur un événement v2 elle exige le code tenant de l'instance **et** que la ligne possède exactement `mailpulse_request_id = external_reference`. Un callback legacy ne peut pas modifier une livraison déjà estampillée v2. Ce contrat suppose l'API MailPulse compatible ([PR #65](https://github.com/James10192/mailpulse/pull/65)) déployée avant l'activation. Ce changement n'active toujours aucune relance effective ; le journal immuable d'essais reste à créer avec Artisan.
