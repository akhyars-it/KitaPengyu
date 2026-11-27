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
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $description
 * @property string|null $rental_due_date
 * @property int|null $number_of_rooms
 * @property string $house_code
 * @property bool $house_code_enabled
 * @property string|null $payment_instructions
 * @property string|null $payment_qr_path
 * @property int $created_by
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'address',
    'description',
    'rental_due_date',
    'number_of_rooms',
    'house_code',
    'house_code_enabled',
    'payment_instructions',
    'payment_qr_path',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<HouseMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(HouseMember::class);
    }

    /**
     * @return HasMany<HouseMember, $this>
     */
    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', MemberStatus::Active);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * @return HasMany<RecurringSeries, $this>
     */
    public function recurringSeries(): HasMany
    {
        return $this->hasMany(RecurringSeries::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * @return HasMany<Deposit, $this>
     */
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
