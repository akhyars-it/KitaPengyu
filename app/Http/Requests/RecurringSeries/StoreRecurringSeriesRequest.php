<?php

namespace App\Http\Requests\RecurringSeries;

use App\Enums\SplitMethod;
use App\Models\RecurringSeries;
use App\Rules\RinggitAmount;
use App\Services\SplitCalculator;
use App\Support\ExpenseCategories;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StoreRecurringSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', RecurringSeries::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(ExpenseCategories::all())],
            'amount' => ['required', 'string', new RinggitAmount],
            'description' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'split_method' => ['required', Rule::enum(SplitMethod::class)],
            'recurrence_day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
            'responsible_user_ids' => ['required', 'array', 'min:1'],
            'responsible_user_ids.*' => ['integer'],
            'custom_amounts' => ['nullable', 'array'],
            'custom_amounts.*' => ['nullable', 'string', new RinggitAmount],
            'percentages' => ['required_if:split_method,percentage', 'nullable', 'array'],
            'percentages.*' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'generate_current_month' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'generate_current_month' => $this->boolean('generate_current_month'),
        ]);

        $percentages = $this->input('percentages');

        if (! is_array($percentages)) {
            return;
        }

        $normalized = [];

        foreach ($percentages as $userId => $percentage) {
            if ($percentage === null || $percentage === '') {
                continue;
            }

            $normalized[$userId] = is_numeric($percentage) ? (string) $percentage : $percentage;
        }

        $this->merge(['percentages' => $normalized]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('split_method') === SplitMethod::Custom->value) {
                $this->validateCustomAmountKeys($validator);

                return;
            }

            if ($this->input('split_method') !== SplitMethod::Percentage->value) {
                return;
            }

            $responsibleUserIds = array_map('intval', $this->input('responsible_user_ids', []));
            $percentages = [];

            foreach ($responsibleUserIds as $userId) {
                $percentage = $this->input("percentages.{$userId}");

                if ($percentage === null || $percentage === '') {
                    continue;
                }

                $percentages[$userId] = (string) $percentage;
            }

            try {
                $points = (new SplitCalculator)->percentagesToBasisPoints($percentages);
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('percentages', $exception->getMessage());

                return;
            }

            if ($points === [] || array_sum($points) !== 10000) {
                $validator->errors()->add('percentages', 'The sum of these percentages must equal exactly 100.');
            }
        });
    }

    private function validateCustomAmountKeys(Validator $validator): void
    {
        $customAmounts = $this->input('custom_amounts', []);

        if (! is_array($customAmounts)) {
            return;
        }

        $responsible = array_map('intval', (array) $this->input('responsible_user_ids', []));

        foreach ($customAmounts as $userId => $amount) {
            if ($amount === null || $amount === '') {
                continue;
            }

            if (! ctype_digit((string) $userId) || ! in_array((int) $userId, $responsible, true)) {
                $validator->errors()->add(
                    'custom_amounts',
                    'Custom amounts can only be assigned to the selected housemates.',
                );

                return;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'percentages.*.regex' => 'Percentages must be numbers with up to two decimal places.',
            'percentages.required_if' => 'Enter a percentage for each responsible housemate.',
            'recurrence_day_of_month.required' => 'Enter the day of the month this bill should recur.',
        ];
    }
}
