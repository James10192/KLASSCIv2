---
name: performance-proactive
description: Audit et optimisation proactive des chemins critiques KLASSCI, même hors du diff immédiat. Obligatoire avant toute modification exécutable, commit, PR, revue finale et déploiement.
---

# Performance proactive
Lire [.claude/rules/performance-proactive.md](../../rules/performance-proactive.md).

1. Délimiter le parcours et remonter ses dépendances/consommateurs directs. Lire
   le code réel, les tests, les traces lentes et la documentation LWS.
2. Établir le coût initial : requêtes SQL par dossier/page, appels réseau,
   volume, mémoire ou complexité. Si aucune mesure n'est disponible, le dire.
3. Supprimer le travail inutile à la source : regrouper, réutiliser, projeter,
   borner, différer le chargement. Préférer les helpers et services existants.
4. Corriger les défauts liés et sûrs dans le lot. Pour une dette indépendante
   ou risquée, ouvrir une issue priorisée ; ne pas différer une régression bloquante.
5. Tester la parité, les permissions, les cas vides, les périmètres BTS/LMD,
   le budget et les surfaces desktop/mobile/print pertinentes. Pas de cache
   ou de suppression d'audit sans justification et validation.
6. Inscrire le trailer Performance dans chaque commit de code ; sur une PR,
   mettre à jour Performance-review et documenter les preuves et limites.
7. Revue adverse via thermo-review : contrôler aussi les dépendances liées.
   PASS uniquement si les tests requis ont réussi ; capture sur presentation
   avant propagation. Mesures LWS après recette, sans charge de production.

Exemple de commit :
```
perf(caisse): mutualiser les lectures de frais

Performance: optimise | caisse et EtatFraisAvantVersement | une lecture au lieu de deux | RepartitionDuVersementTest budget SQL ajoute, CI en attente
```

Exemple de revue :
```
Performance-review: optimise | caisse, service de ventilation et deux interfaces | parite et fraicheur preservees | CI MariaDB verte et budget SQL teste, mesure LWS non faite
```

Un formulaire rempli n'est pas une preuve de performance. Ne jamais inventer
un verdict, un nombre de requêtes, une capture ou une mesure.
