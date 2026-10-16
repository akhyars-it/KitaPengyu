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
use Illuminate\Support\Facades\Storage;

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
])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $appends = [
        'receipt_url',
    ];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'split_method' => SplitMethod::class,
            'due_date' => 'date',
            'is_recurring' => 'boolean',
        ];
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ExpenseParticipant::class);
    }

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

    public function getReceiptUrlAttribute(): ?string
    {
        if ($this->receipt_path === null || $this->receipt_path === '') {
            return null;
        }

        return Storage::url($this->receipt_path);
    }
}
