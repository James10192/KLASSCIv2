# Reprise d’un versement sur un autre poste

Ces routes web JSON utilisent la session de l’établissement, le compte connecté et l’inscription. Elles exigent les mêmes droits de création qu’un versement. Une caissière retrouve uniquement ses propres opérations. Les POST utilisent la protection CSRF de Laravel. Les réponses de consultation et de réservation portent `Cache-Control: private, no-store`.

## Consultation et réservation

- `GET /esbtp/inscriptions/{inscription}/versements` vérifie la dernière référence. La consultation ne déclenche aucune écriture.
- `POST /esbtp/inscriptions/{inscription}/versements` réserve une référence avant l’envoi. Fournir `{"submission_token": null}` au premier versement. Pour une autre remise, transmettre le `submission_token` du reçu consulté après confirmation explicite du caissier. Une référence mal formée donne une réponse 422.
- `GET /esbtp/inscriptions/{inscription}/versements/{uuid}` reste disponible pour la consultation directe d’une référence déjà liée à un paiement.

Le GET sans UUID et le POST renvoient HTTP 200 avec `success: true`, `state` et `submission_token`. Une réponse HTTP 200 ne suffit jamais pour déclencher l’encaissement.

| État | Sens | Action |
| --- | --- | --- |
| `empty` | Aucune référence pour cet agent et cette inscription. | Clé nulle. Réserver avant de soumettre. |
| `created` | Nouvelle référence réservée lors du POST. | Le formulaire peut transmettre cette clé. |
| `reserved` | Une référence existe, sans reçu confirmé. | Vérifier de nouveau. Pour reprendre la saisie, réutiliser la même référence après confirmation explicite. |
| `recorded` | Un reçu existe, validé ou en attente. | Montrer le reçu. Une autre remise exige une confirmation puis une nouvelle réservation. |
| `withdrawn` | Le reçu a été retiré ou son statut ne permet plus sa reprise. | Contrôler le journal avant une éventuelle nouvelle remise. |

L’état `recorded` comprend `paiement_id`, `numero_recu`, `paiement_status`, `montant`, `mode_paiement`, `frais`, `saisi_le` et `recu_url`. Le lien PDF est nul si le paiement est en attente ou si la politique de lecture du reçu refuse l’accès. Lors d'une mise à niveau, en l’absence de réservation, la consultation retrouve la dernière soumission liée pour le même compte et la même inscription.

## Écriture comptable

Utiliser `submission_token` sur `POST /esbtp/inscriptions/{inscription}/valider-avec-paiement` et `POST /esbtp/paiements`. La réservation et ces deux écritures verrouillent la même inscription. Si une autre caisse a déjà réservé une référence pour cet opérateur, la demande de réservation renvoie l’état courant. Une référence en cours reste active sans délai d’expiration. Un même envoi confirmé renvoie son reçu initial avec `replayed: true`. Une différence de saisie pour une clé déjà enregistrée renvoie 409.

Une réservation active sur le couple opérateur et inscription interdit une saisie sans référence ou avec une référence inconnue (409). Les anciens formulaires restent compatibles sur les dossiers sans réservation. Après une coupure, vérifier la référence avant de reprendre la saisie. Aucun envoi automatique de paiement n’est nécessaire.

## Historique

- 2027-01-01 — Consultation et réservation sur plusieurs postes. Compatibilité conditionnelle pour les anciens formulaires sans clé. Un formulaire déjà ouvert peut nécessiter un rechargement après mise à niveau.
