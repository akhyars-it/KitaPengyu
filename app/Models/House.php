<?php

namespace App\Models;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use Database\Factories\HouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'address',
    'description',
    'rental_due_date',
    'number_of_rooms',
    'house_code',
    'house_code_enabled',
    'payment_instructions',
    'created_by',
    'archived_at',
])]
class House extends Model
{
    /** @use HasFactory<HouseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'house_code_enabled' => 'boolean',
            'archived_at' => 'datetime',
            'number_of_rooms' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(HouseMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', MemberStatus::Active);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function activeAdmin(): ?HouseMember
    {
        return $this->members()
            ->where('status', MemberStatus::Active)
            ->where('role', MemberRole::Admin)
            ->first();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
