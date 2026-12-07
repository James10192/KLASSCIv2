# Rule: créer, modifier, archiver se font dans une fenêtre, sur place

## Quand s'active

Dès qu'un écran permet de créer, consulter, modifier, archiver ou supprimer quelque chose : nouvelle
page `create` / `edit`, bouton « Ajouter », formulaire déplié dans une liste, refonte d'un CRUD.

## Pourquoi

Demande de Marcel (décembre 2026) : les écoles sont souvent débordées, il faut faire **plus d'actions, plus
vite**. Un agent au guichet qui ajoute un élément ne doit perdre ni sa liste, ni ses filtres, ni sa
position. Chaque page de plus est une attente de plus sur une connexion lente.

## La règle

Le geste s'ouvre dans une fenêtre, part en AJAX, et la liste se met à jour **à l'endroit même**. Aucune
nouvelle page, aucun rechargement. Une page dédiée est une exception qui se justifie dans la PR.

| Fenêtre | Page dédiée |
|---|---|
| Une seule chose, une seule étape | Plusieurs étapes, ou plusieurs choses liées |
| Jusqu'à une dizaine de champs courts, l'essentiel visible d'emblée | Long formulaire, tableau à remplir, pièces à joindre en nombre |
| L'agent revient à sa liste aussitôt | Travail de plusieurs minutes, à reprendre ou à partager par un lien |
| Confirmer, archiver, changer un statut, consulter une fiche courte | Comparer avec d'autres données de l'écran, dossier complet (inscription, bulletin) |

Ne pas convertir en masse les pages existantes : le faire quand on touche l'écran.

## Ce que la fenêtre doit faire

1. **Aller vite.** Curseur dans le premier champ, Entrée valide, champs obligatoires d'abord, facultatifs
   repliés. Proposer ce qui se devine (code d'après le nom, date du jour).
2. **Rester sur place.** Le serveur renvoie la ligne à jour, l'écran remplace celle-là seulement. Filtres,
   pages déjà chargées et défilement ne bougent pas.
3. **Dire ce qui se passe.** Bouton bloqué pendant l'envoi, message bref après succès. Une erreur s'affiche
   **dans** la fenêtre, et la saisie reste.
4. **Ne rien faire perdre.** Cliquer à côté ne ferme pas un formulaire. Fermé par erreur (Échap, croix,
   Retour), il garde sa saisie à la réouverture ; « Annuler » la jette.
5. **Une fenêtre à la fois.** Jamais une fenêtre ouverte depuis une autre.
6. **Confirmer l'irréversible seulement.** Le texte dit l'effet réel (« Il ne sera plus proposé à la caisse »),
   le bouton porte le verbe (« Archiver »), jamais « OK ».

## Sur téléphone

- Feuille ancrée en bas, pleine largeur, une colonne, boutons d'au moins 44 px, action principale toujours
  visible en bas.
- Champs en 16 px au moins : en dessous, l'iPhone zoome à chaque saisie. Clavier adapté (`type="email"`,
  `type="tel"`, `inputmode="numeric"`).
- **Le bouton Retour ferme la fenêtre**, il ne quitte pas la page.
- À vérifier à 390 px avec un formulaire plus haut que l'écran.

## Modèle à copier

`resources/views/esbtp/organismes-financeurs/` et `public/js/organismes-financeurs.js` : `<dialog>` natif,
fiche portée par la carte, réponse JSON avec le HTML de la carte, bouton Retour, saisie conservée.
Apparence : section « Modales premium compactes » de [premium-redesign.md](premium-redesign.md).
Échanges : [ajax-no-reload-premium.md](ajax-no-reload-premium.md).

Le serveur ne change pas d'exigence : mêmes droits, mêmes validations, même journal qu'une page.

## À bloquer en revue

1. Une route `create` ou `edit` neuve pour un formulaire court.
2. Toute la liste rechargée après la modification d'une ligne.
3. Une erreur affichée derrière la fenêtre, ou une fenêtre qui se ferme sur un échec.
4. Un long parcours entassé dans une fenêtre au nom de cette règle.
5. `confirm()` ou `alert()` du navigateur.

## Sources

[NN/g, modal et non modal](https://www.nngroup.com/articles/modal-nonmodal-dialog/) ·
[NN/g, bottom sheets](https://www.nngroup.com/articles/bottom-sheet/) ·
[NN/g, fermeture accidentelle](https://www.nngroup.com/articles/accidental-overlay-dismissal/) ·
[Smashing Magazine, fenêtre ou page](https://www.smashingmagazine.com/2026/03/modal-separate-page-ux-decision-tree/)
