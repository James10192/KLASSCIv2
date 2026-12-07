# Annonces dues aux écoles


Chaque ligne commençant par `- ` est un changement visible déjà fusionné, dont
l'entrée de la fenêtre « Nouveautés » (`resources/data/nouveautes.php`) et le
changelog public (klassci-landing, FR + EN) restent à écrire.

On ajoute la ligne dans la PR de la fonctionnalité ; on la retire dans celle qui
écrit l'entrée, captures avant / après prises sur presentation. Tant qu'une
ligne reste ouverte, `git push origin presentation:<école>` est refusé
(`.githooks/pre-push`, via `bin/garde-nouveautes.sh registre`).

Format : `- AAAA-MM-JJ · #PR · ce que l'école voit de changé`

## Ouvertes

- 2026-12-07 · #1951/#1954 · Socle préinscription générique en attente de validation, formulaire non exposé ; recette et raccordement des autres mutations avant activation.

- 2026-12-07 · #1954 · Reliquats : sélection d'un organisme actif et détail par financeur, validé net des avoirs distinct de l'attente ; recette avant activation.

- 2026-12-07 · #1954 · Caisse PC/mobile : sélection premium et recherche des organismes financeurs actifs, sous garde de livraison ; captures et recette avant activation.

- 2026-12-07 · #1954 · Correction de règlement validé : garde du financeur, conservation des avoirs déjà émis et verrou comptable ; recette avant propagation.

- 2026-12-07 · #1954 · Caisse PC/mobile : protection du rejeu et des encaissements ordinaires simultanés sur une même inscription, nouvelle saisie possible après rejet ; recette avant propagation.

- 2026-12-07 · #1954 · Correction des paiements : protection du rattachement financeur, conservation du nom historique sur les avoirs des futures prises en charge génériques ; recette avant propagation.

- 2026-12-07 · #1954 · Exports des paiements : libellé de prise en charge harmonisé dans PDF, Excel et CSV, nom historique du financeur pour le futur mode générique ; recette et captures avant propagation.

- 2026-12-07 · #1954 · Reçus : libellé cohérent dans aperçu et PDF, nom historique de l'organisme préservé pour les futures prises en charge génériques ; recette et captures avant propagation.

- 2026-12-07 · #1954 · Catalogue des organismes financeurs : création, modification, archivage, recherche, conservation des filtres, filtre catégorie, sélecteur premium et retour clair après enregistrement avec droits dédiés ; captures et annonce après recette presentation.

Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 006534a80da0d03ed64ac52ed330b6317ae6fcc9 (klassci-landing #62).
