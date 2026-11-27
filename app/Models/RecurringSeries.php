<?php

namespace App\Models;

use App\Enums\RecurringSeriesStatus;
use App\Enums\SplitMethod;
use Database\Factories\RecurringSeriesFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $house_id
 * @property string $name
 * @property string|null $description
 * @property string|null $notes
 * @property string $category
 * @property int $amount_sen
 * @property SplitMethod $split_method
 * @property int $recurrence_day_of_month
 * @property RecurringSeriesStatus $status
 * @property Carbon|null $stopped_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'house_id',
    'name',
    'description',
    'notes',
    'category',
    'amount_sen',
    'split_method',
    'recurrence_day_of_month',
    'status',
    'stopped_at',
    'created_by',
])]
class RecurringSeries extends Model
{
    /** @use HasFactory<RecurringSeriesFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'recurrence_day_of_month' => 'integer',
            'split_method' => SplitMethod::class,
            'status' => RecurringSeriesStatus::class,
            'stopped_at' => 'datetime',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<RecurringSeriesMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(RecurringSeriesMember::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function isActive(): bool
    {
        return $this->status === RecurringSeriesStatus::Active;
    }

    public function isPaused(): bool
    {
        return $this->status === RecurringSeriesStatus::Paused;
    }

    public function isStopped(): bool
    {
        return $this->status === RecurringSeriesStatus::Stopped;
    }

    public function canBeEdited(): bool
    {
        return $this->isActive() || $this->isPaused();
    }
}
