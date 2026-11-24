<?php

namespace App\Models;

use App\Enums\DepositStatus;
use Database\Factories\DepositFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $house_id
 * @property int $user_id
 * @property string $name
 * @property int $amount_sen
 * @property DepositStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'house_id',
    'user_id',
    'name',
    'amount_sen',
    'status',
])]
class Deposit extends Model
{
    /** @use HasFactory<DepositFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'status' => DepositStatus::class,
        ];
    }

    /**
     * @return BelongsTo<House, $this>
     */
    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<DepositDeduction, $this>
     */
    public function deductions(): HasMany
    {
        return $this->hasMany(DepositDeduction::class);
    }

    public function isHeld(): bool
    {
        return $this->status === DepositStatus::Held;
    }

    public function deductedSen(): int
    {
        if (array_key_exists('deductions_sum_amount_sen', $this->attributes)) {
            return (int) $this->attributes['deductions_sum_amount_sen'];
        }

        if ($this->relationLoaded('deductions')) {
            return (int) $this->deductions->sum('amount_sen');
        }

        return (int) $this->deductions()->sum('amount_sen');
    }

    public function netRefundableSen(): int
    {
        return $this->amount_sen - $this->deductedSen();
    }
}
