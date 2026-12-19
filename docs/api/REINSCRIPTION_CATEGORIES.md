# Compteurs et listes de réinscription

`GET /esbtp/reinscription/load-category/{category}` utilise la session et les permissions de la liste de réinscription.

Les catégories sont `passages`, `rattrapages`, `redoublements`, `valides`, `abandons_annee`, `abandons_ecole` et `errors` (non validés). La réponse contient le fragment `html`, le total avant pagination `total`, `current_page`, `per_page` et `has_more`.

Sur la première page, demander `avec_compteurs=1` pour obtenir dans `compteurs` les sept effectifs après application de la recherche, de la filière, du niveau, du statut et, pour les utilisateurs habilités, du filtre de paiement. Sans ce paramètre ou sur les pages suivantes, seul le compteur de la catégorie demandée est fourni. Les compteurs absents doivent rester inchangés.

## Historique

### 2026-12-18

Ajout compatible du champ `compteurs` et du paramètre `avec_compteurs`. Les matricules avec chiffres sont recherchés sans approximation. Le filtre `statut_reinscription` limite les onglets aux décisions proposées, aux abandons ou aux dossiers validés selon la valeur sélectionnée. Une réinscription validée affiche la décision enregistrée si elle est disponible.
