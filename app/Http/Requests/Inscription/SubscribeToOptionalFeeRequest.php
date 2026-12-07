<?php

namespace App\Http\Requests\Inscription;

use Illuminate\Foundation\Http\FormRequest;

class SubscribeToOptionalFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'frais_category_id' => 'required|exists:esbtp_frais_categories,id',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'create_and_pay' => 'nullable|boolean',
            'mode_paiement' => ['nullable', 'required_if:create_and_pay,1', \Illuminate\Validation\Rule::in(array_keys(array_diff_key(\App\Enums\ModePaiement::selectOptions(), ['autre' => true])))],
            'organisme_financeur_id' => \App\Services\Finances\RattachementPriseEnCharge::REGLE,
            'reference_paiement' => 'nullable|string|max:100',
        ];
    }
}
