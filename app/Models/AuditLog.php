<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'house_id',
    'expense_id',
    'user_id',
    'action',
    'description',
    'subject_type',
    'subject_id',
    'properties',
])]
class AuditLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
        ];
    }

    /**
     * The record this entry is about: an expense, deposit, membership or house.
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
