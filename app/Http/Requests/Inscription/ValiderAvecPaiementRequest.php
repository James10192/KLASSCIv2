<?php

namespace App\Http\Requests\Inscription;

use Illuminate\Foundation\Http\FormRequest;

class ValiderAvecPaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'submission_token' => 'nullable|uuid',
            'montant' => 'required|numeric|min:0',
            'fee_category_id' => 'required|exists:esbtp_frais_categories,id',
            'mode_paiement' => ['required', \Illuminate\Validation\Rule::in(\App\Enums\ModePaiement::values())],
            'organisme_financeur_id' => \App\Services\Finances\RattachementPriseEnCharge::REGLE,
            'reference_paiement' => 'nullable|string|max:100',
            'date_paiement' => 'required|date_format:Y-m-d',
            'motif_date' => 'nullable|string|min:10|max:300',
            'observations' => 'nullable|string|max:500',
        ];
    }
}
