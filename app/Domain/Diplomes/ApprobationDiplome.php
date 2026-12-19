<?php

namespace App\Domain\Diplomes;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApprobationDiplome
{
    public function traiter(DossierDiplome $dossier, int $revision, ?string $motif, ?string $controle, bool $automatique = false): void
    {
        DB::transaction(function () use ($dossier, $revision, $motif, $controle, $automatique) {
            $ligne = DossierDiplome::with('session')->lockForUpdate()->findOrFail($dossier->id);
            SaisieDiplome::verifierRevision($ligne, $revision);
            if ($ligne->statut !== 'a_verifier') {
                throw ValidationException::withMessages(['statut' => 'Le dossier doit être soumis à la vérification.']);
            }

            $acteur = auth()->id();
            $mode = CircuitValidation::mode();
            $participant = CircuitValidation::participant($ligne, $acteur);
            if ($automatique && ($mode !== 'automatique' || ! auth()->user()->can('diplomes.approve'))) {
                throw ValidationException::withMessages(['acteur' => 'Validation automatique indisponible.']);
            }
            if ($participant && ($mode === 'independante' || ! auth()->user()->can('diplomes.approve'))) {
                throw ValidationException::withMessages(['acteur' => 'La direction doit désigner un autre valideur que la personne ayant saisi, corrigé ou déposé la pièce.']);
            }

            if ($motif !== null) {
                $ligne->update(['statut' => 'correction', 'motif_retour' => $motif, 'revision' => $revision + 1]);
                EvenementRegistre::tracer($ligne, 'Retour en correction', ['motif' => $motif]);

                return;
            }

            if (! $ligne->concordeAvecSession()) {
                throw ValidationException::withMessages(['diplome' => 'Diplôme ou spécialité incompatible avec le PV.']);
            }
            $identite = SaisieDiplome::identifier($ligne->matricule);
            if (! $identite || $identite->id !== $ligne->etudiant_id || ! filled($identite->nom)) {
                throw ValidationException::withMessages(['matricule' => 'Identité absente, ambiguë ou modifiée. Renvoyez ce dossier en correction.']);
            }
            $ligne->setRelation('etudiant', $identite);
            if ($ligne->session?->classe_id && ! CandidatsJury::inscriptions($ligne->session)->where('etudiant_id', $identite->id)->exists()) {
                throw ValidationException::withMessages(['matricule' => 'Cet étudiant ne figure plus dans la promotion du jury.']);
            }
            if ($ligne->date_jury->isAfter(today())) {
                throw ValidationException::withMessages(['date_jury' => 'La validation doit attendre la date du jury.']);
            }
            if ($ligne->decision === 'en_attente' || ($ligne->session_id && ! $ligne->page_pv)) {
                throw ValidationException::withMessages(['decision' => 'Renseignez la décision et la page du PV signé pour une session.']);
            }
            if (! PreuveDiplome::conforme($ligne->source()->preuve, $ligne->source()->empreinte)) {
                throw ValidationException::withMessages(['preuve' => 'La preuve est manquante ou ne correspond plus au fichier déposé.']);
            }
            if (! hash_equals($ligne->empreinteControle(), (string) $controle)) {
                throw ValidationException::withMessages(['controle' => 'La fiche ou sa pièce a changé. Rouvrez le dossier et vérifiez les données.']);
            }
            $ligne->update([
                'statut' => 'valide', 'approved_by' => $acteur, 'approved_at' => now(),
                'donnees_approuvees' => $ligne->donnees() + ['mode_validation' => $mode, 'automatique' => $automatique, 'auto_validation' => $participant], 'revision' => $revision + 1,
            ]);
            EvenementRegistre::tracer($ligne, 'Décision validée', ['donnees' => $ligne->donnees_approuvees]);
        });
    }
}
