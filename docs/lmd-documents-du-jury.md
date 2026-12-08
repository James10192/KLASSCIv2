# Documents du jury LMD

## Quel document, à quel moment

| Document | Quand | Où | Officiel |
|---|---|---|---|
| Tableau de la classe (Excel, PDF) | avant ou sans jury, dès que les bulletins sont calculés | « Préparer un jury » : Jurys, Bulletins LMD, Résultats d'une classe | non |
| Fiche par étudiant (Excel, PDF) | idem | même fenêtre, ou page Résultats de l'étudiant | non |
| PV détaillé du semestre (Excel, PDF) | jury créé avec un semestre | page du jury | non, il reflète les décisions en cours |
| PV annuel (Excel, PDF) | jury créé | page du jury | non |
| PV officiel numéroté | notes verrouillées, quorum, décisions et signatures complètes | page du jury, « Générer PV » | oui |

Droits : `lmd.bulletins.view` et `lmd.bulletins.export.bulk` pour la préparation ; `lmd.pv.export` et
l'appartenance au jury pour ses PV ; `lmd.jury.publish` pour le PV officiel.

## Conformité au classeur de l'USAT

Référence : classeur de douze feuilles (six filières, deux semestres) transmis en septembre 2026. Il
contient des données d'étudiants : il ne va ni dans le dépôt, ni dans une PR.

| Exigence | État avant | Correction |
|---|---|---|
| Une feuille par filière et semestre | une feuille par jury | une feuille par classe et semestre, sans jury |
| En-tête établissement, année, département, parcours, niveau | présent | même cadre ; logo et couleur viennent des paramètres de l'école |
| N°, IP, nom, prénoms, naissance, sexe, nationalité | présent | inchangé |
| Bloc par UE : notes d'ECUE, moyenne, année d'obtention, session | présent | note retenue après rattrapage, détail en commentaire |
| Moy_Sem, Crédit, Décision, Année, Session | crédit en texte | crédit numérique ; décision proposée, ou celle du jury publié |
| Crédits des UE (CECT) et statistiques | présent | un zéro ne sort plus vide |
| Utilisable avant le jury | non | oui |
| Détail par étudiant | PDF, jury obligatoire | PDF et Excel, sans jury |

Écarts volontaires : les formules du classeur ne sont pas reprises. Elles varient d'une feuille à l'autre
(moyenne simple ou pondérée, admission à 24 ou 30 crédits). KLASSCI applique les règles réglées par l'école.
Une absence compte zéro dans la moyenne ; la fiche écrit « absent » en face de l'évaluation.

## Règles à ne pas casser

- Un document de préparation ne fait que lire : `PreparationJuryTest` compare les tables avant et après.
- Une seule source : `PvSemestreDetailleAssembler` pour les tableaux, `ReleveDetailleAssembler` pour les fiches.
- Le PV détaillé garde la note de session normale, comme le bulletin ; la préparation montre la note retenue.
- Tout export de notes implémente `WithStrictNullComparison` et `TexteSansFormule`.
- Plafonds : 60 fiches, 150 lignes en PDF, 1 500 en Excel (hébergement mutualisé).

## Mise en service et retour arrière

Aucune migration ni nouveau droit. `klassci pull <école>`, `klassci cache:clear <école>`, puis un tableau
Excel et un PDF sur une classe. Revenir au commit précédent suffit.
