<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payment_id',
    'expense_participant_id',
    'allocated_amount',
])]
class PaymentAllocation extends Model
{
    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:2',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function expenseParticipant(): BelongsTo
    {
        return $this->belongsTo(ExpenseParticipant::class);
    }
}
