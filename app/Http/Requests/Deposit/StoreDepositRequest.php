<?php

namespace App\Http\Requests\Deposit;

use App\Models\House;
use App\Rules\RinggitAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDepositRequest extends FormRequest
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
            // Checked against this house's active members in withValidator(),
            // which answers the same for unknown users and outsiders.
            'user_id' => ['required', 'integer'],
            'name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'string', new RinggitAmount],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var House|null $house */
            $house = $this->attributes->get('house');

            if ($house === null) {
                return;
            }

            $userId = $this->integer('user_id');
            $activeIds = $house->activeMembers()->pluck('user_id')->all();

            if ($userId > 0 && ! in_array($userId, $activeIds, true)) {
                $validator->errors()->add('user_id', 'You can only log a deposit for an active housemate.');
            }
        });
    }
}
