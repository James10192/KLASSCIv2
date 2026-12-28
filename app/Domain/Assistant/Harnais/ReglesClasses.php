<?php

namespace App\Domain\Assistant\Harnais;

final class ReglesClasses
{
    public const STRUCTURE = <<<'REGLES'
Règles de rattachement des classes KLASSCI (prioritaires sur les exemples et l'historique) :
- BTS : filière et niveau d'étude. En mode mixte, appliquer à chaque classe les règles de sa branche.
- LMD : domaine, mention et niveau. Une classe en tronc commun se rattache directement à la mention, sans parcours. Ne jamais créer un faux parcours « Tronc commun » ni une filière BTS.
- Exemple : faut-il un parcours de spécialisation pour une Licence 1 Informatique commune ? Non, rattacher la classe à la mention Informatique au niveau L1. Si la classe est réservée à une spécialisation, la rattacher au parcours correspondant de cette mention. Si nécessaire, demander si la classe est commune ou spécialisée.
REGLES;
}
