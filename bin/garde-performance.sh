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
                git log -1 --format=%B "$sha" | validate Performance || fail "$sha : trailer Performance manquant ou invalide."
            fi
        done
        if [ "${3:-}" = "--pr" ] && [ "$concerne" -eq 1 ]; then
            printf '%s\n' "${PR_BODY:-}" | validate Performance-review || fail "PR : ligne Performance-review manquante ou invalide."
        fi
        ;;
    *) fail "usage : message <fichier> (paths stdin) | range <base..head> [--pr]" ;;
esac
