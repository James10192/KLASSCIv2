# KLASSCI — SaaS Multi-Instance Laravel

> Historique détaillé → [CLAUDE_ARCHIVE.md](CLAUDE_ARCHIVE.md)

---

## Livraison aux instances — règle du 21 décembre 2026

**Les quatre écoles en production** sont ESBTP Abidjan (`esbtp-abidjan`), ESBTP Yakro (`esbtp-yakro`), USAT (`usat`) et ISLG (`rostan`). Pour ISLG, le code tenant et la branche restent `rostan`, le domaine est `islg.klassci.com` et le dossier serveur est `~/public_html/islg`.

Toute livraison vers une instance KLASSCI, y compris en urgence, se fait exclusivement par fast-forward vers le commit exact testé sur `presentation`. Les PR et les commits de correction vont sur `presentation`. Aucune PR sur les écoles ni vers une autre instance, aucun commit distinct, cherry-pick, merge local, rebase ou push forcé sur sa branche. Si les historiques divergent, si la version testée a changé ou si des changements empêchent la livraison, arrêter et signaler le blocage. Ne jamais contourner les contrôles de publication.

Voir [la procédure de synchronisation](.claude/rules/tenant-branches.md).

## ⚠️ RÈGLES IA

- **Migrations** → TOUJOURS utiliser `php artisan make:migration nom_migration` pour créer les fichiers. Ne JAMAIS créer les fichiers de migration manuellement avec Write/cat/echo. La commande artisan génère le bon timestamp et le bon format.
- **Docs API REST** → toujours dans `docs/api/NOM_API.md`
- Nouvelle API → créer le fichier. API modifiée → mettre à jour + section "Historique" + marquer breaking changes.

---

## Performance proactive — obligatoire

Charger la [rule performance-proactive](.claude/rules/performance-proactive.md) et le [skill](.claude/skills/performance-proactive/SKILL.md) avant chaque modification exécutable. Auditer les dépendances liées même hors diff ; corriger ce qui est sûr et tester, documenter les dettes non bloquantes en issue. Trailer `Performance:` au commit, `Performance-review:` dans la PR et revue thermo finale. Le garde Git/CI contrôle le contrat, pas la réalité des mesures. Le hook Claude rappelle la règle avant les opérations Git/PR.

## Hooks et versionnage — À FAIRE EN PREMIER

```sh
sh .githooks/install.sh
```

Sans ça, aucun garde-fou : git ne versionne pas `.git/hooks`, et un poste neuf commit sans filet.

**Ce qui est refusé, localement et sur la PR :** toute signature d'outil (`Co-Authored-By:`,
`Generated with`, emoji robot, `Claude-Session:`), tout message non conventionnel, et tout `feat` ou
`fix` touchant `app/` `resources/` `routes/` `database/` sans entrée dans `CHANGELOG.md`
(échappatoire assumée : `[sans-changelog]` dans le corps).

**Ce que l'école voit lui est annoncé** (`bin/garde-nouveautes.sh`, commit et PR) : un `feat` ou
`fix` qui touche une vue ou une feuille de style modifie `resources/data/nouveautes.php`, ou
ajoute une ligne à `docs/nouveautes-en-attente.md`, ou déclare `[sans-nouveaute] <raison>`. Un
commit qui modifie `nouveautes.php` porte `Changelog-public: <sha klassci-landing>` et change la
clé `whatsNew.v…` du layout. Et
`git push origin presentation:<école>` est **refusé** tant que le registre a une ligne ouverte.

**Refusé localement seulement, par `pre-commit` :** les quatre pièges Blade silencieux
(`@php(...)` court avalé par un `@endphp` plus bas, directive dans un commentaire JS/HTML,
`<x-composant>` dans un commentaire CSS/JS, `@json([...])` multiligne). Ils compilent sans
erreur et cassent la page **au rendu, chez l'utilisateur** — `view:cache` ne les voit pas.
Voir [.claude/rules/blade-pitfalls.md](.claude/rules/blade-pitfalls.md).

Les hooks se contournent avec `--no-verify`. Pour le message de commit, le contrôle serveur
(`.github/workflows/hygiene-commits.yml`) rejoue les mêmes règles et ne se contourne pas —
contourner en local ne fait que déplacer l'échec. **Pour les pièges Blade, aucun contrôle
serveur ne rejoue :** `--no-verify` les laisse passer jusqu'en production.

Les notes de version pour klassci-landing se produisent, elles ne se recopient pas :
`php artisan release:notes --sortie=release.json`. Voir [docs/VERSIONING.md](docs/VERSIONING.md).

---

## Architecture

**Type** : SaaS Multi-Instance Laravel 9.x (`^9.0|^10.0` — Laravel 9 est hors support depuis février 2024)
**Apps** :
- `adminKlassci` : Admin SaaS central (Filament v3, DB `klassci_master`)
- `KLASSCI` : App métier par établissement (repo `KLASSCIv2`, DB isolée par instance)

