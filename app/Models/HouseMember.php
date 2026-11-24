<?php

namespace App\Models;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use Database\Factories\HouseMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $house_id
 * @property int $user_id
 * @property MemberRole $role
 * @property MemberStatus $status
 * @property Carbon $joined_at
 * @property Carbon|null $left_at
 * @property string|null $room_type
 * @property Carbon|null $residence_start_date
 * @property Carbon|null $contract_end_date
 * @property string|null $parking_lot_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'house_id',
    'user_id',
    'role',
    'status',
    'joined_at',
    'left_at',
    'room_type',
    'residence_start_date',
    'contract_end_date',
    'parking_lot_number',
])]
class HouseMember extends Model
{
    /** @use HasFactory<HouseMemberFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'left_at' => 'datetime',
            'residence_start_date' => 'date',
            'contract_end_date' => 'date',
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

    public function isAdmin(): bool
    {
        return $this->role === MemberRole::Admin && $this->status === MemberStatus::Active;
    }

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }
}
