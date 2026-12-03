#!/usr/bin/env bash
set -euo pipefail

# Composer peut rendre [] lorsqu'il n'y a aucun avis, ou un objet par paquet.
# Un JSON d'erreur valide, une réponse vide ou un schéma inattendu ne sont pas
# une preuve d'absence d'avis. Les erreurs jq restent bloquantes.
for rapport in "$@"; do
    if ! jq -e -s '
        def avis: type == "object" and ((.severity == null) or (.severity | type == "string"));
        def liste: (. == []) or (type == "object" and all(.[]; type == "array" and all(.[]; avis)));
        length == 1 and (.[0] | type == "object" and has("advisories") and (.advisories | liste) and ((.["ignored-advisories"] == null) or (.["ignored-advisories"] | liste)))
    ' "$rapport" >/dev/null; then
        printf 'Audit Composer non concluant : %s\n' "$rapport" >&2
        exit 1
    fi
done
