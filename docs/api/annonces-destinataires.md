# Recherche distante des destinataires d'annonce

GET `/esbtp/annonces/destinataires/recherche` — session web authentifiée, permission de création OU édition d'annonce (aliases historiques inclus). Limite de 60 requêtes/minute via middleware throttle. Aucune écriture ni envoi.

Paramètres : `q` texte <=100 caractères (nom, prénoms, matricule, tous les mots), `classe_id` entier optionnel, `page` 1–1000.
Réponse JSON : `{"data":[{"id":42,"label":"NOM Prénoms · MAT42","current_year":true}],"next_page":2}`. Maximum 30 lignes, `next_page:null` en fin de liste. Aucun total SQL. Ordre nom, prénoms, id. Réponse privée non mise en cache.
La population reprend les inscriptions de l'année courante, sans ajouter de filtre statut. Le filtre classe se fonde sur la dernière inscription (created_at puis id). Pas d'année courante = aucun résultat. Les sélections historiques restent visibles en édition sans ouvrir toute la population.
Le picker utilise AJAX et Choices existant, recherche après debounce 300 ms, single-flight (attend la réponse active), neutralisation des réponses anciennes et annulation uniquement au départ de la page, reprise explicite en erreur, sélection max 50, chargement progressif avec bouton. Les recherches ne déclenchent aucun envoi.
Mesurer EXPLAIN sur MariaDB/MySQL, les grands offsets et les requêtes contenant plusieurs termes; un index B-tree ne rend pas un LIKE '%mot%' gratuit. Aucun cache des résultats personnels. La recette mobile/desktop et le repli sans JS sont à valider avant fusion.