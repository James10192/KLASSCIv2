<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class ESBTPLMDJuryDecision extends Model implements Auditable
{
    use HasFactory, SoftDeletes, \OwenIt\Auditing\Auditable;

    protected $table = 'esbtp_lmd_jury_decisions';

    /**
     * Les evenements reellement audites : les MUTATIONS, pas les lectures.
     *
     * `config/audit.php` active aussi `retrieved`, ce qui fait ecrire une ligne
     * dans `audits` a chaque fois qu'un modele est LU. Vingt et un modeles s'en
     * protegent deja par cette meme propriete ; ceux-ci ne le faisaient pas.
     *
     * Le cout n'etait pas theorique : c'est par ce canal que la table `audits` a
     * enfle au point que la page qui la consulte ne repondait plus.
     *
     * Ce qui reste trace : creation, modification, suppression, restauration.
     * La conservation OHADA porte sur les mutations, pas sur les consultations.
     */
    protected $auditEvents = ['created', 'updated', 'deleted', 'restored'];
    protected $fillable = [
        'jury_id', 'etudiant_id', 'bulletin_id',
        'decision_auto', 'decision', 'mention',
        'override_par_jury', 'motif_override', 'vote_resultat',
        'moyenne_generale', 'credits_obtenus', 'credits_attendus',
        // La motivation rédigée par le calcul. Elle était produite puis jetée :
        // absente d'ici, elle ne pouvait pas être écrite.
        'raisons',
        'academic_calculation_proof',
        'locked', 'locked_at',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'override_par_jury' => 'boolean',
        'locked' => 'boolean',
        'locked_at' => 'datetime',
        'moyenne_generale' => 'decimal:2',
        'credits_obtenus' => 'integer',
        'credits_attendus' => 'integer',
        'raisons' => 'array',
        'academic_calculation_proof' => 'array',
    ];

    protected $auditInclude = [
        'decision_auto',
        'decision',
        'mention',
        'override_par_jury',
        'motif_override',
        'vote_resultat',
        'moyenne_generale',
        'credits_obtenus',
        'credits_attendus',
        'bulletin_id',
        'academic_calculation_proof',
        'locked',
        'locked_at',
    ];

    public const DECISIONS = [
        'admis',
        'admission_rattrapage',
        'ajourne',
        'exclu',
        'admis_sous_condition',
        'defere',
    ];

    public const MENTIONS = [
        'passable',
        'assez_bien',
        'bien',
        'tres_bien',
        'excellent',
    ];

    public const VOTE_RESULTATS = ['unanime', 'majorite', 'partage_voix_president'];

    /** Libellés affichés : les codes ne sortent jamais tels quels à l'écran. */
    public const LIBELLES_DECISIONS = [
        'admis' => 'Admis',
        'admission_rattrapage' => 'Admis au rattrapage',
        'ajourne' => 'Ajourné',
        'exclu' => 'Exclu',
        'admis_sous_condition' => 'Admis sous condition',
        'defere' => 'Déféré au rectorat',
    ];

    public const LIBELLES_MENTIONS = [
        'passable' => 'Passable',
        'assez_bien' => 'Assez bien',
        'bien' => 'Bien',
        'tres_bien' => 'Très bien',
        'excellent' => 'Excellent',
    ];

    public static function libelleDecision(?string $code): ?string
    {
        return $code === null ? null : (self::LIBELLES_DECISIONS[strtolower($code)] ?? ucfirst(str_replace('_', ' ', strtolower($code))));
    }

    public static function libelleMention(?string $code): ?string
    {
        return $code === null ? null : (self::LIBELLES_MENTIONS[strtolower($code)] ?? ucfirst(str_replace('_', ' ', strtolower($code))));
    }

    public function jury(): BelongsTo
    {
        return $this->belongsTo(ESBTPLMDJury::class, 'jury_id');
    }

    public function etudiant(): BelongsTo
    {
        return $this->belongsTo(ESBTPEtudiant::class, 'etudiant_id');
    }

    public function bulletin(): BelongsTo
    {
        return $this->belongsTo(ESBTPLMDBulletin::class, 'bulletin_id');
    }

    public function scopeNotLocked(Builder $query): Builder
    {
        return $query->where('locked', false);
    }

    public function isLocked(): bool
    {
        return (bool) $this->locked;
    }
}
