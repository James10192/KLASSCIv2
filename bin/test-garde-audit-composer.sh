#!/usr/bin/env bash
set -euo pipefail
validateur=${1:?Chemin du validateur requis}
rep=$(mktemp -d)
trap 'rm -rf "$rep"' EXIT
verifier() {
    local attendu=$1 nom=$2 contenu=$3 code=0
    printf '%s' "$contenu" > "$rep/$nom.json"
    bash "$validateur" "$rep/$nom.json" > /dev/null 2>&1 || code=$?
    if [[ "$attendu" == ok && "$code" != 0 ]] || [[ "$attendu" == ko && "$code" == 0 ]]; then
        printf 'Echec: %s (code %s)\n' "$nom" "$code" >&2
        exit 1
    fi
    printf 'OK %s\n' "$nom"
}
verifier ok vide '{"advisories":[]}'
verifier ok objet '{"advisories":{},"ignored-advisories":{}}'
verifier ok avis '{"advisories":{"a/b":[{"severity":"high"},{"severity":null}]}}'
verifier ok sans_gravite '{"advisories":{"a/b":[{"title":"avis"}]}}'
verifier ko erreur '{"error":"API unavailable"}'
verifier ko json_invalide '{'
verifier ko vide_fichier ''
verifier ko plusieurs '{"advisories":[]} {"advisories":[]}'
verifier ko mauvais_schema '{"advisories":null}'
verifier ko mauvaise_liste '{"advisories":{"a/b":"invalid"}}'
verifier ko mauvaise_gravite '{"advisories":{"a/b":[{"severity":7}]}}'
verifier ko ignores_invalides '{"advisories":[],"ignored-advisories":true}'
verifier ko ignores_faux '{"advisories":[],"ignored-advisories":false}'