**Instances actives** :
- `esbtp-abidjan` — offre **Élite**, > 2000 inscriptions
- `esbtp-yakro` — offre **Élite**, > 2000 inscriptions
- `ephrata` — offre **Partenaire**
- `hetec` — phase test
- `rostan` — ISLG, production
- `usat` — université LMD (Licence 1 à 3), ouverture 2026-2027
- `ucao-benin` — université LMD au **Bénin** (hors Côte d'Ivoire : indicatif +229, fuseau UTC+1)
- `presentation` — instance démo (Free, test)

Chaque instance a sa propre branche Git du même nom (snapshot de `presentation` synchronisé périodiquement). Voir [.claude/rules/tenant-branches.md](.claude/rules/tenant-branches.md).

**Stack** : Laravel 9.52 · MySQL 8.x · Blade + Alpine.js + Chart.js + DataTables · DomPDF · Sanctum · Assistant IA multi-modèle (Claude, OpenAI-compatible, Gemini — `App\Domain\Assistant`, `config/assistant.php`)

---

## Tables principales (DB instance)

| Domaine | Tables |
|---------|--------|
| Académique | `esbtp_classes`, `esbtp_matieres`, `esbtp_planifications_academiques`, `esbtp_emploi_temps`, `esbtp_seance_cours` |
| Étudiants | `esbtp_etudiants`, `esbtp_inscriptions`, `esbtp_paiements` |
| Notes | `esbtp_evaluations`, `esbtp_notes`, `esbtp_resultats`, `esbtp_bulletins` |
| Présences | `esbtp_attendances`, `esbtp_teacher_attendances` |
| Frais | `esbtp_frais_categories`, `esbtp_frais_variants`, `esbtp_frais_subscriptions` |

---

## Design System

**Classes CSS** : `dashboard-acasi`, `main-card`, `stat-card`, `btn-acasi primary/secondary/warning`, `status-badge-success/danger/warning`, `table-modern`

**Couleurs** :
```css
--primary: #0453cb     /* Gradient → #5e91de */
--success: #10b981
--text-primary: #1e293b
--text-secondary: #64748b
```
**JAMAIS** : purple `#7c3aed`, amber `#f59e0b`, rouge `#ef4444`

**Spacing** : 8px grid — `--space-sm: 0.5rem`, `--space-md: 1rem`, `--space-lg: 1.5rem`

---

## Permissions & Rôles

**Source de vérité** : `config/permissions.php` (registry centralisé). Lecture via `App\Services\PermissionRegistry`. Voir [.claude/rules/permissions.md](.claude/rules/permissions.md).

**Rôles UI** : `superAdmin`, `secretaire`, `comptable`, `caissier`, `coordinateur`, `enseignant`, `etudiant` (+ `serviceTechnique` masqué).
Le rôle `parent` a été supprimé : les parents utilisent le compte de leur enfant étudiant.

**Convention canonique** : `domaine.action[.qualifier]` snake_case (ex: `students.view`, `notes.view_own`, `comptabilite.dashboard.view`). Les noms legacy (`view_students`, `view cycles`...) sont conservés comme aliases pour rétrocompat.

**Audit** : `php artisan permissions:audit` → détecte permissions cassées, hors-registry, aliases utilisés, orphelines en DB.

**Déploiement** : `php bin/deploy/fix_permissions.php` synchronise rôles/permissions à partir du registry.

---

## TODO Actif

### 🔴 Haute priorité
**Blocage classes pleines** (`/esbtp/inscriptions/create`) :
- Afficher "Places disponibles: X / Y" avec seuils Vert/Jaune/Rouge
- Bloquer submit si `available_places <= 0`
- Backend prêt : `GET /esbtp/classes/{id}/available-places` + `ClasseManagementService::getAvailablePlaces()`

### 🟡 Moyenne
- Refactoring : les plus gros fichiers du dépôt, mesurés (`wc -l`, septembre 2026) —
  `app/Services/BulletinService.php` **3969**, `ESBTPResultatController` **3343**,
  `app/Services/NotificationService.php` **3056**, `ESBTPInscriptionController` **2869**,
  `ESBTPBulletinController` **2526** → extraire services.
  `ESBTPComptabiliteController` est **fait** : 204 lignes, éclaté en `…RelanceController` (1233),
  `…FraisController` (430), `…AnalyticsController` (421), `…ReportController` (47).
  Le seuil qui se tient en revue est celui de la **méthode** (> 80 lignes), pas du fichier —
  voir l'axe 6 de [.claude/skills/thermo-review/SKILL.md](.claude/skills/thermo-review/SKILL.md).
- Chatbot : intents `get_etudiants`, `get_classes` + contexte conversationnel

### 🟢 Backlog
- CM/TD/TP dans planning général (tables ont déjà `volume_horaire_cm/td/tp`)

---

## Commandes utiles

```bash
# Maintenance
php artisan config:clear && cache:clear && view:clear
php artisan permission:cache-reset

# SaaS Master
php artisan tenant:provision --code=xxx --name="..." --plan=pro
php artisan tenant:deploy --all
php artisan tenant:health-check --all
```

---

## Config essentielle

```env
# Mail
MAIL_MAILER=smtp  MAIL_HOST=mail.klassci.com  MAIL_PORT=465  MAIL_ENCRYPTION=ssl   (repli quand MailPulse n'est pas choisi)
# Passer une école sur MailPulse : réglage de l'école, /esbtp/settings onglet MailPulse,
# case « Envoyer tous les e-mails de l'école par MailPulse » — PAS le .env.
# MAIL_MAILER=mailpulse reste une dérogation serveur. docs/runbooks/courriels-par-mailpulse.md

# IA
ASSISTANT_MODELE=claude-haiku  ANTHROPIC_API_KEY=...  (optionnels : OPENAI_API_KEY, MISTRAL_API_KEY, GEMINI_API_KEY, ASSISTANT_REPLI)

# Master API
MASTER_API_URL=http://localhost:8001/api  TENANT_CODE=presentation
```

---

*Voir [CLAUDE_ARCHIVE.md](CLAUDE_ARCHIVE.md) pour l'historique Oct/Nov 2025*
