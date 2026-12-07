# Recette de livraison — décembre 2026

Brouillon : ne pas propager avant validation des preuves. Base installée sur presentation : 344e1d59f015b3304476c29c0abeb0a33feb55cf. CI post-fusion 5/5 ; PHP 8.3.37, Laravel 12.74.0, stockage OK, GET login 200. Retour administrateur favorable mais non exhaustif. Les 22 lignes du registre restent ouvertes.

| Groupe | Preuve à joindre (données fictives, sans informations personnelles) |
| --- | --- |
| Caisse | Recherche desktop/mobile, erreur de surcharge et nouvelle tentative, préservation saisie et anciennes dettes |
| Reçus A4 | PDF court et chargé, deux exemplaires, bande de découpe, aperçu paramètres et impression |
| Recherche et rendez-vous | Spotlight desktop/mobile, filtres de rendez-vous, réponses obsolètes |
| Inscriptions | Actualisation collective, défilement conservé |
| Réinscriptions | Soldé/impayé, ouverture de liste groupée et état de chargement |
| Résultats BTS | Toutes classes, page suivante, rang et effectif de cohorte |
| Connexion | Formulaire et récupération, contrôle du renouvellement borné (preuve réseau) |
| Centre de contrôle | Recette superAdmin uniquement, aucune capture technique publique |

Les captures avant/après se prennent au même cadrage. L'ancien état doit provenir d'une version réellement exécutée sur un environnement de recette isolé, jamais d'une reconstitution graphique. Ne pas revenir en arrière sur presentation ni utiliser de données d'école nominatives. Les captures manquantes ne sont pas inventées. La PR klassci-landing #62 est un brouillon FR/EN (commit 90c76932b4c7cf29665e09f8bff89086003cb25d), pas une publication. Finaliser les images, puis publier le changelog, renseigner le SHA effectif et solder le registre avant propagation.

UIC : procédure séparée (migrations à inventorier). Aucun déploiement physique école via GitHub seul.

## Complément du 07/12
La base presentation a évolué à 4d15861 via #1950 : six annonces supplémentaires sur les prises en charge des collectivités, les reliquats, les états financiers et les admissions. Les intégrer dans la communication FR/EN ; ne pas présenter ces parcours comme vérifiés par les captures du lot précédent. Sept visuels du lot précédent reçus, pas encore intégrés dans Git ; la recette et le registre restent ouverts. Nouveau correctif JWT en cours sur branche dédiée.

