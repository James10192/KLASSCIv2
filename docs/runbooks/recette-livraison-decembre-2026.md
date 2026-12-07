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
