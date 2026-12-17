<?php

namespace App\Http\Requests\Resultat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

class ResultatsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Même périmètre en HTML et lors du défilement AJAX. Un lien historique
     * explicite ne nécessite aucune lecture de l'année de travail.
     *
     * @return array{0: int|null, 1: bool}
     */
    public static function perimetreListe(Request $request, \Closure $anneeCourante): array
    {
        return [
            $request->filled('annee_universitaire_id')
                ? $request->integer('annee_universitaire_id')
                : $anneeCourante(),
            $request->boolean('include_all_statuses'),
        ];
    }

    public function rules(): array
    {
        return [
            'classe_id' => 'nullable|exists:esbtp_classes,id',
            'inscription_id' => 'nullable|integer|exists:esbtp_inscriptions,id',
            'semestre' => 'nullable|in:1,2',
            'periode' => 'nullable|in:1,2,semestre1,semestre2,annuel',
            'annee_universitaire_id' => 'nullable|exists:esbtp_annee_universitaires,id',
            'include_all_statuses' => 'nullable|boolean',
        ];
    }
}
