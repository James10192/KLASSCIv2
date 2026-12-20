# Annonces dues aux écoles


Chaque ligne commençant par `- ` est un changement visible déjà fusionné, dont
l'entrée de la fenêtre « Nouveautés » (`resources/data/nouveautes.php`) et le
changelog public (klassci-landing, FR + EN) restent à écrire.

On ajoute la ligne dans la PR de la fonctionnalité ; on la retire dans celle qui
écrit l'entrée, captures avant / après prises sur presentation. Tant qu'une
ligne reste ouverte, `git push origin presentation:<école>` est refusé
(`.githooks/pre-push`, via `bin/garde-nouveautes.sh registre`).

Format : `- AAAA-MM-JJ · #PR · ce que l'école voit de changé`

## Ouvertes

- Résultats des trois rapports lisibles par classe et par matière sur téléphone et tablette.
- Lecture à fort agrandissement des CEV, cases du studio et dégagement des dernières lignes sur mobile.
- Filtres d’état du registre, recherche et actions du jury sur mobile, choix de l’année et du semestre côte à côte, navigation dans les bilans, fiches de scolarité et aperçu du modèle avec identité de l’école.
- Registre LMD, rapports et studio de modèles réorganisés, avec maquette indicative, aide au choix du circuit de validation et vérification du CEV plus lisible. Les sélecteurs du studio et du circuit de validation reprennent les commandes clavier du registre.
- 2026-12-19 · #2096 · Sur téléphone, les bandeaux bleus donnent accès plus vite aux filtres du registre et aux bilans. Les boutons gardent une hauteur de 44 px. L’aide des modèles ne propose la simulation du CEV que si elle est disponible.

- 2026-12-19 · codex/fiabilite-emission · Les premières attestations LMD de dossiers distincts peuvent être émises simultanément.

- 2026-12-19 · codex/validation-lmd · Circuit de validation des diplômes configurable par établissement et consultation des PDF émis.

- 2026-12-19 · codex/cev-identite · Identité de l’établissement sur la simulation CEV et en-tête des attestations rééquilibré.

- 2026-12-19 · codex/identite-lmd · Personnalisation des attestations LMD selon les paramètres de chaque établissement.

- 2026-12-19 · codex/lmd-apercu · Navigation LMD et aperçus PDF intégrés pour les attestations et PV.

- 2026-12-19 · codex/attestations-configurables · Attestations de diplôme et d’authenticité personnalisables avec libellés, ordre des blocs et position du CEV KLASSCI.

- 2026-12-19 · codex/bilans-annuel-rentree · La rentrée détaille les inscriptions, plannings et enseignants par classe. Le bilan annuel réunit les résultats et les saisies à vérifier. Les deux tableaux sont filtrables et les PDF reprennent l’en-tête de l’établissement.
- 2026-12-19 · codex/pilotage-semestre · Le rapport de fin de semestre affiche les classes à relancer et la part des notes atteignant 10/20. Filtrez les matières par classe, saisie, moyenne ou absence. Les anciens liens restent utilisables.

- 2026-12-19 · #2083 · Les demandes de diplôme restent avec leur étudiant après correction du matricule. La scolarité conserve les réponses et reçoit un avertissement en cas de doublon.

- 2026-12-18 · codex/qualification-diplomes · Présences · Les anciennes bases acceptent les nouveaux retards sans modifier les présences déjà saisies.
- 2026-12-18 · codex/qualification-diplomes · Le registre signale les écarts avec le PV et l’identité validée. La réinscription distingue un solde indisponible d’un dossier soldé. Les cartes de notes excluent les rattachements inactifs sans évaluation.
- 2026-12-18 · codex/qualification-diplomes · Diplômes et jurys · La scolarité prépare les PV et reprend les archives. La direction vérifie les décisions avant émission des attestations. Les étudiants suivent leurs demandes et téléchargent leurs originaux vérifiables par QR.
- 2026-12-18 · codex/qualification-diplomes · Inscriptions et résultats · La scolarité retrouve les frais applicables et les soldes par souscription. Les décisions sans résultats restent à vérifier. Les étudiants consultent leurs bulletins publiés.
- 2026-12-18 · codex/recette-rapport-statut · Rapprochement des effectifs du rapport annuel et distinction entre activation et période des emplois du temps.

