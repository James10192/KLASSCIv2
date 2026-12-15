# Préparation de la publication — documents de scolarité #2068

**Brouillon, ne pas activer avant la recette tenant.** Code fusionné : `c04fe06e39366c1cb05b8cb9a68e270bd20465da`, arbre identique au candidat `8f7a09965f24d776bda83b8fd8b1a4b707d8c9e7`. Base avant : `675a8c30e4ff84a3f04054a12c976685e03172d1`. CI post-fusion 4/4 verte. [Recette Chromium](https://github.com/James10192/KLASSCIv2/actions/runs/49583823393/artifacts/16901792792), [conversion isolée](https://github.com/James10192/KLASSCIv2/actions/runs/49602322358), [changelog FR/EN en brouillon](https://github.com/James10192/klassci-landing/pull/74), commit `0f6ac6b69e333776201b8890971acd248f4bfcea`.

Données fictives ; comparaison de l'état bloqué sur le même dossier, bureau 1440 × 900 et téléphone 780 × 1688 (échelle 2). Deux images complémentaires de l'état prêt et du skeleton. WebP qualité 80, revue visuelle CI effectuée, défilement interne à recontrôler sur tenant. Pas de capture de production ni de mesure LWS.

| Fichier sous public/images/nouveautes/2026-12/ | Octets | SHA256 |
| --- | ---: | --- |
| documents-bureau-avant-ci-675a8c3.webp | 49832 | `7fb789bc412377ec635499d35d8d7667b34021d4484fed6ef404f33eece02066` |
| documents-bureau-apres-ci-8f7a099.webp | 58370 | `e81c3eef06118b3ea64e1430ccf23d118561f998eb0a244f9466fd55252daddd` |
| documents-telephone-avant-ci-675a8c3.webp | 71716 | `289d437d3356c7e19ba273e15eb2c8321504cba1e60e4efc8e318ad0bf3b24b5` |
| documents-telephone-apres-ci-8f7a099.webp | 77202 | `f8c2239981a0635b75b7e4336f6aa8f5d2e30fddda2bcfd0593b7dae04b81be3` |
| documents-bureau-pret-apres-ci-8f7a099.webp | 56400 | `85586df3fb89de4067acb2891f09a3bace7280c908b0f08f83ca1d2a7c57aad8` |
| documents-bureau-chargement-apres-ci-8f7a099.webp | 32412 | `e35b0b51c175e1e10b2b6d5630ccab73ab2246e70e24f56e4b25c4815f894441` |

## Activation ultérieure

- [ ] Vérifier le SHA installé sur presentation, migration concurrente si nécessaire et assets effectivement servis.
- [ ] Recette authentifiée des deux documents : dossier incomplet avec raison et actions désactivées, dossier autorisé avec aperçu et téléchargement réels, droits distincts, choix d'inscription, retry et mobile/desktop. Ne modifier aucun dossier pour forcer son éligibilité.
- [ ] Valider les comparatifs avec les responsables de la publication, remplacer les visuels CI si une preuve tenant meilleure est disponible.
- [ ] Publier le changelog FR/EN, relever le SHA public effectif.
- [ ] Intégrer les entrées ci-dessous dans resources/data/nouveautes.php, actualiser la version whatsNew, ajouter le trailer Changelog-public avec SHA effectif, solder uniquement la ligne de registre correspondant au parcours #2068.
- [ ] CI, revue, recette et garde du registre avant toute propagation école.

## Entrées proposées (non actives)

Titre : Certificats et attestations : vérifiez le dossier avant de délivrer le PDF.

Texte : Les deux documents proposent les mêmes actions : vérifier le dossier, consulter le PDF et le télécharger selon vos droits. Si une validation ou une autorisation manque, le motif est affiché avant émission. La fenêtre et son chargement s'adaptent à l'écran.

Permissions à conserver selon le document : documents.view, documents.print, documents.approve, certificates.view, certificates.print, attestations.view, attestations.print ; vérifier la correspondance exacte avec les gardes à l'activation.

Comparatifs : documents-bureau-avant-ci-675a8c3.webp / documents-bureau-apres-ci-8f7a099.webp ; documents-telephone-avant-ci-675a8c3.webp / documents-telephone-apres-ci-8f7a099.webp. Légende : « Le motif du blocage et les actions documentaires sont explicites. Capture CI — données de démonstration. »

Aucun changement d'application, aucune version Nouveautés incrémentée ni ligne du registre retirée par ce brouillon.
