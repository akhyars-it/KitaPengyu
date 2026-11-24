<?php

namespace App\Models;

use App\Enums\MemberStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'profile_picture', 'google_id', 'avatar'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function houseMemberships(): HasMany
    {
        return $this->hasMany(HouseMember::class);
    }

    public function activeMembership(): HasOne
    {
        return $this->hasOne(HouseMember::class)->where('status', MemberStatus::Active);
    }

    public function expenseParticipations(): HasMany
    {
        return $this->hasMany(ExpenseParticipant::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return list<array{id: string, message: string, expense_name: mixed, amount_sen: mixed, actor_name: mixed, created_at: string|null}>
     */
    public function unreadNotificationPayload(): array
    {
        return $this->unreadNotifications()
            ->latest()
            ->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'message' => $notification->data['message'] ?? '',
                'expense_name' => $notification->data['expense_name'] ?? null,
                'amount_sen' => $notification->data['amount_sen'] ?? null,
                'actor_name' => $notification->data['actor_name'] ?? null,
                'created_at' => $notification->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }
}
