# API CLI — Recalcul des moyennes par matière

Rafraîchir `esbtp_resultats` depuis les notes réellement en base, sur un
périmètre explicite.

| | |
|---|---|
| Base | `/api/cli` |
| Authentification | Bearer Sanctum |
| Ability | `cli:admin` |
| Contrôleur | `App\Http\Controllers\API\CLI\CLINotesRecomputeController` |
| Sélection des couples | `App\Domain\Notes\PerimetreDeRecalcul` — partagée avec `notes:recompute` |
| Calcul | `App\Jobs\RecomputeStudentResultatJob` — le même que l'observateur |

## Pourquoi ce point d'entrée existe

### L'agrégat périmé l'emporte sur les notes

`esbtp_resultats` n'est pas un cache d'affichage : c'est la valeur qui **gagne**.
`BtsCurrentResultSnapshotService` et `MoyennesDeLAperçu` donnent la préséance à
la ligne enregistrée — quand elle existe, elle écrase la moyenne calculée depuis
les notes. Une ligne qui ne suit plus ses notes ne provoque donc ni erreur ni
page cassée : elle affiche, et persiste, un chiffre faux.

Mesuré le 20 septembre 2026 sur `esbtp-abidjan`, après qu'une évaluation eut été
déplacée vers sa bonne matière : élève 149, matière 14, semestre 2 — l'agrégat
disait **15**, les cinq notes (10, 20, 10, 18, 20) disent **15,6**. Le 18 était
en base, au bon endroit, et avalé.

### La cause : un `update()` de query builder n'émet aucun événement

Les endroits qui déplacent une évaluation propagent les colonnes dénormalisées
de `esbtp_notes` ainsi :

```php
ESBTPNote::where('evaluation_id', $id)->update(['matiere_id' => $cible->id]);
```

Un `update()` de **query builder** ne passe pas par Eloquent. `ESBTPNoteObserver`
ne tourne pas, `RecomputeStudentResultatJob` n'est jamais dispatché, et les deux
coordonnées — celle qu'on quitte comme celle qu'on rejoint — restent figées.

**Sept sont trouvés à ce jour.** C'est un relevé, pas un inventaire garanti :
tout nouveau chemin qui écrit `esbtp_notes` par un `update()` de query builder
doit appeler `RecalculApresDeplacement` lui-même.

| chemin | ce qu'il déplace | recalcul |
|---|---|---|
| `ESBTPEvaluationController::update()` (écran) | classe, matière, période | à l'unité |
| `POST /api/cli/evaluations/{id}/matiere` | matière | à l'unité |
| `POST /api/cli/evaluations/deplacer-periode` | période, jusqu'à 200 évaluations | en lot, plafonné |
| `POST /api/cli/diagnostics/evaluations-periode/repair` | période, en masse | en lot, plafonné |
| modification d'une séance de devoir (emploi du temps) | matière du devoir lié, si elle a changé | à l'unité |
| `esbtp:check-evaluations-annees` | année, depuis nulle — arrivée seule | en lot, sous un mémo, sans plafond (console) |
| `MergeDuplicateEcue` (LMD, sous `force`) | matière, en masse | **aucun, à dessein** — reporte les lignes de bulletin LMD |

Trois écritures ne déplacent rien mais font **entrer ou sortir** des notes d'une
moyenne, et recalculent elles aussi, par le même garde : **annuler** une
évaluation (bouton « Annuler » de la liste, ou la route de statut) retire ses
notes de la moyenne, la **réactiver** les y remet. Une moyenne qui ne reposait
que sur l'évaluation annulée est laissée et nommée, jamais remise à zéro — dans
le champ `warning` de la réponse JSON, affiché dans la liste jusqu'à ce qu'on le
ferme, avec `warning_links` : les liens `{libelle, url}` vers le pré-contrôle
des bulletins de la classe (plus aucune note) ou vers « Modifier les moyennes »
de l'élève (des absences seulement), rendus à qui peut ouvrir ces écrans. Tout
changement de statut passe par `App\Domain\Notes\ChangementDeStatut`.

