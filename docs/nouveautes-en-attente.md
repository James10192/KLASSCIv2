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

- 2026-12-15 · Documents de scolarité : certificat et attestation proposent Vérifier le dossier, Aperçu PDF et Télécharger PDF selon les droits, affichent le motif précis si l’émission est bloquée et une fenêtre responsive au chargement stable, centrée avec marges sur mobile. Recette avant annonce.

- 2026-12-15 · Suite #2053 · Listes complètes : ville et commune de résidence, e-mail personnel renseigné, mention « Non renseigné » si absent, sans repli sur les anciennes coordonnées. Recette avant annonce.

- 2026-12-15 · #2059 · Réinscriptions : les dossiers à vérifier restent consultables quand la moyenne manque. Un zéro reste une valeur numérique.

- 2026-12-15 · Nouvelle inscription : le bouton reste indisponible pendant la vérification du matricule et l’envoi du formulaire.

- Fiche inscription : le paiement affiche son résultat dans la fenêtre ouverte et actualise les frais sans recharger la page. En cas de réponse incertaine, vérifiez l’historique avant de ressaisir le versement.

- Fiche inscription : la confirmation précise la référence et le statut du paiement, les doublons détectés et les éventuelles étapes de validation restantes.

- Fiche inscription : les motifs de refus du paiement sont affichés après le retour sur la fiche.

- Fiche inscription : le formulaire de paiement reste utilisable après correction d’un champ invalide.

- 2026-12-15 · Suite #2053 · Listes de classe PDF : format A4 paysage appliqué au rendu natif et au téléchargement. Recette avant annonce.

- 2026-12-15 · Suite #2053 · Listes complètes Excel : date métier de l'inscription pour les exports individuels et groupés, sans substitution par la date de création de la fiche étudiant. Recette avant annonce.

- 2026-12-14 · #2053 · Frais LMD fiabilisés, souscriptions manquantes clairement signalées, régénération AJAX sans rechargement complet, aperçus PDF natifs et export Excel groupé par classe avec identité de l’établissement et filtres courants. Recette et captures avant annonce.

- 2026-12-14 · #2037 · Le statut reste verrouillé pendant la correction des inscriptions terminées. Recette avant annonce.
- 2026-12-14 · Notes : quatre colonnes de saisie par défaut, même sans évaluation. Inscriptions terminées : correction et régénération individuelle sous permission, sans réouverture. Recette avant annonce.
- 2026-12-14 · #2036 · Les inscriptions sans montant dû ne gonflent plus le nombre d’étudiants à jour dans le suivi par catégorie. Recette avant annonce.
- 2026-12-14 · #2036 · Suivi par catégorie et fiche inscription : seuls les montants souscrits actifs sont attendus. Un frais obligatoire applicable sans souscription est signalé sur la fiche. Recette avant annonce.
- 2026-12-14 · Suivi par classe : montant attendu limité aux souscriptions actives des étudiants, avec actualisation des totaux, du détail et des exports. Recette avant annonce.
- 2026-12-14 · #2035 · Attestation de fréquentation : correction du rendu PDF des mentions de réserve et du lieu de délivrance. Recette avant annonce.
- 2026-12-14 · Attestation de fréquentation : « A été régulièrement inscrit(e) » après la fin de l’année concernée, « Est » jusqu’au dernier jour inclus. Recette avant annonce.
- 2026-12-13 · #2033 · Régularisation LMD : les saisies simultanées sur un même dossier ou une même classe sont vérifiées à tour de rôle avant écriture. Recette avant annonce.
- 2026-12-13 · #2033 · Emploi du temps : contrôle des notes et des droits au moment du changement de matière d’un devoir. Une modification concurrente de l’évaluation interrompt la mise à jour. Recette avant annonce.
- 2026-12-13 · #2033 · Édition d'évaluation : relecture des valeurs enregistrées sous verrou, recette des déplacements et pondérations renforcée. Recette avant annonce.

- 2026-12-13 · #2033 · Modification web complète et rapide d'évaluation : barème relu sous verrou, propagation atomique des coordonnées, conflit explicite. Recette avant annonce.

- 2026-12-13 · #2033 · Déplacement et réparation de période en lot : contrôle du périmètre sous verrou et conflit explicite, notes conservées. Recette avant annonce.

- 2026-12-12 · #2033 · Rebascule CLI/Nanan : dossier et évaluation relus sous verrou, déplacement des notes ciblées, refus des propositions périmées. Recette avant annonce.

- 2026-12-12 · #2033 · Changement de statut d'évaluation : contrôle sous verrou, publication CLI préservée et conflits explicites. Recette avant annonce.

