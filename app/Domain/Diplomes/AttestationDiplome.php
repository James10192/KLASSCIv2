<?php

namespace App\Domain\Diplomes;

use App\Domain\OfficialDocuments\Models\OfficialDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class AttestationDiplome extends Model
{
    use RegistreParInstance;

    public const TYPES = [
        'diplome' => 'Attestation de diplôme',
        'authenticite' => 'Attestation d’authenticité de diplôme',
    ];

    protected $table = 'diplome_attestations';
    protected $guarded = ['id'];
    protected $hidden = ['jeton_qr', 'empreinte_qr', 'document'];
    protected $casts = ['jeton_qr' => 'encrypted'];

    protected static function booted(): void
    {
        static::updating(function (self $attestation) {
            if (array_diff(array_keys($attestation->getDirty()), ['statut', 'updated_at'])
                || ! in_array($attestation->statut, ['annule', 'remplace'], true)
                || $attestation->getOriginal('statut') === 'remplace') {
                throw new LogicException('Attestation immuable. Utilisez l’annulation ou la réémission.');
            }
        });
        static::deleting(fn () => throw new LogicException('Une attestation ne peut pas être supprimée.'));
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(DossierDiplome::class, 'dossier_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(OfficialDocument::class, 'document_id');
    }

    public static function urlVerification(string $jeton): string
    {
        return rtrim(config('app.url'), '/').route('diplomes.verifier', $jeton, false);
    }
}
