<?php

namespace App\Models;

use App\Enums\MemberStatus;
use App\Support\Avatars;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $pending_email
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $remember_token
 * @property string|null $google_id
 * @property string|null $avatar
 * @property string|null $profile_picture
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'profile_picture', 'google_id', 'avatar'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /**
     * Unread notifications shared with every page. The badge uses the
     * separate total count.
     */
    public const NOTIFICATION_PREVIEW_LIMIT = 20;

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
            'deleted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasMany<HouseMember, $this>
     */
    public function houseMemberships(): HasMany
    {
        return $this->hasMany(HouseMember::class);
    }

    /**
     * @return HasOne<HouseMember, $this>
     */
    public function activeMembership(): HasOne
    {
        return $this->hasOne(HouseMember::class)->where('status', MemberStatus::Active);
    }

    /**
     * @return HasMany<ExpenseParticipant, $this>
     */
    public function expenseParticipations(): HasMany
    {
        return $this->hasMany(ExpenseParticipant::class);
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

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The newest unread notifications plus the total unread count, in one
     * query: COUNT(*) OVER () gives every returned row the full total
     * before LIMIT applies (PostgreSQL, SQLite 3.25+, MySQL 8).
     *
     * @return array{items: list<array{id: string, message: string, expense_name: string|null, amount_sen: int|null, actor_name: string|null, created_at: string|null}>, count: int}
     */
    public function unreadNotificationSummary(int $limit = self::NOTIFICATION_PREVIEW_LIMIT): array
    {
        $rows = $this->unreadNotifications()
            ->select('*')
            ->selectRaw('COUNT(*) OVER () AS unread_total')
            ->latest()
            ->limit($limit)
            ->get();

        return [
            'items' => $rows->map(fn (DatabaseNotification $notification) => [
                'id' => (string) $notification->id,
                'message' => (string) ($notification->data['message'] ?? ''),
                'expense_name' => $notification->data['expense_name'] ?? null,
                'amount_sen' => $notification->data['amount_sen'] ?? null,
                'actor_name' => $notification->data['actor_name'] ?? null,
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values()->all(),
            'count' => (int) ($rows->first()?->getAttribute('unread_total') ?? 0),
        ];
    }

    public function isAnonymised(): bool
    {
        return $this->deleted_at !== null;
    }

    /**
     * "Delete" the account without touching shared financial history.
     *
     * The row stays so expense shares, deposits, payments and audit logs
     * keep pointing at it, but every personal detail and credential is
     * removed and the user can no longer sign in.
     */
    public function anonymise(): void
    {
        DB::transaction(function (): void {
            $profilePicture = $this->profile_picture;
            $originalEmail = $this->email;

            $this->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted+'.$this->getKey().'@invalid.rumah',
                'pending_email' => null,
                'email_verified_at' => null,
                'password' => null,
                'remember_token' => Str::random(60),
                'google_id' => null,
                'avatar' => null,
                'profile_picture' => null,
                'deleted_at' => now(),
            ])->save();

            $this->notifications()->delete();
            DB::table('password_reset_tokens')->where('email', $originalEmail)->delete();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $this->getKey())->delete();
            }

            if ($profilePicture) {
                DB::afterCommit(fn () => app(Avatars::class)->delete($profilePicture));
            }
        });
    }
}
