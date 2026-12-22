# Tenant branches — Pattern KLASSCI

## Quand s'active

Cette rule s'active quand :
- L'utilisateur parle de **créer une nouvelle instance/école/tenant** (« on a un nouveau client », « ajoute le tenant X », « crée la branche pour X »).
- Tu envisages de pousser du code spécifique à un tenant dans le repo (settings hardcodés, branding inline, etc.) — **STOP**, ce n'est pas le pattern.
- L'utilisateur dit « sur le serveur prod {tenant} … » et tu te demandes depuis quelle branche le serveur déploie.
- Tu vois `git_branch` mentionné dans la doc (master DB `tenants` table).

## Architecture multi-instance KLASSCI

KLASSCI est **multi-instance isolé** (chaque école = DB séparée) — PAS multi-tenant logique partagé. Voir `docs/SAAS_ARCHITECTURE.md`.

- **`adminKlassci`** : app Filament centrale (DB `klassci_master`) — pilote les déploiements, gère les tenants, leurs plans, leurs branches Git.
- **`KLASSCI` (ce repo)** : app métier — UNE codebase, déployée plusieurs fois sur des serveurs différents avec des DB différentes.

## Pattern des branches Git

Chaque instance a sa **propre branche**. Pour ISLG, utiliser `islg` dans Master et `rostan` dans Git.

| Branche | Tenant | Offre | Inscriptions |
|---|---|---|---|
| `presentation` | `presentation` | Démo (Free) | démo |
| `esbtp-abidjan` | `esbtp-abidjan` | **Élite** | > 2000 |
| `esbtp-yakro` | `esbtp-yakro` | **Élite** | > 2000 |
| `ephrata` | `ephrata` | **Partenaire** | en cours |
| `hetec` | `hetec` | Test (vise Élite) | en cours |
| `rostan` | ISLG (`islg`) | Production | en cours |
| `usat` | `usat` | Université LMD | ouverture 2026-2027 |
| `ucao-benin` | `ucao-benin` | Université LMD (**Bénin**) | ouverture en cours |

**`presentation` est la branche de développement canonique** — c'est là qu'on push toutes les nouvelles features, fixes, refactors.

