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
        c3102ef79e9fcaed720ac98ee190a408b84e3d8f)
            parents='e8cf845ce53eee49ce241ea6a8ae1dd44d174f6d 901a2194c92a38f11ec8ee55a08ac2b3908d30b8'
            tree='f87ee602ddf7e7d6406954bc67021eccc28053c4'
            attestation='Performance: verifie | dépendances Composer | aucune requête métier ajoutée | audit Composer et CI Laravel (#2076, arbre identique à 901a2194c)'
            ;;
        aa9899abdefc4dad1a1712f061975f97801a3645)
            parents='2829414f9b3b99a2290dd3b71276dc4e83df1ae7 29850305e2619e26ae1df16972ca36f1782cd449'
            tree='fc1fca186f0372fe44ec2a6b1a5caeb93c53f572'
            attestation='Performance: optimise | inscriptions, frais, notes et plannings | comptage groupé des places et activation ciblée en deux écritures | AnneeDuPlanningTest et DemandesInscriptionTest (#2079, arbre identique à 29850305e)'
            ;;
        23cde7fd228f1e48aba9eeda5057056b44f87b94)
            parents='03724aa20ae16105fd75730803f11705096e62e1 0731fb45c24cda19c9b2a95899b91bf3ff311615'
            tree='23791869675fd0dd5d4b0b748a3254c9ec4ebeac'
            attestation='Performance: verifie | attestations configurables | aucun appel additionnel au registre | rendu local des six combinaisons (#2090, arbre identique à 0731fb45c)'
            ;;
        f2457b8361ba2166c616db2e173511ad0709f8d8)
            parents='a55f9e1ad420c709bb41be33de38f3abaee6d21b c03ac5ceec58f8cebe53bd55191543191ca17c3f'
            tree='209694ddd03a6c1e86ffdbe2e140f24843ae0238'
            attestation='Performance: verifie | jury et exports LMD #2103 | relations préchargées et décisions groupées | 45 tests, 201 assertions, arbre identique à c03ac5cee et recette web sur presentation'
            ;;
        7762bed904556cc44384fe8ebb5fe643f55a5a2b)
            parents='809098acda521e735f0b139b0a450c48cbcbf931 073146235af1afb8845003cfe48d3515543906cf'
            tree='249b70d46c3a583781b112bb758d895b06627166'
            attestation='Performance: verifie | transfert et nouveautés | même mise à jour SQL et captures WebP | 17 tests, 374 assertions (#2099, arbre identique à 073146235)'
            ;;
        34850d807fd22a81b4de7d394c371a2296f19d08)
            parents='84f2d048b8c89910ba810266f3e1155a4ea484fb c7df82d508b754ddeee05499a17c82f4bf8637b7'
            tree='349bf3becfb5643887598d1b8d7b9b876c636f47'
            attestation='Performance: verifie | bilan Nanan #2119 | réponses limitées à deux tentatives sans lecture SQL supplémentaire | CI 52366342053 et 52366342205, arbre identique à c7df82d50'
            ;;
        f518dad9b2f18a1c173a89697f922f1217e313ca)
            parents='7d570ba285cd86bdffdc4bf7b28fda10d50bc619 a1bf27c2d159455a4e55f2593ac23d248b73107c'
            tree='d5235706dedbe8f1a469b55ec8412567f58aea00'
            attestation='Performance: verifie | guide Nanan #2116 | composant réutilisé sans appel IA automatique | CI 52357842959 et 52357842946, arbre identique à a1bf27c2d'
            ;;
        b35fdbcffeefc53d3fd3d9dce73c9ec7910c91ac)
            parents='234d1adc4ed433d2cb1942ee7abd4c7c3ed6f075 8265eb3d0a75edcc1051c7c9bfca483f8ee5d1a0'
            tree='9dbab6a9c2c500dcafe6d30ff2d1a12821179c77'
            attestation='Performance: verifie | mise en route #2111 | ressources versionnées selon leur date de modification | CI 52306453459, arbre identique à 8265eb3d0'
            ;;
        958b42a7a3bb77bc28a50fe1d101249e4076b34d)
            parents='b35fdbcffeefc53d3fd3d9dce73c9ec7910c91ac a338bdd204e26123f40a9952168f52a53d263f11'
            tree='0b8a81f6f8116ca15a6c3f62d9604cbab6882192'
            attestation='Performance: verifie | démo Nanan #2112 | simulation en session sans appel IA | CI 52314280556, arbre identique à a338bdd20'
            ;;
        3fe386aa97d2ace34dd312d310aa6b8f95d26403)
            parents='958b42a7a3bb77bc28a50fe1d101249e4076b34d e5fa74039fdf06c6c92f7942a35b69797150d88b'
            tree='2d0bd914345f828658734e8b84824686cda23708'
            attestation='Performance: verifie | dialogue et validation des adresses #2113 | dépendance de validation ciblée | CI 52325948811, arbre identique à e5fa74039'
            ;;
        7d570ba285cd86bdffdc4bf7b28fda10d50bc619)
            parents='8fe42f999d0700c0e164df70fd4e4cde8968ddfd 476603db3f505806f9f2cf35114cc009f42c70b1'
            tree='60612f936f14bd157f1b3bd5b032df05123677dc'
            attestation='Performance: verifie | règles Nanan #2115 | règle partagée sans lecture supplémentaire | CI 52351550406, arbre identique à 476603db3'
            ;;
        611e01b943a9b768ae662bffe871bbabd23b53d6)
            parents='0160e5891ebac9a0e20ecfec3b94e2dc6a64fbe3 74f767b5ad5f3ea2584c57d487feabb7b3474b3b'
            tree='42bb0cb70ab4339c280796720034160dfd3db578'
            attestation='Performance: verifie | démo Nanan #2120 | traitement en session sans accès métier supplémentaire | CI 52384447996, arbre identique à 74f767b5a'
            ;;
        43204848bebf1e780cabeb623c4d6cf06d704677)
            parents='611e01b943a9b768ae662bffe871bbabd23b53d6 02909063e10c7dd9bc526881b08c1814e2a44668'
            tree='47e133118cca497cc94636cb372ae8793d11cd37'
            attestation='Performance: verifie | démo Nanan #2124 | traitement en session sans accès métier supplémentaire | CI 52389384262, arbre identique à 02909063e'
            ;;
        64773358538aeab78da6a41098e3357db137976a)
            parents='43204848bebf1e780cabeb623c4d6cf06d704677 b6d5c64964e43dfbdddf1061c6db5d875eafa7ea'
            tree='fc39147185d4273133cae8ac48ee0b48e03eeead'
            attestation='Performance: verifie | démo Nanan #2125 | traitement en session sans accès métier supplémentaire | CI 52394378137, arbre identique à b6d5c6496'
            ;;
        f65c2e27c3debfcfe45fea2ab1bc562202ca3183)
            parents='48086fec6b47a47de7989c7335d2d32f799c8d8d 1dcea8fc93e6e7f6e1d3b22de2ff88c02bf9f10f'
            tree='e2903143a7bd0e2be91944a30953e111ea3ca6b3'
            attestation='Performance: verifie | caisse et décharge #2151 | ventilation à la demande et export borné, 533 mouvements en PDF et Excel | CI 52790734932 et 52794854084, arbre identique à 1dcea8fc9'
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
