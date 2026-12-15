<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class ESBTPAnneeUniversitaire extends Model
{
    use HasFactory, SoftDeletes;

    /** Année administrative de travail, sans bascule ni écriture implicite. */
    public static function anneeCourante(): ?self
    {
        return static::getCurrent();
    }

    /** Clé de cache pour l'année courante (TTL court : tenants stables). */
    public const CURRENT_CACHE_KEY = 'esbtp:annee_universitaire:current:v2';

    /** Scope : filtre l'année universitaire configurée (`is_current = true`). */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    /**
     * Récupère l'année universitaire en cours, avec cache 10 min.
     * Utilisé partout où on faisait `Annee::where('is_current', true)->first()`.
     */
    public static function getCurrent(): ?self
    {
        // Le repli dépend du jour local. Ne pas franchir minuit avec une valeur périmée.
        $maintenant = now();
        $expiration = $maintenant->copy()->addMinutes(10)->min($maintenant->copy()->addDay()->startOfDay());

        return Cache::remember(self::CURRENT_CACHE_KEY, $expiration, fn () =>
            app(\App\Domain\Academique\AnneesUniversitaires::class)->anneeDeTravail($maintenant)
        );
    }

    /** À appeler après un changement d'année courante (admin only). */
    public static function flushCurrentCache(): void
    {
        Cache::forget(self::CURRENT_CACHE_KEY);
    }

    /**
     * Toute ecriture sur une annee peut changer la courante (ou ses dates,
     * affichees dans la barre du haut) : le cache tombe a chaque fois.
     */
    protected static function booted(): void
    {
        // Apres validation de la transaction : vide avant, le cache se
        // remplirait de nouveau avec l'ancienne valeur, lue par une requete
        // concurrente.
        $vider = fn () => \Illuminate\Support\Facades\DB::afterCommit(fn () => static::flushCurrentCache());
        static::saved($vider);
        static::deleted($vider);
    }

    /**
     * L'annee est-elle terminee ? Sa date de fin est passee, dans le fuseau de
     * l'application. Une seule regle pour la barre du haut, la fenetre
     * « Accepter et inscrire » et le formulaire complet.
     */
    public function estTerminee(): bool
    {
        return $this->end_date !== null && $this->end_date->lt(today());
    }

    /**
     * La table associée au modèle.
     *
     * @var string
     */
    protected $table = 'esbtp_annee_universitaires';

    /**
     * Les attributs qui sont assignables en masse.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'is_current',
        'is_active',
        'description',
    ];

    /**
     * Les attributs qui doivent être convertis en types natifs.
     *
     * @var array
     */
    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Alias d'accesseurs : du code legacy lit `$annee->date_debut` et `$annee->date_fin`
     * alors que les colonnes DB sont `start_date` / `end_date`. Ces accesseurs évitent
     * de propager le rename à travers BulletinService + ESBTPAbsenceService + plusieurs
     * vues. Spam de logs "Dates de l'année universitaire non définies" éliminé.
     */
    public function getDateDebutAttribute()
    {
        return $this->start_date;
    }

    public function getDateFinAttribute()
    {
        return $this->end_date;
    }

    public function getDisplayNameAttribute(): string
    {
        $name = trim((string) $this->name);
        if ($name !== '' && $name !== '-') {
            return $name;
        }

        $libelle = trim((string) ($this->attributes['libelle'] ?? null));
        if ($libelle !== '' && $libelle !== '-') {
            return $libelle;
        }

        $startYear = $this->normalizeYearPart($this->getRawOriginal('annee_debut'))
            ?? $this->normalizeYearPart($this->attributes['start_date'] ?? null);
        $endYear = $this->normalizeYearPart($this->getRawOriginal('annee_fin'))
            ?? $this->normalizeYearPart($this->attributes['end_date'] ?? null);

        if ($startYear && $endYear) {
            return "{$startYear}-{$endYear}";
        }

        if ($startYear) {
            return (string) $startYear;
        }

        return 'Année #'.$this->id;
    }

    private function normalizeYearPart(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y');
        }

        $text = trim((string) $value);
        if ($text === '' || $text === '-') {
            return null;
        }

        if (preg_match('/^\d{4}/', $text, $matches)) {
            return $matches[0];
        }

        return $text;
    }

    /**
     * Obtenir les inscriptions associées à cette année universitaire.
     *
     * Une année universitaire peut avoir plusieurs inscriptions.
     * Par exemple, l'année 2024-2025 peut avoir plusieurs étudiants inscrits.
     */
    public function inscriptions()
    {
        return $this->hasMany(ESBTPInscription::class, 'annee_universitaire_id');
    }

    /**
     * Définir cette année universitaire comme l'année en cours.
     * Cette méthode désactive également toutes les autres années universitaires.
     * 
     * @return bool
     */
    public function setAsCurrent()
    {
        // Un seul chemin pour l'écran, la CLI et Nanan : il bascule le drapeau
        // et vide le cache APRÈS le commit (voir AnneesUniversitaires).
        app(\App\Domain\Academique\AnneesUniversitaires::class)->definirCourante($this);

        return true;
    }
}
