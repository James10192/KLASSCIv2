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

- 2026-12-07 · #1951/#1954 · Prises en charge : catalogue d'organismes de l'école, mode « Prise en charge » sur tous les encaissements (PC, mobile, reliquats, inscriptions, frais optionnels, admissions), validation par un second agent à l'admission, montants par organisme dans les états, filtre et exports, reçus au nom de l'organisme.

Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 006534a80da0d03ed64ac52ed330b6317ae6fcc9 (klassci-landing #62).
