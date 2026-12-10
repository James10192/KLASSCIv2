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

### Simulation BTS explicite de fin d'année

Les nouvelles captures BTS contiennent les poids annuels effectifs (service canonique), source du conseil, mode, seuil, textes et traitement du S1 de tronc commun. Une ancienne capture dépourvue de ces paramètres est refusée pour cette simulation ; aucune complétion avec les réglages d'aujourd'hui. Une référence S2 exacte, classe/année/système, est obligatoire. La commande ne lit ni notes ni dossiers nominatifs et n'écrit rien : l'opérateur fournit les moyennes semestrielles vérifiées, le statut orienté et le nombre de matières échouées calculé sous le seuil conservé. Le nombre d'échecs est facultatif ; sans règle de passage configurée capturée, ou sans ce nombre, aucune proposition de réinscription n'est produite. Une moyenne absente n'est jamais convertie en zéro. Le conseil manuel ne produit pas de texte automatique. Le calcul annuel et le choix de décision reprennent les fonctions canoniques ; ceci est une simulation de la politique observée, pas une reconstruction des notes, ni une décision officielle ni un rattachement automatique. Les options de redoublement non exploitées par DecisionSurNotes restent à arbitrer métier. Une lecture indexée de référence, aucun SQL par matière/élève.

```bash
php artisan academique:simuler-decision-bts --classe=ID --annee=ID --reference=ID --s1=0 --s2=15 --oriente=non --echecs=0
```

Omettre --s1 ou --s2 signifie moyenne inconnue. --oriente=oui désigne explicitement un parcours S1/S2 dans deux classes différentes. La recette de parité et les preuves de provenance des moyennes restent requises avant tout usage officiel.

### Politique de jury LMD conservée

Les nouvelles captures enregistrent le barème effectif de mentions (y compris barème personnalisé, pas seulement les anciens seuils), le seuil de validation et l'éliminatoire. `politiqueJuryLmd(classe, année, semestre, referenceId)` lit une référence semestrielle exacte en une requête indexée. La règle de décision pure et la classification dans le barème sont mutualisées avec le jury courant. `simuler(moyenne, creditsObtenus, creditsAttendus, minimumECUE)` reçoit des agrégats vérifiés selon la référence, non des notes recalculées ; le minimum ECUE retenu après rattrapage est obligatoire si l'éliminatoire est actif. Une donnée manquante renvoie une proposition nulle, jamais un verdict officiel. Anciennes références sans barème complet refusées, aucun repli courant. Les gaps du barème conservent le comportement canonique de classification, les slugs conservés sont utilisés sans recalcul. Aucune décision ni bulletin modifié. Pas de simulation annuelle multi-références ni de rattachement implicite au jury : un changement des règles au milieu de l'année exige une validation explicite. Pas de lecture par ECUE pour cette simulation, aucune nouvelle requête par étudiant dans le jury courant. L'audit N+1 de la délibération groupée et le rattachement Maker-Checker restent distincts.

### Délibération groupée et préparation Maker-Checker

La délibération et la réouverture lisent les bulletins par lots de 100 étudiants éligibles, dédupliquent par semestre selon la règle commune, puis lisent les ECUE effectifs uniquement si éliminatoire actif. Une ou deux requêtes de résultats par lot au lieu d'une ou deux par étudiant ; les écritures et audits Eloquent restent individuels. Les décisions humaines ne sont pas recalculées, les dossiers sans bulletin restent incomplets. Les seuils de décision sont lus une fois par cohorte, pas de cache persistant. Les mentions restent lues via le service de barème existant ; les coûts d'écriture, cohérence concurrente avec régénération et EXPLAIN LWS restent à mesurer. Test de parité et budget lecture ajouté.

Le contrôle d'impression `ESBTPDocumentApproval` concerne la permission d'impression, pas la preuve d'usage d'un référentiel : ne pas réutiliser ces validations pour les décisions académiques. Le workflow génère le squelette Artisan temporaire de `esbtp_academic_reference_approvals` puis le retire avant la recette. À intégrer ensuite : demande authentifiée par superAdmin actif, référence et empreinte canonique sémantique (distincte de V1), objet/périmètre exact et motif, approbation/refus terminal par autre superAdmin actif, relecture sous verrou et interdiction d'auto-approbation même pour superAdmin ; aucune association automatique ni modification des documents publiés. Un rattachement attesté a posteriori ne doit pas être présenté comme une preuve de calcul historique. Aucune migration de validation définitive dans ce lot.
