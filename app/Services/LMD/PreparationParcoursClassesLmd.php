<?php

namespace App\Services\LMD;

use App\Models\ESBTPFiliere;
use App\Models\ESBTPLMDDomaine;
use App\Models\ESBTPLMDMention;
use App\Models\ESBTPLMDParcours;
use Illuminate\Support\Facades\Validator;

/**
 * Parcours guidé d'ouverture de classes LMD.
 *
 * Cherche d'abord une structure existante. Lorsqu'elle manque, demande les
 * données réelles de l'école et construit un aperçu via HierarchieLmd.
 * Aucune écriture ici ; installer() n'est appelé qu'après Valider.
 */
class PreparationParcoursClassesLmd
{
    public function __construct(private HierarchieLmd $hierarchie)
    {
    }

    /** @return array{choix?:array, spec?:array, apercu?:array, manques:array, avertissements:array} */
    public function preparer(string $cible, array $structure, string $type, $user, bool $liaisonConfirmee = false): array
    {
        $sortie = ['manques' => [], 'avertissements' => []];
        if (! $user->can('lmd.structure.manage')) {
            $sortie['manques'][] = "La création de la structure nécessite la permission lmd.structure.manage en plus de classes.create.";

            return $sortie;
        }

        // Un code de mention ne désigne jamais une filière BTS homonyme.
        $commune = $type === 'mention';
        $existante = $commune ? null : ESBTPFiliere::withTrashed()->where('code', $cible)->first();
        if ($existante?->trashed() || ($existante && ! $existante->is_active)) {
            $sortie['manques'][] = "La filière {$cible} existe mais est désactivée/supprimée : demande sa restauration ou sa réactivation avant de l'utiliser.";
            return $sortie;
        }
        $spec = [];
        foreach (['domaine' => ESBTPLMDDomaine::class, 'mention' => ESBTPLMDMention::class, 'parcours' => ESBTPLMDParcours::class] as $partie => $modele) {
            if ($commune && $partie === 'parcours') {
                continue;
            }
            $valeurs = is_array($structure[$partie] ?? null) ? $structure[$partie] : [];
            $code = trim((string) ($valeurs['code'] ?? ''));
            $nom = trim((string) ($valeurs['name'] ?? ''));
            if ($code === '') {
                $sortie['manques'][] = "Quel est le CODE du {$partie} LMD pour {$cible} ? Indique aussi son nom s'il n'existe pas.";
                continue;
            }
            $fiche = $modele::withTrashed()->where('code', $code)->first();
            if ($fiche && ($fiche->trashed() || ! $fiche->is_active)) {
                $sortie['manques'][] = "Le {$partie} {$code} existe mais n'est pas actif : demande sa restauration/réactivation, sans créer de doublon.";
                continue;
            }
            if ($fiche && $nom !== '' && $nom !== $fiche->name) {
                $sortie['manques'][] = "Le {$partie} {$code} existe sous le nom « {$fiche->name} ». Confirme la fiche existante sans la renommer, ou donne un nouveau code.";
                continue;
            }
            if ($nom === '' && ! $fiche) {
                $sortie['manques'][] = "Quel est le NOM officiel du {$partie} {$code} ? Aucun nom ne doit être inventé.";
                continue;
            }
            $spec[$partie] = ['code' => $code, 'name' => $fiche?->name ?? $nom];
        }

        if ($commune) {
            if (isset($spec['mention']) && $spec['mention']['code'] !== $cible) {
                $sortie['manques'][] = "Pour une classe commune, le code de la mention doit être {$cible}.";
            }
            if ($sortie['manques'] !== []) {
                return $sortie;
            }
            $regles = ReglesDeMaquette::hierarchie();
            unset($regles['parcours.name']);
            $sortie['manques'] = Validator::make($spec, $regles)->errors()->all();
            if ($sortie['manques'] !== []) {
                return $sortie;
            }
            $apercu = $this->hierarchie->apercu($spec);
            $sortie['manques'] = array_column($apercu['conflits'], 'detail');
            $sortie['avertissements'][] = 'Classe commune à la mention, sans parcours de spécialisation.';

            return $sortie + compact('spec', 'apercu') + [
                'choix' => ['type' => 'mention', 'id' => null, 'code' => $cible, 'nom' => $spec['mention']['name']],
            ];
        }

        if ($sortie['manques'] !== []) {
            $sortie['avertissements'][] = $existante
                ? "La filière {$cible} (« {$existante->name} ») existe déjà : on peut la rattacher à un parcours LMD après confirmation de la hiérarchie."
                : "La filière {$cible} n'existe pas : un ancrage pourra être créé lors de la validation.";
            return $sortie;
        }

        $filiereSpec = is_array($structure['filiere'] ?? null) ? $structure['filiere'] : [];
        $filiereCode = trim((string) ($filiereSpec['code'] ?? ''));
        if ($existante && $filiereCode === '') {
            $filiereCode = $cible;
        }
        if ($filiereCode !== '') {
            $filiere = ESBTPFiliere::withTrashed()->where('code', $filiereCode)->first();
            $nom = trim((string) ($filiereSpec['name'] ?? ''));
            if ($filiere && ($filiere->trashed() || ! $filiere->is_active)) {
                $sortie['manques'][] = "La filière {$filiereCode} est désactivée/supprimée : restauration préalable nécessaire.";
            } elseif ($filiere && $filiere->estMiroirLmd()) {
                $sortie['manques'][] = "La filière {$filiereCode} est un reflet LMD : il faut sélectionner sa mention ou son parcours, pas la modifier.";
            } elseif ($filiere && $nom !== '' && $nom !== $filiere->name) {
                $sortie['manques'][] = "La filière {$filiereCode} s'appelle « {$filiere->name} » : impossible de la renommer dans cette opération.";
            } elseif (! $filiere && $nom === '') {
                $sortie['manques'][] = "Quel est le nom officiel de la filière {$filiereCode} à créer ?";
            } else {
                $spec['filiere'] = ['code' => $filiereCode, 'name' => $filiere?->name ?? $nom];
            }
        }

        // L'école demande GGT : son code doit désigner le parcours, la
        // mention ou la filière explicitement rattachée, pas une autre entité.
        $codes = array_filter([$spec['parcours']['code'], $spec['mention']['code'], $filiereCode]);
        if (! in_array($cible, $codes, true) && ! ($liaisonConfirmee && $filiereCode !== '')) {
            $sortie['manques'][] = "Le code {$cible} ne correspond ni au parcours, ni à la mention, ni à la filière indiqués. Précise le rattachement réel ; si GGT est un sigle et la filière porte un autre code, confirme explicitement le code de la filière à lier.";
        }
        if (! in_array($cible, $codes, true) && $liaisonConfirmee && $filiereCode !== '') {
            $sortie['avertissements'][] = "Correspondance confirmée par l'école : le sigle {$cible} utilisera la filière {$filiereCode}.";
        }
        if ($type === 'parcours' && $spec['parcours']['code'] !== $cible && $filiereCode !== $cible && ! $liaisonConfirmee) {
            $sortie['manques'][] = "Pour une classe de parcours, précise son code ou la filière {$cible} qui lui correspond.";
        }
        if ($sortie['manques'] !== []) {
            return $sortie;
        }

        // Une demande de création de classes ne peut réaffecter un parcours
        // déjà opérationnel à une autre filière : cela déplacerait ses classes.
        $parcoursExistant = ESBTPLMDParcours::where('code', $spec['parcours']['code'])->first();
        if ($parcoursExistant && isset($spec['filiere'])
            && $parcoursExistant->filiere_id !== null
            && $parcoursExistant->filiere?->code !== $spec['filiere']['code']) {
            $sortie['manques'][] = "Le parcours {$parcoursExistant->code} pointe déjà vers une autre filière. La réaffectation ne fait pas partie de la création de classe ; vérifie la structure à l'écran.";
        }
        if ($sortie['manques'] !== []) {
            return $sortie;
        }

        $erreurs = Validator::make($spec, ReglesDeMaquette::hierarchie())->errors()->all();
        foreach (['domaine', 'mention', 'parcours', 'filiere'] as $partie) {
            if (! isset($spec[$partie])) {
                continue;
            }
            if (mb_strlen($spec[$partie]['code']) > 50 || mb_strlen($spec[$partie]['name']) > 255) {
                $erreurs[] = "Code ou nom trop long pour {$partie} (max 50 et 255 caractères).";
            }
        }
        if ($erreurs !== []) {
            $sortie['manques'] = array_values(array_unique($erreurs));
            return $sortie;
        }

        // On installe un vrai parcours, pas un simple alias ou un niveau BTS.
        $apercu = $this->hierarchie->apercu($spec);
        if ($apercu['conflits'] !== []) {
            $sortie['manques'] = array_column($apercu['conflits'], 'detail');
            return $sortie;
        }
        if (! $existante && ! isset($spec['filiere']) && $spec['parcours']['code'] !== $cible) {
            $sortie['manques'][] = "Le parcours {$spec['parcours']['code']} n'a pas de filière {$cible} : donne son nom/code exact pour éviter un mauvais rattachement.";
            return $sortie;
        }

        $sortie['spec'] = $spec;
        $sortie['apercu'] = $apercu;
        $sortie['choix'] = [
            'type' => 'parcours',
            'id' => null,
            'code' => $spec['parcours']['code'],
            'nom' => $spec['parcours']['name'],
        ];
        $sortie['avertissements'][] = 'Structure Domaine → Mention → Parcours à créer ou réutiliser ; chaque modification sera détaillée avant Valider.';

        return $sortie;
    }
}
