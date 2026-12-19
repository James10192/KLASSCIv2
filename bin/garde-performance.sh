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

# Attestations rétrospectives nominatives : objets Git immuables uniquement.
# Pas d'exemption pour un futur merge, même si son arbre est identique.
# Chaque entrée vérifie SHA, parents ordonnés et arbre, puis le second parent.
historical_attestation() {
    case "$1" in
        4d15861abdc38d01d08269ed1f5284b7d625809f)
            parents='344e1d59f015b3304476c29c0abeb0a33feb55cf c393f3e7e38c4abd65197370736a143ceab48684'
            tree='7aab4e43cf4cc5fa1a37445f33fb2bc9aa0b6036'
            attestation='Performance: differe | caisse, admissions, reliquats et exports de #1950 | recette et mesures LWS restent dues dans #1934 et #1951 | CI 47125801424 et tests post-merge 47130207743 hors trailer; arbre identique au candidat'
            ;;
        eddd4e4c6882b2bce3d1678f9394e2a8332be924)
            parents='f7e78b79e5e9ba1425369aa1c35bdf6d27887a38 0929082b65a1957e610edd835e2aba2825944c76'
            tree='f75ff8c54335d9a58df975f2d47397fe9507d4a5'
            attestation='Performance: optimise | modales et formulaires etudiants inscriptions #2013 | arbre identique au candidat, revue thermo et validation visuelle MD; mesures LWS non effectuees | CI 48586438996 48586438216 48684385548; post-merge 48686564131 48686564217; #2012'
            ;;
        55d8402ef409fffd746295c55ce3fd0ec05e5afd)
            parents='dd7171cfb6cf4704ffeeae8dcedfd8f7a7c4cc2c 375148e57eb9aa8b635d98cbc88d7019dfb492de'
            tree='73fdb4eb2c56ee6cc0dc94545bc23a5f27831258'
            attestation='Performance: differe | frais LMD et documents de classes #2053 | recette, revue et mesures LWS dues dans #2056 | CI 49499745141 49499745246 49499745387 49499745227; post-merge 49503136044 49503135948 49503135960 49503136042, integration et schemas 49503136332 hors trailer; arbre identique au candidat'
            ;;
        b5c5f252f24bcab007e890fe01de035f4466628a)
            parents='33bc4532553487e871877bc1553e89fe9124d1f7 8f997d2d8bad9b697a898b93d3996a41c5321495'
            tree='41a545aae95200721e6cd55d9ba4d31cf6f751b2'
            attestation='Performance: verifie | suivi des demandes de diplômes #2083 | fusion sans modification du code testé | arbre identique au candidat 8f997d2d8, 24 tests MySQL et 392 assertions, démarrage 50425462119'
            ;;
        *) return 1 ;;
    esac
    [ "$(git rev-list --parents -n 1 "$1")" = "$1 $parents" ] || return 1
    [ "$(git rev-parse "$1^{tree}")" = "$tree" ] || return 1
    [ "$(git rev-parse "$1^2^{tree}")" = "$tree" ] || return 1
    printf '%s\n' "$attestation"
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
                    printf '%s\n' "Performance : $sha : attestation historique nominative (arbre et parents vérifiés)." >&2
                fi
            fi
        done
        if [ "${3:-}" = "--pr" ] && [ "$concerne" -eq 1 ]; then
            printf '%s\n' "${PR_BODY:-}" | validate Performance-review || fail "PR : ligne Performance-review manquante ou invalide."
        fi
        ;;
    *) fail "usage : message <fichier> (paths stdin) | range <base..head> [--pr]" ;;
esac
