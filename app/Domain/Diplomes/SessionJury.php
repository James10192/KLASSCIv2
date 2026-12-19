<?php

namespace App\Domain\Diplomes;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use Illuminate\Database\Eloquent\Model;

class SessionJury extends Model
{
    use RegistreParInstance;

    protected $table = 'diplome_sessions';
    protected $guarded = ['id'];
    protected $hidden = ['preuve', 'empreinte'];
    protected $casts = ['date_jury' => 'date'];

    public function classe()
    {
        return $this->belongsTo(ESBTPClasse::class, 'classe_id');
    }

    public function annee()
    {
        return $this->belongsTo(ESBTPAnneeUniversitaire::class, 'annee_universitaire_id');
    }

    public function dossiers()
    {
        return $this->hasMany(DossierDiplome::class, 'session_id');
    }

    public function entete(): array
    {
        return [
            'reference_pv' => $this->reference,
            'date_jury' => $this->date_jury->format('d/m/Y'),
            'promotion' => $this->promotion,
            'type_jury' => $this->type_jury,
            'classe' => $this->classe?->name ?? '',
            'annee' => $this->annee->display_name,
            'diplome' => $this->diplome,
            'specialite' => $this->specialite ?? '',
        ];
    }
}
