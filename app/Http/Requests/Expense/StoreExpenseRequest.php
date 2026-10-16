<?php

namespace App\Http\Requests\Expense;

use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Services\SplitCalculator;
use App\Support\DocumentStorage;
use App\Support\ExpenseCategories;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Expense::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(ExpenseCategories::all())],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'year_month' => ['required', 'date_format:Y-m'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'split_method' => ['required', Rule::enum(SplitMethod::class)],
            'responsible_user_ids' => ['required', 'array', 'min:1'],
            'responsible_user_ids.*' => ['integer'],
            'custom_amounts' => ['nullable', 'array'],
            'custom_amounts.*' => ['nullable', 'string'],
            'percentages' => ['required_if:split_method,percentage', 'nullable', 'array'],
            'percentages.*' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'receipt' => DocumentStorage::RULES,
            'is_recurring' => ['sometimes', 'boolean'],
            'recurrence_day_of_month' => ['required_if:is_recurring,true', 'nullable', 'integer', 'min:1', 'max:31'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_recurring' => $this->boolean('is_recurring'),
            'recurrence_day_of_month' => $this->boolean('is_recurring') && $this->filled('recurrence_day_of_month')
                ? (int) $this->input('recurrence_day_of_month')
                : null,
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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => 'Enter a valid ringgit amount with up to two decimal places.',
            'percentages.*.regex' => 'Percentages must be numbers with up to two decimal places.',
            'percentages.required_if' => 'Enter a percentage for each responsible housemate.',
            'recurrence_day_of_month.required_if' => 'Enter the day of the month this bill should recur.',
        ];
    }
}
