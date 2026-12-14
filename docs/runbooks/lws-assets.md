# Contrôle CSS et JavaScript après déploiement LWS

Sur chaque instance, consigner le dossier, la branche, le SHA attendu et le SHA observé avec `git rev-parse HEAD`. Exécuter depuis la racine du dépôt déployé, sous le compte de publication, après la fin des écritures. Vérifier auparavant que HEAD correspond à la livraison approuvée.

Ouvrir la fiche, le modal et les deux pages dédiées dans Chromium, cache désactivé. Dans Réseau, copier les URL absolues effectivement demandées, versions comprises, des scripts et styles de la livraison sous /css et /js. Ajouter les autres ressources de ces répertoires modifiées depuis le SHA précédent. Enregistrer une URL par ligne dans un fichier privé hors public, sans cookies ni jetons. Comparer cette liste au diff de livraison, car un lien manquant dans Blade ne produit aucune requête. Définir ORIGIN avec l'origine HTTPS réelle de cette instance, sans chemin, et URLS avec le chemin du fichier.

```sh
python3 dev-scripts/lws_assets.py "$ORIGIN" < "$URLS"
# Seulement si le rapport signale des modes incorrects et après contrôle de la liste
python3 dev-scripts/lws_assets.py "$ORIGIN" --repair < "$URLS"
python3 dev-scripts/lws_assets.py "$ORIGIN" < "$URLS"
```

Le contrôle utilise Python 3 et Git. Mode attendu 644 ou option --mode 640 si le serveur lit via le groupe. Seuls les fichiers CSS/JS réguliers de public/css et public/js, suivis en 100644 dans HEAD et de contenu identique, sont admissibles. Les liens et les autres chemins sont exclus. Aucun chmod récursif. Les erreurs locales bloquent la vérification HTTP du fichier concerné. Après correction exiger un code de sortie nul, HTTP 200 sans redirection, MIME correct et octets identiques. En cas de minification CDN, vérifier séparément la transformation avant de valider. Refaire la recette sans erreurs MIME ou JS et conserver les résultats par instance. Test local hors production avec `python3 -B tests/Http/test_lws_assets.py`, complément au test Apache assets_statiques.py.

## Diagnostic du 14 décembre 2026

L'origine du mode 600 reste indéterminée. Avant toute réparation, relever avec stat le mode, propriétaire, groupe, inode et dates des fichiers affectés. Examiner les ACL du répertoire parent avec getfacl si disponible. Relever id et umask depuis la tâche cPanel réelle, puis comparer création, extraction, copie et renommage de fichiers temporaires en préproduction, étape par étape. Un fichier temporaire créé en 600 puis renommé peut conserver ce mode malgré un umask interactif 0022. Corréler les premiers changements de mode aux journaux du déploiement sans enregistrer les secrets. Corriger l'étape fautive après reproduction et rejouer ces contrôles.
