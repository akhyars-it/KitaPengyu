<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'user_id',
    'house_id',
    'amount',
    'receipt_path',
    'notes',
    'paid_at',
])]
class Payment extends Model
{
    /**
     * @var list<string>
     */
    protected $appends = [
        'receipt_url',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function getReceiptUrlAttribute(): ?string
    {
        if ($this->receipt_path === null || $this->receipt_path === '') {
            return null;
        }

        return Storage::disk('s3')->url($this->receipt_path);
    }
}
