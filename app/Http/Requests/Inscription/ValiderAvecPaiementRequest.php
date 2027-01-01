<?php

namespace App\Http\Requests\Inscription;

use Illuminate\Foundation\Http\FormRequest;

class ValiderAvecPaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function donneesSoumission(): array
    {
        $donnees = $this->validated() + [
            'flux' => 'inscription',
            'validate_payment' => $this->boolean('validate_payment'),
            'auto_validate_inscription' => $this->boolean('auto_validate_inscription'),
        ];
        unset($donnees['submission_token']);
        $donnees['montant'] = (float) $donnees['montant'];
        $donnees['fee_category_id'] = (int) $donnees['fee_category_id'];

        return $donnees;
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
