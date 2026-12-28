<?php

namespace App\Services\Onboarding;

use App\Domain\Academique\AnneesUniversitaires;
use App\Domain\Academique\ReferentielAcademique;
use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPClasse as Classe;
use App\Models\ESBTPFiliere as Filiere;
use App\Models\ESBTPLMDDomaine as Domaine;
use App\Models\ESBTPLMDMention as Mention;
use App\Models\ESBTPLMDParcours as Parcours;
use App\Models\ESBTPNiveauEtude as Niveau;
use App\Models\User;
use App\Services\Classe\CreationClasseService;
use App\Services\LMD\HierarchieLmd;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Une seule classe par décision. Les fiches existantes ne sont ni déplacées,
 * ni renommées. L'aperçu est recalculé sous verrou avant toute création.
 */
class PremiereClasse
{
    public function __construct(
        private ReferentielAcademique $referentiel,
        private AnneesUniversitaires $annees,
        private HierarchieLmd $hierarchie,
        private CreationClasseService $classes,
    ) {}

    /** @return array<string, array{string, int, string}> */
    public static function niveaux(string $branche): array
    {
        if ($branche === 'bts') {
            return ['1A' => ['BTS', 1, 'BTS 1'], '2A' => ['BTS', 2, 'BTS 2']];
        }
        $niveaux = [];
        foreach (Niveau::ANNEES_PAR_CYCLE_LMD as $cycle => $annees) {
            foreach ($annees as $index => $annee) {
                $rang = $index + 1;
                $niveaux['LMD-'.$cycle[0].$rang] = [$cycle, $annee, $cycle.' '.$rang];
            }
        }

        return $niveaux;
    }

    /** Champs plats, bornés et exclusifs à la branche affichée, y compris au brouillon. */
    public function saisie(array $input, string $mode, bool $brouillon = false): array
    {
        $branche = $input['branche'] ?? null;
        abort_unless(in_array($branche, ['bts', 'lmd'], true) && ($mode === 'mixte' || $mode === $branche), 403);
        $presence = $brouillon ? 'nullable' : 'required';
        $regles = [
            'branche' => 'required|string',
            'annee' => 'nullable|string|max:50',
            'debut' => 'nullable|date_format:Y-m-d',
            'fin' => 'nullable|date_format:Y-m-d',
            'niveau' => [$presence, Rule::in(array_keys(self::niveaux($branche)))],
            'places' => $presence.'|integer|min:1|max:2147483647',
        ];
        $champs = $branche === 'bts' ? ['filiere'] : ['domaine', 'mention'];
        if ($branche === 'lmd') {
            $regles['specialisation'] = 'nullable|boolean';
            if (($input['specialisation'] ?? null) == '1') {
                $champs[] = 'parcours';
            }
        }
        foreach ([...$champs, 'classe'] as $champ) {
            $regles[$champ] = $presence.'|string|max:255';
            $regles['code_'.$champ] = $presence.'|string|max:50';
        }

        return Validator::make($input, $regles, [
            'required' => 'Renseignez le champ « :attribute ».',
            'integer' => 'Le nombre de places doit être entier.',
            'places.min' => 'Prévoyez au moins une place.',
            'niveau.in' => 'Choisissez un niveau proposé pour cette formation.',
        ])->validate();
    }

    public function preparer(array $saisie, User $user): array
    {
        $lmd = $saisie['branche'] === 'lmd';
        $this->autoriser($user, 'annees.view', 'niveaux.view', 'classes.view',
            $lmd ? 'lmd.structure.view' : 'filieres.view');
        $annee = $this->annee($saisie, $user);

        [$type, $rang, $nom] = self::niveaux($saisie['branche'])[$saisie['niveau']];
        $niveau = Niveau::withTrashed()->where('type', $type)->where('year', $rang)->limit(2)->get();
        if ($niveau->count() > 1 || ($niveau->isNotEmpty() && (! $niveau->first()->is_active || $niveau->first()->trashed()))) {
            $this->refuser('niveau', "Le niveau {$nom} est désactivé ou ambigu. Vérifiez sa configuration.");
        }
        $niveau = $niveau->first();
        if (! $niveau) {
            $this->autoriser($user, 'niveaux.create');
            $plan = $this->referentiel->planNiveaux([[
                'type' => $type, 'year' => $rang, 'name' => $nom, 'code' => $saisie['niveau'],
            ]]);
            if ($plan['refus']) {
                $this->refuser('niveau', implode(' ', $plan['refus']));
            }
        }
        $niveau = ['id' => $niveau?->id, 'name' => $niveau?->name ?? $nom, 'code' => $niveau?->code ?? $saisie['niveau'],
            'creation' => $plan['lignes'] ?? []];

        // L'identité de chaque élément est son code dans la base de cette école.
        $elements = $lmd ? ['domaine' => Domaine::class, 'mention' => Mention::class] : ['filiere' => Filiere::class];
        if ($lmd && ! empty($saisie['specialisation'])) {
            $elements['parcours'] = Parcours::class;
        }
        $structure = [];
        foreach ($elements as $cle => $modele) {
            $code = $saisie['code_'.$cle];
            $code = $cle === 'filiere' ? mb_strtoupper($code) : $code;
            $fiche = $modele::withTrashed()->where('code', $code)->first();
            if ($fiche && ($fiche->trashed() || ! $fiche->is_active || $fiche->name !== $saisie[$cle]
                || ($cle === 'filiere' && $fiche->estMiroirLmd()))) {
                $this->refuser('code_'.$cle, "Le code « {$code} » est déjà réservé. Vérifiez le nom et l’activation de cette fiche.");
            }
            if (! $fiche) {
                $this->autoriser($user, $lmd ? 'lmd.structure.manage' : 'filieres.create');
            }
            $structure[$cle] = ['code' => $fiche?->code ?? $code, 'name' => $saisie[$cle], 'id' => $fiche?->id];
        }
        if ($lmd) {
            $conflits = $this->hierarchie->apercu($structure)['conflits'];
            if ($conflits) {
                $this->refuser('mention', implode(' ', array_column($conflits, 'detail')));
            }
        }
        $classe = Classe::withTrashed()->without(['annee', 'niveau'])->where('code', $saisie['code_classe'])->first();
        if ($classe) {
            $liaison = match (true) {
                ! $lmd => $structure['filiere']['id'] && (int) $classe->filiere_id === $structure['filiere']['id'],
                isset($structure['parcours']) => $structure['parcours']['id'] && (int) $classe->parcours_id === $structure['parcours']['id'],
                default => ! $classe->parcours_id && $structure['mention']['id']
                    && (int) $classe->filiere?->lmd_mention_id === $structure['mention']['id'],
            };
            if (! $liaison || ! $classe->is_active || $classe->trashed() || ! $classe->filiere?->is_active
                || $classe->systeme_academique !== strtoupper($saisie['branche'])
                || (int) $classe->niveau_etude_id !== $niveau['id'] || $classe->name !== $saisie['classe']
                || (int) $classe->places_totales !== (int) $saisie['places']) {
                $this->refuser('code_classe', 'Ce code de classe est déjà pris. Vérifiez la classe existante ou choisissez un autre code.');
            }
        } else {
            $this->autoriser($user, 'classes.create');
        }
        $classe = ['id' => $classe?->id, 'name' => $saisie['classe'], 'code' => $saisie['code_classe'],
            'places_totales' => (int) $saisie['places']];

        return compact('annee', 'structure', 'niveau', 'classe');
    }

