# Prises en charge par organisme : livraison (#1951, #1954)

Fonctionnement et règles : [organismes-financeurs-raccordement.md](organismes-financeurs-raccordement.md).
Ce fichier ne suit que la livraison.

## Point de départ

Au 7 décembre 2026 au matin : catalogue et rattachement fusionnés (#1973, #1974, #1975), mode générique
coupé par un drapeau, aucun écran de saisie raccordé. Les écoles étaient à `5341dea3f`.

## Parcours couverts par #1982

| Parcours | Saisie | Contrôle serveur | Preuve |
|---|---|---|---|
| Caisse ordinateur et téléphone | oui | oui | tests + presentation (REC-99926, REC-99927) |
| Reliquats | oui | oui | tests ; sélection vue en local ; aucune ancienne dette trouvée sur presentation |
| Encaissement depuis une inscription | oui | oui | tests + navigateur local |
| Frais optionnel | oui | oui | tests |
| Admission, validation par un second agent | oui | oui | tests ; aucun dossier à l'étape du paiement sur presentation |
| Correction du mode, réconciliation | oui | oui | tests + fenêtre vue en local |
| Avoir, rejet, suppression, restauration | sans objet | oui | tests + avoir partiel sur presentation (AV-00003) |
| Situation par classe, filtres, PDF, Excel, CSV, reçus | sans objet | sans objet | tests ; sur presentation, montants nets justes, reçu et exports servis, contenu des fichiers non relu |

## Décisions

- Un seul mode, « Prise en charge », et un organisme du catalogue. Mairie et Conseil régional restent lisibles, ne sont plus proposés.
- Une promesse de financement n'est pas un versement. Les engagements non réglés restent hors périmètre.
- Une avance partielle est permise ; seul un versement sur une dette déjà couverte est refusé.
- À l'admission, la prise en charge attend un second agent. Les autres modes gardent leur validation immédiate.

## Contrôles

- Recette double moteur sur `62c724f92` : 340 tests, 1 885 assertions, sur MySQL 8.0 et sur MariaDB 10.11.
- Revue adverse : deux blocages corrigés (`1d2307564`, `426389bca`), verdict final favorable, captures en attente.
- Temps mesurés sur presentation le 7 décembre, une seule fois : situation par classe 0,5 s, liste filtrée par organisme 0,5 s, catalogue 1,5 s, reçu PDF 3,5 s, **PDF de la situation par classe 26 s**.

## Migrations

Cinq, toutes additives et rejouables sans effet : table des organismes, deux colonnes sur `esbtp_paiements`,
reprise des versements Mairie et Conseil régional, garantie de ces deux organismes. Ni montant, ni statut,
ni numéro de reçu n'est modifié.

Retour arrière : redéployer le commit précédent en laissant les colonnes en place. Ne pas annuler les
migrations dès qu'un versement « Prise en charge » existe : le nom de l'organisme serait perdu.

## Mettre une école à jour

Branche d'abord, depuis ce dépôt (refusé tant que `docs/nouveautes-en-attente.md` a une ligne ouverte) :

```bash
git push origin presentation:<école>
```

Puis l'instance, dans cet ordre :

```bash
klassci pull <école>
klassci cache:clear <école>
klassci migrate <école>
klassci permissions:fix <école>
```

Deux points à connaître avant de lancer `klassci pull` sur une école :

- tant que l'école tourne sur l'ancienne version, la commande met de côté puis **supprime** les fichiers
  modifiés à la main sur le serveur. Faire un `git status` dans le dossier de l'école avant la première mise
  à jour. Ensuite, elle les garde dans `git stash` et les nomme ;
- elle ne lance pas Composer. `composer.lock` porte deux correctifs de sécurité (jwt-library 4.2.10,
  pki-framework 1.6.4) à installer à part, presentation comprise.

Le CLI coupe à 30 secondes : s'il expire, vérifier l'état réel avant de relancer. Entre `pull` et `migrate`,
la caisse peut échouer faute de colonnes : enchaîner les deux, hors heures d'encaissement.

Sans accès CLI (hetec, ucao-benin), dans le dossier de l'instance, après une sauvegarde de la base :

```bash
git pull --ff-only origin <école>
php artisan migrate --force
php artisan optimize:clear
php bin/deploy/fix_permissions.php
```

Vérifier : `/js/paiements/financeur-picker.js` répond 200, `/login` répond 200, et
`/esbtp/organismes-financeurs` montre Mairie et Conseil régional.

## État des instances

| Instance | Branche | Serveur |
|---|---|---|
| presentation | `a1c0064ca` (fusions de #1982, #1983 et #1984) | à jour le 7 décembre 2026 à 19 h 18 UTC : cinq migrations passées, droits synchronisés, 603 versements validés et 100 723 000 FCFA avant comme après, aucune erreur nouvelle au journal ; #1983 déployée à 20 h 07 UTC |
| esbtp-yakro | `a1c0064ca` | à jour le 7 décembre, aucun versement validé avant comme après |
| usat | `a1c0064ca` | à jour : 1 445 versements validés, 143 982 000 FCFA avant comme après |
| rostan (ISLG) | `a1c0064ca` | à jour : 3 901 versements validés, 349 858 000 FCFA avant comme après |
| esbtp-abidjan | `a1c0064ca` | à jour : 3 119 versements validés, 334 676 000 FCFA avant comme après |
| ephrata | `a1c0064ca` | **non mis à jour** : fusion ancienne restée en conflit sur `CHANGELOG.md`, à régler dans cPanel |
| hetec, ucao-benin | `a1c0064ca` | **non mis à jour** : pas d'accès CLI |
| uic | `dfba72e7d`, 565 commits de retard | lot séparé, migrations à inventorier |

## Reste à faire

- [x] Recette et captures sur presentation, hors reliquats et admissions
- [x] Annonce dans la fenêtre Nouveautés et au changelog public FR et EN
- [x] Branches des sept écoles, serveurs de Yakro, USAT, ISLG et Abidjan (correctifs Composer compris)
- [ ] Serveurs d'Ephrata, hetec et ucao-benin
- [ ] Donner `paiements.create.prise_en_charge` et les droits du catalogue aux rôles voulus par chaque école
- [ ] Redéployer klassci.com (Dokploy) : il n'affiche pas décembre 2026
- [ ] Fermeture de #1951 et #1954

## Ephrata : lever le conflit

Dans le dossier de l'école, sauvegarde faite. Regarder d'abord :

```bash
git status
```

Si `CHANGELOG.md` est le seul fichier en conflit, garder la version reçue et terminer la fusion, puis reprendre
la mise à jour normale. Sinon, s'arrêter et examiner chaque fichier.

```bash
git checkout --theirs CHANGELOG.md && git add CHANGELOG.md && git commit --no-edit
```

## Limites connues

- Sur USAT, ISLG et Abidjan, des fichiers modifiés à la main sur le serveur ont été retirés par la mise à jour
  (dernière fois : la commande les garde désormais). Ils restent récupérables quelques jours dans le dossier de
  l'école par `git fsck --no-reflogs --lost-found`.

- Les avoirs partiels émis sur un dossier d'admission **déjà finalisé** avant ce lot ne sont pas rattachés à
  l'inscription. À recenser école par école avant toute correction :
  `nature = 'avoir'`, `inscription_id` nul, versement parent rattaché à une inscription.
- En réconciliation, réduire (sans l'annuler) l'avoir d'un versement d'admission déjà remplacé est accepté.
- La finalisation d'une admission et l'émission d'un avoir au même instant peuvent s'interbloquer : l'une des
  deux est annulée, rien n'est écrit à moitié.