## Décision de livraison du 07/12/2026
Le mainteneur a demandé de poursuivre la propagation avec les captures déjà reçues (« il faut continuer ainsi tu vas propager je pense que c'est déjà bon », puis « continuer »). Exception de communication pour ce lot uniquement : les annonces textuelles sont soldées dans la PR #1953 et le changelog FR/EN a été fusionné sur master dans klassci-landing #62, commit 006534a80da0d03ed64ac52ed330b6317ae6fcc9. Les sept visuels reçus (six captures bureau, un reçu A4) ne sont pas encore intégrés dans les deux dépôts ; aucun visuel n'est inventé. Les compléments visuels, les captures de #1950, la recette des nouveaux parcours et les mesures de performance restent à documenter. Ne pas assimiler le solde du registre à une recette exhaustive. Maintenir la garde de propagation inchangée. La version physique du serveur presentation connue est 344e1d59 ; recontrôler le SHA installé avant diffusion. UIC reste hors propagation générale.

### Archive des 28 annonces textuelles soldées par #1953

1. 2026-11-30 · #1841 · Recherche de rendez-vous plus stable en cas de surcharge et navigation allégée ; captures et annonce après recette presentation.
2. 2026-11-30 · #1842 · Centre de contrôle technique ADC enrichi (superAdmin uniquement) ; documenter le mode incident après recette presentation.
3. 2026-11-30 · #1844 · Actualisations de la navbar regroupées et historique des rendez-vous robuste aux filtres invalides ; captures et annonce après recette presentation.
4. 2026-12-01 · Recherche caisse · Saisie et filtres plus stables en cas de surcharge, recherche par fragments et anciennes dettes conservée, erreur explicite et nouvelle tentative ; captures et annonce après recette presentation.
5. 2026-12-01 · Recherche caisse #1854 · Extraction du sélecteur dans un composant dédié ; même recherche, mêmes filtres et même parcours de paiement ; capture et annonce avec le correctif de surcharge.
6. 2026-12-01 · Inscriptions · Actualisations collectives sans rafales HTTP, conservation du défilement et avertissement en cas de surcharge ; capture et annonce après recette presentation.
7. 2026-12-01 · Reçus PDF · Préparation partagée du logo et de la ventilation entre exemplaires, présentation et données inchangées ; capture et annonce après recette presentation.
8. 2026-12-01 · Reçus PDF #1836 · Typographie en points et adaptation à une page A4, recette impression et annonce à effectuer.
9. 2026-12-01 · #1836 · Paramètres d'impression du reçu A4 : aperçu fictif, polices et espacements configurables, adaptation au contenu, navigation clavier et sauvegarde protégée ; captures et annonce publique après recette presentation.
10. 2026-12-01 · Authentification · Actualisation CSRF seulement sur onglet visible ou soumission explicite, sans requêtes inutiles en arrière-plan ; recette connexion et récupération de mot de passe avant annonce.
11. 2026-12-01 · Authentification · Délai borné de 5 secondes pour le GET CSRF afin de ne pas bloquer le formulaire en cas de réseau indisponible ; recette connexion avant annonce.
12. 2026-12-01 · Reçus PDF #1836 · Harmonisation du reçu A4 : grille allégée, horodatages sur ligne dédiée, en-tête aéré, séparation des exemplaires et hiérarchie typographique adaptative ; captures réelles avant propagation.
13. 2026-12-01 · Reçus PDF · Contraste titre et logo, tailles par défaut relevées et filigrane limité à sa copie ; revue de PDF normal/grand et impression à réaliser.
14. 2026-12-01 · Reçus PDF · Aperçu et impression partagent le moteur adaptatif ; niveau d'ajustement affiché, préférences conservées, recette avant annonce.
15. 2026-12-01 · Reçus PDF #1836 · Deux demi-pages A4 remplies jusqu'aux marges, bande centrale de découpe >=8 mm et adaptation contrôlée par la géométrie réelle ; recette impression avant annonce.
16. 2026-12-01 · Reçus PDF #1836 · Retour au bandeau institutionnel PDF commun, répartition des espaces dans les sections et montant mieux hiérarchisé ; contrôle physique des PDF courts et chargés, recette réelle avant annonce.
17. 2026-12-01 · Recherche globale · Saisie temporisée, résultats obsolètes neutralisés et absence de relance automatique après surcharge ; recette desktop et mobile avant annonce.
18. 2026-12-01 · Caisse mobile · Recherche plus stable, erreur distincte d'une liste vide et nouvelle tentative sans rechargement ; recette mobile et paiement depuis une fiche avant annonce.
19. 2026-12-01 · Caisse desktop/mobile · Chargement initial seulement de la variante visible, première activation au redimensionnement, saisie préservée ; recette sur presentation avant annonce.
20. 2026-12-01 · #1917 · Le filtre des réinscriptions distingue correctement les dossiers soldés et impayés ; recette des deux filtres sur presentation et annonce FR/EN avant propagation.
21. 2026-12-01 · Résultats BTS #1923 · Rang affiché sur l'effectif réel de la cohorte classée, même en mode toutes classes et sur les pages suivantes ; captures desktop/mobile et annonce FR/EN après recette presentation.
22. 2026-12-01 · Réinscriptions groupées · Liste des étudiants chargée à l’ouverture, avec état de chargement et nouvelle tentative ; recette et annonce FR/EN avant propagation.
23. 2026-12-03 · #1945 · Prises en charge Mairie et Conseil régional : nouveaux moyens de paiement et droit dédié, sélecteurs premium, validation, suivi par frais et état financier PDF ; captures et annonce après recette presentation.
24. 2026-12-03 · #1945 · Situation financière des classes, détail étudiant, PDF et Excel : versements nets des collectivités distingués ; recette et annonce après presentation.
25. 2026-12-03 · #1945 · Souscription optionnelle avec prise en charge : numéro de reçu et motif du frais ; contrôles de droits et traitement groupé des audiences en préinscription.
26. 2026-12-03 · #1950 · Reliquats : montants nets par collectivité sur la dette d'origine dans le dialogue de caisse, la fiche étudiant et le PDF financier ; recette avant annonce.
27. 2026-12-03 · #1950 · Admission configurable : sélecteur premium filtré, règlement collectivités réservé aux agents habilités à la validation immédiate, mode affiché dans le dossier payé ; recette avant annonce.
28. 2026-12-03 · #1950 · File des admissions : recherche et filtres AJAX, défilement incrémental avec bouton Charger plus et repli HTML ; recette avant annonce.


## Régularisation du contrôle historique — 07/12/2026

Les sept références école ont été avancées au SHA 85659dea95fb04f8a4de5c3a7e73c13a0fc944f9. La CI de propagation a échoué sur la même omission de trailer dans chaque plage. Le registre annonces est vert pour les sept. Les SHA temporaires bdd9c824… et 2c35df25… sont générés par les tests négatifs isolés, et non des commits de livraison.

Attestation rétrospective bornée à **4d15861abdc38d01d08269ed1f5284b7d625809f** (#1950). Base : 344e1d59f015b3304476c29c0abeb0a33feb55cf ; candidat : c393f3e7e38c4abd65197370736a143ceab48684 ; arbre commun candidat/merge : 7aab4e43cf4cc5fa1a37445f33fb2bc9aa0b6036. Le compare candidat → merge ne présente aucun fichier modifié. Preuves : [hygiène PR](https://github.com/James10192/KLASSCIv2/actions/runs/47125801424), [Laravel](https://github.com/James10192/KLASSCIv2/actions/runs/47125737091), [sécurité](https://github.com/James10192/KLASSCIv2/actions/runs/47125737078), [CI post-fusion](https://github.com/James10192/KLASSCIv2/actions/runs/47130207743) : frais, unitaires, schémas MySQL/MariaDB et MailPulse verts, garde Performance rouge faute de trailer. La PR portait un verdict différé ; ne pas le convertir en mesure ou recette acquise. Restent #1934, #1944, #1951 et les mesures LWS. L'attestation contrôle SHA, parents, arbre et format canonique ; aucune dérogation pour les nouveaux commits, aucun force-push ni règle GitHub désactivée. La garde reste bloquante pour tout autre trailer absent/invalide.

Recette du correctif CI : rejouer intégralement les plages 3722125..85659dea et 800b3fab..85659dea, et tester un nouveau merge sans trailer (échec attendu) puis avec trailer (succès attendu). Les anciens runs rouges sont conservés comme historique ; seuls les nouveaux contrôles peuvent valider la régularisation. Ne pas annoncer une installation sur LWS avant vérification réelle des serveurs.
