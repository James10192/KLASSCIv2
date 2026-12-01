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

- 2026-11-30 · #1841 · Recherche de rendez-vous plus stable en cas de surcharge et navigation allégée ; captures et annonce après recette presentation.
- 2026-11-30 · #1842 · Centre de contrôle technique ADC enrichi (superAdmin uniquement) ; documenter le mode incident après recette presentation.

- 2026-11-30 · #1844 · Actualisations de la navbar regroupées et historique des rendez-vous robuste aux filtres invalides ; captures et annonce après recette presentation.
- 2026-11-30 · Relevés de consultation LMD · Export PDF/Excel synthétique ou détaillé par étudiant, sélection ou classe, semestres sélectionnés et lots de 10 ; garde d’impression ; captures et annonce après recette presentation.