- 2026-12-12 · #2033 · Suppression d'évaluation et devoir : contrôle courant du statut et du périmètre sous verrou, conflit explicite, notes conservées. Recette avant annonce.

- 2026-12-12 · #2033 · Saisie groupée : semestre normalisé dès l'écriture, correction des semestres historiques NULL et réponse de conflit sans erreur serveur. Recette avant annonce.

- 2026-12-12 · #2033 · Validation groupée des notes : synchronisation des notes finalisées limitée aux dossiers verrouillés, sans toucher aux brouillons. Recette avant annonce.

- 2026-12-12 · #2033 · Import autoritatif CLI des notes : calcul du plan sous verrou, conflit explicite et restauration atomique. Recette avant annonce.

- 2026-12-12 · #2033 · Import Excel des notes : relecture sous verrou, refus des doublons modifiés et annulation de toutes les feuilles en cas de refus à l'application. Recette avant annonce.

- 2026-12-12 · #2033 · Saisie rapide des notes : verrous groupés, barème contrôlé, annulation intégrale du lot invalide et notifications après transaction. Recette avant annonce.

- 2026-12-12 · #2033 · Formulaires classiques des notes : création, modification et suppression sous verrou étudiant, barème vérifié, conflit lisible et refus des notes supprimées entre-temps. Recette avant annonce.

- 2026-12-12 · #2033 · Saisie unitaire des notes AJAX : contrôle de la note validée et du barème dans la transaction ; conflit concurrent signalé sans écrasement automatique. Recette avant annonce.

- 2026-12-12 · #2033 · Correction des notes via CLI et assistant : annulation intégrale si le recalcul est refusé, vérification de la proposition sous verrou ; recette avant annonce.

- 2026-12-12 · #2033 · Saisie groupée des notes web et assistant : protection concurrente des dossiers pendant la saisie, relecture des notes sous verrou ; recette avant annonce.

- 2026-12-12 · #2033 · Retrait de moyennes sans note : protection des bulletins publiés ou signés et régénération transactionnelle des bulletins modifiables ; refus explicite si droit ou volume incompatible.

- 2026-12-11 · #2033 · Absences : les séances rattachées à un emploi du temps semestriel sont comptées dans le bon semestre ; le total annuel respecte chaque saisie manuelle. Recette avant annonce.

- 2026-12-11 · #2023 · Bulletins et résultats : le relevé fusionné remplace l’appel de début dans les heures d’absence ; les saisies manuelles restent prioritaires. Recette et comparaison avant annonce publique.

- 2026-12-11 · #2023 · Bulletins LMD : génération groupée sous référence approuvée, conservation de la sélection pendant les reprises et refus des demandes incompatibles ; recette avant annonce.

- 2026-12-11 · #2023 · Bulletins LMD : choix individuel d'une référence approuvée dans le parcours existant, catalogue paginé et contrôle strict de cohorte ; recette avant annonce.

- 2026-12-11 · #2023 · Jury LMD : vérification de la provenance numérique sous référence, deux semestres requis pour une année, compteur du PV explicite ; recette avant annonce.

- 2026-12-11 · #2023 · Bulletins LMD : socle interne de génération numérique sous référence approuvée, sans modification des réglages courants ; raccordement et recette avant annonce.

- 2026-12-11 · #2023 · Jury annuel LMD : rectification des PV sous deux références, renouvellement motivé des votes obsolètes, conservation du PV remplacé. Recette avant annonce.

- 2026-12-11 · #2023 · Jury annuel LMD : décisions humaines sous les deux références, conservation des votes concordants et renouvellement explicite après correction, détail par semestre. Recette avant annonce.

- 2026-12-11 · #2023 · Jury LMD : rétablissement de l’enregistrement AJAX des décisions manuelles semestrielles et des refus métier explicites ; recette avant annonce.

- 2026-12-11 · #2023 · Jury LMD : protection des jetons et votes dans la journalisation détaillée des requêtes, sans modifier l'audit métier.

- 2026-12-11 · #2023 · Jury annuel LMD : choix des deux références, revue et confirmation dans le modal existant, sans rechargement. Recette avant annonce.

- 2026-12-10 · #2023 · Jury annuel : correction de la sélection des bulletins préchargés dans la garde du PV, sans lecture supplémentaire.

- 2026-12-10 · #2023 · Jury annuel LMD : indexation des bulletins par semestre/étudiant et test de synthèse officielle du PV. Recette avant annonce.

- 2026-12-10 · #2023 · Jury annuel LMD : garde d'émission et publication rejouant les deux références et preuves, synthèse PDF multi-références ; recette avant annonce.

