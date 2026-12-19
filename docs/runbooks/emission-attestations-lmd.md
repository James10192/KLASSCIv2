# Émettre les deux attestations LMD

## Préparer chaque école

1. Vérifier le domaine de l’école et l’année scolaire. Dans **Paramètres → Général**, contrôler le nom, le sigle, la ville, le sous-titre et le circuit de validation. Vérifier le logo et les couleurs dans **Configuration PDF**.
2. Attribuer les droits nécessaires selon les responsabilités. Le registre requiert `diplomes.view`, la saisie `diplomes.create`, le contrôle `diplomes.approve`, l’émission `diplomes.issue`, les modèles `diplomes.templates` et le paramétrage `system.manage`.
3. Dans **Registre des diplômes → Modèles**, ouvrir successivement l’authenticité et le diplôme de licence. Vérifier l’identité, le signataire, les séries de numéros distinctes, les libellés et le CEV. **Enregistrer et prévisualiser**, examiner chaque PDF, puis **Publier la version** et **Confirmer la publication** après accord de la direction. Recharger et vérifier « en service » pour chaque type. La publication sur présentation ne publie rien chez les écoles.

## Partir d’un étudiant existant

Ouvrir la fiche de l’étudiant puis **Diplômes et attestations**. Vérifier son matricule et rechercher d’abord le dossier correspondant à sa décision de jury. Un même dossier validé peut servir aux deux attestations.

- **PV commun** — Dans **Sessions et PV**, ouvrir la session correspondante ou utiliser **Nouvelle session**, puis **Créer la session**. **Déposer le PV signé**, puis **Saisir par matricule**. Indiquer la page exacte du PV.
- **Décision historique individuelle** — Depuis le registre filtré sur l’étudiant, choisir **Reprendre un ancien dossier**. Contrôler le matricule prérempli et joindre le justificatif signé en PDF, JPEG ou PNG de 12 Mo maximum.

Renseigner la décision exacte, la promotion, la date du jury, le diplôme, la spécialité et la mention selon le PV. Cliquer sur **Enregistrer le dossier**. Seule une admission validée avec un matricule unique, une date non future et une pièce conforme permet l’émission.

## Contrôler et émettre

- **Validation indépendante** par défaut. Une autre personne habilitée ouvre **Consulter le justificatif**, rapproche identité, matricule, décision et mentions, coche la confirmation et clique sur **Valider la décision**.
- **Auto-validation avec confirmation manuelle**. L’auteur habilité effectue le même rapprochement puis clique sur **Confirmer mon auto-validation**.
- **Validation automatique des dossiers complets**. La saisie par un agent habilité déclenche le contrôle. Vérifier le statut et l’historique. Une fiche incomplète ou saisie sans le droit d’approbation reste à vérifier.

En cas de divergence, utiliser **Renvoyer en correction**. Après correction, contrôler de nouveau le statut.

1. Pour chaque type demandé, cliquer sur **Aperçu** et contrôler l’état civil, le libellé du diplôme et la mise en page.
2. Cliquer une fois sur **Émettre** dans la ligne concernée. Attendre la référence avant de passer à l’autre type. Cette opération réserve un numéro et archive un original.
3. Utiliser **Voir le PDF émis**, puis **Télécharger**. Scanner le QR du PDF. Vérifier le domaine, le statut, l’école, le type, la référence et la date. Comparer l’identité sur le PDF au dossier. Ne pas partager le lien privé de vérification dans un ticket.
4. En cas de délai ou d’erreur, recharger le dossier et contrôler la référence et l’historique avant tout nouvel essai. Si l’original existe, le télécharger. Pour un incident persistant, relever l’heure, le domaine, le numéro de dossier et le type pour le support.

## Propager vers les instances de production

- Sur présentation, tester avec les dossiers fictifs réservés à cette instance. Ne transférer ni données de recette, ni compteurs, ni signatures vers les écoles.
- Vérifier le SHA fusionné, les contrôles GitHub et la recette. Exécuter `sh bin/garde-nouveautes.sh registre <SHA>` avec le SHA visé. En cas d’annonces dues, traiter le registre, la fenêtre Nouveautés et le changelog public FR/EN selon [la procédure](../../.claude/rules/changelog.md), puis relancer le contrôle.
- Confirmer les écoles cibles, sauvegarder les données et les fichiers privés et relever la version précédente. Déployer le code et les migrations sur une première école autorisée, puis vérifier le résultat et le SHA dans adminKlassci.
- Reprendre la préparation par école. Vérifier les aperçus sans consommer de numéro. Contrôler le premier original demandé et son QR avant extension aux autres écoles. En cas d’écart, suspendre la propagation et conserver les références déjà attribuées.
