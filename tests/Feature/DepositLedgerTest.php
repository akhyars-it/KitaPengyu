<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\MemberStatus;
use App\Models\Deposit;
use App\Models\DepositDeduction;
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
            ->from(route('deposits.index'))
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'amount' => '500.50',
            ])
            ->assertRedirect(route('deposits.index'));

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
            ->from(route('deposits.index'))
            ->post(route('deposits.refund', $deposit))
            ->assertRedirect(route('deposits.index'));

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
            ->from(route('deposits.index'))
            ->post(route('deposits.forfeit', $deposit))
            ->assertRedirect(route('deposits.index'));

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
                ->missing('held_deposits')
                ->missing('deposit_members'));

        $this->actingAs($ali)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('my_deposit', 100000)
                ->where('total_held_deposits', 0)
                ->missing('held_deposits')
                ->missing('deposit_members'));
    }

    public function test_deposits_page_shows_net_refundable_amount(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'name' => 'Security deposit',
            'amount_sen' => 100000,
        ]);
        DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 15000,
            'description' => 'Broken lamp',
        ]);

        $this->actingAs($admin)
            ->get(route('deposits.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Deposits/Index')
                ->has('deposits', 1)
                ->where('deposits.0.amount_sen', 100000)
                ->where('deposits.0.deducted_sen', 15000)
                ->where('deposits.0.net_refundable_sen', 85000)
                ->where('deposits.0.frozen', false)
                ->has('deposit_members', 2));

        $this->actingAs($ali)
            ->get(route('deposits.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Deposits/Index')
                ->has('deposits', 1)
                ->where('deposits.0.net_refundable_sen', 85000)
                ->has('deposit_members', 0));
    }

    public function test_admin_can_add_a_deduction_to_a_held_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
        ]);

        $this->actingAs($admin)
            ->from(route('deposits.index'))
            ->post(route('deposits.deductions.store', $deposit), [
                'amount' => '25.50',
                'description' => 'Unpaid water bill',
            ])
            ->assertRedirect(route('deposits.index'));

        $this->assertDatabaseHas('deposit_deductions', [
            'deposit_id' => $deposit->id,
            'amount_sen' => 2550,
            'description' => 'Unpaid water bill',
        ]);
        $this->assertSame(97450, $deposit->fresh()->netRefundableSen());
    }

    public function test_deduction_cannot_exceed_remaining_refundable_amount(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 10000,
        ]);
        DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 8000,
        ]);

        $this->actingAs($admin)
            ->post(route('deposits.deductions.store', $deposit), [
                'amount' => '30.00',
                'description' => 'Too much',
            ])
            ->assertSessionHasErrors('amount');
    }

    public function test_refund_freezes_deductions_and_keeps_the_final_math(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
        ]);
        DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 20000,
            'description' => 'Damaged door',
        ]);

        $this->actingAs($admin)
            ->from(route('deposits.index'))
            ->post(route('deposits.refund', $deposit))
            ->assertRedirect(route('deposits.index'));

        $deposit->refresh();

        $this->assertSame(DepositStatus::Refunded, $deposit->status);
        $this->assertSame(80000, $deposit->netRefundableSen());
        $this->assertSame(1, $deposit->deductions()->count());

        $this->actingAs($admin)
            ->post(route('deposits.deductions.store', $deposit), [
                'amount' => '10.00',
                'description' => 'Late fee',
            ])
            ->assertSessionHasErrors('deposit');

        $this->assertSame(1, $deposit->deductions()->count());
        $this->assertSame(80000, $deposit->fresh()->netRefundableSen());
    }

    public function test_dashboard_held_totals_use_net_refundable_sen(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 100000,
        ]);
        DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 40000,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('total_held_deposits', 60000));

        $this->actingAs($ali)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('my_deposit', 60000));
    }

    public function test_housemate_cannot_add_a_deduction(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);

        $this->actingAs($ali)
            ->post(route('deposits.deductions.store', $deposit), [
                'amount' => '10.00',
                'description' => 'Nope',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_download_a_receipt_for_a_closed_deposit(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->refunded()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'name' => 'Key deposit',
            'amount_sen' => 100000,
        ]);
        DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 15000,
            'description' => 'Broken lamp',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('deposits.receipt', $deposit));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'deposit-receipt-'.$deposit->id.'.pdf',
            (string) $response->headers->get('content-disposition'),
        );
    }

    public function test_housemate_can_download_their_own_closed_deposit_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->forfeited()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => 50000,
        ]);

        $this->actingAs($ali)
            ->get(route('deposits.receipt', $deposit))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_held_deposits_do_not_have_a_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);

        $this->actingAs($admin)
            ->get(route('deposits.receipt', $deposit))
            ->assertNotFound();
    }

    public function test_housemate_cannot_download_another_tenants_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);
        $deposit = Deposit::factory()->refunded()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
        ]);

        $this->actingAs($siti)
            ->get(route('deposits.receipt', $deposit))
            ->assertForbidden();
    }
}
