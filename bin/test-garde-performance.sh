#!/bin/sh
# Test isolé, aucun accès DB/réseau. Utilise le garde depuis le dépôt courant.
# Témoin temporaire #1904 : changement de commentaire uniquement, jamais à fusionner.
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
echo "Garde performance : tests OK"
