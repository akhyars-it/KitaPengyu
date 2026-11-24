<?php

namespace App\Http\Requests\House;

use App\Support\DocumentStorage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreHouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeMembership === null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('number_of_rooms') === '') {
            $this->merge(['number_of_rooms' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'description' => ['nullable', 'string', 'max:2000'],
            'rental_due_date' => ['nullable', 'string', 'max:100'],
            'number_of_rooms' => ['nullable', 'integer', 'min:1', 'max:50'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'payment_qr' => DocumentStorage::PAYMENT_QR_RULES,
        ];
    }
}
