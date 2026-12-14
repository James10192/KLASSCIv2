# Chronologie des inscriptions et des documents

Relevé sur presentation, ceb6726fe. La recherche par motif repère des candidats, elle ne démontre pas à elle seule une anomalie métier.

| Consommateur | Décision et vérification |
|---|---|
| ESBTPStudentController, LigneEtudiantMobile | Grouper les dossiers de la page, utiliser les périodes déjà chargées pour la dernière classe connue et signaler les doublons courants. Vérifier ParcoursMobileTest. |
| FicheNotesController | Trier les blocs par calendrier. Conserver les identifiants explicites pour toute écriture des notes. |
| EtudiantAcademicJourneyPresenter | Les transitions utilisent start_date. Examiner séparément les transferts et les spécialisations à date égale avant de toucher aux départages internes. |
| LmdCreditWalletService | Le tri sur annee_universitaire_id précède syncBulletins, qui peut écrire dans le registre. Ne pas réordonner les mouvements sans comparer les deltas et les annulations sur un jeu anonymisé. |
| ESBTPLMDBulletinExportController | Le tri classe, année, semestre, étudiant stabilise un lot. Vérifier la pagination et la sélection avant de changer la clé. |
| ESBTPFiliereController, BtsOrientationTargetController, CLIBtsTroncCommunController, SeedOrientationTargets | Quatre tris annuels par identifiant. Vérifier les cibles explicites et les créations par lot avant modification. |
| CLIComptabiliteController | Le regroupement par année et statut reste inchangé. Valider le contrat de restitution avec les consommateurs CLI. |
| EligibiliteReinscription | Le dossier intermédiaire terminé doit continuer à bloquer une reprise incorrecte. Conserver ClassesDeReinscription et la tolérance financière. |
| ESBTPInscription::precedantAnnee | Cas de même date soumis à la règle de redoublement et aux dossiers annulés. Aucun changement financier ou de droits déduit du tri documentaire. |

Les listes personnalisées, le portail, les exports, Nanan Connect et les rapports d’effectifs doivent encore être contrôlés sur des données représentatives. Aucun script de réparation des dossiers n’est associé à cette revue.
