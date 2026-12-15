<?php

/*
 * Contenu de la fenêtre « Nouveautés » affichée à la connexion.
 *
 * Une entrée par changement VISIBLE. `si` (facultatif) réserve une entrée aux
 * écoles où l'écran annoncé est ouvert : voir Nouveautes::disponible(). Chaque entrée n'apparaît qu'aux comptes
 * qui ont au moins une des permissions listées (aucune liste = tout le monde) :
 * une caissière ne lit pas les nouveautés du jury, un étudiant ne lit pas
 * celles de la caisse. Un compte à qui aucune entrée ne s'adresse ne voit pas
 * la fenêtre du tout.
 *
 * Les captures se prennent avant le déploiement pour « avant », après pour
 * « après », au même cadrage (voir .claude/rules/changelog.md). Un fichier
 * modifié change de nom : les images sont servies avec un long cache.
 *
 * La version (clé whatsNew.vAAAA_MM_JJ) reste écrite dans le layout, où la
 * lit bin/verifier-fraicheur-nouveautes.php ; changer de version fait
 * réapparaître la fenêtre à tout le monde.
 */

return [
    'titre' => 'Décembre 2026',
    'entrees' => [
        [
            'titre' => 'Attestation de fréquentation : choisissez l’année et la classe',
            'icone' => 'fa-file-signature',
            'texte' => 'Depuis la fiche étudiante, choisissez une inscription et vérifiez son état avant de demander un accord. La sélection est conservée pour l’aperçu PDF, le téléchargement et l’impression. Un dossier terminé sans preuve de validation est signalé.',
            'captures' => [
                'avant' => 'images/nouveautes/2026-12/attestation-telephone-avant-ci-ceb6726.webp',
                'apres' => 'images/nouveautes/2026-12/attestation-telephone-apres-ci-9c28972.webp',
                'format' => 'telephone',
                'legende' => 'Une carte par année sur téléphone. Données fictives de recette.',
            ],
            'permissions' => ['documents.view', 'documents.print', 'documents.approve', 'attestations.view', 'attestations.print'],
        ],
        [
            'titre' => 'Dossier étudiant : vérifier le parcours avant de délivrer un document',
            'icone' => 'fa-graduation-cap',
            'texte' => 'Une inscription ancienne encore active ne masque plus une année plus récente. Le certificat présente les années dans l’ordre chronologique. La régularisation d’une attestation sur justificatif reste distincte de son autorisation d’impression.',
            'captures' => [
                'avant' => 'images/nouveautes/2026-12/attestation-bureau-avant-ci-ceb6726.webp',
                'apres' => 'images/nouveautes/2026-12/attestation-bureau-apres-ci-9c28972.webp',
                'format' => 'bureau',
                'legende' => 'Vérification du parcours depuis la préparation de l’attestation. Données fictives de recette.',
            ],
            'permissions' => ['documents.view', 'documents.print', 'documents.approve'],
        ],
        [
            'titre' => 'Année de travail pendant les transitions',
            'icone' => 'fa-calendar-check',
            'texte' => 'L’année configurée par l’établissement reste prioritaire après la fin des cours. À défaut, une année ouverte est proposée uniquement si elle est la seule à couvrir la date du jour.',
            'permissions' => ['students.view', 'inscriptions.edit'],
        ],
        [
            'titre' => 'Dossiers étudiants : édition rapide et sélecteurs premium',
            'icone' => 'fa-user-pen',
            'texte' => 'Depuis la liste, retrouvez le formulaire complet sans recharger la page. Les champs s’organisent selon l’écran, le matricule reste lisible et les listes suivent la cascade BTS/LMD, avec recherche sans accents, sans doublons visuels et message si aucun résultat. Les parents sont recherchés dans tout le répertoire ; la saisie non enregistrée reste protégée, le retour au profil et les actions mobiles sont mieux disposés. L’historique se lit en cartes.',
            'permissions' => ['students.edit'],
        ],
        [
            'titre' => 'Inscription : choisir la classe et confirmer le transfert',
            'icone' => 'fa-school',
            'texte' => 'Sur téléphone et tablette, recherchez une filière ou une classe même sans accents, consultez les places disponibles et repérez les classes complètes. Le tableau reste disponible sur ordinateur. Le contrôle de capacité et le dialogue de transfert suivent la classe choisie ; les listes restent accessibles au clavier.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/classe-telephone-apres-ci-0929082.webp',
                'format' => 'telephone',
                'legende' => 'Les places disponibles accompagnent le choix de classe. Capture CI — données de démonstration.',
            ],
            'permissions' => ['inscriptions.create'],
        ],
        [
            'titre' => 'Inscription : vérifier les doublons',
            'icone' => 'fa-users-viewfinder',
            'texte' => 'Les correspondances possibles apparaissent en cartes lisibles, avec les informations utiles avant de poursuivre ou revenir à la saisie. Les actions sont adaptées aux petits écrans.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/doublons-telephone-apres-ci-0929082.webp',
                'format' => 'telephone',
                'legende' => 'Les correspondances sont présentées avant confirmation. Capture CI — données de démonstration.',
            ],
            'permissions' => ['inscriptions.create'],
        ],
        [
            'titre' => 'Exporter les étudiants depuis un téléphone',
            'icone' => 'fa-file-export',
            'texte' => 'La fenêtre d’export PDF ou Excel présente des choix de filières recherchables, des cartes compactes et des actions accessibles au clavier et au toucher. Le rendu ordinateur est conservé.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/export-etudiants-telephone-apres-ci-0929082.webp',
                'format' => 'telephone',
                'legende' => 'La recherche et la sélection restent accessibles sur mobile. Capture CI — données de démonstration.',
            ],
            'permissions' => ['students.view'],
        ],
        [
            'titre' => 'Réinscription groupée : sélectionner les étudiants',
            'icone' => 'fa-layer-group',
            'texte' => 'La fenêtre s’adapte au téléphone, avec les étudiants chargés à l’ouverture, des filtres et des actions accessibles sans quitter la liste. Le rendu ordinateur est conservé.',
            'captures' => [
                'avant' => 'images/nouveautes/2026-12/reinscription-selection-telephone-avant-ci-c0718f3.webp',
                'apres' => 'images/nouveautes/2026-12/reinscription-selection-telephone-apres-ci-0929082.webp',
                'format' => 'telephone',
                'legende' => 'La sélection et le bouton d’analyse restent accessibles. Comparatif CI — mêmes données de démonstration.',
            ],
            'permissions' => ['inscriptions.create'],
        ],
        [
            'titre' => 'Réinscription groupée : examiner le diagnostic',
            'icone' => 'fa-list-check',
            'texte' => 'Après la sélection, consultez les informations de diagnostic, la décision proposée et les frais soldés. Les choix et cartes sont adaptés au téléphone ; les règles métier et les validations existantes restent inchangées.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/reinscription-diagnostic-telephone-apres-ci-0929082.webp',
                'format' => 'telephone',
                'legende' => 'Les informations et choix de décision sont regroupés. Capture CI — données de démonstration.',
            ],
            'permissions' => ['inscriptions.create'],
        ],
        [
            'titre' => 'Modification d’une inscription : préserver les informations',
            'icone' => 'fa-pen-to-square',
            'texte' => 'Le formulaire embarqué conserve les valeurs existantes du statut d’affectation et des observations lorsqu’elles ne sont pas transmises. Les sélecteurs suivent les choix de niveau, filière et classe ; les confirmations et l’enregistrement restent dans la fenêtre.',
            'permissions' => ['inscriptions.edit'],
        ],
        [
            'titre' => 'Préparer un jury LMD',
            'icone' => 'fa-gavel',
            'texte' => 'Dans LMD, Jurys de délibération, « Préparer un jury » exporte en Excel ou en PDF les notes d’une ou plusieurs classes, sans créer de jury : un tableau par classe et semestre, ou une fiche par étudiant avec chaque évaluation. Ce sont des documents de travail, le PV officiel ne change pas.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/preparer-jury-apres.webp',
                'format' => 'telephone',
                'legende' => 'Cochez les semestres, puis choisissez PDF ou Excel.',
            ],
            'permissions' => ['lmd.bulletins.export.bulk'],
        ],
        [
            'titre' => 'Choisissez votre modèle de reçu',
            'icone' => 'fa-receipt',
            'texte' => 'Dans Paramètres, Comptabilité / SAARI, choisissez le reçu moderne ou le reçu classique, et regardez le PDF avant d’enregistrer. Chaque modèle garde ses tailles de texte. Le moderne reste utilisé tant que vous ne changez rien.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/modeles-recu-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les deux modèles portent les mêmes informations.',
            ],
            'permissions' => ['settings.pdf.manage'],
        ],
        [
            'titre' => 'Prises en charge par vos organismes',
            'icone' => 'fa-hand-holding-dollar',
            'texte' => 'ONG, entreprise, fondation, mairie : créez vos organismes, puis choisissez « Prise en charge » à l’encaissement et l’organisme qui a payé. Le reçu porte son nom, et la situation financière montre combien chaque organisme a versé.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/prise-en-charge-caisse-apres.webp',
                'format' => 'telephone',
                'legende' => 'À la caisse, l’agent choisit l’organisme qui a payé.',
            ],
            'permissions' => ['paiements.create.prise_en_charge', 'paiements.view', 'paiements.export'],
        ],
        [
            'titre' => 'Ajouter un organisme sans quitter la page',
            'icone' => 'fa-window-restore',
            'texte' => 'Ajouter, modifier ou archiver un organisme se fait dans une fenêtre, et la liste reste en place. Sur téléphone, le bouton Retour ferme la fenêtre et votre saisie est gardée.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-12/organisme-fenetre-apres.webp',
                'format' => 'telephone',
                'legende' => 'Le nom suffit : le code est proposé tout seul.',
            ],
            'permissions' => ['organismes_financeurs.create', 'organismes_financeurs.edit', 'organismes_financeurs.archive'],
        ],
        [
            'titre' => 'Admissions et frais optionnels',
            'icone' => 'fa-list-check',
            'texte' => 'Une prise en charge saisie à l’admission attend la validation d’un second agent avant que le dossier avance. Si le versement est rejeté ou annulé, le dossier revient à la caisse. La file des admissions se filtre sans recharger la page.',
            'permissions' => ['inscriptions.candidatures.process', 'inscriptions.candidatures.view'],
        ],
        [
            'titre' => 'Encaissement plus stable sur ordinateur et téléphone',
            'icone' => 'fa-cash-register',
            'texte' => 'La recherche conserve les filtres, les fragments de nom ou de matricule et les dettes antérieures. Un message distingue la surcharge d’une liste vide et permet de réessayer sans rechargement. La variante d’écran visible se charge seule au départ ; la saisie reste en place au redimensionnement.',
            'permissions' => ['paiements.create'],
        ],
        [
            'titre' => 'Reçus A4 : deux exemplaires sur une feuille',
            'icone' => 'fa-file-pdf',
            'texte' => 'Le bandeau institutionnel est conservé, le montant mieux hiérarchisé et les copies séparées par une bande de découpe. L’aperçu fictif et les paramètres d’impression permettent de régler les polices et les espacements. L’aperçu et le PDF utilisent le même ajustement au contenu.',
            'permissions' => ['paiements.create', 'paiements.view', 'paiements.view_own', 'settings.pdf.manage'],
        ],
        [
            'titre' => 'Recherche et rendez-vous plus stables',
            'icone' => 'fa-magnifying-glass',
            'texte' => 'La recherche attend la fin de la saisie et ignore les réponses obsolètes. Les actualisations de la barre supérieure sont regroupées, sans relance automatique en cas de surcharge. L’historique des rendez-vous gère mieux les filtres invalides.',
        ],
        [
            'titre' => 'Inscriptions : actualisations sans rafales',
            'icone' => 'fa-list-check',
            'texte' => 'Les actualisations collectives préservent le défilement et signalent explicitement une surcharge, sans multiplier les requêtes concurrentes.',
            'permissions' => ['inscriptions.view', 'inscriptions.edit'],
        ],
        [
            'titre' => 'Réinscriptions : filtre financier et liste groupée',
            'icone' => 'fa-user-check',
            'texte' => 'Les dossiers soldés et impayés sont distingués correctement. La liste groupée des étudiants se charge à l’ouverture de la fenêtre, avec un état de chargement et une nouvelle tentative possible.',
            'permissions' => ['admin.access', 'identity.direct_studies', 'identity.registrar', 'identity.registrar_clerk', 'identity.enrollment_officer'],
        ],
        [
            'titre' => 'Résultats BTS : rang de la cohorte',
            'icone' => 'fa-ranking-star',
            'texte' => 'Le rang affiché se rapporte à l’effectif réel de la cohorte classée, y compris dans la vue toutes classes et sur les pages suivantes.',
            'permissions' => ['resultats.view', 'bulletins.view'],
        ],
        [
            'titre' => 'Connexion plus robuste',
            'icone' => 'fa-shield-halved',
            'texte' => 'Le renouvellement de la protection du formulaire s’effectue sur l’onglet visible ou à la soumission, sans requêtes de fond inutiles. L’attente réseau du renouvellement est limitée.',
        ],
        [
            'titre' => 'Centre de contrôle technique ADC',
            'icone' => 'fa-gauge-high',
            'texte' => 'Le centre de contrôle dispose de diagnostics supplémentaires pour les incidents de performance. Les mesures sont à interpréter selon la couverture de la collecte ; une absence de traces n’est pas une preuve de rapidité.',
            'si' => 'super_admin',
        ],
        [
            'titre' => 'Importer un fichier de notes Excel depuis la saisie des notes',
            'icone' => 'fa-file-import',
            'texte' => 'Dans la gestion des notes, BTS (menu « Documents ») comme LMD (élément constitutif ouvert), « Notes Excel » télécharge les notes de la matière et « Importer Excel » relit le fichier rempli : KLASSCI montre d’abord les notes à créer ou à modifier et les évaluations qui seront créées, puis enregistre tout ou rien. Un fichier d’une autre classe, matière ou période est refusé. Sur la fiche de la classe, « Fiche de notes Excel » permet maintenant de ne télécharger qu’une matière, et le résultat du réimport s’affiche feuille par feuille.',
            'permissions' => ['notes.import_excel', 'notes.edit'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/import-excel-notes-bts-apres.webp',
                'format' => 'bureau',
                'legende' => '« Notes Excel » et « Importer Excel » à côté de la feuille vierge, au même format A4.',
            ],
        ],
        [
            'titre' => 'Fiche de notes Excel : format A4, colonnes en plus, aux couleurs de l’école',
            'icone' => 'fa-table-columns',
            'texte' => 'Comme pour la feuille vierge PDF, la fiche de notes Excel se télécharge en A4 portrait ou paysage, avec le nombre de colonnes de notes voulu par matière (4 en portrait, 8 en paysage au plus). Chaque colonne « Évaluation » ajoutée et remplie devient une évaluation au réimport : renommez son en-tête, par exemple « Interrogation (/40 ×2) », et KLASSCI reprend le titre, le barème et le coefficient. Le classeur porte le logo, les coordonnées et les couleurs choisis dans les réglages PDF.',
            'permissions' => ['notes.edit', 'notes.export_excel'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/fiche-notes-excel-a4-apres.webp',
                'format' => 'bureau',
                'legende' => 'Le classeur s’ouvre au nom et aux couleurs de l’école, avec les colonnes en plus prêtes à remplir.',
            ],
        ],
        [
            'titre' => 'Relevés de notes détaillés pour le jury',
            'icone' => 'fa-list-ol',
            'texte' => 'Depuis l’écran du jury (LMD) ou la page des résultats (BTS, classe et semestre choisis), « Relevés de notes détaillés » sort un PDF avec une page par étudiant : chaque note de chaque évaluation, la moyenne de l’élément et de l’UE (ou de la matière) telle que le bulletin la calcule, puis le résultat du semestre. Un document de travail à imprimer pour la délibération.',
            'permissions' => ['lmd.pv.export', 'bulletins.view'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/releve-detaille-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les notes de chaque évaluation, à côté de la moyenne du bulletin.',
            ],
        ],
        [
            'titre' => 'Fiche de notes Excel à remplir puis réimporter',
            'icone' => 'fa-file-excel',
            'texte' => 'Sur la fiche d’une classe ou l’écran du jury, « Fiche de notes Excel » télécharge un classeur pour le semestre choisi : une feuille par matière (par élément en LMD), les notes déjà saisies reprises, et seules les notes de 0 à 20 ou « ABS » acceptées. Une matière sans évaluation reçoit une colonne « Examen », créée au réimport. Au réimport, KLASSCI montre d’abord ce qui va changer, puis enregistre tout ou rien. Pensez à régénérer les bulletins ensuite.',
            'permissions' => ['notes.edit'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/fiche-notes-excel-apres.webp',
                'format' => 'bureau',
                'legende' => 'Télécharger la fiche, puis la réimporter avec un aperçu avant d’enregistrer.',
            ],
        ],
        [
            'titre' => 'Encaissement : le nom avant les prénoms',
            'icone' => 'fa-arrow-down-a-z',
            'texte' => 'À l’encaissement, la recherche affiche le nom de l’étudiant puis ses prénoms, et classe les résultats par ordre alphabétique (nom, puis prénoms). Le reçu imprime aussi le nom en premier.',
            'permissions' => ['paiements.create', 'paiements.view', 'paiements.view_own'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/encaissement-nom-prenoms-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les étudiants rangés par nom, puis par prénoms.',
            ],
        ],
        [
            'titre' => 'Jurys LMD : le PV se prépare étape par étape',
            'icone' => 'fa-list-check',
            'texte' => 'L’écran du jury montre quatre étapes avant le procès-verbal : notes validées, jury composé, décisions calculées, signatures recueillies. Pour chacune, il dit ce qui manque, et un bouton mène à l’endroit où le corriger. « Générer PV » s’active quand tout est vert. Un jury rattaché par erreur à une classe BTS le dit nommément.',
            'permissions' => ['lmd.jury.view'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/jury-preparation-pv-apres.webp',
                'format' => 'bureau',
                'legende' => 'Ce qui manque à chaque étape, et le bouton pour le corriger.',
            ],
        ],
        [
            'titre' => 'PV de délibération détaillé du semestre',
            'icone' => 'fa-table',
            'texte' => 'Sur l’écran du jury, « PV détaillé du semestre » sort le procès-verbal en PDF ou en Excel : une ligne par étudiant, et pour chaque UE la note de chaque élément, la moyenne, l’année d’obtention et la session (SN ou SR), puis la moyenne du semestre, les crédits et la décision. Sous le tableau : les UE et leurs crédits, les effectifs et la ligne « lieu, le date » pour la signature. Toutes les valeurs sont celles des bulletins.',
            'permissions' => ['lmd.pv.export'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/jury-pv-detaille-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les deux nouveaux boutons, à côté du PV officiel et du PV annuel.',
            ],
        ],
        [
            'titre' => 'Demandez à Nanan où en est un jury',
            'icone' => 'fa-gavel',
            'texte' => '« Où en est le jury de L2 Droit ? », « Pourquoi Générer PV est grisé ? », « Qui n’a pas signé ? » : Nanan répond avec les mêmes étapes que l’écran du jury, nomme les membres qui n’ont pas signé et donne les liens des PV. Elle ne signe et ne publie jamais à votre place.',
            'permissions' => ['lmd.jury.view'],
        ],
        [
            'titre' => 'Portail en ligne : convocation sous code, code par e-mail',
            'icone' => 'fa-shield-halved',
            'texte' => 'Quand la vérification des contacts est activée, une famille ne voit plus sa convocation et ne change plus son créneau sur klassci.com avec la seule date de naissance : un code part d’abord à l’e-mail ou au WhatsApp du dossier. À la réinscription, l’étudiant choisit où recevoir son code et peut donner une autre adresse e-mail quand WhatsApp ne passe pas ; cette adresse s’affiche sur la demande (« E-mail donné sur le portail ») et reçoit la convocation, sans modifier le dossier : reportez-la vous-même si elle est bonne. Un matricule tapé avec des espaces ou des tirets retrouve aussi le bon dossier.',
            'permissions' => ['reinscriptions.demandes.view', 'reinscriptions.demandes.process', 'inscriptions.candidatures.process'],
        ],
        [
            'titre' => 'Tuteur : nom et prénoms déjà séparés',
            'icone' => 'fa-user-group',
            'texte' => 'Le formulaire de candidature en ligne demande désormais le nom et les prénoms du parent ou tuteur à part. À l’inscription, « Reprendre ce tuteur » remplit les deux champs : plus besoin de redécouper le nom. Les candidatures déjà reçues gardent tout dans le nom.',
            'permissions' => ['inscriptions.candidatures.process', 'inscriptions.create'],
        ],
        [
            'titre' => 'Relances : le bon montant, reliquats compris',
            'icone' => 'fa-bell',
            'texte' => 'La colonne « À relancer » réclame ce qui devait être payé à ce jour, plus les reliquats des années précédentes encore dus, détaillés sous le montant. Le reste à payer de l’année s’affiche dessous quand il est plus élevé. Le même montant se retrouve dans les messages de relance, le tableau de bord, les exports et la fiche de l’étudiant. En LMD, le tarif suit désormais le parcours de la classe.',
            'permissions' => ['comptabilite.relances.send', 'comptabilite.dashboard.view'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/relances-montants-apres.webp',
                'format' => 'bureau',
                'legende' => 'La liste des relances, montant à relancer et total de l’année côte à côte.',
            ],
        ],
        [
            'titre' => 'Bulletins LMD : ce qui manque, dit clairement',
            'icone' => 'fa-clipboard-check',
            'texte' => 'Avant de générer les bulletins LMD d’une classe, la fenêtre de contrôle regroupe les problèmes par cause, avec le nombre d’étudiants concernés et le geste à faire. Les bulletins prêts se génèrent sans attendre ceux qui ne le sont pas. Par défaut, le bulletin se calcule dès que les notes sont saisies ; une école qui veut exiger des fiches de notes validées l’active dans Paramètres, onglet LMD. La génération d’une classe se suit avec une barre de progression : vous pouvez fermer la page, une notification arrive à la fin.',
            'permissions' => ['lmd.bulletins.generate'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/bulletins-lmd-controle-apres.webp',
                'format' => 'bureau',
                'legende' => 'Une cause, le nombre d’étudiants concernés, et le bouton pour lancer les bulletins prêts.',
            ],
        ],
        [
            'titre' => 'Modifier une évaluation retrouve sa matière',
            'icone' => 'fa-pen-to-square',
            'texte' => 'En modifiant une évaluation, la liste des matières est celle de sa classe : la maquette en BTS, les éléments constitutifs (ECUE) en LMD. La matière de l’évaluation est déjà choisie, même si elle sort de la maquette. Changer de classe recharge sa liste, et un échec de chargement est signalé au lieu de proposer les matières d’une autre classe.',
            'permissions' => ['evaluations.edit'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/evaluation-matiere-apres.webp',
                'format' => 'bureau',
                'legende' => 'Une évaluation de Licence 3 s’ouvre avec son ECUE, « Anglais technique », déjà choisie.',
            ],
        ],
        [
            'titre' => 'La situation financière de chaque classe',
            'icone' => 'fa-chart-column',
            'texte' => 'La page « Situation financière des classes » (Comptabilité) donne en tête le montant attendu, le réglé avec son taux, le reste et l’échu impayé. Les trois classes au plus gros échu sont mises en avant, le tableau se trie par reste, échu, recouvrement ou nom, et les filtres se rechargent tout seuls. La fenêtre d’une classe classe ses étudiants (en retard d’abord) avec un lien vers leur fiche, leur inscription ou leurs paiements, si vous y avez accès.',
            'permissions' => ['comptabilite.suivi_classes.view'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/situation-classes-refonte-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les classes à surveiller apparaissent sous les totaux, avant le détail classe par classe.',
            ],
        ],
        [
            'titre' => 'La moyenne de la fiche étudiant, celle du bulletin',
            'icone' => 'fa-graduation-cap',
            'texte' => 'Sur la fiche d’un étudiant BTS, la moyenne générale et le rang de l’année sont calculés comme au bulletin : poids des semestres, note d’assiduité, rang annuel de la classe. Tant que le bulletin n’est pas généré, la moyenne porte la mention « Provisoire · Bulletin non généré » ; une fois généré, c’est la valeur officielle qui s’affiche.',
            'permissions' => ['students.view', 'notes.view', 'bulletins.view'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/fiche-moyenne-provisoire-apres.webp',
                'format' => 'bureau',
                'legende' => 'Une moyenne calculée sans bulletin généré est marquée provisoire.',
            ],
        ],
        [
            'titre' => 'Corriger plusieurs notes d’un étudiant d’un coup',
            'icone' => 'fa-table-cells',
            'texte' => 'Sur la fiche étudiant, partie académique, « Saisie multiple » ouvre la saisie directement dans le tableau des notes : changez plusieurs notes, une absence ou un commentaire, puis enregistrez tout en une fois, sans fenêtre successive. Chaque ligne indique si la note est validée ou encore en brouillon. Une note refusée garde votre saisie avec la raison, et une note modifiée entre-temps par un collègue vous est signalée au lieu d’être écrasée. Enregistrer ne valide pas officiellement les notes.',
            'permissions' => ['notes.create', 'notes.edit'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/notes-saisie-multiple-apres.webp',
                'format' => 'bureau',
                'legende' => 'Deux notes changées dans le tableau, un seul bouton pour tout enregistrer.',
            ],
        ],
        [
            'titre' => 'L’emploi du temps, un jour à la fois sur téléphone',
            'icone' => 'fa-mobile-screen',
            'texte' => 'Sur téléphone, l’emploi du temps ne défile plus en largeur : choisissez le jour, voyez ses séances avec l’heure, l’enseignant et la salle, et ajoutez une séance ce jour-là. Le jour courant s’ouvre d’office. L’ordinateur garde la grille complète.',
            'permissions' => ['timetables.view', 'timetables.view_all', 'timetables.edit'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/emploi-temps-jour-telephone-apres.webp',
                'format' => 'telephone',
                'legende' => 'Le lundi ouvert : une séance, son enseignant, sa salle, et l’ajout d’une séance ce jour-là.',
            ],
        ],
        [
            'titre' => 'Vos heures de cours, cours du soir compris',
            'icone' => 'fa-clock',
            'texte' => 'Paramètres, onglet Général, « Plage horaire des cours » : indiquez l’heure du premier créneau et la fin du dernier, jusqu’à 23 h. L’emploi du temps, la saisie des séances et les disponibilités des enseignants suivent. Une nouvelle évaluation propose aussi votre premier créneau.',
            'permissions' => ['system.manage'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-11/plage-horaire-reglages-apres.webp',
                'format' => 'bureau',
                'legende' => 'Deux heures suffisent ; une fin avant le début est refusée.',
            ],
        ],
        [
            'titre' => 'Planning et évaluations plus confortables',
            'icone' => 'fa-hand-pointer',
            'texte' => 'Sur téléphone, les cartes du planning général sont plus compactes. Sur ordinateur, le bouton « Enregistrer » d’une nouvelle évaluation reste en bas de l’écran. Annuler une évaluation se confirme dans une fenêtre claire, qui dit ce qui change pour les moyennes. Le bandeau de l’emploi du temps écrit « 1 séance », « 1 510 h » et le volume restant exact.',
            'permissions' => ['planning.manage', 'timetables.view', 'evaluations.create', 'evaluations.edit'],
        ],
        [
            'titre' => 'Une seule fenêtre à la fois',
            'icone' => 'fa-window-restore',
            'texte' => 'À l’ouverture d’une page, l’avis d’abonnement et les rappels ne s’empilent plus : un seul s’affiche, le suivant attend le prochain chargement.',
        ],
        [
            'titre' => 'Prévenir les étudiants par e-mail à chaque annonce',
            'icone' => 'fa-envelope-open-text',
            'texte' => 'En publiant une annonce, cochez l’envoi par e-mail : chaque étudiant ciblé est prévenu une seule fois, et vous pouvez limiter l’envoi aux inscrits de l’année. La fiche de l’annonce montre l’aperçu du courriel et le bilan de diffusion, adresse par adresse. Recherche, filtres et listes se mettent à jour sans recharger la page. En cas de doute sur un envoi, KLASSCI le met en attente au lieu de le renvoyer : personne ne reçoit le message deux fois.',
            'permissions' => ['annonces.create', 'annonces.edit', 'annonces.view'],
        ],
        [
            'titre' => 'Des reçus sur une seule feuille, avec la vraie heure',
            'icone' => 'fa-receipt',
            'texte' => 'Les exemplaires élève et caisse du reçu tiennent sur une seule feuille A4, avec la place pour la signature et le cachet. Reçus, liste des paiements et journal de caisse affichent l’heure réelle de saisie et de validation ; un ancien paiement indique « heure non conservée » au lieu de 00:00. Dans Comptabilité, Reçus et encaissements, choisissez d’imprimer le nom complet ou les initiales du caissier.',
            'permissions' => ['paiements.create', 'paiements.view', 'paiements.view_own'],
        ],
        [
            'titre' => 'Encaisser une dette d’une année passée',
            'icone' => 'fa-history',
            'texte' => 'Un étudiant qui doit encore une ancienne année se retrouve à la caisse, même sans nouvelle inscription : la recherche guide vers ses anciennes inscriptions. Le reliquat se règle depuis la fiche financière, et les montants déjà reportés ne sont plus comptés deux fois. Le suivi et les exports distinguent « Frais de cette année » et « Dettes anciennes », et chaque ligne exportée indique l’année d’inscription.',
            'permissions' => ['paiements.create', 'paiements.view', 'paiements.export'],
        ],
        [
            'titre' => 'Paiements : corriger, valider et filtrer sur place',
            'icone' => 'fa-money-check-alt',
            'texte' => 'La date réelle d’un versement se modifie à l’encaissement, sur ordinateur comme sur téléphone. Un paiement en attente se valide directement depuis la fiche d’inscription, et le mode de règlement se corrige depuis la fiche du versement. La liste des paiements gagne un filtre « Mode de règlement » et charge toutes les lignes en défilant ; l’export détaillé s’ouvre en aperçu jusqu’à 400 lignes.',
            'permissions' => ['paiements.create', 'paiements.validate', 'paiements.correct_mode', 'paiements.view'],
        ],
        [
            'titre' => 'Exonérations et réductions motivées',
            'icone' => 'fa-hand-holding-usd',
            'texte' => 'Une inscription gratuite se valide sans faux paiement dès que l’exonération est explicite, avec son motif et son auteur ; un tarif réellement configuré à 0 FCFA n’en demande pas. Les anciennes exonérations se reconfirment depuis la fiche. « Accorder une réduction » est disponible par inscription, avec son droit propre, distinct de la modification d’inscription.',
            'permissions' => ['inscriptions.validate', 'frais.souscriptions.ajuster'],
        ],
        [
            'titre' => 'Donner un accès à une seule personne',
            'icone' => 'fa-user-lock',
            'texte' => 'Personnel, Accès individuels : accordez une permission à une personne précise, pour une durée limitée ou sans limite, sans changer son rôle, puis retirez-la quand vous voulez. Les droits sur les classes sont plus fins : voir les étudiants, les listes d’appel ou complètes, exporter, imprimer une fiche de notes. Le menu n’affiche que ce que la personne peut ouvrir.',
            'permissions' => ['permissions.temporaires.manage', 'permissions.individuels.permanents.manage', 'personnel.manage'],
        ],
        [
            'titre' => 'Les notes d’un étudiant, regroupées par matière',
            'icone' => 'fa-book-open',
            'texte' => 'Sur la fiche étudiant et la fiche d’inscription, partie académique : évaluations et notes se saisissent et se corrigent dans des fenêtres centrées, sans quitter la fiche. Les notes sont regroupées par matière, ou par semestre, avec une recherche. Les résultats se consultent par inscription et par semestre, et le bulletin BTS ou LMD se régénère depuis la fiche.',
            'permissions' => ['students.view', 'notes.create', 'notes.edit', 'bulletins.generate'],
        ],
        [
            'titre' => 'Feuille de notes vierge à votre format',
            'icone' => 'fa-print',
            'texte' => 'Depuis la fenêtre des notes BTS, imprimez une feuille vierge avec jusqu’à 4 colonnes en A4 portrait ou 8 en paysage. Les réglages tiennent dans une barre compacte au-dessus de la grille. Les notes LMD reçoivent les mêmes filtres que le BTS (année, recherche, filière, niveau, statut), et une ancienne année peut être choisie pour terminer une saisie sans changer l’année courante.',
            'permissions' => ['notes.create', 'notes.edit', 'lmd.notes.manage'],
        ],
        [
            'titre' => 'Créer une évaluation pour un enseignant',
            'icone' => 'fa-chalkboard-teacher',
            'texte' => 'À la création d’une évaluation, la direction choisit l’enseignant concerné, y compris ceux qui ont un rôle personnalisé. Pour une classe LMD, KLASSCI renvoie vers les notes LMD. Activer ou publier plusieurs évaluations à la fois s’arrête à la première erreur et dit lesquelles ont réussi.',
            'permissions' => ['evaluations.create', 'evaluations.edit'],
        ],
        [
            'titre' => 'BTS tronc commun : résultats et rangs alignés',
            'icone' => 'fa-code-branch',
            'texte' => 'Résultats, fiche étudiant et bulletins montrent le semestre 1 dans la classe de tronc commun et le semestre 2 dans la spécialité. Les rangs imprimés concordent partout. Dans les paramètres des bulletins, l’école choisit la règle annuelle (S1 et S2, ou S2 seul) et le critère du conseil, dont « Les deux moyennes ». Un relevé provisoire est consultable avant la publication des bulletins.',
            'permissions' => ['bulletins.view', 'resultats.view', 'bulletins.configure'],
        ],
        [
            'titre' => 'Bulletins LMD : impression groupée et mise en page réglable',
            'icone' => 'fa-file-pdf',
            'texte' => 'Sélectionnez des bulletins LMD, ou tous ceux du filtre, et obtenez un seul PDF, jusqu’à 400. L’en-tête est plus compact, les polices, la hauteur du logo et les espacements se règlent, et les rubriques vides disparaissent. Nouveau réglage « Minimum UE pour APC », et le professeur de chaque élément vient du planning, avec plusieurs enseignants possibles par classe.',
            'permissions' => ['lmd.bulletins.view', 'lmd.bulletins.generate', 'lmd.bulletins.export.bulk'],
        ],
        [
            'titre' => 'Exporter la liste des enseignants',
            'icone' => 'fa-file-export',
            'texte' => 'Enseignants, Exporter : une seule fenêtre prépare le PDF ou l’Excel. Choisissez BTS, LMD ou les deux, les classes, filières, niveaux, matières et colonnes, puis l’un des documents : annuaire, saisies des bulletins, affectations par classe et semestre, répertoire par spécialisation ou matières regroupées.',
            'permissions' => ['teachers.view'],
        ],
        [
            'titre' => 'Invitations et connexion des étudiants et parents',
            'icone' => 'fa-key',
            'texte' => 'L’étudiant et ses parents reçoivent un lien sécurisé pour créer leur mot de passe, sans code temporaire, et la confirmation d’inscription ou de réinscription. Le dossier montre l’état et l’expiration du lien ainsi que l’historique des envois, sans jamais afficher le lien lui-même.',
            'permissions' => ['inscriptions.view', 'inscriptions.candidatures.view', 'students.view'],
        ],
        [
            'titre' => 'Effectifs, places et années mieux suivis',
            'icone' => 'fa-chart-bar',
            'texte' => 'Nouveau rapport des effectifs par classe, filtrable et exportable en PDF. Les places affichées correspondent à l’année du dossier ou de destination. La fiche étudiant propose la réinscription vers l’année suivante dès que l’année courante est échue. Le planning général peut reprendre les affectations d’enseignants de l’année précédente, sans écraser l’existant.',
            'permissions' => ['classes.view', 'inscriptions.edit', 'planning.manage'],
        ],
        [
            'titre' => 'Plus d’étudiants à l’écran pendant la saisie des notes',
            'icone' => 'fa-table',
            'texte' => 'La fenêtre des notes laisse la place aux étudiants : en BTS, l’en-tête d’une évaluation est plus court et les lignes sont plus compactes. Le suivi et les documents se déplient à la demande, et le suivi se referme quand il ouvre une saisie. Sur téléphone, les champs de note restent accessibles, « Fiche » et « Relevé » tiennent sur une ligne, et Nanan s’efface tant que la fenêtre est ouverte. Le suivi distingue aussi les notes complètes des matières sans évaluation.',
            'permissions' => ['notes.create', 'notes.edit', 'lmd.notes.manage'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/notes-bts-bureau-apres.webp',
                'format' => 'bureau',
                'legende' => 'Sur un petit écran d’ordinateur, les cinq étudiants de la classe sont visibles sans défiler.',
            ],
        ],
        [
            'titre' => 'Des régularisations qui étaient des notes d’examen',
            'si' => 'requalification_examen',
            'icone' => 'fa-exchange-alt',
            'texte' => 'Dans la fenêtre des notes LMD d’une classe, un bandeau signale les évaluations saisies en « Régularisation ». Si c’étaient les notes d’examen d’un semestre, choisissez ce semestre, regardez ce qui change, puis « Requalifier en examen » : elles s’appellent désormais « Examen … », aucune note ne bouge, et le contrôle continu reste distinct.',
            'permissions' => ['lmd.notes.manage'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/requalification-examen-avant.webp',
                'apres' => 'images/nouveautes/2026-10/requalification-examen-apres.webp',
                'format' => 'bureau',
                'legende' => 'Le bandeau dit combien d’évaluations sont concernées par semestre et montre chaque titre avant et après.',
            ],
        ],
        [
            'titre' => 'Le rang d’une UE au bulletin, parcours par parcours',
            'icone' => 'fa-sort-numeric-down',
            'texte' => 'Dans « Lier à des parcours » (Unités d’enseignement LMD), chaque parcours coché a son champ « Rang au bulletin ». Numérotez les UE du semestre dans l’ordre du bulletin officiel : une même UE peut avoir un rang différent dans deux parcours.',
            'permissions' => ['lmd.structure.manage'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/rang-ue-bulletin-avant.webp',
                'apres' => 'images/nouveautes/2026-10/rang-ue-bulletin-apres.webp',
                'format' => 'bureau',
                'legende' => 'Le rang se règle à côté des semestres de chaque parcours.',
            ],
        ],
        [
            'titre' => 'La pondération contrôle continu / examen, si vous la choisissez',
            'icone' => 'fa-balance-scale',
            'texte' => 'Paramètres, onglet LMD : cochez « Appliquer la pondération à la moyenne des ECUE » pour que la moyenne d’un élément soit, par exemple, 40 % du contrôle continu et 60 % de l’examen. Une absence à l’examen compte 0. Décochée, rien ne change. Après l’avoir cochée, régénérez les bulletins.',
            'permissions' => ['system.manage'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/ponderation-cc-examen-apres.webp',
                'format' => 'bureau',
                'legende' => 'La case active la répartition saisie juste en dessous.',
            ],
        ],
        [
            'titre' => 'Retirer un ECUE ne le fait plus passer en BTS',
            'icone' => 'fa-layer-group',
            'texte' => 'Quand vous retirez un élément de la dernière maquette qui le contient (Unités d’enseignement LMD), KLASSCI vous demande ce qu’il devient : le supprimer s’il n’a jamais servi, l’archiver dans le LMD avec son historique, ou, seulement si vous le choisissez, en faire une matière BTS. Il ne retombe plus de lui-même dans les listes de notes et de bulletins BTS.',
            'permissions' => ['lmd.structure.delete'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/retrait-ecue-apres.webp',
                'format' => 'bureau',
                'legende' => 'Un élément qui a déjà servi ne peut pas être supprimé : KLASSCI conseille de l’archiver.',
            ],
        ],
        [
            'titre' => 'Les résultats refaits, plus rapides et en couleur',
            'icone' => 'fa-chart-column',
            'texte' => 'La page Résultats se charge plus vite et la liste continue d’elle-même quand vous descendez, 50 élèves à la fois. La moyenne générale et le taux de réussite passent au vert, à l’orange ou au rouge selon leur état ; les repères se règlent dans les paramètres.',
            'permissions' => ['bulletins.view'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/resultats-bureau-avant.webp',
                'apres' => 'images/nouveautes/2026-10/resultats-bureau-apres.webp',
                'format' => 'bureau',
                'legende' => 'Les chiffres clés passent dans le bandeau, chacun avec son repère, et la moyenne comme la réussite disent d’un coup d’œil si tout va bien.',
            ],
        ],
        [
            'titre' => 'Le statut redoublant, confirmé par une personne',
            'icone' => 'fa-redo-alt',
            'texte' => 'KLASSCI déduit toujours si un élève redouble, d’après son niveau de l’an dernier, mais une personne le confirme désormais : à la réinscription, sur la fiche d’inscription, ou en masse depuis la liste filtrée « Statut redoublant à confirmer ». Changer la valeur proposée demande un motif, et une contradiction avec la décision de réinscription est signalée.',
            'permissions' => ['inscriptions.redoublant.confirm'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/redoublant-fiche-avant.webp',
                'apres' => 'images/nouveautes/2026-10/redoublant-fiche-apres.webp',
                'format' => 'bureau',
                'legende' => 'La fiche dit d’où vient le statut, signale la contradiction, et se confirme ou se corrige en un clic.',
            ],
        ],
        [
            'titre' => '« Redoublant ? » à chaque inscription',
            'icone' => 'fa-user-check',
            'texte' => 'La question se pose aussi au formulaire « Nouvelle inscription », dans « Accepter et inscrire » d’une candidature et dans « Réinscrire » d’une demande en ligne. Pour un nouvel élève, KLASSCI propose « Non » : répondez « Oui » s’il redouble en venant d’un autre établissement, en disant pourquoi.',
            'permissions' => ['inscriptions.redoublant.confirm'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/redoublant-creation-avant.webp',
                'apres' => 'images/nouveautes/2026-10/redoublant-creation-apres.webp',
                'format' => 'bureau',
                'legende' => 'La nouvelle inscription demande si l’élève redouble, et le motif seulement quand vous changez la réponse proposée.',
            ],
        ],
        [
            'titre' => 'Modifier les classes à la chaîne, sans attendre',
            'icone' => 'fa-chalkboard',
            'texte' => 'La fenêtre de modification d’une classe s’ouvre aussitôt et se présente plus clairement. « Enregistrer et modifier la suivante » passe directement à la classe d’après, et Ctrl+Entrée enregistre.',
            'permissions' => ['classes.edit'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/classes-fenetre-avant.webp',
                'apres' => 'images/nouveautes/2026-10/classes-fenetre-apres.webp',
                'format' => 'bureau',
                'legende' => 'Une fenêtre plus lisible, et un bouton pour enchaîner sur la classe suivante.',
            ],
        ],
        [
            'titre' => 'L’étape suivante ne se confond plus avec une confirmation',
            'icone' => 'fa-route',
            'texte' => 'Après une action, KLASSCI vous indique l’étape suivante sans vous laisser croire qu’elle est faite. Si elle se fait sur la page où vous êtes, un bandeau discret vous le dit. Sinon, une fenêtre « Et maintenant ? » propose d’ouvrir la page. Les messages ne gardent plus les étapes déjà faites par un collègue.',
            'permissions' => ['paiements.create', 'paiements.validate', 'inscriptions.validate'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/etape-suivante-apres.webp',
                'format' => 'bureau',
                'legende' => 'Après la validation du paiement : l’étape suivante attend sur sa page, rien n’est fait à votre place.',
            ],
        ],
        [
            'titre' => 'Deux corrections d’affichage dans les inscriptions',
            'icone' => 'fa-wand-magic-sparkles',
            'texte' => 'Dans le panneau d’une demande en ligne, le bouton « J’ai joint la famille : confirmer le contact » n’est plus coupé : il passe à la ligne. Sur la fiche d’une inscription, le type s’écrit « Première inscription » au lieu de « Première_inscription ».',
            'permissions' => ['inscriptions.candidatures.view', 'inscriptions.view'],
            'captures' => [
                'avant' => 'images/nouveautes/2026-10/demandes-encart-avant-v2.webp',
                'apres' => 'images/nouveautes/2026-10/demandes-encart-apres-v2.webp',
                'format' => 'telephone',
                'legende' => 'Le bouton de confirmation du contact se lit en entier.',
            ],
        ],
        [
            'titre' => 'Aide : Nanan vous guide',
            'icone' => 'fa-life-ring',
            'si' => 'aide',
            'texte' => 'Le bouton « Aide » ouvre une conversation avec Nanan : un problème, une question « comment faire », une idée, ou le suivi de vos demandes. Si Nanan ne trouve pas, elle prépare la demande au support, capture de la page comprise, et vous êtes averti quand le support répond.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/aide-nanan.webp',
                'format' => 'bureau',
                'legende' => 'Quatre choix, ou une question tapée directement.',
            ],
        ],
        [
            'titre' => 'Les réclamations de notes',
            'si' => 'reclamations',
            'icone' => 'fa-scale-balanced',
            'texte' => 'Un élève peut contester une note, avec la photo de sa copie. L’enseignant donne son avis, l’école tranche, et la note est corrigée ou maintenue avec un motif. Tout se suit sur une seule page.',
            'permissions' => ['notes.reclamations.traiter', 'identity.teach'],
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/reclamations-notes.webp',
                'format' => 'bureau',
                'legende' => 'Ce qui attend votre décision, ce qui attend l’enseignant, et ce qui a été tranché.',
            ],
        ],
        [
            'titre' => 'Contester une note',
            'si' => 'reclamations',
            'icone' => 'fa-scale-balanced',
            'texte' => 'Depuis « Mes notes » ou « Mes réclamations », vous pouvez contester une note en expliquant pourquoi, avec la photo de votre copie. Vous suivez la réponse au même endroit.',
            'permissions' => ['notes.reclamations.create_own'],
        ],
        [
            'titre' => 'Des notifications plus claires',
            'icone' => 'fa-bell',
            'texte' => 'La page des notifications montre d’abord ce qui vous attend, puis vos notifications regroupées par jour, avec des filtres en un clic. Marquer comme lu ou supprimer ne recharge plus la page.',
            'captures' => [
                'apres' => 'images/nouveautes/2026-10/notifications.webp',
                'format' => 'bureau',
                'legende' => 'Les compteurs du haut ouvrent la liste filtrée.',
            ],
        ],
        [
            'titre' => 'Nanan fait davantage pour vous',
            'icone' => 'fa-wand-magic-sparkles',
            'texte' => 'Sur simple demande, Nanan prépare et vous validez : valider des inscriptions, annuler un versement par un avoir, corriger une note, créer une évaluation, générer des bulletins, ajouter ou modifier des classes, préparer une année universitaire, requalifier des régularisations en examen, modifier ou retirer un élément d’une maquette LMD. Rien ne change sans votre clic sur « Valider ».',
            'permissions' => ['admin.access', 'identity.school_manager', 'identity.registrar', 'identity.direct_studies'],
        ],
        [
            'titre' => 'Les bulletins se génèrent même si vous quittez la page',
            'icone' => 'fa-file-pdf',
            'texte' => 'La génération des bulletins d’une classe et le PDF groupé continuent en arrière-plan. La progression dit combien d’élèves restent et le temps estimé ; une génération interrompue se relance depuis l’écran déjà rempli.',
            'permissions' => ['admin.access', 'identity.direct_studies', 'identity.registrar', 'identity.registrar_clerk'],
        ],
        [
            'titre' => 'Une fiche de réinscription qui dit quoi faire',
            'icone' => 'fa-user-check',
            'texte' => 'La fiche commence par le verdict (autorisée, bloquée, possible par dérogation, déjà inscrit) et les actions qui vont avec. La décision de passage se prend sur la moyenne annuelle du bulletin.',
            'permissions' => ['admin.access', 'identity.direct_studies', 'identity.registrar', 'identity.registrar_clerk', 'identity.enrollment_officer'],
        ],
        [
            'titre' => 'Choisir l’année d’une inscription',
            'icone' => 'fa-calendar-days',
            'texte' => '« Accepter et inscrire » et « Réinscrire » proposent l’année de l’inscription, places recomptées pour l’année choisie. L’année en cours s’affiche aussi dans la barre du haut, en orange si elle est terminée.',
            'permissions' => ['inscriptions.candidatures.view', 'reinscriptions.demandes.view'],
        ],
        [
            'titre' => 'Le lieu du rendez-vous est annoncé',
            'icone' => 'fa-location-dot',
            'texte' => 'Un nouveau réglage « Lieu du rendez-vous » s’imprime sur la convocation et part dans l’e-mail et le WhatsApp envoyés aux familles.',
            'permissions' => ['inscriptions.rdv.manage'],
        ],
        [
            'titre' => 'Des pages plus rapides',
            'icone' => 'fa-gauge-high',
            'texte' => 'Feuilles de style gardées par le navigateur, listes des étudiants, classes, relances et fiche étudiant allégées : la plupart des pages s’ouvrent nettement plus vite, sans rien changer à ce qu’elles affichent.',
        ],
    ],
];
