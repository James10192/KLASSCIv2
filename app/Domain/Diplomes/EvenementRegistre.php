<?php

namespace App\Domain\Diplomes;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EvenementRegistre extends Model
{
    use RegistreParInstance;

    protected $table = 'diplome_evenements';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    public function acteur()
    {
        return $this->belongsTo(User::class, 'acteur_id');
    }

    public static function tracer(DossierDiplome|SessionJury $objet, string $action, array $details = []): void
    {
        self::create([
            'dossier_id' => $objet instanceof DossierDiplome ? $objet->id : null,
            'session_id' => $objet instanceof DossierDiplome ? $objet->session_id : $objet->id,
            'acteur_id' => auth()->id(),
            'action' => $action,
            'details' => $details,
        ]);
    }
}
