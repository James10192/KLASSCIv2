# Attestations de diplôme et d’authenticité

Les routes internes utilisent le préfixe `/esbtp/diplomes`, une session authentifiée et le contrôle d’accès de l’établissement. Les formulaires POST utilisent CSRF. Les deux types acceptés sont `diplome` et `authenticite`.

| Méthode et chemin | Permission | Fonction |
|---|---|---|
| GET et POST mes-attestations | diplomes.request_own | Consulter ses originaux et son suivi, demander par dossier ou par objet libre pour une archive manquante |
| GET demandes | diplomes.view | Filtrer par matricule exact et parcourir par curseur |
| POST demandes/{demande} | diplomes.create | Rattacher un dossier du même étudiant ou transmettre une réponse |
| GET dossiers/{dossier}/apercu/{type} | diplomes.view | Produire un brouillon sans numéro officiel |
| POST dossiers/{dossier}/emettre/{type} | diplomes.view et diplomes.issue | Émettre ou retrouver l’original actif |
| GET et POST lot | diplomes.view et diplomes.issue | Préparer une sélection, puis traiter chaque dossier indépendamment |
| POST attestations/{attestation}/annuler | diplomes.view et diplomes.issue | Annuler avec motif |
| POST attestations/{attestation}/reemettre | diplomes.view et diplomes.issue | Lier un nouvel original à l’ancien avec motif |
| GET attestations/{attestation}/telecharger | diplomes.view ou diplomes.request_own pour le titulaire | Restituer le fichier privé valide et vérifié |

Le filtre de lot reprend la recherche par début du matricule, du diplôme ou de la référence du PV, la session, l’étudiant et l’état du registre. Le POST reçoit `type` et `selection[]` de 1 à 12 identifiants distincts. Une réponse JSON contient `resultats` avec le message de chaque dossier indexé par identifiant. Les erreurs de validation du formulaire entier renvoient 422 en JSON. Une demande ne déclenche aucune émission.

Le QR pointe vers GET `/verification-attestation/{jeton}` sans compte. La réponse publique limite les données à l’établissement, au type, à la référence, à la date et au statut. Un jeton inconnu ou un échec du contrôle d’intégrité renvoie 404. L’ancien QR signale l’annulation puis le remplacement sans communiquer le nouveau lien. Ce contrôle ne prouve ni l’identité du porteur ni l’équivalence du diplôme. Avant toute émission réelle, vérifier le domaine HTTPS stable de l’établissement et la conservation des archives privées et des clés.

Voir aussi [le registre](DIPLOMES_REGISTRE.md) et [les modèles](DIPLOMES_MODELES.md).

## Historique

18 décembre 2026 — Ajout des routes de demande, émission, téléchargement, annulation, remplacement et vérification publique. Aucun changement incompatible des routes existantes.
