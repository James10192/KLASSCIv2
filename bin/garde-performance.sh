#!/bin/sh
# Contrat commun hooks locaux/CI. Analyse déclarative, pas un profileur.
set -eu

runtime() {
    grep -qE '^(app/|bootstrap/|config/|database/|routes/|resources/|public/|bin/|artisan$|composer\.(json|lock)$|package(-lock)?\.json$|vite\.config\.|webpack\.mix\.|docker/|Dockerfile|\.github/workflows/)' 
}

validate() {
    key="$1"
    # Une ligne unique, trois champs non triviaux, verdict explicite.
    awk -v key="$key" '
      index($0,key ":") == 1 {
        n++; line=substr($0,length(key)+2); sub(/\r$/, "", line)
        k=split(line,a,"\\|")
        for(i=1;i<=k;i++){gsub(/^[[:space:]]+|[[:space:]]+$/, "", a[i])}
        if(k!=4 || a[1]!~/^(optimise|verifie|differe)$/ || length(a[2])<8 || length(a[3])<8 || length(a[4])<8) bad=1
        if(a[1]=="differe" && a[3]!~/(#[0-9]+|https:\/\/github\.com\/[^ ]+\/(issues|pull)\/[0-9]+)/) bad=1
      }
      END {exit !(n==1 && !bad)}
    '
}

fail() {
    printf '%s\n' "Performance : $*" "Voir .claude/rules/performance-proactive.md et le skill performance-proactive." >&2
    exit 1
}

# Attestation rétrospective UNIQUE (#1934), pour un objet Git immuable.
# #1950 : candidat c393f3e validé par CI 47125801424, arbre identique au merge.
# Ne pas généraliser aux merges futurs : leurs trailers restent obligatoires.
# Preuves et limites : docs/runbooks/recette-livraison-decembre-2026.md.
historical_attestation() {
    [ "$1" = "4d15861abdc38d01d08269ed1f5284b7d625809f" ] || return 1
    [ "$(git rev-list --parents -n 1 "$1")" = "$1 344e1d59f015b3304476c29c0abeb0a33feb55cf c393f3e7e38c4abd65197370736a143ceab48684" ] || return 1
    [ "$(git rev-parse "$1^{tree}")" = "7aab4e43cf4cc5fa1a37445f33fb2bc9aa0b6036" ] || return 1
    [ "$(git rev-parse "$1^2^{tree}")" = "$(git rev-parse "$1^{tree}")" ] || return 1
    printf '%s\n' 'Performance: differe | caisse, admissions, reliquats et exports de #1950 | recette et mesures LWS restent dues dans #1934 et #1951 | CI 47125801424 et tests post-merge 47130207743 hors trailer; arbre identique au candidat'
}

case "${1:-}" in
    message)
        paths=$(cat)
        if printf '%s\n' "$paths" | runtime; then
            validate Performance < "$2" || fail "trailer Performance manquant ou invalide (verdict | perimetre | decision | preuve)."
        fi
        ;;
    range)
        commits=$(git rev-list "$2") || fail "plage Git illisible : $2"
        concerne=0
        for sha in $commits; do
            parent=$(git rev-list --parents -n 1 "$sha" | cut -d ' ' -f 2)
            # Pas de réécriture des commits antérieurs au dispositif.
            # Vérifier aussi le parent pour ne pas ignorer une suppression du garde.
            if ! git cat-file -e "$sha:bin/garde-performance.sh" 2>/dev/null; then
                if [ -z "$parent" ] || ! git cat-file -e "$parent:bin/garde-performance.sh" 2>/dev/null; then
                    continue
                fi
            fi
            if [ -n "$parent" ]; then
                paths=$(git diff --no-renames --name-only "$parent" "$sha") || fail "diff illisible : $sha"
            else
                paths=$(git diff-tree --root --no-commit-id --no-renames --name-only -r "$sha") || fail "diff illisible : $sha"
            fi
            if printf '%s\n' "$paths" | runtime; then
                concerne=1
                if ! git log -1 --format=%B "$sha" | validate Performance; then
                    historical_attestation "$sha" | validate Performance || fail "$sha : trailer Performance manquant ou invalide."
                    printf '%s\n' "Performance : $sha : attestation historique explicite #1934 / #1950 (arbre et parents vérifiés)." >&2
                fi
            fi
        done
        if [ "${3:-}" = "--pr" ] && [ "$concerne" -eq 1 ]; then
            printf '%s\n' "${PR_BODY:-}" | validate Performance-review || fail "PR : ligne Performance-review manquante ou invalide."
        fi
        ;;
    *) fail "usage : message <fichier> (paths stdin) | range <base..head> [--pr]" ;;
esac
