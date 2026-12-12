<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDResultatECUE;
use App\Services\LMDBulletinService;
use App\Services\LMD\LmdAcademicRuleProfile;
use Illuminate\Support\Collection;

/** Projection individuelle en lecture seule. Ne jamais générer un bulletin ici. */
final class MoyennesEcueReinscription
{
    public function __construct(private readonly LMDBulletinService $bulletins) {}

    /** @param list<array<string, mixed>> $matieres */
    public function pour(int $etudiant, int $classe, int $annee, int $semestre, array $matieres, ?array $reglesConservees = null): Collection
    {
        $bulletin = ESBTPLMDBulletin::query()
            ->where('etudiant_id', $etudiant)
            ->where('classe_id', $classe)
            ->where('annee_universitaire_id', $annee)
            ->where('semestre', $semestre)
            ->orderByDesc('is_published')
            ->orderByDesc('id')
            ->first();

        $resultats = $bulletin
            ? ESBTPLMDResultatECUE::query()
                ->when(! $bulletin->is_published, fn ($q) => $q->withTrashed())
                ->where('bulletin_id', $bulletin->id)
                ->where('etudiant_id', $etudiant)
                ->with(['matiere' => fn ($q) => $q->withTrashed()->select('id', 'name')])
                ->get()->keyBy('matiere_id')
            : collect();

        if ($bulletin?->is_published) {
            // Les résultats publiés demeurent souverains, même après une
            // modification de la maquette ou des règles du contrôle continu.
            return $resultats->map(fn ($r) => [
                'matiere_id' => (int) $r->matiere_id,
                'matiere' => $r->matiere?->name ?? 'Matière #'.$r->matiere_id,
                'moyenne' => $this->bulletins->noteEffectiveECUE($r),
                'source' => 'bulletin_publie',
                'session_normale' => $r->moyenne === null ? null : (float) $r->moyenne,
                'rattrapage' => $r->note_rattrapage === null ? null : (float) $r->note_rattrapage,
            ]);
        }

        $notes = $this->bulletins->notesDuSemestreParEcue($etudiant, $classe, $semestre, $annee);
        $profil = null;
        if ($reglesConservees !== null) {
            $poids = $reglesConservees['ponderation'];
            $parametres = [
                LmdAcademicRuleProfile::REGLAGE_PONDERATION_ACTIVE => $poids !== null,
                'lmd_cc_weight' => $poids['cc'] ?? null,
                'lmd_exam_weight' => $poids['examen'] ?? null,
            ];
            $profil = new LmdAcademicRuleProfile(static fn (string $cle, mixed $defaut = null) => $parametres[$cle] ?? $defaut);
        }

        return collect($matieres)->filter(fn ($m) => ! empty($m['id']))
            ->mapWithKeys(function (array $m) use ($notes, $resultats, $etudiant, $classe, $annee, $semestre, $profil, $reglesConservees): array {
                $id = (int) $m['id'];
                $normale = $this->bulletins->calculerMoyenneECUE($etudiant, $id, $classe, $semestre, $annee, $notes->get($id, collect()), $profil);
                $rattrapage = $resultats->get($id)?->note_rattrapage;
                $rattrapage = $rattrapage === null ? null : (float) $rattrapage;
                $finale = $rattrapage === null ? $normale : $this->bulletins->noteFinaleApresRattrapage($normale, $rattrapage, $reglesConservees['rattrapage_replace'] ?? null);

                return [$id => [
                    'matiere_id' => $id,
                    'matiere' => $m['name'],
                    'moyenne' => $finale,
                    'source' => $profil ? 'calcul_lmd_regles_conservees' : 'calcul_lmd_courant',
                    'session_normale' => $normale,
                    'rattrapage' => $rattrapage,
                ]];
            });
    }
}
