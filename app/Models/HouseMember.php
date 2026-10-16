<?php

namespace App\Models;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use Database\Factories\HouseMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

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
