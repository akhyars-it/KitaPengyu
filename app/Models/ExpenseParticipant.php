<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Database\Factories\ExpenseParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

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
])]
class ExpenseParticipant extends Model
{
    /** @use HasFactory<ExpenseParticipantFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $appends = [
        'payment_proof_url',
    ];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'percentage' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function paymentAllocation(): HasOne
    {
        return $this->hasOne(PaymentAllocation::class);
    }

    public function isOutstanding(): bool
    {
        return $this->payment_status->isOutstanding();
    }

    public function getPaymentProofUrlAttribute(): ?string
    {
        if ($this->payment_proof_path === null || $this->payment_proof_path === '') {
            return null;
        }

        return Storage::url($this->payment_proof_path);
    }
}