Les branches tenant sont des **snapshots stables** : elles dérivent de `presentation` puis sont sync périodiquement. **Aucune divergence de code par tenant** dans ce repo — la personnalisation se fait via :
- Variables d'environnement (`.env` sur le serveur)
- Settings DB (table `esbtp_settings` de l'instance)
- Master DB (`klassci_master.tenants.git_branch`, `tenants.config`)

## Workflow de création d'un nouveau tenant

Pour une nouvelle instance, `{tenant}` désigne le code dans Master et `{branche}` le nom choisi pour Git. Pour ISLG, la branche `rostan` existe déjà.

```bash
# 1. Vérifier qu'on a la dernière version de presentation
git fetch origin

# 2. Créer la branche depuis le HEAD remote de presentation
git checkout -b {branche} origin/presentation

# 3. Pousser sur origin (avec tracking)
git push -u origin {branche}

# 4. Revenir sur presentation pour rester en posture de dev
git checkout presentation
```

→ **Ne pas committer** sur la branche tenant après création. Tout code va sur `presentation`, puis sync.

**Ce que je dois faire EN PLUS** :
- Mettre à jour `CLAUDE.md` ligne « Instances actives » pour ajouter le nouveau tenant + son offre.
- Rappeler à l'utilisateur les actions hors-scope :
  - Sur le serveur prod du tenant : `git fetch && git checkout {branche} && git pull --ff-only origin {branche}` puis clear caches Laravel.
  - Sur l'app `adminKlassci` : mettre à jour `tenants.git_branch = '{branche}'` pour ce tenant.

## Workflow de sync d'un tenant existant

Quand l'utilisateur veut « mettre à jour la prod {tenant} avec les dernières features » ou « push presentation sur les autres tenants » :

**Avant toute propagation** : les écrans modifiés depuis la dernière propagation
doivent avoir leur capture réelle prise sur presentation. Une fusion faite en
`PASS — capture en attente` ne part vers aucune école sans elle (commandement 0 de
`pre-merge-checklist.md`).

### Procédure unique du 21 décembre 2026

**Les quatre écoles en production** sont ESBTP Abidjan (`esbtp-abidjan`), ESBTP Yakro (`esbtp-yakro`), USAT (`usat`) et ISLG (`islg`). Pour ISLG, le code tenant dans KLASSCI Master est `islg` et la branche Git est `rostan`. Le domaine est `islg.klassci.com` et le dossier serveur est `~/public_html/islg`.

Toute livraison vers une instance KLASSCI, y compris en urgence, se fait exclusivement par fast-forward vers le commit exact testé sur `presentation`. Les PR et les commits de correction vont sur `presentation`. Aucune PR sur les écoles ni vers une autre instance, aucun commit distinct, cherry-pick, merge local, rebase ou push forcé sur sa branche. Si les historiques divergent, si la version testée a changé ou si des changements empêchent la livraison, arrêter et signaler le blocage. Ne jamais contourner les contrôles de publication.

Pour chaque instance demandée, définir `branche` avec la valeur de `tenants.git_branch` (`rostan` pour ISLG) et `sha_teste` (SHA complet validé en recette). Vérifier les références et arrêter au premier échec.

```bash
git fetch origin presentation "$branche" &&
test "$(git rev-parse origin/presentation)" = "$sha_teste" &&
git merge-base --is-ancestor "origin/$branche" "$sha_teste" &&
git push origin "refs/remotes/origin/presentation:refs/heads/$branche" &&
test "$(git ls-remote origin "refs/heads/$branche" | cut -f1)" = "$sha_teste"
```

### Côté serveur prod après push

Sur chaque serveur tenant :
```bash
git pull --ff-only origin {branche}
php artisan view:clear && cache:clear && config:clear && permission:cache-reset
```

Ou via `klassci-cli` pour les tenants configurés (`config:list`) :
```bash
klassci pull {tenant}
klassci cache:clear {tenant}
```

À ce jour configurés dans le CLI : `presentation`, `esbtp-abidjan`, `esbtp-yakro`, `ephrata`, `rostan`, `usat`, `local`, `local-test`. `ucao-benin` s'y ajoute dès que son jeton est généré. Les autres (`hetec`) demandent une action manuelle SSH/cPanel ou doivent être ajoutés au CLI via `klassci config:set-token {tenant} {url} {token}`.

## Naming convention

- Toujours **minuscules**, séparé par tirets si plusieurs mots : `esbtp-abidjan`, `esbtp-yakro`.
- Branches tenant **sans préfixe** (`feat/`, `fix/`, etc.) — ce sont des branches de déploiement, pas de feature.
- La branche de déploiement est donnée par `tenants.git_branch`. Elle peut différer de `tenants.code`, comme pour ISLG.

## Anti-patterns à BLOQUER

1. ❌ **Pousser du code tenant-spécifique dans la branche tenant** : nom d'école hardcodé, logo en dur, settings figés. → Tout passe par les variables d'env, settings DB, ou conditional rendering basé sur `tenants.config`.
2. ❌ **Force-push sur une branche tenant** : casse le déploiement. Signaler la divergence et arrêter.
3. ❌ **Préfixer la branche** (`feat/ephrata`, `tenant/ephrata`) : utiliser le nom exact de la branche configurée dans Master.
4. ❌ **Créer la branche depuis autre chose que `presentation`** : casse le pattern de sync.
5. ❌ **Committer sur la branche tenant en local** depuis ce repo : interdit même en urgence.
6. ❌ **Oublier de mettre à jour `CLAUDE.md`** quand un nouveau tenant arrive — la liste « Instances actives » doit refléter la réalité.
7. ❌ **Confondre `tenants.git_branch` avec le nom de la branche prod** : le master DB pilote quel tenant pull quelle branche, mais c'est sur l'app `adminKlassci`, pas ici.

## Voir aussi

- `docs/SAAS_ARCHITECTURE.md` — architecture multi-instance, master DB schema
- `docs/SAAS_DEPLOYMENT_PLAN.md` — workflow de déploiement
- CLAUDE.md ligne « Instances actives » — liste à jour des tenants
- `.claude/rules/multi-agent-git-safety.md` — discipline git (ne s'applique pas spécifiquement aux branches tenant mais bonnes pratiques générales)
