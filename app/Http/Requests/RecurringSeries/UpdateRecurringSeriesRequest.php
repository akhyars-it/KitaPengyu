<?php

namespace App\Http\Requests\RecurringSeries;

class UpdateRecurringSeriesRequest extends StoreRecurringSeriesRequest
{
    public function authorize(): bool
    {
        $series = $this->route('recurringSeries');
        $membership = $this->user()?->activeMembership;

        if ($series !== null && $membership !== null && $series->house_id !== $membership->house_id) {
            abort(404);
        }

        return $series !== null && ($this->user()?->can('update', $series) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['generate_current_month']);

        return $rules;
    }
}
