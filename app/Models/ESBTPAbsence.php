<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ESBTPAbsence extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * La table associée au modèle.
     *
     * @var string
     */
    protected $table = 'esbtp_absences';

    /**
     * Les attributs qui sont assignables en masse.
     *
     * @var array
     */
    protected $fillable = [
        'etudiant_id',
        'matiere_id',
        'annee_universitaire_id',
        'periode',
        'hours',
        'justified',
        'justification_text',
        'justification_date',
        'date',
        'heure_debut',
        'heure_fin',
        'justifie',
        'motif',
        'document_justificatif',
        'commentaire',
        'created_by',
        'updated_by'
    ];

    /**
     * Les attributs qui doivent être convertis en types natifs.
     *
     * @var array
     */
    protected $casts = [
        'date' => 'date',
        'heure_debut' => 'datetime',
        'heure_fin' => 'datetime',
        'justified' => 'boolean',
        'hours' => 'float',
        'justification_date' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Relation avec l'étudiant associé à cette absence.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function etudiant()
    {
        return $this->belongsTo(ESBTPEtudiant::class, 'etudiant_id');
    }

    /**
     * Relation avec le cours associé à cette absence.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function cours()
    {
        return $this->belongsTo(ESBTPCours::class, 'cours_id');
    }

    /**
     * Relation avec l'utilisateur qui a enregistré l'absence.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relation avec l'utilisateur qui a mis à jour l'absence.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Calculer la durée de l'absence en heures.
     *
     * @return float
     */
    public function getDureeHeuresAttribute()
    {
        return (float) $this->hours;
    }

    /**
     * Déterminer si l'absence est récente (moins de 7 jours).
     *
     * @return bool
     */
    public function getIsRecenteAttribute()
    {
        return $this->date->diffInDays(now()) < 7;
    }

    /**
     * Obtenir le statut formaté de l'absence.
     *
     * @return string
     */
    public function getStatutFormateAttribute()
    {
        if ($this->justified) {
            return 'Justifiée';
        }

        return 'Non justifiée';
    }

    // Noms de lecture historiques du service, sans dupliquer les données.
    public function getDateAbsenceAttribute(): ?string
    {
        return $this->date?->toDateString();
    }

    public function getNombreHeuresAttribute(): float
    {
        return (float) $this->hours;
    }

    public function getEstJustifieeAttribute(): bool
    {
        return (bool) $this->justified;
    }

    public function getJustificationAttribute(): ?string
    {
        return $this->justification_text;
    }

    public function getDateJustificationAttribute(): ?\DateTimeInterface
    {
        return $this->justification_date;
    }

    public function matiere()
    {
        return $this->belongsTo(ESBTPMatiere::class, 'matiere_id');
    }
}
