<?php

namespace App\Http\Requests\HouseMember;

use App\Models\House;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHouseMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var House|null $house */
        $house = $this->attributes->get('house');

        return $house !== null && $this->user()?->can('manageMembers', $house);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'room_type' => $this->filled('room_type') ? $this->input('room_type') : null,
            'residence_start_date' => $this->filled('residence_start_date') ? $this->input('residence_start_date') : null,
            'contract_end_date' => $this->filled('contract_end_date') ? $this->input('contract_end_date') : null,
            'parking_lot_number' => $this->filled('parking_lot_number') ? $this->input('parking_lot_number') : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_type' => ['nullable', 'string', 'max:255'],
            'residence_start_date' => ['nullable', 'date'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:residence_start_date'],
            'parking_lot_number' => ['nullable', 'string', 'max:255'],
        ];
    }
}
