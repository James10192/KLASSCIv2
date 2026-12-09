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

- 2026-12-09 · #800 · La modification de moyennes BTS refuse les lignes d'un autre dossier et évite les doublons lors de la saisie individuelle.


Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.
