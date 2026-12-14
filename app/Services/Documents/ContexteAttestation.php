<?php

namespace App\Services\Documents;

use App\Domain\Academique\ResolveurInscriptions;
use App\Models\ESBTPEtudiant;
use Illuminate\Http\Request;

final class ContexteAttestation
{
    public function __construct(private readonly EligibiliteAttestation $politique)
    {
    }

    public function resoudre(Request $request, int $id, bool $impression = false): array
    {
        $choix = $request->validate(['inscription_id' => [$impression ? 'required' : 'sometimes', 'integer', 'min:1']]);
        $etudiant = ESBTPEtudiant::with(['inscriptions.anneeUniversitaire', 'inscriptions.classe' => fn ($query) =>
                $query->without(['filiere', 'niveau', 'annee'])->select(['id', 'name']),
            'inscriptions.filiere', 'inscriptions.niveauEtude'])->findOrFail($id);
        $parcours = new ResolveurInscriptions($etudiant->inscriptions);
        $inscriptions = $parcours->parcours()->reverse()->values();
        $inscription = isset($choix['inscription_id'])
            ? $inscriptions->firstWhere('id', (int) $choix['inscription_id'])
            : $parcours->dernierePertinente();
        abort_if(isset($choix['inscription_id']) && ! $inscription, 404);
        PreuveHistorique::charger($inscriptions);
        $motifs = [];
        foreach ($inscriptions as $ligne) {
            $motifs[$ligne->id] = $this->politique->motif($ligne, $parcours);
        }
        $alerteWorkflow = ! $inscription || $motifs[$inscription->id] !== null;
        abort_if($impression && $alerteWorkflow, 422, $motifs[$inscription?->id] ?? 'Sélection requise.');
        $regularisable = $inscription && $motifs[$inscription->id] === EligibiliteAttestation::PREUVE_MANQUANTE
            && $inscription->anneeUniversitaire->estTerminee();
        $hasFutureSousReserve = $parcours->futures(today()->toDateString())->contains('is_sous_reserve', true);

        return compact('etudiant', 'inscription', 'inscriptions', 'motifs', 'alerteWorkflow', 'regularisable', 'hasFutureSousReserve');
    }
}
