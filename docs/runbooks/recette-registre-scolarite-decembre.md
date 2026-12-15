# Registre des annonces de scolarité du 9 au 14 décembre 2026

Brouillon pour validation. Les numéros ci-dessous suivent les 90 puces du [registre figé](https://github.com/James10192/KLASSCIv2/blob/c88fd821f74955166f767276850e951413a27d20/docs/nouveautes-en-attente.md). Aucun solde automatique. Les textes publics excluent les références internes. Appliquer les permissions du parcours avant affichage.

## Provenance établie par différence du registre

| Lignes | Fusion | Base | Version intégrée | CI du candidat initial |
|---|---|---|---|---|
| 1–1 | #2053 | dd7171cfb6cf4704ffeeae8dcedfd8f7a7c4cc2c | 55d8402ef409fffd746295c55ce3fd0ec05e5afd | [Laravel CI](https://github.com/James10192/KLASSCIv2/actions/runs/49499745387) |
| 2–3 | #2037 | a83fe451c97bf77acec3b6d2d71ccc435bb2d1dd | 095dc4e41a7f82e358ab658afd0a7af6b63bd65a | [Laravel CI](https://github.com/James10192/KLASSCIv2/actions/runs/49287075804) |
| 4–6 | #2036 | 1c81bc1c4a3a99e954eabe71fc52780822754215 | a83fe451c97bf77acec3b6d2d71ccc435bb2d1dd | [Laravel CI](https://github.com/James10192/KLASSCIv2/actions/runs/49282574380) |
| 7–8 | #2035 | 4c88b8286680d00c6e6bc226a1c119c5b3403dcd | 1c81bc1c4a3a99e954eabe71fc52780822754215 | [Laravel CI](https://github.com/James10192/KLASSCIv2/actions/runs/49264109586) |
| 9–90 | #2033 | ba0d528b27409f8464a760a67af361b08f62b701 | 4c88b8286680d00c6e6bc226a1c119c5b3403dcd | [Laravel CI](https://github.com/James10192/KLASSCIv2/actions/runs/49054829607) |

La CI de chaque PR indique le contexte de validation. Elle ne certifie pas chaque scénario. Les suites ci-dessous sont des vérifications partielles. Pour les écrans concernés, conserver le même rôle, les mêmes données fictives et le même cadrage sur les deux versions. Contrôler les largeurs 390, 768, 1024 et 1440 px, les erreurs console, les réponses réseau, les permissions et le contenu des PDF. Conserver les PNG et le rapport avant conversion WebP.

La ligne 84 est dépassée pour les attestations historiques depuis #2051. Ne pas annoncer une exclusion générale des inscriptions terminées. Conserver la mention du suivi des notes avec le groupe 8. Pour le groupe 4, [captures Chromium de #2052](https://github.com/James10192/KLASSCIv2/actions/runs/49495158271/artifacts/16858085384) sur la préparation seulement. Vérifier les PDF séparément. Éviter de répéter les annonces déjà publiées dans #2057.

## 1. Frais et listes de classe

Lignes 1.

**FR** La fiche signale les souscriptions manquantes. Vous pouvez régénérer les frais sans quitter la page, consulter le PDF et exporter les classes avec leurs filtres.

**EN** Missing fee subscriptions are flagged. Refresh fees in place, preview the PDF and export classes with the current filters.

**Recette à documenter** Comparer une souscription absente et une active, vérifier la liste filtrée dans le PDF et le classeur.

- [PermissionsDocumentsClasseTest.php](../../tests/Feature/Classes/PermissionsDocumentsClasseTest.php)
- [LmdInscriptionYearScopeTest.php](../../tests/Feature/Frais/LmdInscriptionYearScopeTest.php)
- [DocumentPermissionsRoutesTest.php](../../tests/Feature/Security/DocumentPermissionsRoutesTest.php)

## 2. Correction des inscriptions terminées

Lignes 2, 3.

**FR** Vous pouvez corriger un dossier terminé avec les droits requis sans le rouvrir. La feuille de notes propose quatre colonnes même sans évaluation.

**EN** Authorised staff can correct completed enrolments without reopening them. The grade sheet starts with four columns even when there are no assessments.

**Recette à documenter** Contrôler le statut avant et après correction, ouvrir le classeur vide.

- [RegenerationMontantsFraisTest.php](../../tests/Feature/Frais/RegenerationMontantsFraisTest.php)
- [FormatFeuilleViergeA4Test.php](../../tests/Feature/Notes/FormatFeuilleViergeA4Test.php)
- [NotesExcelExportTest.php](../../tests/Feature/Notes/NotesExcelExportTest.php)

## 3. Suivi des montants attendus

Lignes 4-6.

**FR** Le suivi par classe, catégorie et inscription retient les souscriptions actives. Les dossiers sans montant dû ne gonflent plus le nombre d’étudiants à jour. Un frais obligatoire manquant est signalé séparément.

**EN** Class, category and enrolment totals include active subscriptions. Records with no amount due no longer inflate the count of students up to date. Missing compulsory fees are flagged separately.

**Recette à documenter** Rapprocher totaux, détail et export avec montant nul, abonnement inactif et frais obligatoire absent.

- [SituationFinanciereClassesTest.php](../../tests/Feature/Comptabilite/SituationFinanciereClassesTest.php)

## 4. Documents de scolarité

Lignes 7, 8, 75, 79, 84, 87, 88.

**FR** Choisissez le dossier sur la fiche et vérifiez le PDF avec sa photo ou son avatar. Après la fin de l’année, l’attestation emploie le passé. Préparation et impression dépendent de droits distincts. Un dossier historique reste soumis à validation.

**EN** Select the enrolment and check the PDF with its photo or avatar. Attendance letters use the past tense after the academic year ends. Preparation and printing require separate permissions. Historical records still require validation.

**Recette à documenter** Comparer le dernier jour et le lendemain, réserve, lieu, photo et avatar. Essayer un dossier historique validé puis incomplet, avec et sans impression.

- [ScolariteDocumentsRolesTest.php](../../tests/Feature/Scolarite/ScolariteDocumentsRolesTest.php)
- [StudentDocumentPhotoResolverTest.php](../../tests/Unit/Photos/StudentDocumentPhotoResolverTest.php)
- [DocumentPrintGuardTest.php](../../tests/Unit/Services/DocumentPrintGuardTest.php)

## 5. Régularisation LMD

Lignes 9, 65, 66.

**FR** Les corrections simultanées sont vérifiées successivement. Les conflits de période sont signalés et un recalcul en échec annule le retrait de la moyenne. Les crédits suivent la règle de compensation applicable.

**EN** Concurrent changes are checked in sequence. Conflicting periods are flagged and a failed recalculation rolls back removal of the average. Credits follow the applicable compensation rule.

**Recette à documenter** Simuler deux écritures, un alias de période, un échec de recalcul et la désactivation de la compensation.

- [RegularisationNotesLmdTest.php](../../tests/Feature/API/CLI/RegularisationNotesLmdTest.php)
- [LMDBulletinServiceCompensationTest.php](../../tests/Unit/Services/LMD/LMDBulletinServiceCompensationTest.php)
- [LmdBulletinProjectionServiceCompensationTest.php](../../tests/Unit/Services/LMD/LmdBulletinProjectionServiceCompensationTest.php)

## 6. Évaluations et emploi du temps

Lignes 10-16.

**FR** Lorsqu’une évaluation change, le système vérifie les notes liées avant de déplacer, modifier ou supprimer les données. Une proposition devenue obsolète est refusée.

**EN** Linked marks are checked when an assessment is moved, changed or deleted. Outdated proposals are rejected.

**Recette à documenter** Modifier le barème depuis deux sessions et contrôler les notes liées après déplacement et refus.

- [DeplacementDePeriodeEnLotTest.php](../../tests/Feature/Notes/DeplacementDePeriodeEnLotTest.php)
- [RecalculApresChangementDePonderationTest.php](../../tests/Feature/Notes/RecalculApresChangementDePonderationTest.php)
- [RecalculApresDeplacementTest.php](../../tests/Feature/Notes/RecalculApresDeplacementTest.php)

## 7. Saisie et import des notes

Lignes 17-25.

**FR** La saisie individuelle, groupée ou importée vérifie le dossier et la période avant enregistrement. Les corrections concurrentes sont prises en compte.

**EN** Individual, bulk and imported marks are checked against the enrolment and period before saving. Concurrent edits are taken into account.

**Recette à documenter** Comparer la saisie rapide et un import Excel sur une ligne modifiée entre lecture et validation.

- [CorrectionDeNotesCliTest.php](../../tests/Feature/Notes/CorrectionDeNotesCliTest.php)
- [FicheNotesExcelAllerRetourTest.php](../../tests/Feature/Notes/FicheNotesExcelAllerRetourTest.php)
- [NoteAjaxErrorHandlingTest.php](../../tests/Feature/Notes/NoteAjaxErrorHandlingTest.php)
- [NoteBulkSemesterSqlRegressionTest.php](../../tests/Feature/Notes/NoteBulkSemesterSqlRegressionTest.php)

## 8. Droits et recalcul

Lignes 26, 86.

**FR** Le suivi des notes est accessible sans passer par le tableau de bord. Consulter le suivi des notes et forcer un recalcul sont deux actions distinctes. Le retrait de moyennes sans note protège les bulletins publiés ou signés.

**EN** Staff can access grade tracking directly. Viewing grade progress and forcing recalculation are separate actions. Removing averages without marks protects published or signed reports.

**Recette à documenter** Vérifier les refus avec un compte en lecture et un bulletin signé.

- [RetraitMoyennesConcurrenceTest.php](../../tests/Feature/Bts/RetraitMoyennesConcurrenceTest.php)
- [SuppressionMoyennesSansNoteTest.php](../../tests/Feature/Bts/SuppressionMoyennesSansNoteTest.php)
- [CouvertureEndpointTest.php](../../tests/Feature/AcademicPilotage/CouvertureEndpointTest.php)

## 9. Absences par semestre

Lignes 27, 28.

**FR** Les heures suivent le semestre de la séance. Le relevé fusionné remplace l’appel initial et les corrections manuelles restent prioritaires.

**EN** Hours follow the session’s semester. Merged attendance replaces the initial roll call and manual corrections take precedence.

**Recette à documenter** Comparer deux semestres, une séance fusionnée et une correction manuelle dans le total annuel.

- [LMDBulletinServiceNotesEtPeriodesTest.php](../../tests/Unit/Services/LMD/LMDBulletinServiceNotesEtPeriodesTest.php)

## 10. Génération des bulletins LMD

Lignes 29, 30, 32, 52, 53.

**FR** Sélectionnez une référence approuvée pour un bulletin ou un groupe. La sélection est conservée à la reprise et les cohortes incompatibles sont refusées.

**EN** Select an approved reference for one report or a batch. The selection is retained on retry and incompatible cohorts are rejected.

**Recette à documenter** Choisir une référence sur une deuxième page, reprendre le lot et essayer une autre cohorte.

- [AcademicReferenceLmdTest.php](../../tests/Feature/LMD/AcademicReferenceLmdTest.php)
- [OfficialDocumentHttpTest.php](../../tests/Feature/LMD/OfficialDocumentHttpTest.php)

## 11. Contrôles du jury

Lignes 31, 44-51, 55.

**FR** Le jury vérifie les données utilisées pour les notes, les moyennes et les crédits. Si elles ont changé, une nouvelle revue peut être nécessaire.

**EN** The board checks the records underlying marks, averages and credits. Changes may require a fresh review.

**Recette à documenter** Altérer séparément un crédit, une note et la trace de génération sur données fictives et vérifier le refus.

- [LmdRetainedAggregateVerifierTest.php](../../tests/Unit/Services/LMD/LmdRetainedAggregateVerifierTest.php)
- [LmdGenerationSourceFreshnessTest.php](../../tests/Unit/Services/LmdGenerationSourceFreshnessTest.php)

## 12. Décisions du jury annuel

Lignes 33-43, 56-59.

**FR** Le jury examine les deux semestres, identifie les bulletins manquants et renouvelle les votes devenus obsolètes. Une rectification conserve le procès-verbal remplacé et répercute les décisions corrigées sur les bulletins concernés.

**EN** The board reviews both semesters, identifies missing reports and renews outdated votes. Corrections preserve the previous minutes and update the affected reports.

**Recette à documenter** Comparer un vote conservé et un vote renouvelé, un étudiant sans bulletin et deux versions du procès-verbal.

- [PreparationDuJuryTest.php](../../tests/Unit/Domain/OfficialDocuments/PreparationDuJuryTest.php)
- [JuryDecisionBulletinPersistenceTest.php](../../tests/Unit/Services/JuryDecisionBulletinPersistenceTest.php)

## 13. Références et procès-verbaux

Lignes 54, 60-64.

**FR** Les responsables habilités consultent les références et leurs approbations. Le procès-verbal distingue les règles documentées des paramètres observés à l’émission.

**EN** Authorised staff can review references and approvals. Minutes distinguish recorded rules from settings observed at issue time.

**Recette à documenter** Tester deux approbateurs distincts, la pagination et les règles affichées sur le PDF.

- [AcademicReferenceApprovalTest.php](../../tests/Feature/Bts/AcademicReferenceApprovalTest.php)
- [AcademicReferenceVersionsTest.php](../../tests/Feature/Bts/AcademicReferenceVersionsTest.php)

## 14. Moyennes BTS

Lignes 67, 69, 73, 85, 89.

**FR** Un zéro saisi reste visible. Les coefficients existants sont conservés en édition groupée. Les doublons, périodes ambiguës et coefficients manquants sont signalés.

**EN** Entered zeros remain visible. Bulk editing preserves existing weights. Duplicates, ambiguous periods and missing weights are flagged.

**Recette à documenter** Comparer zéro et champ vide, coefficient existant et absent, puis essayer une moyenne étrangère au dossier.

- [SaisieDeMoyennesCliTest.php](../../tests/Feature/Notes/SaisieDeMoyennesCliTest.php)
- [MoyennesZeroFormContractTest.php](../../tests/Unit/MoyennesZeroFormContractTest.php)

## 15. Lecture du parcours avant réinscription

Lignes 68, 70-72, 80-83, 90.

**FR** Consultez séparément les moyennes semestrielles, annuelle et de décision, avec leur origine. Le détail distingue une note absente d’un zéro. Un retour en classe laisse les conflits à vérifier.

**EN** Review semester, annual and decision averages separately with their sources. Missing marks are distinct from zeros. Conflicts remain flagged when a student returns to class.

**Recette à documenter** Comparer résultat publié et courant, rattrapage, redoublement et retour en classe avec deux moyennes contradictoires.

- [RestaurationResultatsTest.php](../../tests/Feature/Bts/RestaurationResultatsTest.php)
- [FicheReinscriptionTest.php](../../tests/Feature/Reinscription/FicheReinscriptionTest.php)
- [SyntheseMoyennesReinscriptionTest.php](../../tests/Unit/SyntheseMoyennesReinscriptionTest.php)

## 16. Réinscriptions groupées

Lignes 74, 76-78.

**FR** Les compteurs permettent de suivre les dossiers par classe et semestre sans afficher les notes individuelles. Les règles de l’établissement et les justifications des dérogations restent consultables.

**EN** Track records by class and semester without displaying individual marks. Institutional rules and reasons for exceptions remain available for review.

**Recette à documenter** Vérifier compteurs, origine et cible, puis tester une dérogation motivée et son historique.

- [ListeReinscriptionRequetesTest.php](../../tests/Feature/Performance/ListeReinscriptionRequetesTest.php)
- [MarquageRedoublementTest.php](../../tests/Feature/Reinscription/MarquageRedoublementTest.php)
