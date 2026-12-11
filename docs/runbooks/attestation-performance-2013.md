# Attestation de traçabilité du merge #2013

11 décembre 2026 — omission reconnue du trailer Performance dans le message du merge signé GitHub. Le mainteneur a accepté la régularisation ciblée, sans réécriture d'historique ni modification générale de la règle.

- Merge immuable : eddd4e4c6882b2bce3d1678f9394e2a8332be924
- Premier parent : f7e78b79e5e9ba1425369aa1c35bdf6d27887a38
- Second parent (candidat testé) : 0929082b65a1957e610edd835e2aba2825944c76
- Arbre identique merge/candidat : f75ff8c54335d9a58df975f2d47397fe9507d4a5
- CI avant fusion : Laravel 48586438996, sécurité 48586438216 (0 bloquant, 0 exemption), hygiène 48684385548, sept contrôles requis PASS.
- CI après fusion : Laravel 48686564131 et sécurité 48686564217 PASS ; hygiène 48686564169 échoue exclusivement sur le trailer du merge (job 149650762278), tests métier et schémas verts ; contrôles dépendants ignorés.
- Revue thermo : #2013, review 6290960643, auto-revue avec sous-agent indisponible, PASS — capture en attente.
- Validation visuelle : #2012, commentaire 7606190530, mainteneur confirme avoir vu directement presentation ; périmètre exact, SHA installé et captures réelles non vérifiés indépendamment. Aucune mesure LWS revendiquée.

Le garde reconnaît exclusivement cet objet Git, ses deux parents ordonnés et son arbre, identique au candidat. Rejouer les deux plages ci-dessous via le test de garde en CI sur historique complet. Le test négatif des merges ordinaires sans trailer reste obligatoire.

```sh
sh bin/garde-performance.sh range f7e78b79e5e9ba1425369aa1c35bdf6d27887a38..eddd4e4c6882b2bce3d1678f9394e2a8332be924
sh bin/garde-performance.sh range 0929082b65a1957e610edd835e2aba2825944c76..eddd4e4c6882b2bce3d1678f9394e2a8332be924
```

L'échec de l'ancien workflow reste historique et visible ; la nouvelle PR doit réussir ses contrôles puis le push du merge avec trailer explicite. Ne pas propager aux écoles sur la seule base de cette attestation : registre et annonces doivent être finalisés, recette réelle et périmètre validés.
