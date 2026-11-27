<?php

namespace App\Http\Requests\Deposit;

use App\Rules\RinggitAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the deposit's name and amount can change. The tenant and the
 * deductions are fixed, so neither is accepted here.
 */
class UpdateDepositRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'string', new RinggitAmount],
        ];
    }
}
