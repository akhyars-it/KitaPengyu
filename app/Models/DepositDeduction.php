<?php

namespace App\Models;

use Database\Factories\DepositDeductionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $deposit_id
 * @property int $amount_sen
 * @property string $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'deposit_id',
    'amount_sen',
    'description',
])]
class DepositDeduction extends Model
{
    /** @use HasFactory<DepositDeductionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Deposit, $this>
     */
    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }
}
