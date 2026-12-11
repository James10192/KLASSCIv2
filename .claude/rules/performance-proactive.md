# Performance proactive — règle transversale KLASSCI

Obligatoire pour tout changement exécutable (application, API, CLI, Blade, JS/CSS,
configuration, migrations, tâches planifiées et intégrations), quel que soit le
harness ou le type du commit. Une PR de documentation seule n'a pas cette obligation.

## Avant de coder
Charger le skill `performance-proactive`. Identifier le parcours impacté et ses
dépendances/consommateurs directs, y compris les traitements existants que le diff
ne modifie pas : route, contrôleur, service, modèle, SQL, vue desktop/mobile/print,
JS, endpoint, tâche ou export. Chercher la source canonique avant d'en créer une.
Lire les traces LWS disponibles, ne pas inventer de mesure.

## Ce qui doit être inspecté
- SQL : N+1, lectures identiques, projections inutiles, filtres/index et EXPLAIN
  en recette, agrégations, pagination, mémoire, hydratation et soft-deletes.
- PHP/Blade : calculs dans les boucles/vues, répétitions, appels à des relations,
  rendu caché desktop/mobile, PDF, poids des images, jobs et CRON concurrents.
- Frontend/réseau : requêtes dupliquées, debounce, annulation ou neutralisation
  des réponses obsolètes, pagination, polling masqué, retries sur 429/503,
  chargement conditionnel, taille de réponse, accessibilité et états d'erreur.
- Cache : préférer la suppression du travail ; uniquement si nécessaire, clé
  contextualisée (instance, droits, année, paramètres), invalidation, TTL et
  concurrence documentés. Jamais de cache financier obsolète.
- Sécurité et métier : permissions, audit, CSRF, transactions, fraîcheur,
  multi-instance, précision des montants, BTS/LMD et variantes UI préservés.

## Décision obligatoire
Corriger dans le même lot les problèmes directement liés dont la solution est
bornée, sûre et testable ; ne pas reporter sous prétexte qu'ils sont préexistants.
Si le correctif impose une migration, un changement de contrat ou de calcul,
un risque élevé ou un périmètre indépendant : créer une issue/PR dédiée avec
preuve, impact, priorité et condition de reprise. Un problème bloquant de
sécurité, de parité ou de régression de performance interdit le PASS ; il ne
peut pas être déclaré simplement différé. Pas de refactor global opportuniste.

## Preuves et traçabilité
Comparer à charge et périmètre identiques : budget de requêtes, parité métier,
nombre d'appels, taille, mémoire ou profil, selon le risque. Ajouter un test
ciblé (MariaDB/MySQL si SQL, Node si interactions) quand un gain ou une
non-régression est testable. Ne pas faire de charge sur une école en production.
Séparer gain structurel, mesure locale/CI, et mesure LWS.

Chaque commit exécutable porte une ligne dans son message :
`Performance: optimise | parcours et dependances inspectes | correction | test ou mesure verifiable`
Verdicts : `optimise`, `verifie`, `differe`. Chaque champ est concret ; pour
`differe`, le champ décision cite #123 ou une URL d'issue/PR GitHub.
Une preuve peut être un test ajouté mais non encore exécuté, explicitement dit.
Le commit de travail reste possible avant CI ; la fusion exige preuves réelles.

La PR qui contient ces commits porte une ligne de synthèse :
`Performance-review: verifie | perimetre et dependances | decision et risques | preuves CI/recette`
Mêmes verdicts. Actualiser après tout nouveau SHA ; le relecteur relit le
diff ET les dépendances directement liées et motive son verdict thermo.
La CI vérifie la présence et la structure de ces déclarations, pas leur
vérité : tests, revue et recette restent obligatoires. Un PASS technique
ne prouve pas une baisse CPU en production. Aucune exception silencieuse.

## Outillage
`bin/garde-performance.sh` est commun aux hooks Git et à GitHub Actions.
`sh .githooks/install.sh` sur chaque clone. Claude Code reçoit un rappel
PreToolUse avant les opérations Git/PR/déploiement ; la checklist de fin de
tâche est relue par Stop. OpenCode et Codex lisent AGENTS.md, les autres
harness suivent la même règle et le même garde Git/CI, y compris les commits
via API qui ne déclenchent pas les hooks locaux. Le check GitHub doit être
requis dans la protection des branches pour bloquer un merge côté serveur.
Les anciens commits antérieurs à l'introduction du garde ne sont pas réécrits.

Avant de fusionner via GitHub UI, API ou CLI, vérifier aussi le **message du
commit de fusion**, et pas seulement les commits de la PR : si le diff contre
le premier parent touche le runtime, inclure le trailer `Performance:` valide
(décision et preuves du candidat). Le push sur presentation contrôle ce commit
nouveau, absent de la CI pré-fusion. Ne pas fusionner avec le message par défaut
si le trailer manque. Les attestations nominatives historiques ne permettent
jamais de sauter cette étape.

