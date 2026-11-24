<?php

namespace App\Http\Requests\Deposit;

use App\Rules\RinggitAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDepositDeductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeMembership?->isAdmin() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', new RinggitAmount],
            'description' => ['required', 'string', 'max:255'],
        ];
    }
}
