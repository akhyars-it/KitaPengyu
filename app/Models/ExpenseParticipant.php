<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Database\Factories\ExpenseParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $expense_id
 * @property int $user_id
 * @property int $amount_sen
 * @property PaymentStatus $payment_status
 * @property Carbon|null $paid_at
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $payment_proof_path
 * @property string|null $percentage
 * @property bool $remainder_only
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'expense_id',
    'user_id',
    'amount_sen',
    'payment_status',
    'paid_at',
    'verified_by',
    'verified_at',
    'payment_proof_path',
    'percentage',
    'remainder_only',
])]
class ExpenseParticipant extends Model
{
    /** @use HasFactory<ExpenseParticipantFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'percentage' => 'decimal:2',
            'remainder_only' => 'boolean',
            'payment_status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return HasOne<PaymentAllocation, $this>
     */
    public function paymentAllocation(): HasOne
    {
        return $this->hasOne(PaymentAllocation::class);
    }

    public function isOutstanding(): bool
    {
        return $this->payment_status->isOutstanding();
    }
}
