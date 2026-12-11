---
name: CHANGELOG — discipline de mise à jour (interne + public)
description: Quand et comment mettre à jour les deux changelogs (KLASSCI interne + klassci-landing public Vercel)
type: project
---

# CHANGELOG — KLASSCI

## Quand s'active

À chaque commit qui change le **comportement utilisateur**, la **structure data** ou un **contrat API**.

## Deux fichiers à maintenir en parallèle

| Fichier | Rôle | Audience | Style |
|---|---|---|---|
| `CHANGELOG.md` (racine KLASSCIv2) | Source dev — historique technique | Devs / mainteneurs | Concis, peut citer fichiers/PR |
| `klassci-landing/content/docs/changelog.mdx` (FR) | Page publique `klassci.com/docs/changelog` | Clients, prospects | Vendeur, orienté valeur, pas de jargon |
| `klassci-landing/content/docs/changelog.en.mdx` (EN) | Version anglaise miroir du FR | Clients EN | Idem mais en anglais |

**Workflow** : on update les **deux** en même temps lors d'un changement user-visible. Le commit dans `klassci-landing` déclenche l'auto-deploy Vercel (production immédiate sur klassci.com).

## OBLIGATOIRE d'updater (les 2 fichiers)

- Nouvelle feature visible utilisateur
- Breaking change (migration data, suppression endpoint, renaming permission)
- Refactor structurel impactant l'UX
- Migration DB importante
- Suppression code mort significative
- Bug fix qui change le comportement attendu (sécurité, calcul financier, paiements)
- Update de dépendance majeure

## PAS besoin d'updater

- Refactor interne sans impact utilisateur (cleanup, renames internes)
- Tests ajoutés
- Fix de typos
- Mise à jour docs/README/CLAUDE.md
- WIP / drafts / branches non mergées

## Format `CHANGELOG.md` (interne, racine KLASSCIv2)