    /** L'appelant tient le verrou de la mise en route dans la transaction. */
    public function enregistrer(array $plan, User $user): int
    {
        ['annee' => $annee, 'structure' => $structure, 'niveau' => $niveau, 'classe' => $classe] = $plan;
        $anneeId = $annee['id'];
        if (! $anneeId) {
            $anneeId = $this->annees->creer($annee, true)->id;
        } elseif (! $annee['courante']) {
            $this->annees->definirCourante(Annee::findOrFail($anneeId));
        }
        if ($classe['id']) {
            return $classe['id'];
        }

        if ($niveau['creation']) {
            $this->referentiel->enregistrerNiveaux($niveau['creation']);
            $niveau['id'] = Niveau::where('code', $niveau['code'])->sole()->id;
        }
        if (isset($structure['filiere'])) {
            $filiere = $structure['filiere'];
            if (! $filiere['id']) {
                $lot = $this->referentiel->planFilieres([$filiere]);
                if ($lot['refus'] || $lot['lignes'][0]['action'] !== 'creation') {
                    $this->refuser('code_filiere', 'La filière a changé. Vérifiez le récapitulatif.');
                }
                $this->referentiel->enregistrerFilieres($lot['lignes']);
                $filiere['id'] = Filiere::where('code', $filiere['code'])->sole()->id;
            }
            $ancrage = ['filiere_id' => $filiere['id']];
        } else {
            $cible = isset($structure['parcours']) ? 'parcours' : 'mention';
            $id = $structure[$cible]['id'] ?? $this->hierarchie->installer($structure, $user->id)[$cible]->id;
            $ancrage = [$cible === 'parcours' ? 'parcours_id' : 'filiere_id' => $id];
        }
        unset($classe['id']);

        return $this->classes->creer($classe + $ancrage + [
            'annee_universitaire_id' => $anneeId, 'niveau_etude_id' => $niveau['id'], 'is_active' => true,
        ], $user->id)->id;
    }

    private function annee(array $saisie, User $user): array
    {
        $courantes = Annee::current()->limit(2)->get();
        $annee = $courantes->first();
        if ($courantes->count() > 1 || ($annee && ! $annee->is_active)) {
            $this->refuser('annee', 'Vérifiez que l’école a une seule année courante et active.');
        }
        if (! $annee) {
            $this->autoriser($user, 'annees.set_current');
            Validator::make($saisie, [
                'annee' => 'required|string|max:50',
                'debut' => 'required|date_format:Y-m-d',
                'fin' => 'required|date_format:Y-m-d|after:debut',
            ], ['fin.after' => 'La date de fin doit suivre la date de début.'])->validate();
            $annee = Annee::withTrashed()->where('name', $saisie['annee'])->first();
            if (! $annee) {
                $this->autoriser($user, 'annees.create');
            } elseif (! $annee->is_active || $annee->trashed() || $annee->start_date?->toDateString() !== $saisie['debut']
                || $annee->end_date?->toDateString() !== $saisie['fin']) {
                $this->refuser('annee', 'Ce libellé existe déjà. Vérifiez les dates et l’activation de cette année.');
            }
        }

        return ['id' => $annee?->id, 'courante' => (bool) $annee?->is_current,
            'name' => $annee?->name ?? $saisie['annee'], 'start_date' => $annee?->start_date?->toDateString() ?? ($saisie['debut'] ?? null),
            'end_date' => $annee?->end_date?->toDateString() ?? ($saisie['fin'] ?? null)];
    }

    private function autoriser(User $user, string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            abort_unless($user->can($permission), 403);
        }
    }

    private function refuser(string $champ, string $message): never
    {
        throw ValidationException::withMessages([$champ => $message]);
    }
}
