<?php

namespace App\Models;

use Database\Factories\DepositDeductionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(Deposit::class);
    }
}
