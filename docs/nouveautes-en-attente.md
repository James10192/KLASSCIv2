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

- 2026-12-28 · PR Nanan · Conseils adaptés aux choix en cours dans la démo de mise en service.

- 2026-12-28 · PR Nanan · Nouveau bilan de rentrée et reprise des réponses interrompues dans la démo.

- 2026-12-28 · PR Nanan · Guide de mise en service intégré au centre de chaque étape.

- 2026-12-28 · PR Nanan · Panneau commun dans la démo et le tableau de bord, conseil LMD harmonisé pour le tronc commun.

- 2026-12-28 · PR Nanan · Les nouvelles écoles configurent leurs classes BTS et LMD avec Nanan et invitent leur équipe. Les écoles déjà équipées peuvent prévisualiser et modifier leur affichage.

Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.

Solde documentaire du 11 décembre 2026 : les 19 lignes #2012/#2010/#2004/#2009 sont regroupées en sept entrées dans la PR #2029, avec six WebP CI légendés et changelog FR/EN publié (SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195, Vercel READY, domaines de production assignés). Voir [matrice et limites de recette](runbooks/preparation-nouveautes-modales-2013.md). Le solde ne constitue pas une preuve de déploiement LWS ou de recette réelle exhaustive ; le contrôle visuel réel avant propagation reste obligatoire.

## Publication du 15 décembre 2026

Les 100 lignes présentes à c04fe06e sont regroupées en 20 annonces par métier. [Changelog FR/EN #74](https://github.com/James10192/klassci-landing/pull/74) — ba29fc675cd60dad0b99eb022f9df2cbbe2494aa.

[Comparatifs de réinscription](https://github.com/James10192/KLASSCIv2/actions/runs/49520719342/artifacts/16869845105) et [documents](https://github.com/James10192/KLASSCIv2/actions/runs/49583823393/artifacts/16901792792), données fictives, 390 × 844 à échelle 2 et 1440 × 900. Voir [matrice et limites](runbooks/recette-registre-scolarite-decembre.md). Contrôle sur presentation à c04fe06e des deux blocages documentaires, de la modale de paiement sans encaissement et des cinq ressources CSS/JS. Ces contrôles ne couvrent pas chaque variante métier ni le déploiement des écoles.

## Publication du 21 décembre 2026

Les 25 demandes des 18 et 19 décembre sont regroupées dans les 21 entrées de décembre consacrées aux diplômes, aux bilans, aux plannings, aux inscriptions, aux notes et aux résultats. Six comparatifs illustrent les changements dans la fenêtre Nouveautés.

[Changelog public français et anglais](https://github.com/James10192/klassci-landing/commit/0615da13ef55c5caa63c3043b65f5ae3a2e0d29c) publié par la PR 75.

- Départements et jurys LMD — illustrer le rattachement des formations, la revue des propositions, la projection anonyme et la synthèse Excel après activation en démonstration.
