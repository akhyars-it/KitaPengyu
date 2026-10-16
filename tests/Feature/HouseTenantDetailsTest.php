<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\DepositDeduction;
use App\Models\HouseMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class HouseTenantDetailsTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_update_the_house_address(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->from(route('house.settings'))
            ->patch(route('house.update'), [
                'name' => 'KL Student House',
                'address' => "12 Jalan Bukit Bintang\nKuala Lumpur",
            ])
            ->assertRedirect(route('house.settings'));

        $this->assertDatabaseHas('houses', [
            'name' => 'KL Student House',
            'address' => "12 Jalan Bukit Bintang\nKuala Lumpur",
        ]);
    }

    public function test_housemate_cannot_update_house_settings(): void
    {
        [, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($ali)
            ->patch(route('house.update'), [
                'name' => 'Hacked House',
                'address' => 'Somewhere else',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_view_and_update_tenant_details(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $member = HouseMember::query()
            ->where('house_id', $house->id)
            ->where('user_id', $ali->id)
            ->first();

        $this->actingAs($admin)
            ->get(route('housemates.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Housemates/Index')
                ->has('members', 2)
                ->where('members.1.user_id', $ali->id)
                ->where('members.1.room_type', null)
                ->where('members.1.parking_lot_number', null));

        $this->actingAs($admin)
            ->from(route('housemates.index'))
            ->patch(route('housemates.update', $member), [
                'room_type' => 'Master bedroom',
                'residence_start_date' => '2026-01-01',
                'contract_end_date' => '2026-12-31',
                'parking_lot_number' => 'B-12',
            ])
            ->assertRedirect(route('housemates.index'));

        $member->refresh();

        $this->assertSame('Master bedroom', $member->room_type);
        $this->assertSame('2026-01-01', $member->residence_start_date?->toDateString());
        $this->assertSame('2026-12-31', $member->contract_end_date?->toDateString());
        $this->assertSame('B-12', $member->parking_lot_number);

        $this->actingAs($admin)
            ->get(route('housemates.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('members.1.room_type', 'Master bedroom')
                ->where('members.1.residence_start_date', '2026-01-01')
                ->where('members.1.contract_end_date', '2026-12-31')
                ->where('members.1.parking_lot_number', 'B-12'));
    }

    public function test_housemate_cannot_update_tenant_details(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $member = HouseMember::query()
            ->where('house_id', $house->id)
            ->where('user_id', $ali->id)
            ->first();

        $this->actingAs($ali)
            ->patch(route('housemates.update', $member), [
                'room_type' => 'Master bedroom',
            ])
            ->assertForbidden();
    }

    public function test_admin_cannot_update_a_member_from_another_house(): void
    {
        [$admin] = $this->createHouseWithAdmin();
        [, $otherHouse] = $this->createHouseWithAdmin();
        $otherMate = $this->addHousemate($otherHouse);
        $member = HouseMember::query()
            ->where('house_id', $otherHouse->id)
            ->where('user_id', $otherMate->id)
            ->first();

        $this->actingAs($admin)
            ->patch(route('housemates.update', $member), [
                'room_type' => 'Studio',
            ])
            ->assertNotFound();
    }

    public function test_deposit_can_store_a_name_and_has_deductions(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('deposits.store'), [
                'user_id' => $ali->id,
                'name' => 'Key deposit',
                'amount' => '200.00',
            ])
            ->assertRedirect();

        $deposit = Deposit::query()->first();

        $this->assertSame('Key deposit', $deposit->name);
        $this->assertSame(20000, $deposit->amount_sen);

        $deduction = DepositDeduction::factory()->create([
            'deposit_id' => $deposit->id,
            'amount_sen' => 3500,
            'description' => 'Broken lamp',
        ]);

        $this->assertTrue($deposit->deductions->contains($deduction));
        $this->assertSame($deposit->id, $deduction->deposit->id);
        $this->assertSame(3500, $deduction->amount_sen);
    }
}
