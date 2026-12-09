# Référentiel académique conservé — première étape (#2003)

Capture explicite par classe, année et semestre, dans l'année courante (dates effectives), avec maquette complète et non vide. Aucune capture automatique, aucun backfill ni changement des décisions officielles. La date indique quand la composition a été observée, pas une date de validité rétroactive. L'opérateur doit vérifier la maquette et suspendre les modifications concurrentes de configuration pendant la capture. Réservé à l'opérateur de l'instance, aucune API publique.

```bash
php artisan academique:conserver-referentiel --classe=ID --annee=ID --periode=S1 --motif="Validation de la composition par la scolarité" --confirmer
```

Une capture identique est idempotente ; un contenu différent est refusé, sans remplacement de la première référence. Contrainte unique, verrou année/classe. Le contenu conserve les identifiants, noms, codes et libellés UE de la projection canonique, quelques paramètres LMD et BTS observés et la règle de passage configurée (null si absente). Pas de note ni d'identité étudiant. Aucun cache.

Limites : première capture seulement, processus de révision approuvée, coefficients/crédits détaillés, provenance des replis et recalcul historique des règles restent à réaliser. La composition conservée ne certifie pas les moyennes calculées avec les règles courantes. FK restrictives sur effacement physique de classe/année. Migration issue du run Artisan 48336071117, job 148417845188. Recette BTS/LMD et validation CI avant diffusion.

La couverture individuelle/groupée relit la référence après les contrôles de périmètre existants, une lecture indexée par classe/année/semestre et lot. Sans capture, la maquette actuelle reste affichée comme historique non figé. Pilotage courant, règles de blocage et calculs des moyennes restent inchangés. Tests ajoutés dans Laravel CI et la matrice SQL existante.