- 2026-12-18 · codex/recette-planning-lmd-annee · La disponibilité du professeur correspond au créneau choisi, quelle que soit l’heure d’ouverture de l’établissement.

- 2026-12-18 · codex/recette-planning-lmd-annee · Année du Planning LMD, matières du semestre et suivi des heures depuis une séance.

- 2026-12-18 · codex/recette-annees-affectations-baremes · Choix de l’année du planning, affectations de saisie des notes et signalement des barèmes absents lors de l’inscription.


Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.

Solde documentaire du 11 décembre 2026 : les 19 lignes #2012/#2010/#2004/#2009 sont regroupées en sept entrées dans la PR #2029, avec six WebP CI légendés et changelog FR/EN publié (SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195, Vercel READY, domaines de production assignés). Voir [matrice et limites de recette](runbooks/preparation-nouveautes-modales-2013.md). Le solde ne constitue pas une preuve de déploiement LWS ou de recette réelle exhaustive ; le contrôle visuel réel avant propagation reste obligatoire.

## Publication du 15 décembre 2026

Les 100 lignes présentes à c04fe06e sont regroupées en 20 annonces par métier. [Changelog FR/EN #74](https://github.com/James10192/klassci-landing/pull/74) — ba29fc675cd60dad0b99eb022f9df2cbbe2494aa.

[Comparatifs de réinscription](https://github.com/James10192/KLASSCIv2/actions/runs/49520719342/artifacts/16869845105) et [documents](https://github.com/James10192/KLASSCIv2/actions/runs/49583823393/artifacts/16901792792), données fictives, 390 × 844 à échelle 2 et 1440 × 900. Voir [matrice et limites](runbooks/recette-registre-scolarite-decembre.md). Contrôle sur presentation à c04fe06e des deux blocages documentaires, de la modale de paiement sans encaissement et des cinq ressources CSS/JS. Ces contrôles ne couvrent pas chaque variante métier ni le déploiement des écoles.
- Notes Excel · Les anciennes fiches Excel avec une seule moyenne sur 20 proposent une évaluation « Moyenne transmise ». Les doublons bloquent l’import dès l’aperçu. Une note différente bloque tout le fichier. Les notes identiques restent inchangées.
- Suivi des classes et résultats · Les cartes Classes et Notes affichent l’année consultée. Les effectifs et les résultats utilisent les inscriptions validées par défaut. Sans bulletin, les cartes Notes distinguent la moyenne provisoire des évaluations. Les autres inscriptions restent consultables sur demande.

- Choisissez l’année en haut des emplois du temps et recherchez une classe, un niveau ou une filière. Les rapports pédagogiques regroupent les effectifs dans l’en-tête pour laisser plus de place aux points à surveiller.

- Le registre garde les filtres synchronisés quand vous changez d’année ou de système. Les présences regroupent les deux anciens codes de retard. La liste des séances distingue le résultat filtré des conflits de tout l’établissement.

- Choisissez le semestre du bilan pédagogique. Les évaluations passées et les saisies manquantes se lisent par classe pour ce semestre, à l’écran et dans le PDF. Les indicateurs annuels sont regroupés à part.

- Sur téléphone, les six filtres des inscriptions restent lisibles sur deux colonnes.

- Le rapport semestriel présente les moyennes sur 20, la répartition des notes et les saisies à vérifier par classe et par matière. Le PDF reprend l’en-tête de l’établissement.

- Les seuils de notes sur barème décimal sont respectés. Les tableaux restent lisibles sur téléphone et à l’impression, y compris les longues listes de matières.