- 2026-12-10 · #2023 · Jury annuel LMD : confirmation transactionnelle interne, jeton dédié et conservation des deux preuves, émission officielle verrouillée jusqu'au raccordement de sa garde.

- 2026-12-10 · #2023 · Jury annuel LMD : empreinte de revue couvrant tous les dossiers et preuves semestrielles, sans persistance officielle. Recette avant annonce.

- 2026-12-10 · #2023 · Jury annuel LMD : socle interne de revue à deux références approuvées, sans persistance ou émission officielle. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : refus explicite des traces malformées, contrôle d'identifiants et crédits sans coercition. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : comparaison typée des notes sources, notamment zéro et valeur absente même si l'absence déclarée ne change pas. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : vérification de la moyenne normale rejouée indépendamment de la note finale de rattrapage. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : détection des modifications de seconde session non répercutées, même si la meilleure note reste identique. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : détection des corrections de notes normales non répercutées sur les bulletins tracés, lecture groupée avant calcul et PV. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : contrôle interne du rejeu des évaluations conservées, des pondérations et du rattrapage ; une divergence empêche l'émission approuvée. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : comparaison interne des paramètres de génération aux règles et à la maquette approuvées, sans certification automatique. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD sous référence approuvée : refus des traces de génération divergentes des agrégats ou ECUE effectifs et nouvelle revue si la trace a changé. Recette avant annonce.

- 2026-12-10 · #2023 · Bulletins LMD : enrichissement de la trace interne de génération avec les évaluations, poids CC/examen et règle de rattrapage réellement utilisés. Recette avant annonce.

- 2026-12-10 · #2023 · Bulletins LMD : conservation interne des paramètres d’agrégation effectivement consommés à la génération, sans certification automatique des anciens bulletins. Recette avant annonce.

- 2026-12-10 · #2023 · PV LMD : synthèse des règles effectivement tracées, référence et approbation, couverture du contrôle arithmétique et provenance non certifiée distinctes des paramètres observés à l’émission. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : vérification de la moyenne et des crédits des bulletins à partir des notes effectives et de la maquette conservée, avec refus des agrégats incohérents lorsque la référence permet ce contrôle. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : avant premier PV, les dérogations obsolètes sont identifiées dans la revue et peuvent être renouvelées explicitement avec un nouveau vote motivé. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : les inscrits actifs sans bulletin sont explicitement signalés dans la préparation du jury et bloquent l’émission du PV ; contrôle de cohorte avant rectification. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : les décisions corrigées d’un PV déjà publié se répercutent sur les bulletins des étudiants ; aucune republication manuelle nécessaire. Recette avant annonce.

- 2026-12-10 · #2023 · Jury LMD : nouvelle revue des dérogations lorsque les notes ont changé avant un PV rectificatif, comparaison des décisions et nouveau vote explicite sans rechargement. Recette avant annonce.

- 2026-12-10 · #2003 · Jury LMD : consultation paginée de tous les dossiers revus et versions disponibles ; génération, rectification et publication du PV sans rechargement, commandes adaptées au verrouillage. Recette avant annonce.

- 2026-12-10 · #2003 · Jury LMD : choix explicite de la référence approuvée, revue des propositions avant confirmation et actualisation des décisions/statistiques sans rechargement. Recette avant annonce.

- 2026-12-10 · #2003 · PV du jury LMD : distinguer les paramètres observés à l’émission de la trace du calcul réellement enregistrée ; les anciens PV restent intacts. Recette avant annonce.

- 2026-12-10 · #2003 · Pilotage académique : accès SuperAdmin aux référentiels conservés et à leurs demandes de double validation, sans rechargement pour consulter ou décider. Recette avant annonce.

- 2026-12-10 · #2003 · Référentiels académiques : contrôle à deux acteurs et traçabilité de l’approbation ; interface et recette avant annonce.

- 2026-12-10 · #2003 · Compensation LMD : cohérence des statuts d'acquisition et des crédits entre projection et bulletin, notamment après désactivation de la compensation. Recette avant annonce.

- 2026-12-10 · #2003 · Réconciliation LMD : signalement des collisions sous des alias de période et annulation du retrait de moyenne si le recalcul échoue. Recette avant annonce.

- 2026-12-09 · #2003 · Saisie et génération BTS : les périodes historiques non canoniques sont signalées et bloquent la modification concernée au lieu de créer un doublon. Recette avant annonce.

- 2026-12-09 · #2003 · Retour en classe : restauration des moyennes non ambiguës de l’année concernée ; en cas de conflit, dossier à vérifier sans effacement historique. Recette avant annonce.

