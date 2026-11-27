<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $house_id
 * @property string $name
 * @property string $category
 * @property int $amount_sen
 * @property string $year_month
 * @property string|null $description
 * @property Carbon|null $due_date
 * @property string|null $notes
 * @property SplitMethod $split_method
 * @property int $created_by
 * @property string|null $receipt_path
 * @property bool $is_recurring
 * @property int|null $recurrence_day_of_month
 * @property int|null $recurring_source_id
 * @property int|null $recurring_series_id
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'house_id',
    'name',
    'category',
    'amount_sen',
    'year_month',
    'description',
    'due_date',
    'notes',
    'split_method',
    'created_by',
    'receipt_path',
    'is_recurring',
    'recurrence_day_of_month',
    'recurring_series_id',
])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'split_method' => SplitMethod::class,
            'due_date' => 'date',
            'is_recurring' => 'boolean',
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
     * @return HasMany<ExpenseParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ExpenseParticipant::class);
    }

    /**
     * The first bill of the legacy recurring series this bill was generated from.
     *
     * @return BelongsTo<Expense, $this>
     */
    public function recurringSource(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'recurring_source_id');
    }

    /**
     * @return BelongsTo<RecurringSeries, $this>
     */
    public function recurringSeries(): BelongsTo
    {
        return $this->belongsTo(RecurringSeries::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function isLocked(): bool
    {
        return $this->participants()
            ->where('payment_status', '!=', PaymentStatus::Unpaid)
            ->exists();
    }
}
