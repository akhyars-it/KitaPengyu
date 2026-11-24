<?php

namespace App\Services;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HouseMembershipService
{
    public function __construct(
        private HouseCodeGenerator $codes,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createHouse(User $user, array $attributes): House
    {
        $this->assertNoActiveHouse($user);

        return $this->guardOneActiveHouse(fn () => DB::transaction(function () use ($user, $attributes) {
            $house = House::query()->create([
                ...$attributes,
                'house_code' => $this->codes->unique(),
                'house_code_enabled' => true,
                'created_by' => $user->id,
            ]);

            HouseMember::query()->create([
                'house_id' => $house->id,
                'user_id' => $user->id,
                'role' => MemberRole::Admin,
                'status' => MemberStatus::Active,
                'joined_at' => now(),
            ]);

            $this->audit->houseCreated($house, $user);

            return $house;
        }));
    }

    public function join(User $user, string $code): House
    {
        $this->assertNoActiveHouse($user);

        $house = House::query()
            ->where('house_code', $code)
            ->where('house_code_enabled', true)
            ->whereNull('archived_at')
            ->first();

        if ($house === null) {
            throw ValidationException::withMessages([
                'house_code' => 'Invalid or expired house code.',
            ]);
        }

        return $this->guardOneActiveHouse(fn () => DB::transaction(function () use ($user, $house) {
            $existing = HouseMember::query()
                ->where('house_id', $house->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $member = $existing;
                $existing->update([
                    'role' => MemberRole::Housemate,
                    'status' => MemberStatus::Active,
                    'joined_at' => now(),
                    'left_at' => null,
                ]);
            } else {
                $member = HouseMember::query()->create([
                    'house_id' => $house->id,
                    'user_id' => $user->id,
                    'role' => MemberRole::Housemate,
                    'status' => MemberStatus::Active,
                    'joined_at' => now(),
                ]);
            }

            $this->audit->memberJoined($member, $user, $existing !== null);

            return $house;
        }));
    }

    public function leave(User $user, House $house): void
    {
        $membership = $this->activeMembershipOrFail($user, $house);

        DB::transaction(function () use ($membership, $house, $user) {
            // Lock the active rows, then count them in PHP: PostgreSQL rejects
            // FOR UPDATE on an aggregate such as COUNT(*).
            $lockedActiveIds = $house->activeMembers()->lockForUpdate()->pluck('id');
            $activeCount = $lockedActiveIds->count();

            if ($membership->isAdmin() && $activeCount > 1) {
                throw ValidationException::withMessages([
                    'house' => 'Transfer the House Admin role to another housemate before leaving.',
                ]);
            }

            $membership->update([
                'status' => MemberStatus::Left,
                'left_at' => now(),
            ]);

            if ($activeCount === 1) {
                $house->update([
                    'archived_at' => now(),
                    'house_code_enabled' => false,
                ]);
            }

            $this->audit->memberLeft($membership, $user, $activeCount === 1);
        });
    }

    public function remove(HouseMember $member, House $house, User $admin): void
    {
        if ($member->house_id !== $house->id || ! $member->isActive()) {
            abort(404);
        }

        if ($member->isAdmin()) {
            throw ValidationException::withMessages([
                'member' => 'Transfer the House Admin role before removing this member.',
            ]);
        }

        DB::transaction(function () use ($member, $admin): void {
            $member->update([
                'status' => MemberStatus::Left,
                'left_at' => now(),
            ]);

            $this->audit->memberRemoved($member, $admin);
        });
    }

    public function transferAdmin(House $house, HouseMember $from, HouseMember $to): void
    {
        if ($from->house_id !== $house->id || $to->house_id !== $house->id) {
            abort(404);
        }

        if (! $from->isAdmin() || ! $to->isActive() || $from->id === $to->id) {
            throw ValidationException::withMessages([
                'member_id' => 'Select an active housemate to transfer the admin role to.',
            ]);
        }

        DB::transaction(function () use ($from, $to) {
            $from->update(['role' => MemberRole::Housemate]);
            $to->update(['role' => MemberRole::Admin]);
            $this->audit->adminTransferred($from, $to, $from->user);
        });
    }

    public function hasOutstandingBalance(User $user, House $house): bool
    {
        return $user->expenseParticipations()
            ->whereHas('expense', fn ($query) => $query->where('house_id', $house->id))
            ->whereIn('payment_status', [
                PaymentStatus::Unpaid,
                PaymentStatus::PendingVerification,
            ])
            ->exists();
    }

    /**
     * Two simultaneous create/join requests can both pass
     * assertNoActiveHouse(); the partial unique index then rejects the
     * second. Report that as the same validation error, not a 500.
     *
     * @param  callable(): House  $callback
     */
    private function guardOneActiveHouse(callable $callback): House
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'house' => 'You already belong to a house. Leave it before creating or joining another.',
            ]);
        }
    }

    private function assertNoActiveHouse(User $user): void
    {
        if ($user->activeMembership) {
            throw ValidationException::withMessages([
                'house' => 'You already belong to a house. Leave it before creating or joining another.',
            ]);
        }
    }

    private function activeMembershipOrFail(User $user, House $house): HouseMember
    {
        $membership = $user->activeMembership;

        abort_unless($membership && $membership->house_id === $house->id, 403);

        return $membership;
    }
}