- 2026-12-09 · #2003 · Saisie de moyennes BTS via CLI et assistant : coefficient manquant signalé, refus d’une proposition devenue périmée et sauvegarde atomique. Recette avant annonce.

- 2026-12-09 · #2003 · Diagnostic de réinscription : numéro de la version conservée et distinction dernière composition observée / historique non figé. Recette avant annonce.

- 2026-12-09 · #2003 · Réinscription LMD : provenance de la pondération et du rattrapage conservés pour les moyennes non publiées ; recette avant annonce.

- 2026-12-09 · #2003 · Diagnostic de réinscription : distinction entre maquette conservée et référentiel actuel non certifié historiquement. Recette des deux surfaces avant annonce.

- 2026-12-09 · #2000 · Édition groupée BTS : coefficients existants préservés, nouvelles moyennes issues de la maquette, doublons et coefficients manquants signalés ; actions AJAX rétablies et lecture limitée aux couples sélectionnés.

- 2026-12-09 · #2000 · Historique des modifications de règles académiques et des justifications de réinscription ; saisie des moyennes annuelles historiques sérialisée avec relecture du dossier.

- 2026-12-09 · #2000 · Fiche étudiant : préparation des certificats et attestations dans une fenêtre intégrée, chargée à la demande ; approbation et moyenne historique sans rechargement.

- 2026-12-09 · #2000 · Réinscriptions groupées : compteurs de couverture académique par étudiant, lus par classe et semestre, sans exposer les notes individuelles.

- 2026-12-09 · #2000 · Réinscription : politique académique configurable, justification des dossiers à vérifier et dérogation traçable, en individuel comme en groupe.

- 2026-12-09 · #2000 · Réinscription groupée : la source et les moyennes semestrielles sont conservées jusqu’à l’aperçu, sans charger à nouveau les notes.

- 2026-12-09 · #2000 · Certificats et attestations : droits de préparation et d’impression distincts par document, sans changer les droits globaux existants.

- 2026-12-09 · #2000 · Réinscriptions groupées : provenance des moyennes, annuelle distincte de la décision, dossiers à vérifier signalés sans seuil visuel arbitraire.

- 2026-12-09 · #2000 · Réinscription LMD : moyennes ECUE et rattrapage, source du résultat publié ou courant, note absente distincte du zéro.

- 2026-12-09 · #2000 · Réinscription : détail académique chargé à l'ouverture, compteurs par semestre, distinction entre aucune note et saisie partielle.

- 2026-12-09 · #2000 · Réinscription : détail repliable de la maquette, des évaluations et des notes de l'année quittée, avec distinction des zéros et des résultats manquants.

- 2026-12-09 · #1999 · Attestation de fréquentation : préparation distincte et PDF réservé aux inscriptions actives finalisées ; suivi des notes accessible sans ouvrir le tableau de bord de pilotage.

- 2026-12-09 · #1992 · Moyennes BTS : les zéros saisis restent distincts des moyennes absentes.

- 2026-12-09 · #1993 · Suivi des notes : consultation et recalcul forcé distincts.

- 2026-12-09 · #1994 · Certificat et attestation : photo ou avatar, cartouche identité, lieu et logo configurés.

- 2026-12-09 · #1996 · Documents de scolarité : préparation et PDF séparés, droit d'impression obligatoire.

- 2026-12-09 · #1997 · Saisie individuelle : refus des moyennes étrangères au dossier et des doublons, droits de modification et suppression distincts de l'export ; coefficient manquant signalé, semestre respecté et ajout en double refusé.

- 2026-12-09 · #1998 · Réinscription : moyennes S1/S2, annuelle et de décision distinguées.


Les 28 annonces de décembre 2026 ont été regroupées dans la fenêtre Nouveautés et le changelog public FR/EN. Le solde documentaire est effectué avec l'accord du mainteneur de poursuivre avec les captures déjà reçues. Le complément de recette visuelle reste ouvert séparément : voir [le dossier de recette](runbooks/recette-livraison-decembre-2026.md). Cette décision ponctuelle ne modifie pas les règles générales de livraison.

Changelog public : 7106fb55556b1f0653236e479385306d06115dc6.

Solde documentaire du 11 décembre 2026 : les 19 lignes #2012/#2010/#2004/#2009 sont regroupées en sept entrées dans la PR #2029, avec six WebP CI légendés et changelog FR/EN publié (SHA 5c5039c935cf4e1d0d0626e76c41ba69945c3195, Vercel READY, domaines de production assignés). Voir [matrice et limites de recette](runbooks/preparation-nouveautes-modales-2013.md). Le solde ne constitue pas une preuve de déploiement LWS ou de recette réelle exhaustive ; le contrôle visuel réel avant propagation reste obligatoire.
