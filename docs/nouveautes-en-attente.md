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

## Caisse — retrouver le reçu sur un autre poste

Livraison de la #2162. [Recette Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/53199494606) sur deux contextes indépendants, 1440 × 900, même inscription fictive. La vue de référence interrompt l’envoi avant écriture pour conserver le solde de la recette. Sur la nouvelle version, le premier navigateur perd la réponse après encaissement et ferme son onglet. Le second retrouve la pièce à l’ouverture du formulaire avec le même compte. Une seule demande d’encaissement. La coupure se simule sur la base de recette éphémère pour préserver les dossiers des établissements.

## Caisse — vérifier le reçu après une coupure

Reprise de la #2160. CI — dossier fictif de démonstration, mêmes données et même cadrage à 1440 × 900 sur la base 50b39f9b8 et le candidat a6e81a03e. [Contrôle Chromium](https://github.com/James10192/klassci-landing/commit/81e09d7f42b42ac4530c51a77c889b6917b831f0). Le contrôleur de Présentation au commit af231c17f a réutilisé le même reçu sur la remise de 100 000, accepté les deux remises sur des frais dus et donné deux reçus pour deux saisies volontaires identiques. Tables temporaires et annulation de la transaction. Ouverture des fenêtres en session de caisse et contrôle des cinq formulaires sur Présentation. La coupure est simulée en CI afin de préserver les opérations réelles.

## Préparation des documents de jury LMD

Le [journal FR et EN](https://github.com/James10192/klassci-landing/commit/0f7f6e6f551f72a8788da38361ae20915a7a17a2) et le comparatif du registre complètent la livraison #2141. [Recette Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/52667928215) sur c13e66f84 et 2e7161930, avec données fictives et fenêtres de 1440 × 900 et de 390 × 844. Le changement d’année déclenche une demande pour la bonne année. Le cadrage bureau montre le registre et le formulaire sur les deux versions.

## Suivi financier et sélection annuelle des jurys

Le suivi par classe, le suivi par catégorie sur téléphone et les filtres du jury sont présentés dans la modale et le [journal bilingue](https://github.com/James10192/klassci-landing/pull/86). Les [comparatifs Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/52658139109) utilisent des données fictives sur les vues Blade de l’ancien et du nouveau code. Le visuel des soldes sépare les montants imputés, les dettes par frais et le reste annuel. Les cartes se lisent sur 390 pixels. La sélection des jurys écarte la classe de l’année précédente.

## Démonstration Nanan du 28 décembre 2026

[Journal en français et anglais](https://github.com/James10192/klassci-landing/pull/84) et fenêtre Nouveautés. [Comparatif Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/52409375410) sur données de démonstration entre 0160e5891 et 69de59664.

## Livraison du 28 décembre 2026

Les quatre étapes de mise en service et les jurys figurent dans la fenêtre Nouveautés et le [changelog FR et EN](https://github.com/James10192/klassci-landing/commit/16d0cda9a82d697dc9116cfe1d472fc4d68120ef). Les anciennes vues ne sont plus accessibles sur Présentation. Les [comparatifs Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/52377898373) montrent les vues Blade de 958b42a7a et bde5bafd5 sur données fictives à 1440 × 900, avec cadrage sur l’en-tête pour le jury. La recette sur Présentation a publié les jurys fictifs 10, 11 et 12, vérifié les trois PV et les six bulletins. Les essais de rattachement, projection et export sont distincts de ces captures.

Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.

Solde documentaire du 11 décembre 2026 : les 19 lignes #2012/#2010/#2004/#2009 sont regroupées en sept entrées dans la PR #2029, avec six WebP CI légendés et changelog FR/EN publié (SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195, Vercel READY, domaines de production assignés). Voir [matrice et limites de recette](runbooks/preparation-nouveautes-modales-2013.md). Le solde ne constitue pas une preuve de déploiement LWS ou de recette réelle exhaustive ; le contrôle visuel réel avant propagation reste obligatoire.

## Publication du 15 décembre 2026

Les 100 lignes présentes à c04fe06e sont regroupées en 20 annonces par métier. [Changelog FR/EN #74](https://github.com/James10192/klassci-landing/pull/74) — ba29fc675cd60dad0b99eb022f9df2cbbe2494aa.

[Comparatifs de réinscription](https://github.com/James10192/KLASSCIv2/actions/runs/49520719342/artifacts/16869845105) et [documents](https://github.com/James10192/KLASSCIv2/actions/runs/49583823393/artifacts/16901792792), données fictives, 390 × 844 à échelle 2 et 1440 × 900. Voir [matrice et limites](runbooks/recette-registre-scolarite-decembre.md). Contrôle sur presentation à c04fe06e des deux blocages documentaires, de la modale de paiement sans encaissement et des cinq ressources CSS/JS. Ces contrôles ne couvrent pas chaque variante métier ni le déploiement des écoles.

## Publication du 21 décembre 2026

Les 25 demandes des 18 et 19 décembre sont regroupées dans les 21 entrées de décembre consacrées aux diplômes, aux bilans, aux plannings, aux inscriptions, aux notes et aux résultats. Six comparatifs illustrent les changements dans la fenêtre Nouveautés.

[Changelog public français et anglais](https://github.com/James10192/klassci-landing/commit/0615da13ef55c5caa63c3043b65f5ae3a2e0d29c) publié par la PR 75.