Style [keepachangelog](https://keepachangelog.com/fr/1.1.0/), groupement par mois (cohérent avec klassci-landing) :

```md
## Mai 2026

### Ajouts
- Description courte feature (#N)

### Améliorations
- Description courte change

### Suppressions
- Description courte suppression

### Corrections
- Description courte bug fix

### Sécurité
- Description courte fix sécu
```

**Sections autorisées** : `Ajouts`, `Améliorations`, `Suppressions`, `Corrections`, `Sécurité`. Ordre cohérent avec klassci-landing.

## Format `klassci-landing/content/docs/changelog.mdx` (public)

Headers identiques. Une entrée plus longue, complètement orientée valeur utilisateur — **pas de noms de fichiers, pas de noms de classes, pas de PR/SHA**.

```mdx
## Mai 2026

### Ajouts

- **Refonte premium des pages enseignant** — formulaire en une seule page avec hero
  KLASSCI, trois champs requis pour démarrer, section régime d'engagement avec radio
  cards (Vacataire / Permanent / Consultant), panneau profil détaillé pliable.
```

**Style public** :
- 1 phrase contexte + bénéfice + paramètres concrets visibles
- **Pas** de `(#287)`, `app/Http/Controllers/...`, `git commit hash`
- **Pas** de "PR mergée", "refactor avec service extraction", "Lot N"
- **Oui** : "ce que voit/peut faire l'utilisateur maintenant"

**Sections FR** : `### Ajouts`, `### Améliorations`, `### Suppressions`, `### Corrections`, `### Sécurité`
**Sections EN** : `### Added`, `### Improved`, `### Removed`, `### Fixed`, `### Security`

## Workflow de mise à jour

### Pendant le développement (commit normal)

1. Faire le commit code dans KLASSCI repo
2. Si user-visible → ajouter entrée dans `CHANGELOG.md` (interne) sous le mois courant
3. Commit séparé : `docs(changelog): ajoute <feature>` ou groupé avec le commit de feature

### Mise à jour public (klassci-landing) — au minimum hebdomadaire

À faire à la fin d'un chantier (= un PR significatif mergé) ou en sweep périodique :

```bash
# 1. Synchronise ton repo klassci-landing
cd /c/Users/yabla/Downloads/dev/klassci-landing
git pull --rebase origin master

# 2. Édite content/docs/changelog.mdx (FR) — ajoute ou complète le mois courant
# 3. Édite content/docs/changelog.en.mdx (EN) — miroir EN du FR

# 4. Commit + push direct master (pattern repo : direct push, pas de PR)
git add content/docs/changelog.mdx content/docs/changelog.en.mdx
git commit -m "docs(changelog): <mois> — <thème>"
git push origin master
# → Vercel auto-deploy klassci.com/docs/changelog en ~2 min
```

### À chaque demande de "/commit" sur KLASSCI

Si la session a livré du user-visible non encore changelogué dans `klassci-landing` :
1. Update `CHANGELOG.md` interne avant le commit code
2. **Avant la fin de la session**, mettre aussi à jour klassci-landing (les 2 langues)
3. Commit + push klassci-landing master

## Style des entrées

### Internes (`CHANGELOG.md`)

- 1 ligne par entrée
- **Mentionner la PR/issue Github** : `(#123)`
- **Préfixer pour multi-tenant** : `[ESBTP only]`
- **Verbe à l'impératif** ou nom : "Ajout de X", "Suppression de Y", "Fix Z"
- Détails techniques OK ici (noms de fichiers, services, classes)

### Public (`klassci-landing`)

- 1-3 phrases par entrée
- **Aucune référence interne** : ni PR, ni nom de fichier, ni nom de classe
- Verbe d'action utilisateur : "permet de…", "affiche…", "désactive automatiquement…"
- Paramètres concrets : « 60 requêtes par minute », « trois champs requis », « gradient bleu »
- Mentionner les routes user-facing : `(/esbtp/enseignants)` OK car c'est un repère

## Captures avant / après — OBLIGATOIRES pour tout changement visible

Demande Marcel (septembre 2026) : « il faudrait des screenshots avant et après
dans le changelog, pour le rendre plus stylé et dynamique, et pas seulement du
texte à n'en point finir ». Une entrée qui change ce que l'utilisateur **voit**
(refonte, nouvel écran, bouton déplacé, correctif d'affichage) porte une paire
de captures. Une entrée sans effet visible (sécurité, calcul, performance) n'en
porte pas.

### Le moment qui compte : l'« avant » se prend AVANT le déploiement

Une fois la fusion déployée sur presentation, l'ancien écran n'existe plus
nulle part (les écoles le suivent en quelques minutes). L'ordre est donc :

1. **Avant la fusion** : capturer l'écran concerné sur presentation, tel qu'il
   est encore, avec le même compte, la même taille d'écran et les mêmes données
   que celles qu'on utilisera pour l'« après ».
2. Fusionner, déployer sur presentation.
3. **Après le déploiement** : capturer exactement le même cadrage.

Une capture d'une instance d'école (ISLG, esbtp-abidjan…) est permise si elle ne
montre **aucune donnée personnelle lisible** (nom, matricule, téléphone, montant
nominatif) ; sinon, presentation uniquement.

### Repli obligatoire — captures GitHub Actions si presentation est inaccessible

Décision Marcel (10 décembre 2026), valable pour tout agent et environnement :
la référence reste le vrai écran de `https://presentation.klassci.com` avec le
rôle concerné, avant/après déploiement. Si l'agent ne peut pas naviguer sur ce
tenant (pas de navigateur, session authentifiée indisponible, restriction réseau
ou accès LWS impossible), il ne s'arrête pas faute de capture pour les annonces :
il utilise le rendu réel de l'application en CI GitHub Actions.

1. Réutiliser la recette Chromium/Puppeteer existante ou la compléter pour le
   parcours concerné (ex. `tests/scripts/quick-edit-browser.cjs` dans
   `.github/workflows/laravel-ci.yml`). Employer les vraies vues Blade, CSS,
   scripts, composants et données de test déterministes, jamais une maquette
   dessinée ou une imitation HTML de l'écran à illustrer.
2. Pour l'avant/après, exécuter la même recette sur le SHA de base pertinent
   et sur le SHA exact du candidat livré (ou le commit de fusion équivalent
   vérifié). Garder le même rôle, données, état, viewport et cadrage. Si l'ancien
   écran n'est pas reproductible, ne pas inventer l'avant ; signaler la preuve
   manquante dans la PR et laisser le comparatif en attente.
3. Publier les PNG et le rapport des assertions en artefact GitHub Actions
   (`actions/upload-artifact`), puis télécharger et examiner les images.
   Contrôler l'écran rempli, les menus ouverts si pertinents, la lisibilité,
   l'absence de données personnelles, d'erreurs et de débordement. Ne retenir
   que des captures de la recette réussie pour les visuels définitifs.
4. Convertir les images retenues au format WebP ci-dessous, les ranger dans
   les chemins canoniques et renseigner `captures` dans
   `resources/data/nouveautes.php` ainsi que le comparatif FR/EN public lorsque
   requis. Ne pas référencer l'URL temporaire de l'artefact dans une annonce :
   versionner les images et utiliser leurs URLs d'application/site stables.
5. Tracer dans la PR de Nouveautés le motif d'inaccessibilité, la provenance
   « CI — données de démonstration », les SHA, les liens des runs/artefacts,
   les fichiers choisis, les dimensions et le résultat de la revue visuelle.
   Indiquer la provenance des visuels sans les présenter comme des captures
   de production.

Ce repli couvre les **illustrations des annonces de nouveautés, de la modale
Nouveautés et du changelog public** ; il permet de les préparer même sans accès
au tenant. Il ne prouve pas un déploiement, une permission réelle ou le
comportement LWS. Il ne dispense ni de la CI, ni de la revue, ni du
`visual-check` sur presentation exigé par [pre-merge-checklist.md](pre-merge-checklist.md)
avant propagation aux écoles. Ne publier les annonces aux utilisateurs qu'après
les validations de livraison applicables. Remplacer les visuels CI par les
captures du tenant quand celles-ci deviennent disponibles et apporter une
meilleure preuve ou une meilleure fidélité (nouveau nom de fichier si modifié).

### Format

| | Téléphone | Ordinateur |
|---|---|---|
| Fenêtre de capture | 390 × 844, échelle 2 | 1440 × 900, échelle 1 |
| Fichier | WebP, qualité ~80, **≤ 200 Ko** | idem |
| Cadrage | l'écran visible, pas la page entière | idem, recadré sur la zone qui change |

Nom : `<slug>-avant.webp` et `<slug>-apres.webp`, un slug court en français
(`encaissement-bureau`, `etudiants-telephone`). **Un fichier modifié change de
nom** : `/img/*` est servi avec un cache d'un an immuable sur le site.

### Où les ranger, et comment les afficher

| Surface | Dossier | Affichage |
|---|---|---|
| Site (`klassci-landing`, FR et EN) | `public/img/changelog/AAAA-MM/` | composant MDX `<AvantApres avant="…" apres="…" legende="…" />` |
| Modale « Nouveautés » de l'application | `public/images/nouveautes/AAAA-MM/` | champ `captures` de l'entrée dans `resources/data/nouveautes.php` |
| `CHANGELOG.md` interne | aucun | le chemin des deux fichiers entre parenthèses |

Les mêmes deux fichiers servent aux trois surfaces : on les produit une fois.
La légende dit **ce qui a changé**, pas ce que montre l'image (« Le montant
tapé remplace le montant proposé », pas « Écran d'encaissement »).

### Ce qui le garantit — `bin/garde-nouveautes.sh`

La règle a été oubliée plusieurs fois (octobre 2026 : deux corrections
d'affichage parties dans les écoles sans entrée Nouveautés ni changelog
public). Elle est donc tenue par un contrôle, au commit, sur la PR et au push :

| Moment | Ce qui est exigé |
|---|---|
| commit / PR `feat` ou `fix` touchant `resources/views` (e-mails et PDF compris), `resources/css`, `resources/js`, `public/css`, `public/js` | `nouveautes.php` modifié, **ou** une ligne `- …` **ajoutée** à `docs/nouveautes-en-attente.md`, **ou** `[sans-nouveaute] <raison>` |
| commit / PR modifiant `nouveautes.php` | `Changelog-public: <sha klassci-landing>` **et** une nouvelle clé `whatsNew.v…` dans le layout — sans elle, qui a fermé la fenêtre ne revoit pas l'entrée (ou `Changelog-public: sans-objet <raison>` pour une retouche) |
| `git push origin presentation:<école>` (liste : `bin/garde-nouveautes.sh ecoles`) | registre vide (urgence : `KLASSCI_PROPAGER_SANS_NOUVEAUTES="raison"`) |

L'ordre de travail qui en découle : la PR de la fonctionnalité ajoute sa ligne
au registre ; après déploiement sur presentation, la PR « Nouveautés » écrit
l'entrée avec ses captures, publie le changelog public, retire la ligne ; alors
seulement on propage. Les fusions (`MERGE_HEAD`) ne sont pas contrôlées : leurs
commits l'ont été un par un, et la CI relit chaque commit séparément.

### Anti-patterns à BLOQUER

1. ❌ Entrée « refonte » ou « redesign » sans captures
2. ❌ « Avant » reconstitué ou imaginé : il se capture (tenant ou SHA de base exécuté en CI), sinon ne pas inventer de comparatif
3. ❌ Deux captures de cadrages différents (on ne compare rien)
4. ❌ PNG de 2 Mo ; image écrasée sous le même nom
5. ❌ Donnée personnelle lisible d'une école sur le site public

## Règles absolues

1. **Sections cohérentes** entre les 3 fichiers : Ajouts/Améliorations/Suppressions/Corrections/Sécurité (FR) / Added/Improved/Removed/Fixed/Security (EN)
2. **Updater au commit, pas à la PR-merge** pour le `CHANGELOG.md` interne — sinon on oublie
3. **Updater klassci-landing à la fin d'un chantier** (groupement OK), pas à chaque commit interne
4. **Pas de Co-Authored-By** dans les changelogs (comme dans les commits)
5. **Si le commit ne touche que docs/tests/refactor interne → pas d'entrée**
6. **Les 2 langues** (FR + EN) doivent rester miroir — toujours updater les deux ensemble
7. **klassci-landing déploie sur master direct** (pattern repo, pas de PR pour ce projet)
8. **Vérifier via grep** avant de pousser : `grep "^## " content/docs/changelog.mdx` doit retourner les mois antéchronologiques sans trou ni doublon

## Exemples corrects

### Entrée interne (`CHANGELOG.md`)

```md
### Ajouts
- Refonte premium pages enseignant create/edit (PR #287, #290, #291) — wizard 4 étapes → formulaire single-page namespace ec-* / ee-*
- Throttle 60/min sur routes enseignants + 5/min sur reset-password (PR #294)

### Suppressions
- Tables `esbtp_enseignant_profiles`, `esbtp_enseignant_disponibilites`, `esbtp_enseignant_affectations` (PR #291)

### Corrections
- `RelationNotFoundException [enseignantProfile]` sur `/esbtp/planning-general` et plusieurs endpoints — alias User->teacher / User->enseignant ajoutés (PR #300)
```

### Entrée publique FR (`klassci-landing/content/docs/changelog.mdx`)

```mdx
### Ajouts

- **Refonte premium des pages enseignant (création + modification)** — formulaire en une seule page avec hero gradient KLASSCI, trois champs requis pour démarrer (nom, téléphone, spécialisation), section « Régime d'engagement » avec radio cards (Vacataire / Permanent / Consultant) et champs conditionnels selon le régime, panneau « Profil détaillé » pliable pour diplômes et grade.

### Sécurité

- **Throttle sur les routes enseignants** — 60 requêtes par minute sur le groupe enseignants et 5 requêtes par minute sur la réinitialisation de mot de passe.
```

### Entrée publique EN (`klassci-landing/content/docs/changelog.en.mdx`)

Mirror of FR, same length and structure.

## Voir aussi

- Rule sœur : [`memory-updates.md`](memory-updates.md) — discipline de la mémoire long-terme
- Repo public : `C:\Users\yabla\Downloads\dev\klassci-landing` (master, push direct)
- Site live : `https://klassci.com/docs/changelog`
