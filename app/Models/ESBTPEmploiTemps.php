<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

class ESBTPEmploiTemps extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * La table associée au modèle.
     *
     * @var string
     */
    protected $table = 'esbtp_emploi_temps';

    /**
     * Les attributs qui sont assignables en masse.
     *
     * @var array
     */
    protected $fillable = [
        'titre',
        'classe_id',
        'annee_universitaire_id',
        'semestre',
        'date_debut',
        'date_fin',
        'is_active',
        'is_current',
        'created_by',
        'updated_by'
    ];

    /**
     * Les attributs qui doivent être convertis en types natifs.
     *
     * @var array
     */
    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'is_active' => 'boolean',
        'is_current' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Les événements de modèle.
     */
    protected static function boot()
    {
        parent::boot();

        // Avant la suppression (soft delete)
        static::deleting(function ($emploiTemps) {
            try {
                // Journaliser l'événement
                Log::info('Suppression de l\'emploi du temps ID: ' . $emploiTemps->id);

                // Récupérer toutes les séances de cours associées
                $seances = $emploiTemps->seances;

                if ($seances->count() > 0) {
                    Log::info('Nombre de séances associées: ' . $seances->count());

                    // Option 1: Supprimer toutes les séances associées
                    foreach ($seances as $seance) {
                        Log::info('Suppression de la séance ID: ' . $seance->id);
                        $seance->delete();
                    }

                    // Option 2 (alternative): Mettre à jour les séances pour qu'elles référencent un autre emploi du temps
                    // Cette option nécessiterait de trouver un emploi du temps alternatif
                    // et de mettre à jour les séances pour qu'elles le référencent
                }
            } catch (\Exception $e) {
                Log::error('Erreur lors de la suppression des séances associées: ' . $e->getMessage());
                Log::error('Trace: ' . $e->getTraceAsString());
                // Ne pas bloquer la suppression de l'emploi du temps
            }
        });
    }

    /**
     * Relation avec la classe associée à cet emploi du temps.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function classe()
    {
        return $this->belongsTo(ESBTPClasse::class, 'classe_id');
    }

    /**
     * Relation avec l'année universitaire associée à cet emploi du temps.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function annee()
    {
        return $this->belongsTo(ESBTPAnneeUniversitaire::class, 'annee_universitaire_id');
    }

    /**
     * Relation avec les séances de cours de cet emploi du temps.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function seances()
    {
        return $this->hasMany(ESBTPSeanceCours::class, 'emploi_temps_id');
    }

    /**
     * La date, dans cette période, du jour de semaine donné.
     *
     * Ici et non dans un contrôleur : plusieurs endroits calculaient cette date,
     * chacun à sa façon, et la plupart par un raccourci qui n'est juste que si
     * la période commence un lundi — ce que rien n'impose. Le décompte exact,
     * les sites concernés et ce que chacun rendait sont dans le docbloc de
     * `JourDeLaSemaine::decalageDepuis()`, qui est le seul endroit du code à
     * les porter. Ne les recopiez pas ici.
     *
     * Le jour accepte les deux écritures de `esbtp_seance_cours.jour` : l'entier
     * de la liste des séances comme le libellé de l'emploi du temps.
     *
     * Rend `null` plutôt qu'une date approchée quand le jour est illisible ou la
     * période sans début : une date fausse se propagerait aux heures de
     * l'enseignant et à son émargement, où personne ne la rattraperait.
     */
    public function dateDuJour(mixed $jour): ?\Carbon\Carbon
    {
        if (! $this->date_debut) {
            return null;
        }

        $debut = \Carbon\Carbon::parse($this->date_debut);
        $decalage = \App\Domain\EmploiTemps\JourDeLaSemaine::decalageDepuis($jour, $debut->dayOfWeekIso);

        return $decalage === null ? null : $debut->copy()->addDays($decalage);
    }

    /**
     * La période des évaluations posées sur cet emploi du temps
     * (`semestre1` / `semestre2`), lue sur son semestre. L'écran l'écrit
     * « Semestre 1 », d'autres chemins « 1 » ou « semestre1 » : on lit le
     * chiffre. « Année complète », que le formulaire propose aussi, n'en
     * porte pas → null : la frontière entre semestres appartient à l'école, on
     * ne la devine pas ici (voir `AlignementDuDevoir::periodeALaCreation()`).
     */
    public function periodeDEvaluation(): ?string
    {
        return preg_match('/^\D*([12])\D*$/', (string) $this->semestre, $m) ? 'semestre'.$m[1] : null;
    }

    /**
     * Relation avec l'utilisateur qui a créé l'emploi du temps.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relation avec l'utilisateur qui a mis à jour l'emploi du temps.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    
    /**
     * Obtenir la période de validité de l'emploi du temps.
     *
     * @return string
     */
    public function getPeriodeValiditeAttribute()
    {
        $debut = $this->date_debut ? $this->date_debut->format('d/m/Y') : 'Non définie';
        $fin = $this->date_fin ? $this->date_fin->format('d/m/Y') : 'Non définie';

        return "Du {$debut} au {$fin}";
    }

    /**
     * Vérifie si l'emploi du temps est en cours de validité.
     *
     * @return bool
     */
    public function estEnCours()
    {
        return $this->is_active && $this->statutPeriode() === 'current';
    }

    /** La période calendaire et l’activation manuelle sont indépendantes. */
    public function statutPeriode(): string
    {
        $debut = $this->date_debut;
        $fin = $this->date_fin;
        if (! $debut || ! $fin || $debut->gt($fin)) {
            return 'unknown';
        }

        $jour = today();

        return $fin->lt($jour) ? 'expired' : ($debut->gt($jour) ? 'upcoming' : 'current');
    }

    public function libellePeriode(?string $periode = null): string
    {
        return match ($periode ?? $this->statutPeriode()) {
            'current' => 'En cours',
            'upcoming' => 'À venir',
            'expired' => 'Expiré',
            default => 'Dates à vérifier',
        };
    }

    public function scopeFiltrerStatuts($query, array $filtres)
    {
        foreach (['is_active', 'is_current'] as $champ) {
            $valeur = $filtres[$champ] ?? null;
            if (in_array($valeur, ['1', '0', 'true', 'false', true, false, 1, 0], true)) {
                $query->where($champ, filter_var($valeur, FILTER_VALIDATE_BOOLEAN));
            }
        }

        $periode = $filtres['period_status'] ?? null;
        if (! in_array($periode, ['current', 'upcoming', 'expired'], true)) {
            return $query;
        }

        $jour = today()->toDateString();
        $query->whereColumn('date_debut', '<=', 'date_fin');

        return match ($periode) {
            'current' => $query->where('date_debut', '<=', $jour)->where('date_fin', '>=', $jour),
            'upcoming' => $query->where('date_debut', '>', $jour),
            'expired' => $query->where('date_fin', '<', $jour),
        };
    }

    public function scopeCurrent($query)
    {
        return $query->where('is_current', true);
    }

    public static function setAsCurrent($id)
    {
        // Récupérer la classe de l'emploi du temps
        $emploi = self::find($id, ['classe_id', 'annee_universitaire_id']);

        if (! $emploi?->classe_id || ! $emploi->annee_universitaire_id) {
            \Log::error('Impossible de définir l\'emploi du temps comme actuel: classe non trouvée', [
                'emploi_temps_id' => $id
            ]);
            return false;
        }

        // Désactiver tous les autres emplois du temps pour cette classe
        self::where('classe_id', $emploi->classe_id)
            ->where('annee_universitaire_id', $emploi->annee_universitaire_id)
            ->where('id', '!=', $id)
            ->update([
                'is_current' => false,
                'is_active' => false
            ]);

        // Activer cet emploi du temps
        return self::where('id', $id)->update([
            'is_current' => true,
            'is_active' => true
        ]);
    }

    /**
     * Vérifie si la période de l'emploi du temps correspond à une semaine (5 jours maximum).
     *
     * @return bool
     */
    public function estUneSemaine()
    {
        if (!$this->date_debut || !$this->date_fin) {
            return false;
        }

        // Calculer la différence en jours
        $diffJours = $this->date_debut->diffInDays($this->date_fin);

        // La différence doit être inférieure ou égale à 5 pour avoir 6 jours au maximum
        // (jour de début + 5 jours = 6 jours au total : lundi au samedi)
        return $diffJours <= 5;
    }

    /**
     * Génère les dates de la semaine courante (lundi au samedi).
     *
     * @return array Tableau associatif avec les dates de début et de fin
     */
    public static function genererSemaineCourante()
    {
        $aujourdhui = now();

        // Trouver le lundi de la semaine courante
        $lundi = $aujourdhui->copy()->startOfWeek();

        // Trouver le samedi de la semaine courante
        $samedi = $lundi->copy()->addDays(5);

        return [
            'date_debut' => $lundi->format('Y-m-d'),
            'date_fin' => $samedi->format('Y-m-d')
        ];
    }

    /**
     * Vérifie si la période de l'emploi du temps chevauche une autre période.
     *
     * @param int|null $excludeId ID de l'emploi du temps à exclure de la vérification
     * @return bool
     */
    public function chavauchePeriode($excludeId = null)
    {
        $query = self::where('classe_id', $this->classe_id)
                    ->where(function($q) {
                        $q->whereBetween('date_debut', [$this->date_debut, $this->date_fin])
                          ->orWhereBetween('date_fin', [$this->date_debut, $this->date_fin])
                          ->orWhere(function($q2) {
                              $q2->where('date_debut', '<=', $this->date_debut)
                                 ->where('date_fin', '>=', $this->date_fin);
                          });
                    });

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }
}
