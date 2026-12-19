<?php

namespace App\Domain\Diplomes;

use App\Models\ESBTPEtudiant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DemandeDiplome extends Model
{
    use RegistreParInstance;

    protected $table = 'diplome_demandes';

    protected $guarded = ['id'];

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(ESBTPEtudiant::class, 'etudiant_id');
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(DossierDiplome::class, 'dossier_id');
    }

    public function rattachementValide(): bool
    {
        return $this->dossier && $this->dossier->etudiant_id === $this->etudiant_id;
    }

    public function original(): ?AttestationDiplome
    {
        if (! $this->rattachementValide()) {
            return null;
        }

        return $this->dossier->attestations->first(fn ($document) =>
            $document->type === $this->type && $document->statut === 'valide');
    }

    public function etat(): string
    {
        return match (true) {
            (bool) $this->original() => 'Disponible',
            ! $this->rattachementValide() => 'Transmise à la scolarité',
            $this->dossier->statut === 'valide' && $this->dossier->decision === 'admis' => 'En attente d’émission',
            default => 'En vérification',
        };
    }
}