Le changement de **barème** ou de **coefficient** d'une évaluation notée
recalcule aussi, depuis septembre 2026 (écran d'édition et édition rapide).

La **suppression** d'une évaluation notée recalcule aussi, depuis septembre 2026
(`App\Domain\Notes\SuppressionDEvaluation`) : la suppression est douce, les
notes restent en base, mais le recalcul ne lit plus que celles d'une évaluation
vivante. La liste des évaluations affiche l'avertissement et ses liens
(`warning`, `warning_links` de sa réponse JSON) ; la suppression d'une séance de
devoir, qui passe par un formulaire, le rend en message sur l'emploi du temps.
Une évaluation déjà annulée ne comptait plus : la supprimer ne recalcule rien.
Une seule règle de suppression pour tous les écrans
(`ESBTPEvaluation::isDeletable()`) : brouillon, planifiée ou annulée.
Un devoir en cours ou terminé s'annule d'abord ; sa séance ne l'emporte plus
autrement, et le refus nomme le devoir. L'édition en masse de l'emploi du temps affiche l'avertissement.

La séance de devoir ne reporte sur le devoir qu'**une coordonnée : sa matière,
si elle a changé**. La période du devoir n'est pas réalignée quand le jour de la
séance change — la date ne bouge qu'à l'intérieur de la semaine de l'emploi du
temps (`ESBTPEmploiTemps::dateDuJour()`), et réaligner défaisait une période
corrigée à la main. Retoucher la salle, le titre ou le jour ne touche donc aucune
moyenne. Changer la matière d'une séance dont le devoir a des notes exige
`evaluations.edit_locked`, comme sur l'écran de l'évaluation.

À la création, la période du devoir est celle du semestre de l'emploi du temps
(`AlignementDuDevoir::creerLeDevoir()`) ; le mois ne sert que pour un emploi du
temps « Année complète », qui n'en porte pas, et le message de création le dit.

La séance et son devoir
s'enregistrent **ensemble** : un échec d'écriture refuse toute la modification.
Le recalcul part après, hors transaction : un recalcul en échec ne défait rien
(comme ailleurs), il est compté et affiché dans le bandeau.

`esbtp:check-evaluations-annees` tire l'année des inscriptions des élèves notés
dans la classe de l'évaluation (celle qu'ils partagent tous), sinon de sa date,
sinon de `--annee=ID`. Elle ne lit plus `esbtp_classes.annee_universitaire_id`
et **ne pose plus l'année courante par défaut** : une évaluation qu'elle ne sait
pas dater reste sans année, et elle la nomme.

