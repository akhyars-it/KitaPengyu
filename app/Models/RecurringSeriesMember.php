<?php

namespace App\Models;

use Database\Factories\RecurringSeriesMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $recurring_series_id
 * @property int $user_id
 * @property int|null $amount_sen
 * @property string|null $percentage
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'recurring_series_id',
    'user_id',
    'amount_sen',
    'percentage',
])]
class RecurringSeriesMember extends Model
{
    /** @use HasFactory<RecurringSeriesMemberFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'percentage' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<RecurringSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(RecurringSeries::class, 'recurring_series_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
