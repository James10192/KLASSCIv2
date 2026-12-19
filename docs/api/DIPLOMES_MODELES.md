# Modèles des diplômes et procès-verbaux

Ces routes de l’espace de gestion utilisent une session ouverte, la permission `diplomes.templates` et la protection CSRF pour les écritures. Chaque requête est bornée à l’instance courante. Aucun paramètre ne permet de choisir un autre établissement.

## Parcours

| Méthode | Chemin sous `/esbtp/diplomes/modeles` | Résultat |
| --- | --- | --- |
| GET | `/` | Éditeur du type demandé, ou fragment HTML pour `X-Requested-With: XMLHttpRequest`. |
| GET | `/historique` | JSON contenant `html` et `suite` (prochaine URL ou null). Huit versions par page, pagination par curseur. |
| POST | `/` | Nouvelle version en brouillon. JSON 201 avec `url` et `version` lorsque `Accept: application/json`. |
| POST | `/{modele}/apercu` | PDF de contrôle sur données fictives. Marquage BROUILLON, sans signature, cachet ni QR officiel. |
| POST | `/{modele}/publier` | Publication atomique après aperçu. JSON avec `url` et `version` ou redirection vers l’éditeur. |

Les types sont `diplome`, `authenticite` et `pv`. Le paramètre GET `version` et les paramètres `source_id` et `{modele}` attendent l’identifiant interne de la ligne. Le numéro affiché de version est propre au type et à l’établissement. Pour rétablir un ancien contenu, l’ouvrir, créer un brouillon avec son `source_id`, vérifier le rendu et publier la nouvelle version.

## Entrées du formulaire

Le POST accepte `multipart/form-data` avec `type`, `source_id` facultatif et `config`. Les noms autorisés et limites sont définis par `ConfigurationModele::valider`. Les champs texte sont en texte brut. L’ordre de `config[blocs][]` reprend exactement les clés de `ConfigurationModele::blocs`, sans doublon. `config[champs][]` contient les colonnes ou mentions facultatives. Les trois jetons `{TYPE}`, `{ANNEE}` et `{NUM}` sont nécessaires à la numérotation des attestations. Le PV reprend la référence de sa session.

Les fichiers `logo`, `signature`, `cachet` sont facultatifs, de type JPEG ou PNG, limités à 1,5 Mo et 1 800 pixels par côté. Ils sont réencodés en PNG dans le stockage privé. Une image héritée peut être retirée par `retirer_logo`, `retirer_signature` ou `retirer_cachet`. Les chemins d’image ne sont jamais acceptés depuis le client.

Une version publiée est identifiée par `actif=1`. Le numéro de version est unique dans son périmètre. Les versions antérieures conservent leur contenu et leurs dates. La création ou publication d’une nouvelle version ne modifie pas les PDF archivés.

## Erreurs

Les erreurs de validation, l’absence de modèle publié et un dépassement d’une page pour une attestation donnent un refus explicite. Les demandes AJAX reçoivent un statut 422 et `errors`. Les permissions insuffisantes entraînent un refus 403 et une version hors instance est introuvable (404).

## Historique

### 2026-12-18

Création des cinq routes de configuration, d’aperçu et de publication. Aucun changement incompatible sur les documents existants.
