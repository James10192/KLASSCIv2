# Prévol des instances écoles du 19 décembre 2026

**Propagation en attente.** Le contrôle Git porte sur `presentation` au commit `cc70a810fbd993a62d75c17ecb3277e06a954b09`, avant finalisation des annonces. Le registre signalait 25 lignes à traiter. Refaire le contrôle sur le commit candidat après fusion. Aucun déploiement école n’a été exécuté pendant ce contrôle.

## Écarts observés sur les branches distantes

| Écoles | Révision | Commits à intégrer | Migrations ajoutées | composer.lock modifié |
|---|---|---:|---:|---|
| esbtp-abidjan | 2829414f9b | 46 | 8 | Non |
| esbtp-yakro, rostan, usat | e8cf845ce5 | 56 | 8 | Oui |
| ephrata, hetec, ucao-benin | ba0d528b27 | 195 | 15 | Oui |

Les sept branches avaient zéro commit propre. Une avance rapide était donc possible. Les écarts portent sur la totalité de la branche, au-delà des attestations. UIC suit une procédure distincte et reste exclue. Les nombres de migrations correspondent aux fichiers Git. Seul le contrôle des bases permet de connaître les migrations en attente.

## Refaire les contrôles sans publication

Exécuter depuis un clone à jour. Arrêter si une référence est absente, si une branche diverge ou si le registre signale une annonce manquante.

```sh
set -eu
revision() {
  sha=$(git ls-remote --exit-code origin "refs/heads/$1" | cut -f1)
  git cat-file -e "$sha^{commit}" || return 1
  printf '%s\n' "$sha"
}
candidat=$(revision presentation)
echo "$candidat"
ecoles=$(sh bin/garde-nouveautes.sh ecoles)
test -n "$ecoles"
for ecole in $ecoles; do
  base=$(revision "$ecole")
  echo "$ecole $base"
  git rev-list --left-right --count "$base...$candidat"
  git merge-base --is-ancestor "$base" "$candidat"
  git diff --name-status "$base" "$candidat" -- database/migrations composer.lock
done
sh bin/garde-nouveautes.sh registre "$candidat"
```

## Conditions de passage à vérifier par instance

1. Comparer dans adminKlassci la révision réellement déployée avec celle du tableau. Recalculer les écarts si nécessaire. Vérifier les tests du candidat, l’affichage des annonces FR et EN et la recette sur présentation.
2. Préparer une copie isolée de la base et des fichiers privés. Vérifier la restauration, la disponibilité des clés et les droits de stockage. Installer les dépendances verrouillées, vérifier les prérequis PHP, GD et le rendu PDF. Relever `php artisan migrate:status` avant et après une répétition des migrations sur la copie.
3. Pour ephrata, hetec et ucao-benin, contrôler chaque année avant les deux index uniques des résultats. Exécuter `php artisan resultats:audit-unicite --annee=ID_ANNEE --json` puis répéter avec `--periodes`. Bloquer en cas de doublons et suivre la [recette d’unicité](resultats-unicite-recette.md). Vérifier aussi versions et approbations du référentiel, preuves du jury et des bulletins LMD et clé des inscriptions.
4. Pour les sept écoles, contrôler le contexte académique des absences, les six migrations du registre et le statut de présence MySQL `late`. L’extension de l’énumération ne s’annule pas automatiquement. Prévoir une restauration cohérente du code, de la base et des fichiers si nécessaire.
5. Vérifier la stabilité du code établissement et du nom de base utilisés pour identifier l’instance, ainsi que le domaine HTTPS du CEV. Contrôler les permissions par rôle et la [configuration des deux attestations](emission-attestations-lmd.md). Chaque école choisit son circuit de validation et publie ses modèles après accord. Ne transférer ni dossiers fictifs, ni compteurs, ni réglages d’auto-validation de présentation.
6. Sur les environnements de test, vérifier les deux émissions avec dossiers fictifs, la lecture des QR depuis les PDF, le contrôle public sur le bon domaine et le rejet d’un document révoqué. Conserver pour chaque cible la révision, les résultats de migration et de recette et la décision de déploiement. Toute preuve manquante maintient la cible en attente.

## Contrôles du 19 décembre

La [PR publique 75](https://github.com/James10192/klassci-landing/pull/75) est fusionnée dans `master` au commit `48ef5970`. Les contrôles du site et la livraison Vercel sont passés. Le domaine public affichait pourtant encore novembre dans les deux langues. Vercel signale une configuration incorrecte du domaine. Identifier l’hébergement qui sert effectivement le site avec son responsable. Vérifier ensuite les six comparatifs sur les journaux [français](https://www.klassci.com/fr/docs/changelog) et [anglais](https://www.klassci.com/en/docs/changelog) avant de solder le registre. Préserver tous les sous-domaines des écoles.

Les captures sont issues de Chromium sur une base fictive isolée. Le contrôle des [écrans LMD](https://github.com/James10192/KLASSCIv2/actions/runs/50548661422) couvre les vues étudiant et gestionnaire. Les [bilans et inscriptions](https://github.com/James10192/KLASSCIv2/actions/runs/50548884653) ont été comparés aux anciennes vues. Les [bandeaux](https://github.com/James10192/KLASSCIv2/actions/runs/50549857652) ont été mesurés à 320 et 390 px. Le [studio](https://github.com/James10192/KLASSCIv2/actions/runs/50550216569) a été contrôlé en comparant l’aide aux commandes visibles pour l’attestation et le procès-verbal. Ces contrôles ne remplacent pas la recette du candidat déployé.
