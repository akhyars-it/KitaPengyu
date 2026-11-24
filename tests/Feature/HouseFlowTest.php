<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class HouseFlowTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_user_without_a_house_is_sent_to_onboarding(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('onboarding'));
    }

    public function test_user_can_create_a_house_and_become_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('houses.store'), [
                'name' => 'KL Student House',
                'payment_instructions' => 'DuitNow 012-3456789',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('houses', [
            'name' => 'KL Student House',
            'created_by' => $user->id,
        ]);

        $house = House::query()->first();

        $this->assertNotNull($house->house_code);
        $this->assertDatabaseHas('house_members', [
            'house_id' => $house->id,
            'user_id' => $user->id,
            'role' => MemberRole::Admin->value,
            'status' => MemberStatus::Active->value,
        ]);
    }

    public function test_user_can_join_with_a_valid_house_code(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $housemate = User::factory()->create();

        $this->actingAs($housemate)
            ->post(route('houses.join'), [
                'house_code' => $house->house_code,
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('house_members', [
            'house_id' => $house->id,
            'user_id' => $housemate->id,
            'role' => MemberRole::Housemate->value,
            'status' => MemberStatus::Active->value,
        ]);
    }

    public function test_invalid_or_disabled_house_code_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('houses.join'), [
                'house_code' => 'nonesuch12',
            ])
            ->assertSessionHasErrors('house_code');

        [, $house] = $this->createHouseWithAdmin();
        $house->update(['house_code_enabled' => false]);

        $this->actingAs($user)
            ->post(route('houses.join'), [
                'house_code' => $house->house_code,
            ])
            ->assertSessionHasErrors('house_code');
    }

    public function test_user_cannot_belong_to_two_active_houses(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('houses.store'), [
                'name' => 'Second House',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(1, House::query()->count());
    }

    public function test_admin_must_transfer_before_leaving_if_others_remain(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('house.leave'))
            ->assertSessionHasErrors('house');

        $this->assertTrue($admin->fresh()->activeMembership->isAdmin());
    }

    public function test_admin_can_transfer_then_leave(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $housemate = $this->addHousemate($house);
        $member = HouseMember::query()
            ->where('house_id', $house->id)
            ->where('user_id', $housemate->id)
            ->first();

        $this->actingAs($admin)
            ->post(route('house.transfer-admin'), [
                'member_id' => $member->id,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('house.leave'))
            ->assertRedirect(route('onboarding'));

        $this->assertNull($admin->fresh()->activeMembership);
        $this->assertTrue($housemate->fresh()->activeMembership->isAdmin());
        $this->assertDatabaseHas('house_members', [
            'user_id' => $admin->id,
            'status' => MemberStatus::Left->value,
        ]);
    }

    public function test_housemate_cannot_open_admin_settings(): void
    {
        [, $house] = $this->createHouseWithAdmin();
        $housemate = $this->addHousemate($house);

        $this->actingAs($housemate)
            ->get(route('house.settings'))
            ->assertForbidden();
    }

    public function test_admin_can_disable_and_re_enable_the_house_code_without_regenerating(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $originalCode = $house->house_code;

        $this->actingAs($admin)
            ->post(route('house.code.disable'))
            ->assertRedirect();

        $this->assertFalse($house->fresh()->house_code_enabled);
        $this->assertSame($originalCode, $house->fresh()->house_code);

        $this->actingAs($admin)
            ->post(route('house.code.enable'))
            ->assertRedirect();

        $house->refresh();
        $this->assertTrue($house->house_code_enabled);
        $this->assertSame($originalCode, $house->house_code);
    }

    public function test_housemate_cannot_enable_the_house_code(): void
    {
        [, $house] = $this->createHouseWithAdmin();
        $housemate = $this->addHousemate($house);
        $house->update(['house_code_enabled' => false]);

        $this->actingAs($housemate)
            ->post(route('house.code.enable'))
            ->assertForbidden();

        $this->assertFalse($house->fresh()->house_code_enabled);
    }
}
