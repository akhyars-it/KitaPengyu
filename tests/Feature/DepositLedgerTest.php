<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\MemberStatus;
use App\Models\Deposit;
use App\Models\HouseMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class DepositLedgerTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_log_a_held_deposit_in_sen(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'amount' => '500.50',
            ])
            ->assertRedirect(route('dashboard'));

        $deposit = Deposit::query()->first();

        $this->assertNotNull($deposit);
        $this->assertSame($house->id, $deposit->house_id);
        $this->assertSame($ali->id, $deposit->user_id);
        $this->assertSame(50050, $deposit->amount_sen);
        $this->assertSame(DepositStatus::Held, $deposit->status);
    }

    public function test_deposit_amount_must_be_at_least_one_sen(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'amount' => '0.00',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, Deposit::query()->count());
    }

    public function test_admin_cannot_log_a_deposit_for_an_inactive_housemate(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        HouseMember::query()
            ->where('house_id', $house->id)
            ->where('user_id', $ali->id)
            ->update([
                'status' => MemberStatus::Left,
                'left_at' => now(),
            ]);

        $this->actingAs($admin)
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'amount' => '100.00',
            ])
            ->assertSessionHasErrors('user_id');
    }

    public function test_housemate_cannot_log_a_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($ali)
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'amount' => '100.00',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_refund_a_held_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
            'status' => DepositStatus::Held,
        ]);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('deposits.refund', $deposit))
            ->assertRedirect(route('dashboard'));

        $this->assertSame(DepositStatus::Refunded, $deposit->fresh()->status);
    }

    public function test_admin_can_forfeit_a_held_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
            'status' => DepositStatus::Held,
        ]);

        $this->actingAs($admin)
            ->from(route('dashboard'))
            ->post(route('deposits.forfeit', $deposit))
            ->assertRedirect(route('dashboard'));

        $this->assertSame(DepositStatus::Forfeited, $deposit->fresh()->status);
    }

    public function test_only_held_deposits_can_be_refunded_or_forfeited(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $refunded = Deposit::factory()->refunded()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);
        $forfeited = Deposit::factory()->forfeited()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);

        $this->actingAs($admin)
            ->post(route('deposits.refund', $refunded))
            ->assertSessionHasErrors('deposit');

        $this->actingAs($admin)
            ->post(route('deposits.forfeit', $forfeited))
            ->assertSessionHasErrors('deposit');
    }

    public function test_housemate_cannot_refund_or_forfeit_a_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);

        $this->actingAs($ali)
            ->post(route('deposits.refund', $deposit))
            ->assertForbidden();

        $this->actingAs($ali)
            ->post(route('deposits.forfeit', $deposit))
            ->assertForbidden();

        $this->assertSame(DepositStatus::Held, $deposit->fresh()->status);
    }

    public function test_admin_cannot_transition_a_deposit_from_another_house(): void
    {
        [$admin] = $this->createHouseWithAdmin();
        [$otherAdmin, $otherHouse] = $this->createHouseWithAdmin();
        $otherMate = $this->addHousemate($otherHouse);
        $deposit = Deposit::factory()->create([
            'house_id' => $otherHouse->id,
            'user_id' => $otherMate->id,
        ]);

        $this->actingAs($admin)
            ->post(route('deposits.refund', $deposit))
            ->assertNotFound();

        $this->actingAs($otherAdmin)
            ->post(route('deposits.refund', $deposit))
            ->assertRedirect();

        $this->assertSame(DepositStatus::Refunded, $deposit->fresh()->status);
    }

    public function test_dashboard_passes_held_deposit_totals_in_sen(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
            'status' => DepositStatus::Held,
        ]);
        Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $admin->id,
            'amount_sen' => 50000,
            'status' => DepositStatus::Held,
        ]);
        Deposit::factory()->refunded()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 25000,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('my_deposit', 50000)
                ->where('total_held_deposits', 150000)
                ->has('held_deposits', 2)
                ->has('deposit_members', 2));

        $this->actingAs($ali)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('my_deposit', 100000)
                ->where('total_held_deposits', 0)
                ->has('held_deposits', 0)
                ->has('deposit_members', 0));
    }
}
