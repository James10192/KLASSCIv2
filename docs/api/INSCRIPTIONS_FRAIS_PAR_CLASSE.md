# Aperçu des frais d’inscription

`GET /esbtp/inscriptions/frais-by-classe/{classeId}` · session authentifiée et autorisations de la route d’inscription. Utiliser l’année universitaire sélectionnée (`annee_universitaire_id`, sinon année courante), le statut d’affectation (`affectation_status`) et l’ancienneté (`statut_etablissement`, nouveau ou ancien).

Pour chaque ligne obligatoire de `frais`, `bareme_error` vaut null si le barème est utilisable pour le périmètre retenu, sinon le texte du diagnostic avec le nom du frais. Afficher ce texte comme texte brut. Un barème explicite à zéro est valide. Le montant de repli `default_amount` reste indicatif lorsqu’une erreur est présente. Les montants sont masqués selon les droits. Les lignes facultatives ne bloquent pas la validation sans paiement.

Cet aperçu ne vaut ni autorisation de gratuité ni preuve de paiement. La validation relit les souscriptions et le barème.


## Sélection des classes

`GET /esbtp/inscriptions/getClasses` retourne les classes actives et leur nombre de places libres. Le paramètre `annee_places` prime sur `annee_id` et `annee_universitaire_id`. Sans année précisée, le compteur utilise l’année courante. Une année inconnue est refusée en JSON avec le statut 422.

## Historique

### 2026-12-18

Quand `hide_amounts` vaut true, les montants de la ligne et des options sont nuls. Le champ `category.default_amount` est omis afin que la catégorie imbriquée ne divulgue pas le prix du catalogue. **Changement incompatible** pour les clients qui lisaient ce champ sans droit financier.

**Changement incompatible** pour les appels qui utilisaient l’année historique de création de la classe comme filtre. Les deux alias déterminent désormais l’année de comptage des inscriptions. Une classe active sans inscrit reste sélectionnable.

Ajout de `bareme_error`. **Changement incompatible de sémantique** pour un frais obligatoire sans barème utilisable, même si le catalogue prévoit un montant ou si une autre classe a des variantes. `configured_amount` vaut désormais null et `is_configured` vaut false. Les variantes de classe se limitent à la configuration applicable.
