<?php

namespace App\Domain\Diplomes;

use App\Models\ESBTPEtudiant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaisieDiplome
{
    public static function identifier(string $matricule): ?ESBTPEtudiant
    {
        $identites = ESBTPEtudiant::query()->where('matricule', trim($matricule))
            ->limit(2)->get(['id', 'matricule', 'nom', 'prenoms', 'sexe', 'date_naissance', 'lieu_naissance', 'nationalite']);

        return $identites->count() === 1 ? $identites->first() : null;
    }

    public static function verifierRevision(DossierDiplome $dossier, int $revision): void
    {
        if ($dossier->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => 'Ce dossier a changé. Actualisez la fiche avant de poursuivre.']);
        }
        if ($dossier->attestations()->where('statut', 'valide')->exists()) {
            throw ValidationException::withMessages(['dossier' => 'Annulez les attestations valides avant de corriger le dossier.']);
        }
    }

    public function enregistrer(array $data, ?UploadedFile $piece, ?DossierDiplome $existant = null): DossierDiplome
    {
        try {
            return PreuveDiplome::avecDepot($piece, function (array $preuve) use ($data, $existant) {
                return DB::transaction(function () use ($data, $existant, $preuve) {
                    $dossier = $existant ? DossierDiplome::lockForUpdate()->findOrFail($existant->id) : new DossierDiplome();
                    if ($existant) {
                        self::verifierRevision($dossier, (int) $data['revision']);
                    }
                    $sessionId = $existant ? $dossier->session_id : ($data['session_id'] ?? null);
                    $session = $sessionId ? SessionJury::with('annee')->findOrFail($sessionId) : null;
                    if ($session && $preuve) {
                        throw ValidationException::withMessages(['preuve' => 'Le PV signé se dépose sur la session.']);
                    }

                    if ($session && $session->diplome !== $data['diplome']) {
                        throw ValidationException::withMessages(['diplome' => 'Le diplôme doit correspondre à celui du PV.']);
                    }
                    if (filled($session?->specialite) && $session->specialite !== ($data['specialite'] ?? null)) {
                        throw ValidationException::withMessages(['specialite' => 'La spécialité doit correspondre à celle du PV.']);
                    }

                    $matricule = trim($data['matricule']);
                    $etudiant = self::identifier($matricule);
                    if ($existant && $dossier->etudiant_id !== $etudiant?->id && $dossier->attestations()->exists()) {
                        throw ValidationException::withMessages(['matricule' => 'Une attestation a déjà été émise. Créez un dossier distinct pour un autre étudiant.']);
                    }
                    if ($session?->classe_id && $etudiant && ! CandidatsJury::inscriptions($session)->where('etudiant_id', $etudiant->id)->exists()) {
                        throw ValidationException::withMessages(['matricule' => 'Ce matricule ne fait pas partie de la promotion sélectionnée.']);
                    }

                    $date = $session?->date_jury->toDateString() ?? $data['date_jury'];
                    $reference = $session?->reference ?? ($data['reference_pv'] ?? null);
                    $avant = $existant ? $dossier->donnees() : null;
                    $dossier->fill($preuve + [
                        'created_by' => $dossier->created_by ?? auth()->id(),
                        'updated_by' => auth()->id(),
                        'session_id' => $sessionId,
                        'matricule' => $etudiant?->matricule ?? $matricule,
                        'etudiant_id' => $etudiant?->id,
                        'date_jury' => $date,
                        'annee' => $session?->annee->display_name ?? $data['annee'],
                        'reference_pv' => $reference,
                        'page_pv' => $data['page_pv'] ?? null,
                        'diplome' => $data['diplome'],
                        'specialite' => $data['specialite'] ?? null,
                        'mention' => $data['mention'] ?? null,
                        'decision' => $data['decision'],
                        'cle_dossier' => hash('sha256', mb_strtoupper(implode('|', [$matricule, $date, $data['diplome']]))),
                        'statut' => 'a_verifier',
                        'motif_retour' => null,
                        'approved_by' => null,
                        'approved_at' => null,
                        'donnees_approuvees' => null,
                        'revision' => $dossier->revision + 1,
                    ]);
                    if ($existant && $dossier->isDirty('etudiant_id')) {
                        // Le suivi et les réponses restent à leur auteur, même si le PV change de titulaire.
                        DemandeDiplome::where('dossier_id', $dossier->id)->update(['dossier_id' => null]);
                    }
                    $dossier->save();
                    $dossier->setRelation('etudiant', $etudiant)->setRelation('session', $session);
                    EvenementRegistre::tracer($dossier, $existant ? 'Dossier corrigé' : 'Dossier saisi', [
                        'avant' => $avant, 'apres' => $dossier->donnees(), 'motif' => $data['motif'] ?? null,
                    ]);

                    return CircuitValidation::apresSaisie($dossier);
                });
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['matricule' => 'Ce dossier existe déjà. Recherchez-le dans le registre pour le corriger.']);
        }
    }
}
