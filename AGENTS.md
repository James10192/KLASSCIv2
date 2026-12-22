# KLASSCI — SaaS Multi-Instance Laravel

> Historique détaillé → [CLAUDE_ARCHIVE.md](CLAUDE_ARCHIVE.md)
>
> **OpenCode** lit ce fichier. Les rules, hooks et skills sont ceux de Claude : `.claude/` (junctions `.opencode/rules|hooks|skills`). Recherche et briefs d’instance : `.opencode/research/`, `.opencode/structuration/`. Après clone : `powershell -File scripts/link-opencode-claude.ps1`.

---

## Livraison aux instances — règle du 21 décembre 2026

**Les quatre écoles en production** sont ESBTP Abidjan (`esbtp-abidjan`), ESBTP Yakro (`esbtp-yakro`), USAT (`usat`) et ISLG (`islg`). Pour ISLG, le code tenant dans KLASSCI Master est `islg` et la branche Git est `rostan`. Le domaine est `islg.klassci.com` et le dossier serveur est `~/public_html/islg`.

Toute livraison vers une instance KLASSCI, y compris en urgence, se fait exclusivement par fast-forward vers le commit exact testé sur `presentation`. Les PR et les commits de correction vont sur `presentation`. Aucune PR sur les écoles ni vers une autre instance, aucun commit distinct, cherry-pick, merge local, rebase ou push forcé sur sa branche. Si les historiques divergent, si la version testée a changé ou si des changements empêchent la livraison, arrêter et signaler le blocage. Ne jamais contourner les contrôles de publication.

Voir [la procédure de synchronisation](.claude/rules/tenant-branches.md).

## ⚠️ RÈGLES IA

- **Migrations** → TOUJOURS utiliser `php artisan make:migration nom_migration` pour créer les fichiers. Ne JAMAIS créer les fichiers de migration manuellement avec Write/cat/echo. La commande artisan génère le bon timestamp et le bon format.
- **Docs API REST** → toujours dans `docs/api/NOM_API.md`
- Nouvelle API → créer le fichier. API modifiée → mettre à jour + section "Historique" + marquer breaking changes.

### Performance proactive — tout harness

Avant toute modification exécutable, charger [.claude/skills/performance-proactive/SKILL.md](.claude/skills/performance-proactive/SKILL.md) et la [rule](.claude/rules/performance-proactive.md). Auditer le parcours et ses dépendances directes, corriger les défauts liés sûrs même hors diff, documenter les autres en issue. Trailer `Performance:` à chaque commit de code et `Performance-review:` dans la PR ; vérifier CI, revue et recette avant intégration/déploiement. Activer les hooks par `sh .githooks/install.sh`. Les commits via API suivent aussi le contrat.

### Pre-prompt — ne pas rendre un travail à moitié (tout harness)

Dès que la demande a **plusieurs points**, produit du code, un audit ou un livrable : charger le skill `orchestrate-until-done` (`.claude/skills/orchestrate-until-done/SKILL.md`), ouvrir `.claude/completude.md` **au début**, découper, lancer des agents en parallèle, chercher sur internet si le monde extérieur est en jeu. Ne pas s'arrêter sur « veux-tu que je continue ». Ne pas supprimer une vue mobile/print pour « simplifier ». Commande : `/orchestrate`. Hook Claude : `.claude/hooks/completude-check.sh`. OpenCode : `.opencode/plugins/completude-idle.js`. Architecture UCAO déjà écrite : `.opencode/structuration/ucao-uuc-dossier-2026-09/` — suivre ses lots, ne pas réinventer.

---

## Architecture

**Type** : SaaS Multi-Instance Laravel 12.x
**Apps** :
- `adminKlassci` : Admin SaaS central (Filament v3, DB `klassci_master`)
- `KLASSCI` : App métier par établissement (repo `KLASSCIv2`, DB isolée par instance)

**Instances actives** :
- `esbtp-abidjan` — offre **Élite**, > 2000 inscriptions
- `esbtp-yakro` — offre **Élite**, > 2000 inscriptions
- `ephrata` — offre **Partenaire**
- `hetec` — phase test
- `islg` — ISLG, production, branche Git `rostan`
- `usat` — USAT, production
- `presentation` — instance démo (Free, test)

Chaque instance a sa propre branche Git (snapshot de `presentation` synchronisé périodiquement). Voir [.claude/rules/tenant-branches.md](.claude/rules/tenant-branches.md).

**Stack** : Laravel 12.x · MySQL 8.x · Blade + Alpine.js + Chart.js + DataTables · DomPDF · Sanctum · Gemini 2.0 Flash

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

## Règles UX — listes et interactions métier

- Les opérations de filtrage, de tri, de prévisualisation et les actions de ligne utilisent **AJAX sans rechargement intégral**. Conserver une réponse HTML classique comme repli accessible si JavaScript est désactivé.
- Les listes paginées longues (annonces, destinataires et historiques) utilisent un **défilement infini incrémental**, avec bouton accessible « Charger plus », états vide/chargement/erreur, conservation des filtres et protection contre les requêtes concurrentes. Ne jamais charger tous les destinataires en mémoire pour rendre une page.
- Les champs de sélection complexes réutilisent les composants premium et la librairie de sélection déjà présents dans KLASSCI ; pas de nouvelle bibliothèque ni de composant maison redondant.
- Protéger toutes les mutations par permissions effectives, CSRF, et une validation serveur. Ne pas déduire les droits du rôle affiché. Ne jamais réexpédier les messages MailPulse soumis, retardés ou délivrés sur un simple clic.
- Préserver les variantes mobile, desktop et impression. Les états de livraison sont des faits du fournisseur, pas des estimations de l'interface.

### Captures pour annonces et nouveautés — tout agent

Priorité à `https://presentation.klassci.com` (vraies captures avant/après).
Si le navigateur ou la session du tenant est inaccessible, utiliser la recette
Chromium de GitHub Actions et ses artefacts du code réellement rendu, avec
données fictives et provenance SHA/run. Préparer les WebP pour les annonces,
Nouveautés et le changelog conformément à la
[rule changelog](.claude/rules/changelog.md#repli-obligatoire--captures-github-actions-si-presentation-est-inaccessible).
Ne pas confondre visuel CI et recette tenant ; ne pas contourner les règles de
publication ou de propagation.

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

**Source de vérité** : `config/permissions.php` (registry centralisé). Lecture via `App\Services\PermissionRegistry`. Voir [.Codex/rules/permissions.md](.Codex/rules/permissions.md).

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
- Refactoring controllers : `ESBTPBulletinController` (6852 lignes), `ESBTPComptabiliteController` (~2950 lignes), `ESBTPInscriptionController` (3275 lignes) → extraire services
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
MAIL_MAILER=smtp  MAIL_HOST=mail.klassci.com  MAIL_PORT=465  MAIL_ENCRYPTION=ssl

# IA
GEMINI_API_KEY=...  GEMINI_MODEL=gemini-2.0-flash-exp

# Master API
MASTER_API_URL=http://localhost:8001/api  TENANT_CODE=presentation
```

---

*Voir [CLAUDE_ARCHIVE.md](CLAUDE_ARCHIVE.md) pour l'historique Oct/Nov 2025*
