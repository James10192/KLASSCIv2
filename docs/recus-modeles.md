# Modèles de reçu de paiement

Chaque école choisit son reçu dans **Paramètres, Comptabilité / SAARI, Impression des reçus A4**
(droit `settings.pdf.manage`). Le modèle moderne reste actif tant que personne ne change.

| | Moderne | Classique |
|---|---|---|
| Dessin | actuel | celui d'avant la refonte (commit `34bc8d51d`) |
| Texte courant | 8 à 14 pt | 7 à 9 pt (nom de l'étudiant : 10) |
| Montant | 10 à 18 pt | 10 à 14 pt |

L'ancien reçu écrivait ses tailles en pixels à 150 dpi, soit 5,5 pt pour le texte courant. Le modèle
classique en garde les proportions, jamais sous 7 pt.

## Où vit quoi

- `App\Support\ReceiptTemplate` : liste fermée des modèles. Les vues sont dans
  `resources/views/esbtp/paiements/recu/{modern,classic}/` (styles, en-tête, identité, montant).
  Tout le reste de l'exemplaire est commun.
- `App\Support\ReceiptPrintSettings::fields($template)` : seule source des bornes, pour l'écran, la
  validation, l'import et la restauration.
- `App\Support\ReceiptPrintProfile` : modèle actif et préférences des deux modèles, dans la clé
  `receipt_print_profile`. L'ancien format à plat est lu comme un profil moderne.
- `ReceiptPdf` et `ReceiptSheetLayout` : moteur commun. Il mesure le PDF rendu, resserre les
  espacements, puis les polices, et refuse (422) un reçu qui ne tient pas.

## Mise en service

Aucune migration, aucune variable d'environnement. `klassci pull <école>`, `klassci cache:clear <école>`,
puis un reçu de contrôle dans chaque modèle depuis l'écran.

## Retour arrière

Revenir au commit précédent suffit. L'ancien code ne lit pas le nouveau format : il imprime le moderne
avec ses valeurs par défaut et le note au journal, sans erreur. Pour retrouver les tailles
personnalisées, restaurer la sauvegarde « Avant réglages du reçu » créée à chaque enregistrement.

## Contrôle

`RecuModelesTest` produit les huit reçus de recette avec `RECEIPT_VISUAL_ARTIFACTS=1` ;
`tests/scripts/check-receipt-geometry.py` (Poppler) en vérifie la géométrie. La CI publie les PDF.
Impression : 100 %, sans « ajuster à la page ».
