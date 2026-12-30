#!/bin/sh
# Test isolé, aucun accès DB/réseau. Utilise le garde depuis le dépôt courant.
set -eu
guard="$(cd "$(dirname "$0")/.." && pwd)/bin/garde-performance.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
git init -q
git config user.name Test
git config user.email test@example.invalid
mkdir -p app bin docs
printf 'legacy\n' > app/a.php
git add .
git commit -qm 'legacy'
legacy=$(git rev-parse HEAD)
cp "$guard" bin/garde-performance.sh
git add .
git commit -qm 'chore: activer' -m 'Performance: verifie | garde et historique | activation progressive | test de garde automatise'
activation=$(git rev-parse HEAD)
good='Performance: optimise | caisse et service | lectures groupees | test budget SQL'
review='Performance-review: verifie | caisse et service | parite preservee | test budget SQL'
printf '%s\n' "$good" > message
printf 'app/a.php\n' | sh "$guard" message message
printf 'docs/a.md\n' | sh "$guard" message /dev/null
if printf 'app/a.php\n' | sh "$guard" message /dev/null; then exit 1; fi
printf 'Performance: differe | caisse et service | chantier futur | test budget SQL\n' > message
if printf 'app/a.php\n' | sh "$guard" message message; then exit 1; fi
printf 'Performance: differe | caisse et service | dette #123 documentee | test budget SQL\n' > message
printf 'app/a.php\n' | sh "$guard" message message
printf '%s\n%s\n' "$good" "$good" > message
if printf 'app/a.php\n' | sh "$guard" message message; then exit 1; fi
printf 'next\n' >> app/a.php
git add app/a.php
git commit -qm 'perf: lectures' -m "$good"
head=$(git rev-parse HEAD)
PR_BODY="$review" sh "$guard" range "$legacy..$head" --pr
if PR_BODY='' sh "$guard" range "$activation..$head" --pr; then exit 1; fi
printf 'docs\n' > docs/a.md
git add docs/a.md
git commit -qm 'docs: note'
PR_BODY='' sh "$guard" range "$head..HEAD" --pr
printf 'regression\n' >> app/a.php
git add app/a.php
git commit -qm 'fix: sans preuve'
if sh "$guard" range "$head..HEAD"; then exit 1; fi
# Un nouveau merge sans trailer reste bloquant, même avec un arbre
# identique à son second parent. Le merge avec trailer reste accepté.
git checkout -qb side "$head"
printf 'side\n' >> app/a.php
git add app/a.php
git commit -qm 'fix: side' -m "$good"
git checkout -qb merge-bad "$head"
git merge -q --no-ff side -m 'Merge sans preuve'
if sh "$guard" range "$head..HEAD"; then exit 1; fi
git checkout -qb merge-good "$head"
git merge -q --no-ff side -m 'Merge avec preuve' -m "$good"
sh "$guard" range "$head..HEAD"

# Rejouer les deux plages réellement propagées le 7 décembre. Le checkout
# CI dispose de tout l'historique (fetch-depth: 0). Aucun test sauté en CI.
cd "$(dirname "$guard")/.."
release=85659dea95fb04f8a4de5c3a7e73c13a0fc944f9
if git cat-file -e "$release^{commit}" 2>/dev/null; then
    sh "$guard" range "3722125cd05ddabe75099b531616d411a75d4a89..$release"
    sh "$guard" range "800b3fabb6a62cbcbb274b0a693bdaec2e4c18f8..$release"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique de recette décembre indisponible en CI" >&2
    exit 1
else
    echo "Historique décembre absent de ce clone : rejouer sur un clone complet" >&2
fi
# Rejouer précisément le merge #2013 sans trailer et sa plage push.
# Les tests synthétiques ci-dessus refusent toujours un autre merge sans preuve.
modal_merge=eddd4e4c6882b2bce3d1678f9394e2a8332be924
if git cat-file -e "$modal_merge^{commit}" 2>/dev/null; then
    sh "$guard" range "f7e78b79e5e9ba1425369aa1c35bdf6d27887a38..$modal_merge"
    sh "$guard" range "0929082b65a1957e610edd835e2aba2825944c76..$modal_merge"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2013 indisponible en CI" >&2
    exit 1
else
    echo "Historique #2013 absent de ce clone : rejouer sur un clone complet" >&2
fi
# Rejouer uniquement le merge historique #2053 : les nouveaux merges
# sans trailer restent refuses par les tests synthetiques ci-dessus.
fees_merge=55d8402ef409fffd746295c55ce3fd0ec05e5afd
if git cat-file -e "$fees_merge^{commit}" 2>/dev/null; then
    sh "$guard" range "dd7171cfb6cf4704ffeeae8dcedfd8f7a7c4cc2c..$fees_merge"
    sh "$guard" range "375148e57eb9aa8b635d98cbc88d7019dfb492de..$fees_merge"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2053 indisponible en CI" >&2
    exit 1
else
    echo "Historique #2053 absent de ce clone : rejouer sur un clone complet" >&2
fi
# Fusion #2076, vérifier les deux plages dans le dépôt source.
fusion=c3102ef79e9fcaed720ac98ee190a408b84e3d8f
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2076 indisponible en CI" >&2
    exit 1
fi
# Fusion #2079, vérifier les deux plages dans le dépôt source.
fusion=aa9899abdefc4dad1a1712f061975f97801a3645
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2079 indisponible en CI" >&2
    exit 1
fi
# Fusion #2090, vérifier les deux plages dans le dépôt source.
fusion=23cde7fd228f1e48aba9eeda5057056b44f87b94
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2090 indisponible en CI" >&2
    exit 1
fi
# Fusion #2099, vérifier les deux plages dans le dépôt source.
fusion=7762bed904556cc44384fe8ebb5fe643f55a5a2b
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2099 indisponible en CI" >&2
    exit 1
fi
# Démo Nanan #2120
fusion=611e01b943a9b768ae662bffe871bbabd23b53d6
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2120 indisponible en CI" >&2
    exit 1
fi
# Démo Nanan #2124
fusion=43204848bebf1e780cabeb623c4d6cf06d704677
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2124 indisponible en CI" >&2
    exit 1
fi
# Démo Nanan #2125
fusion=64773358538aeab78da6a41098e3357db137976a
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2125 indisponible en CI" >&2
    exit 1
fi
# Caisse et décharge #2151
fusion=f65c2e27c3debfcfe45fea2ab1bc562202ca3183
if git cat-file -e "$fusion^{commit}" 2>/dev/null; then
    sh "$guard" range "$fusion^1..$fusion"
    sh "$guard" range "$fusion^2..$fusion"
elif [ "${GITHUB_ACTIONS:-}" = true ]; then
    echo "Historique #2151 indisponible en CI" >&2
    exit 1
fi
echo "Garde performance : tests OK"
