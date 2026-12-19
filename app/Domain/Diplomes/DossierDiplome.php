<?php

namespace App\Domain\Diplomes;

use App\Models\ESBTPEtudiant;
use Illuminate\Database\Eloquent\Model;

class DossierDiplome extends Model
{
    public const DECISIONS = [
        'en_attente' => 'En attente du jury',
        'admis' => 'Admis',
        'ajourne' => 'Ajourné',
        'refuse' => 'Refusé',
        'reporte' => 'Reporté',
    ];

    use RegistreParInstance;

    protected $table = 'diplome_dossiers';
    protected $guarded = ['id'];
    protected $hidden = ['preuve', 'empreinte', 'cle_dossier'];
    protected $casts = [
        'donnees_approuvees' => 'array',
        'date_jury' => 'date',
        'approved_at' => 'datetime',
        'revision' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $dossier) {
            if ($dossier->getOriginal('statut') === 'valide' && $dossier->attestations()->where('statut', 'valide')->exists()) {
                throw new \LogicException('Annulez les attestations valides avant toute modification.');
            }
        });
    }

    public function session()
    {
        return $this->belongsTo(SessionJury::class, 'session_id');
    }

    public function etudiant()
    {
        return $this->belongsTo(ESBTPEtudiant::class, 'etudiant_id');
    }

    public function attestations()
    {
        return $this->hasMany(AttestationDiplome::class, 'dossier_id');
    }

    public function evenements()
    {
        return $this->hasMany(EvenementRegistre::class, 'dossier_id');
    }

    public function source(): self|SessionJury
    {
        return $this->session ?? $this;
    }

    private function etatCivil(): array
    {
        return [
            'civilite' => match ($this->etudiant?->sexe) {
                'F' => 'Madame',
                'M' => 'Monsieur',
                default => '',
            },
            'date_naissance' => $this->etudiant?->date_naissance?->format('d/m/Y') ?? '',
            'lieu_naissance' => $this->etudiant?->lieu_naissance ?? '',
            'nationalite' => $this->etudiant?->nationalite ?? '',
        ];
    }

    public function donnees(): array
    {
        return [
            'etudiant_id' => $this->etudiant_id,
            'nom' => $this->etudiant?->nom ?? '',
            'prenoms' => $this->etudiant?->prenoms ?? '',
            ...$this->etatCivil(),
            'type_jury' => $this->session?->type_jury ?? '',
            'matricule' => $this->matricule,
            'diplome' => $this->diplome,
            'specialite' => $this->specialite ?? '',
            'mention' => $this->mention ?? '',
            'date_jury' => $this->date_jury->format('d/m/Y'),
            'reference_pv' => $this->reference_pv ?? '',
            'annee' => $this->annee,
            'decision' => $this->decision,
            'page_pv' => $this->page_pv,
            'empreinte' => $this->source()->empreinte,
        ];
    }

    /** Lie la validation aux données affichées, même si la fiche étudiant est modifiée entre-temps. */
    public function empreinteControle(): string
    {
        return hash_hmac('sha256', json_encode([
            $this->instance, $this->id, $this->revision, $this->donnees(),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function concordeAvecSession(): bool
    {
        return ! $this->session_id || ($this->session && $this->session->diplome === $this->diplome
            && (blank($this->session->specialite) || $this->session->specialite === $this->specialite));
    }

    public function identiteAffichee(): string
    {
        if ($this->statut === 'valide') {
            return trim(($this->donnees_approuvees['nom'] ?? '').' '.($this->donnees_approuvees['prenoms'] ?? '')) ?: 'Identité à vérifier';
        }

        return $this->etudiant?->nom_complet ?: 'Identité à vérifier';
    }

    public function identiteModifiee(): bool
    {
        if ($this->statut !== 'valide') {
            return false;
        }
        foreach (['nom', 'prenoms', 'matricule'] as $champ) {
            if (($this->donnees_approuvees[$champ] ?? '') !== ($this->etudiant?->$champ ?? '')) {
                return true;
            }
        }

        // Les anciens instantanés ne contiennent pas l’état civil complémentaire.
        foreach ($this->etatCivil() as $champ => $valeur) {
            if (array_key_exists($champ, $this->donnees_approuvees ?? []) && $this->donnees_approuvees[$champ] !== $valeur) {
                return true;
            }
        }

        return false;
    }

    public function blocage(): ?string
    {
        return match (true) {
            $this->statut === 'correction' => $this->motif_retour ?: 'Correction demandée par la direction.',
            ! $this->concordeAvecSession() => 'Diplôme ou spécialité incompatible avec le PV.',
            ! $this->etudiant_id => 'Matricule introuvable ou ambigu. Corriger l’identité.',
            $this->date_jury->isAfter(today()) => 'La date du jury n’est pas encore passée.',
            $this->decision === 'en_attente' => 'Décision du jury à renseigner.',
            ! $this->source()->preuve => $this->session_id ? 'Scan du PV signé à déposer.' : 'Justificatif historique à joindre.',
            $this->session_id && ! $this->page_pv => 'Page du PV à indiquer.',
            $this->statut !== 'valide' => 'Comparaison et validation par la direction requises.',
            $this->decision !== 'admis' => 'Décision du jury sans admission.',
            ! $this->eligible() => 'Justificatif ou validation à vérifier.',
            default => null,
        };
    }

    public function eligible(): bool
    {
        $donnees = $this->donnees_approuvees;
        $source = $this->source();

        return $this->instance === ModeleDiplome::instance()
            && $this->statut === 'valide' && $this->decision === 'admis'
            && $this->concordeAvecSession()
            && $this->date_jury->lte(today())
            && $this->etudiant_id && $this->approved_by && $this->approved_at
            && (! in_array($this->approved_by, [$this->created_by, $this->updated_by, $this->session?->depose_par])
                || (($donnees['auto_validation'] ?? false) === true
                    && in_array($donnees['mode_validation'] ?? null, ['manuelle', 'automatique'], true)))
            && ($donnees['etudiant_id'] ?? null) === $this->etudiant_id
            && ($donnees['decision'] ?? null) === 'admis'
            && filled($donnees['nom'] ?? null) && filled($donnees['matricule'] ?? null)
            && ($donnees['empreinte'] ?? null) === $source->empreinte
            && (! $this->session_id || $this->page_pv)
            && PreuveDiplome::conforme($source->preuve, $source->empreinte);
    }
}
