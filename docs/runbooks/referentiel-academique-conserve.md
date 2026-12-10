# Référentiel académique conservé — première étape (#2003)

Capture explicite par classe, année et semestre, dans l'année courante (dates effectives), avec maquette complète et non vide. Aucune capture automatique, aucun backfill ni changement des décisions officielles. La date indique quand la composition a été observée, pas une date de validité rétroactive. L'opérateur doit vérifier la maquette et suspendre les modifications concurrentes de configuration pendant la capture. Réservé à l'opérateur de l'instance, aucune API publique.

```bash
php artisan academique:conserver-referentiel --classe=ID --annee=ID --periode=S1 --motif="Validation de la composition par la scolarité" --confirmer
```

Une capture identique est idempotente ; un contenu différent est refusé sans révision explicite. Contrainte unique, verrou année/classe. Le contenu conserve les identifiants, noms, codes et libellés UE de la projection canonique, quelques paramètres LMD et BTS observés et la règle de passage configurée (null si absente). Pas de note ni d'identité étudiant. Aucun cache.

Limites : validation externe déclarée, pas encore de circuit Maker-Checker applicatif ni de rattachement des documents à une version ; recalcul historique des décisions officielles non livré. La composition conservée ne certifie pas les moyennes calculées avec les règles courantes. FK restrictives sur effacement physique de classe/année. Migration issue du run Artisan 48336071117, job 148417845188. Recette BTS/LMD et validation CI avant diffusion.

La couverture individuelle/groupée relit la référence après les contrôles de périmètre existants, une lecture indexée par classe/année/semestre et lot. Sans capture, la maquette actuelle reste affichée comme historique non figé. Pilotage courant, règles de blocage et calculs des moyennes restent inchangés. Tests ajoutés dans Laravel CI et la matrice SQL existante.

### Paramètres LMD et calcul de diagnostic

Les captures LMD conservent les crédits UE/ECUE et coefficients ECUE observés via les pivots du bulletin (y compris le repli de fiche). La pondération CC/examen et le choix remplacement/meilleure note au rattrapage sont transmis au calculateur canonique du diagnostic non publié, sans nouvelle lecture SQL par ECUE. Un bulletin publié demeure souverain ; une ancienne capture partielle dépourvue du choix de rattrapage ne mélange pas deux profils : le calcul reste courant et indiqué comme tel. Les notes, coefficients d'évaluation, barèmes, compensations et décisions de jury ne sont pas figés par ce calcul de diagnostic. Les crédits et coefficients conservés servent à la traçabilité à ce stade, pas à recalculer un bulletin officiel.

### Sources BTS

Deux lectures par lot de 100 matières capturent les coefficients de la classe physique : surcharge locale (même décodeur que BulletinService), filière/niveau pour le semestre, éventuel autre semestre. Le repli est étiqueté, l'absence reste null, et les sources en double bloquent la capture. Les coefficients individuels liés au changement de classe de tronc commun ne sont pas inventés : ils relèvent de la référence de la classe réellement suivie. Ce relevé n'autorise pas encore un recalcul officiel historique.

### Révision explicite (année courante seulement)

```bash
php artisan academique:conserver-referentiel --classe=ID --annee=ID --periode=S1 --motif="Correction validée" --precedente=ID_REFERENCE --validation="Référence du PV de validation" --confirmer
```

La dernière version doit correspondre à l'identifiant attendu. Sous verrou année/classe, une nouvelle ligne est ajoutée, avec numéro, référence précédente et justificatif déclaré. Le texte de validation n'est pas une preuve authentifiée ni une approbation Maker-Checker : l'opérateur doit détenir l'autorisation réelle et le justificatif externe. Aucun écrasement. Une relance avec référence obsolète échoue ; une capture identique de la dernière version n'ajoute pas de ligne. Le diagnostic utilise la dernière composition observée, non une date d'effet rétroactive ; le service interne sait relire une référence exacte après contrôle classe/année/semestre. Aucun document officiel ne change de référence implicitement. L'index composite couvre la recherche ordonnée de dernière version. Le scaffold initial est complété dans cette PR non fusionnée, jamais modifier ainsi une migration déjà appliquée à une instance persistante : si un déploiement anticipé existe, arrêter et préparer une migration additive Artisan avant toute suite.

### Politique d'acquisition UE LMD historique

`LmdUeAcquisitionPolicy` centralise le calcul pur AQ/APC/NAQ pour la génération officielle et la projection courante. Le profil lit seuil, compensation inter-UE et plancher une fois par application, aucune requête par UE ajoutée ; la projection remet aussi à zéro les crédits d'un APC devenu NAQ. La lecture explicite `AcademicReferenceVersions::politiqueAcquisitionLmd(classe, année, semestre, referenceId)` utilise les trois paramètres conservés en une lecture indexée, sans repli vers les réglages actuels ; référence absente/hors périmètre ou paramètres invalides = refus. Le test compare une UE à 8/20 sous deux configurations successives. Null reste distinct de zéro. L'empreinte V1 est celle du JSON émis à la capture, pas une signature vérifiable des octets relus (MySQL reformate les objets JSON) ; aucun prétendu contrôle cryptographique de l'intégrité à la lecture. Cette API interne n'associe pas encore automatiquement un bulletin, un jury ou une décision de réinscription à une référence. Les notes, crédits, barèmes, décisions BTS, éliminatoire de jury, mentions et Maker-Checker restent à raccorder ; aucune modification de document publié.
