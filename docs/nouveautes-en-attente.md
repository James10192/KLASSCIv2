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

- 2026-12-11 · #2032 · Consultation du journal des tentatives et des événements courriel depuis la fiche annonce, par pages et sans rechargement (activation après recette).

- 2026-12-11 · #2031 · Sélection et confirmation groupées des courriels en échec, résultat par adresse dans la modale (activation après recette).

- 2026-12-11 · #2028 · Diagnostic et relance individuelle des courriels en échec depuis la fiche annonce, avec confirmation et droits dédiés (activation après recette).


Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.

Solde documentaire du 11 décembre 2026 : les 19 lignes #2012/#2010/#2004/#2009 sont regroupées en sept entrées dans la PR #2029, avec six WebP CI légendés et changelog FR/EN publié (SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195, Vercel READY, domaines de production assignés). Voir [matrice et limites de recette](runbooks/preparation-nouveautes-modales-2013.md). Le solde ne constitue pas une preuve de déploiement LWS ou de recette réelle exhaustive ; le contrôle visuel réel avant propagation reste obligatoire.
