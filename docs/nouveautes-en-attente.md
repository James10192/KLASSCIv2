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

- 2026-11-30 · #1841 · Recherche de rendez-vous plus stable en cas de surcharge et navigation allégée ; captures et annonce après recette presentation.
- 2026-11-30 · #1842 · Centre de contrôle technique ADC enrichi (superAdmin uniquement) ; documenter le mode incident après recette presentation.

- 2026-11-30 · #1844 · Actualisations de la navbar regroupées et historique des rendez-vous robuste aux filtres invalides ; captures et annonce après recette presentation.
- 2026-12-01 · Recherche caisse · Saisie et filtres plus stables en cas de surcharge, recherche par fragments et anciennes dettes conservée, erreur explicite et nouvelle tentative ; captures et annonce après recette presentation.
- 2026-12-01 · Recherche caisse #1854 · Extraction du sélecteur dans un composant dédié ; même recherche, mêmes filtres et même parcours de paiement ; capture et annonce avec le correctif de surcharge.
- 2026-12-01 · Inscriptions · Actualisations collectives sans rafales HTTP, conservation du défilement et avertissement en cas de surcharge ; capture et annonce après recette presentation.
- 2026-12-01 · Reçus PDF · Préparation partagée du logo et de la ventilation entre exemplaires, présentation et données inchangées ; capture et annonce après recette presentation.

- 2026-12-01 · Reçus PDF #1836 · Typographie en points et adaptation à une page A4, recette impression et annonce à effectuer.

- 2026-12-01 · #1836 · Paramètres d'impression du reçu A4 : aperçu fictif, polices et espacements configurables, adaptation au contenu, navigation clavier et sauvegarde protégée ; captures et annonce publique après recette presentation.

- 2026-12-01 · Authentification · Actualisation CSRF seulement sur onglet visible ou soumission explicite, sans requêtes inutiles en arrière-plan ; recette connexion et récupération de mot de passe avant annonce.

- 2026-12-01 · Authentification · Délai borné de 5 secondes pour le GET CSRF afin de ne pas bloquer le formulaire en cas de réseau indisponible ; recette connexion avant annonce.

- 2026-12-01 · Reçus PDF #1836 · Harmonisation du reçu A4 : grille allégée, horodatages sur ligne dédiée, en-tête aéré, séparation des exemplaires et hiérarchie typographique adaptative ; captures réelles avant propagation.

- 2026-12-01 · Reçus PDF · Contraste titre et logo, tailles par défaut relevées et filigrane limité à sa copie ; revue de PDF normal/grand et impression à réaliser.

- 2026-12-01 · Reçus PDF · Aperçu et impression partagent le moteur adaptatif ; niveau d'ajustement affiché, préférences conservées, recette avant annonce.

- 2026-12-01 · Reçus PDF #1836 · Deux demi-pages A4 remplies jusqu'aux marges, bande centrale de découpe >=8 mm et adaptation contrôlée par la géométrie réelle ; recette impression avant annonce.

- 2026-12-01 · Reçus PDF #1836 · Retour au bandeau institutionnel PDF commun, répartition des espaces dans les sections et montant mieux hiérarchisé ; contrôle physique des PDF courts et chargés, recette réelle avant annonce.

- 2026-12-01 · Recherche globale · Saisie temporisée, résultats obsolètes neutralisés et absence de relance automatique après surcharge ; recette desktop et mobile avant annonce.

- 2026-12-01 · Caisse mobile · Recherche plus stable, erreur distincte d'une liste vide et nouvelle tentative sans rechargement ; recette mobile et paiement depuis une fiche avant annonce.

- 2026-12-01 · Caisse desktop/mobile · Chargement initial seulement de la variante visible, première activation au redimensionnement, saisie préservée ; recette sur presentation avant annonce.

- 2026-12-01 · #1917 · Le filtre des réinscriptions distingue correctement les dossiers soldés et impayés ; recette des deux filtres sur presentation et annonce FR/EN avant propagation.

- 2026-12-01 · Résultats BTS #1923 · Rang affiché sur l'effectif réel de la cohorte classée, même en mode toutes classes et sur les pages suivantes ; captures desktop/mobile et annonce FR/EN après recette presentation.

- 2026-12-01 · Réinscriptions groupées · Liste des étudiants chargée à l’ouverture, avec état de chargement et nouvelle tentative ; recette et annonce FR/EN avant propagation.

- 2026-12-03 · #1945 · Prises en charge Mairie et Conseil régional : nouveaux moyens de paiement et droit dédié, sélecteurs premium, validation, suivi par frais et état financier PDF ; captures et annonce après recette presentation.
- 2026-12-03 · #1945 · Situation financière des classes, détail étudiant, PDF et Excel : versements nets des collectivités distingués ; recette et annonce après presentation.
- 2026-12-03 · #1945 · Souscription optionnelle avec prise en charge : numéro de reçu et motif du frais ; contrôles de droits et traitement groupé des audiences en préinscription.
- 2026-12-03 · #1950 · Reliquats : montants nets par collectivité sur la dette d'origine dans le dialogue de caisse, la fiche étudiant et le PDF financier ; recette avant annonce.
- 2026-12-03 · #1950 · Admission configurable : sélecteur premium filtré, règlement collectivités réservé aux agents habilités à la validation immédiate, mode affiché dans le dossier payé ; recette avant annonce.
- 2026-12-03 · #1950 · File des admissions : recherche et filtres AJAX, défilement incrémental avec bouton Charger plus et repli HTML ; recette avant annonce.
