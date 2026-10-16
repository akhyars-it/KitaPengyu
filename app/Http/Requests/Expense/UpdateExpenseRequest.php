<?php

namespace App\Http\Requests\Expense;

class UpdateExpenseRequest extends StoreExpenseRequest
{
    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense !== null && $this->user()?->can('update', $expense);
    }
}
