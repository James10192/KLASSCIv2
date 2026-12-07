# Prises en charge par un organisme financeur

Un versement reçu d'un tiers (ONG, fondation, entreprise, collectivité…) s'enregistre avec le mode
**Prise en charge** et un **organisme** choisi dans le catalogue de l'école. Une promesse de
financement n'est pas un versement : rien n'est créé tant que l'argent n'est pas reçu.

## Où vit quoi

| Question | Réponse unique |
|---|---|
| Le mode | `ModePaiement::PRISE_EN_CHARGE` (`prise_en_charge`) |
| Les organismes | `esbtp_organismes_financeurs`, écran `/esbtp/organismes-financeurs` |
| Rattacher un versement | `RattachementPriseEnCharge::appliquer()` / `creer()`, dans la transaction de l'écriture |
| Règle de formulaire | `RattachementPriseEnCharge::REGLE` |
| Champ à l'écran | `<x-financeur-select>` dans le même formulaire que le mode + `public/js/paiements/financeur-picker.js` |
| Qui peut l'encaisser | `MobileMoneyPaymentGuard::allowsMode()` (`paiements.create`, `.non_cash`, `.prise_en_charge`) |
| Montants par organisme | `MontantsParFrais::prisesEnChargePour()` (frais de l'année), `prisesEnChargeReliquats()` (dettes) |
| Nom dans un état | `NomsDesFinanceurs` : nom courant du catalogue, archivés compris |
| Nom sur un reçu ou un export | `ESBTPPaiement::libelleModeDocument()` : nom figé à l'encaissement |

Le modèle refuse tout versement `prise_en_charge` sans organisme : un nouveau parcours qui oublierait
le rattachement échoue au lieu d'écrire une ligne incomplète.

## Mairie et Conseil régional

Ces deux modes d'avant le catalogue ne sont plus proposés. Les versements existants gardent leur mode,
leur montant, leur statut et leur reçu ; ils comptent pour l'organisme du même code. Une migration
garantit que ces deux organismes existent dans chaque école.

## Règles

- **Validation à deux.** Le versement naît en attente. À l'admission gérée, le droit de saisie suffit,
  le dossier n'avance qu'à la validation par un autre agent (ou par le même, avec la dérogation
  `paiements.validate.self_override`). Les autres modes gardent leur validation immédiate.
- **Un dossier d'admission ne reste jamais « payé » sans versement.** Rejet, suppression, avoir total ou
  annulation en réconciliation le ramènent à la caisse ; une restauration lui rend son jalon, sauf si un
  autre versement l'a remplacé.
- **Avoirs.** Un avoir suit l'organisme de son versement. On ne change pas l'organisme d'un versement
  qui a déjà un avoir.
- **Archiver** retire l'organisme des saisies, jamais de l'historique.
- **États.** Une colonne « Pris en charge », nette des avoirs, avec le détail par organisme. Ce montant
  fait partie du réglé : ne pas les additionner. Les versements en attente n'y entrent pas.

## Verrous

Validation, rejet, suppression, avoir et correction prennent la ligne du versement, puis celle du dossier
d'admission. La caisse, l'encaissement depuis une inscription et la souscription d'un frais optionnel
prennent d'abord la ligne de l'inscription, avant de lire le reste à payer.
