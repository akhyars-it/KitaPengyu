<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payment_id
 * @property int $expense_participant_id
 * @property int $allocated_amount_sen
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'payment_id',
    'expense_participant_id',
    'allocated_amount_sen',
])]
class PaymentAllocation extends Model
{
    protected function casts(): array
    {
        return [
            'allocated_amount_sen' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<ExpenseParticipant, $this>
     */
    public function expenseParticipant(): BelongsTo
    {
        return $this->belongsTo(ExpenseParticipant::class);
    }
}
