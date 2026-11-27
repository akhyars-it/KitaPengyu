<?php

namespace App\Http\Requests\Expense;

class UpdateExpenseRequest extends StoreExpenseRequest
{
    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense !== null && $this->user()?->can('update', $expense);
    }

    /**
     * Recurring schedules are managed on /recurring; edit mode only changes this month's bill.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['is_recurring'], $rules['recurrence_day_of_month']);

        return $rules;
    }

    protected function prepareForValidation(): void
    {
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
}