⚠️ **Ce tableau compte les endroits qui changent les coordonnées d'une
ÉVALUATION, et il liste ceux trouvés à ce jour — pas ceux qui existent.** La
nuance n'est pas rhétorique : deux commandes écrivent les mêmes colonnes
dénormalisées sans déplacer d'évaluation, et sans recalcul —
`evaluations:sync-notes` (qui réaligne `classe_id`, `matiere_id` et `semestre`
d'un seul `update()`) et `esbtp:sync-notes-periodes`. Elles ne sont pas branchées
à dessein : `sync-notes` tourne sans bornes sur l'école entière, et y ajouter un
recalcul synchrone par note est exactement ce que le plafond cherche à éviter.

`MergeDuplicateEcue` (`app/Domain/LMD/Actions/MergeDuplicateEcue.php`) est atteignable
par `POST /esbtp/lmd/reconciliation/merge` avec `type=ecue&force=true`. Il
reparente `esbtp_evaluations.matiere_id` **et** `esbtp_notes.matiere_id` vers
l'ECUE canonique, puis met l'absorbée de côté — sans rien recalculer.

**Il ne recalcule pas `esbtp_resultats`, à dessein.** La moyenne d'une ECUE se
relit sur ses notes (`LMDBulletinService`, par `esbtp_notes.matiere_id`, que la
fusion déplace), et aucun écran LMD ne lit `esbtp_resultats`. Le seul lecteur
trouvé est le repli sans bulletin du certificat de scolarité, qui additionne
toutes les lignes cohérentes d'un élève.

Ce qu'il fait à la place (septembre 2026) : sous `force`, il **reporte** sur la
canonique les lignes d'`esbtp_resultats` de l'absorbée, sans les recalculer.
Laissées sur l'absorbée, elles compteraient les notes deux fois au certificat
dès le premier recalcul de la canonique (une note saisie par un enseignant
suffit). Une ligne en collision avec celle de la canonique sur la même
coordonnée (période comparée sous ses deux écritures, « 1 » et « semestre1 »)
reste en place, nommée dans `moyennes_enregistrees.conflits`. L'écran de
réconciliation la règle sur demande (`POST
/esbtp/lmd/reconciliation/moyennes-en-collision/retirer`,
`RetirerMoyennesEnCollision`) : mise de côté tracée de la ligne de l'absorbée,
puis recalcul de celle de la canonique depuis ses notes. Seules les lignes que
la fusion a elle-même rendues en collision sont acceptées — leur liste est
gardée en session par le serveur, deux heures, et vidée à mesure qu'elles sont
réglées ; toute autre ligne est refusée (`hors_de_la_fusion`). Un recalcul en
échec est rendu dans `echecs` et signalé à l'écran. L'écran « Modifier
les moyennes » refuse les classes LMD : il ne sert pas ici. Il
reporte aussi les lignes de bulletin LMD (`esbtp_lmd_resultats_ecues`), dont la note de
rattrapage ne se reconstruit depuis aucune note et serait sinon perdue à la
régénération ; il laisse en place, et nomme dans `conflits`, une ligne en
collision avec celle de la canonique sur le même bulletin ; et il rend la liste
des bulletins LMD à régénérer, que l'écran de réconciliation affiche avec un
lien vers chacun. Voir l'en-tête de `MergeDuplicateEcue`.

`periode` est une coordonnée de la clé d'`esbtp_resultats` au même titre que
`matiere_id` : un changement de semestre laisse exactement le même agrégat
périmé.

### Une borne, servie du plus léger au plus lourd

`App\Domain\Notes\RecalculApresDeplacement` recalcule au plus **400 notes par
requête**, tous périmètres confondus, et sert les périmètres (classe, année) **du
plus léger au plus lourd**.

La borne valait 1200 ; elle a été abaissée sur **mesure**. Un recalcul coûte
~17 ms et 22 requêtes par élève en local, linéairement (40 élèves : 0,67 s). Une
note déplacée en déclenche un ou deux : à 1200, un appel prenait 20 à 40 s **en
local** — au-delà des 30 s où le binaire `klassci` abandonne, donc précisément le
cas où `perimetres_reportes` n'arrive jamais. À 400 : 7 à 14 s.

Remesuré après l'ajout du garde contre le 0/20 : **11 requêtes et ~8-9 ms par
couple recalculé** (10 puis 50 couples). Un élève déplacé compte jusqu'à deux
couples — d'où les 22 requêtes par élève — et le garde n'a pas déplacé la borne.

Elle est globale parce que le nombre de classes d'un lot n'est borné nulle part
(`deplacer` accepte 200 évaluations réparties sur autant de classes,
`evaluations-periode/repair` n'a aucun `LIMIT`). Et le recalcul est hors
transaction à dessein : les évaluations sont **déjà enregistrées**. Si la requête
meurt sur le délai d'attente, `perimetres_reportes` — tout l'objet du mécanisme —
**n'arrive jamais**, puisque la réponse n'arrive pas.

Le tri, lui, empêche une classe lourde placée en tête d'épuiser le budget et de
faire reporter toutes les classes légères derrière elle. Un plafond **par classe**
avait d'abord été posé pour cela ; égal à la borne globale, il ne servait plus à
rien — le retirer ne faisait tomber aucun test — et il a été retiré.

Tout périmètre non traité part dans `perimetres_reportes` avec sa `raison`
(`perimetre_trop_lourd` s'il dépasse à lui seul la borne,
`budget_de_la_requete_epuise` sinon) et les paramètres exacts à rejouer :
`classe_id`, `annee_universitaire_id`, les `periodes` sous leur forme canonique
`semestreN`, et les `matiere_ids` pour découper si le rattrapage bute à son tour
sur son propre plafond de couples.

Le rattrapage retrouve bien le côté **quitté**, où il ne reste aucune
évaluation : le périmètre d'un recalcul réunit les couples que portent des notes
**et** ceux que porte une moyenne déjà enregistrée (hors lignes annuelles). Sans
la seconde source, la moyenne périmée restait en place et l'appel répondait
« rien à recalculer ». Elle est désormais rendue dans `laissees`, jamais remise
à zéro.

### Ce qu'aucun recalcul de rattrapage ne fait : écrire 0/20 à partir de rien

`NoteCalculationService` écarte les absences, les barèmes nuls et les
coefficients nuls. Sur une coordonnée où il ne reste rien de tout cela — aucune
note, ou seulement des absences —, le calcul rendrait **0/20** et l'écrirait
par-dessus la moyenne enregistrée : une matière que l'élève n'a plus après un
déplacement, ou une valeur saisie à la main lors d'un rattrapage.

La ligne est donc **laissée et signalée, jamais touchée** — son sort est une
décision d'école (`.claude/rules/rien-en-dur.md`, « le cas particulier du zéro »).
Et s'il n'y a **pas** de ligne, rien n'est **créé** : le job aurait sinon écrit une
ligne à 0/20 depuis de simples absences, que la préséance de la ligne enregistrée
aurait ensuite imposée à l'écran et au bulletin.

Le garde vit en **un seul endroit**, `PerimetreDeRecalcul::diagnostic()`. Tous
les chemins de rattrapage le lisent :

| chemin | comment |
|---|---|
| recalcul après déplacement (écran et CLI) | `recalculerUnCouple()` |
| `POST /api/cli/notes/recompute` | `recalculerUnCouple()` ; `dry_run` rend l'`issue` de chaque couple |
| `notes:recompute` | `recalculerUnCouple()` |
| `notes:recompute --queue` | le diagnostic **au moment de la mise en file** : un couple sans rien à moyenner n'est pas posé |

Il n'a d'abord existé que dans le recalcul après déplacement — et le rattrapage
qu'il conseillait réécrivait le 0/20 qu'il venait de refuser. `--queue`, ensuite,
l'a ignoré une passe de plus.

Chaque ligne laissée porte `reste` :

| `reste` | ce qu'il reste sur la coordonnée | qui peut la retirer |
|---|---|---|
| `aucune_note` | rien | le pré-contrôle de la génération des bulletins la liste, avec suppression douce et tracée |
| `notes_non_comptees` | des absences (ou des notes à barème ou coefficient nul) | ce pré-contrôle ne la voit pas : « Modifier les moyennes » de l'élève (l'écran est par élève) |

⚠️ **Le garde ne vaut pas pour l'observateur de note, et c'est délibéré** : quand
un enseignant marque une note absente, c'est son geste qui fixe la moyenne. Un
rattrapage, lui, n'a touché à aucune note — il n'invente pas de zéro.

Une exception, dans le job lui-même (septembre 2026) : quand la **dernière** note
est supprimée, il ne reste rien, et le job n'écrit rien — ni 0/20, ni ligne
nouvelle. La ligne, désormais sans aucune note (`reste = aucune_note`), est
listée par le pré-contrôle de la génération des bulletins.

## `POST /api/cli/notes/recompute`

| Champ | Requis | Détail |
|---|---|---|
| `classe_id` | oui | |
| `periode` | oui | `semestre1` \| `semestre2` |
| `annee_universitaire_id` | oui | |
| `matiere_id` | non | restreint davantage |
| `etudiant_id` | non | restreint davantage |
| `dry_run` | non | défaut `false` |

**Le périmètre est obligatoire, et c'est le point.** Un recalcul **écrase**
`esbtp_resultats.moyenne` : lâché sans bornes sur une instance Élite, il
réécrirait d'un coup toutes les moyennes saisies à la main par l'école. La
commande artisan `notes:recompute` obéit à la même règle : elle exige `--classe`
et `--annee`, ou `--toute-l-ecole` suivi d'une confirmation qui annonce le
nombre de moyennes touchées (hors terminal interactif, la confirmation vaut
non). D'où le refus de tourner à l'aveugle, et le plafond de **500 couples
(étudiant, matière)** par appel — une classe de 40 élèves sur 12 matières tient
dessous ; au-delà, le périmètre se découpe par matière.

Ce plafond valait 600, sans raison derrière le chiffre. Ce qui se compte, lui, se
lit dans le code : chaque couple coûte une lecture, l'exécution du job sur place
(ses requêtes, plus un `touch()` de bulletin) puis une seconde lecture — soit, à
600, de l'ordre de 1200 lectures et 600 exécutions de job dans une seule requête
HTTP. Mesuré depuis : ~8-9 ms et 11 requêtes par couple en local, soit ~5 s à 500 — sous les
30 s du binaire `klassci`. Ce qui reste **non mesuré** est le facteur de
l'hébergement mutualisé : le chronométrage sur une instance Élite reste à
faire. 500 et non 200, parce que le geste légitime de cet endpoint est le
recalcul d'une classe entière — 40 élèves sur 12 matières, 480 couples — et qu'un
plafond sous ce chiffre refuserait le cas normal.

⚠️ **`periode` désigne un semestre, pas une écriture.** `esbtp_evaluations.periode`
porte historiquement `'1'` et `'2'` autant que `'semestre1'` et `'semestre2'` ; le
périmètre accepte `semestre1` / `semestre2` et retient **les deux écritures**
(`ESBTPEvaluation::aliasDePeriode()`). Le job, lui, relisait les notes sur la
seule forme canonique : pour une évaluation encodée `'1'`, il n'en trouvait
aucune et **écrivait un 0/20 par-dessus une moyenne réelle**. Mesuré : 14,00
devenu 0,00. La conversion vit désormais en un seul endroit, sur le modèle
(`periodeCanonique()` pour écrire, `aliasDePeriode()` pour lire).

⚠️ `annuel` n'est **pas** accepté, et c'est délibéré : une évaluation ne porte
jamais cette période, donc le périmètre serait toujours vide et l'appel rendrait
un succès rassurant sans avoir rien recalculé. Les lignes annuelles
d'`esbtp_resultats` existent pourtant, écrites par la branche `annuel` de
`BulletinService::calculateStudentAverageForPeriode()` — les rafraîchir demande
un autre chemin, qui n'est pas celui-ci.

```bash
curl -s -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"classe_id":30,"matiere_id":14,"periode":"semestre2","annee_universitaire_id":4,"dry_run":true}' \
  "$BASE/api/cli/notes/recompute"
```

`dry_run` liste les couples visés avec leur moyenne enregistrée et l'`issue` que
le garde leur réservera (`recalcule`, `laissee`, `rien_a_ecrire`, `echec`), comptées dans
`issues` et dans le message. Il ne **prédit** pas la valeur d'après : la prédire demanderait de réécrire la sélection des notes
à côté de celle du job, et deux formules qui divergent sont exactement le défaut
que cette famille de bugs illustre.

L'exécution réelle rend `moyenne_avant` et `moyenne_apres` pour chaque couple —
elle se vérifie donc d'elle-même :

```jsonc
{
  "success": true,
  "message": "5 couple(s) recalcule(s), 1 moyenne(s) modifiee(s), 0 laissee(s) sans rien a moyenner, 0 sans rien a ecrire, 0 echec(s).",
  "data": {
    "perimetre": { "classe_id": 30, "matiere_id": 14, "periode": "semestre2",
                   "annee_universitaire_id": 4 },
    "couples": [
      { "etudiant_id": 149, "matiere_id": 14, "periode": "semestre2",
        "moyenne_avant": 15, "moyenne_apres": 15.6, "change": true, "laissee": false,
        "issue": "recalcule" }
    ],
    "total": 5, "recalcules": 5, "modifies": 1, "rien_a_ecrire": 0, "echecs": 0,
    "laissees": []
  }
}
```

### Le job tourne sur place, pas sur la file

Appel direct du même `handle()` avec ses dépendances, jamais `dispatch` pour le chemin synchrone : le retour de `dispatchSync` d'un job ShouldQueue ne transmet pas le refus métier. Rien ne prouve qu'un worker tourne sur les
instances mutualisées — `config/queue.php` vaut `database` par défaut et
`app/Console/Kernel.php` ne planifie aucun `queue:work`. Dispatcher aurait donné
un correctif qui a l'air posé et ne s'exécute jamais. D'où le plafond, qui
protège le temps de réponse plutôt que la file.

⚠️ **Ce que ce choix laisse ouvert, et qui dépasse ce correctif** :
`ESBTPNoteObserver` dispatche, lui, de façon **asynchrone**, à chaque saisie de
note. Si aucun worker ne tourne sur les huit instances, alors aucune saisie n'a
jamais rafraîchi `esbtp_resultats`. Le contrôle qui tranche, sur une instance :

```sql
SELECT COUNT(*), MAX(recomputed_at) FROM esbtp_resultats_recompute_log WHERE source = 'observer';
SELECT COUNT(*) FROM jobs;
```

Un compte nul ou figé veut dire que le mécanisme n'a jamais tourné — ce qui
serait un défaut d'un ordre de grandeur au-dessus de celui corrigé ici.

### La trace d'audit

Chaque recalcul écrit une ligne dans `esbtp_resultats_recompute_log`
(moyenne avant, après, source, déclencheur). C'est ce qui rend l'écrasement
réversible à la lecture.

La colonne `source` accepte `deplacement` et `cli` : c'était un
`enum('observer','command','manual')`, qui faisait **lever** ces deux valeurs sous
`STRICT_TRANS_TABLES`, et `writeAuditLog()` avalait l'exception dans un `catch`
muet — aucune ligne écrite, aucune erreur visible. Elle est passée en
`string(30)` (migration `elargir_source_du_journal_de_recalcul`), sur le
précédent de `cash_counts.mode_paiement`, et le rattrapage nomme désormais ce
qu'il rattrape.

## Ce qui ne régénère PAS les bulletins

Une moyenne recalculée ne régénère pas les bulletins déjà produits.
`esbtp_bulletins.moyenne_generale` est un instantané figé (piège #6 de
`.claude/rules/klassci-debugging-discipline.md`) ; le job se contente de
« toucher » le bulletin pour le marquer à régénérer. La régénération reste un
geste explicite, **à faire après** le recalcul, sinon c'est la valeur périmée
qu'on fige.

## Historique

- **Décembre 2026 (bis)** — un alias de résultat actif isolé est sélectionné même sans note dans le semestre demandé ; les alias annuels sont exclus de la sélection des moyennes. La fusion ECUE détecte aussi ces variantes, et un retrait de moyenne en collision est annulé si le recalcul échoue. Le périmètre des évaluations et le contrat API demeurent inchangés.

- **Décembre 2026** — un alias actif non canonique ou un doublon donne `echec` au diagnostic de recalcul (moyenne non arbitrée, `null`), et les refus sous verrou remontent au bilan réel. Le code de sortie de `notes:recompute` est 1 en présence d'un refus, y compris `--queue` sans mise en file pour le couple refusé. Le `--dry-run` Artisan reste une liste de périmètre, pas un diagnostic par couple ; l'API dry_run expose les issues et mutualise la lecture de la moyenne. Aucune réécriture d'alias.

- **Septembre 2026 (quater)** — la suppression d'une évaluation notée recalcule
  (liste des évaluations, suppression d'une séance de devoir) ; source
  `suppression` au journal de recalcul. **Ajout non cassant** : `warning` et
  `warning_links` dans la réponse JSON de la suppression.
  **Changement de comportement** : supprimer une séance dont le devoir est en
  cours ou terminé est désormais refusé (422 en JSON, message d'erreur sinon —
  qui nomme le devoir) là où la séance et son devoir partaient avant ; on annule
  le devoir d'abord. Changer la matière d'une séance de devoir noté exige
  `evaluations.edit_locked` (422 sinon). Le devoir créé avec une séance prend le
  semestre de l'emploi du temps, plus le mois.
  `esbtp:check-evaluations-annees` sort en échec quand un recalcul échoue.
- **Septembre 2026 (ter)** — la modification d'une séance de devoir,
  `esbtp:check-evaluations-annees`, et l'annulation / la réactivation d'une
  évaluation recalculent à leur tour. **Changement de comportement** de la
  commande : plus d'année courante posée par défaut, ni d'année lue sur la
  classe. **Ajout non cassant** : la réponse JSON des actions Annuler /
  Réactiver et de la route de statut porte `warning` et `warning_links`.
- **Septembre 2026 (bis)** — le cinquième chemin, `MergeDuplicateEcue`, est
  tranché : pas de recalcul, à dessein ; report des moyennes enregistrées (sous
  `force`) et des lignes de bulletin LMD, liste des bulletins à régénérer.
  L'observateur n'écrit plus 0/20 quand la dernière note est supprimée. Aucun
  changement de forme pour les endpoints décrits ici.
- **Septembre 2026** — création. Déclenchée par un agrégat laissé périmé après un
  déplacement d'évaluation fait par `POST /api/cli/evaluations/{id}/matiere`, qui
  déplaçait bien les notes mais ne rafraîchissait rien. Une moyenne sans rien à
  moyenner est laissée (`laissees`), jamais remise à zéro ; un lot trop lourd
  est reporté avec `perimetres_reportes[].raison`. La réponse compte par issue
  (`recalcules`, `laissees`, `rien_a_ecrire`, `echecs`), jamais par ligne.

## Voir aussi

- `docs/api/CLI_COHERENCE_SYSTEME.md` — le déplacement d'une évaluation
- `app/Domain/Notes/RecalculApresDeplacement.php` — le recalcul des deux côtés
- `app/Domain/Notes/PerimetreDeRecalcul.php` — la sélection partagée
- `.claude/rules/klassci-debugging-discipline.md` — pièges #6, #7 et #13
