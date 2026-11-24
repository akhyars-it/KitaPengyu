<?php

namespace Tests\Feature;

use App\Models\HouseMember;
use App\Models\User;
use App\Notifications\VerifyNewEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_profile_page_includes_tenant_residence_details(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $house->update(['address' => '12 Jalan Bukit Bintang']);

        HouseMember::query()
            ->where('house_id', $house->id)
            ->where('user_id', $admin->id)
            ->update([
                'room_type' => 'Master bedroom',
                'residence_start_date' => '2026-01-01',
                'contract_end_date' => '2026-12-31',
                'parking_lot_number' => 'B-12',
            ]);

        $this->actingAs($admin)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile/Edit')
                ->where('tenant.name', $admin->name)
                ->where('tenant.house_address', '12 Jalan Bukit Bintang')
                ->where('tenant.room_type', 'Master bedroom')
                ->where('tenant.residence_start_date', '2026-01-01')
                ->where('tenant.contract_end_date', '2026-12-31')
                ->where('tenant.parking_lot_number', 'B-12'));
    }

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertSame('Test User', $user->refresh()->name);
    }

    public function test_changing_email_waits_for_the_new_address_to_be_confirmed(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)
            ->patch('/profile', ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('old@example.com', $user->email);
        $this->assertSame('new@example.com', $user->pending_email);
        $this->assertNotNull($user->email_verified_at);

        Notification::assertSentTo(
            $user,
            VerifyNewEmailNotification::class,
            fn (VerifyNewEmailNotification $notification) => $notification->pendingEmail === 'new@example.com',
        );
    }

    public function test_confirming_the_new_email_swaps_it_in(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);
        $url = (new VerifyNewEmailNotification('new@example.com'))->verificationUrl($user);

        $this->actingAs($user)->get($url)->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_new_email_confirmation_rejects_a_stale_or_forged_link(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'newer@example.com']);
        $staleUrl = (new VerifyNewEmailNotification('new@example.com'))->verificationUrl($user);

        $this->actingAs($user)->get($staleUrl)->assertForbidden();
        $this->actingAs($user)->get(route('profile.email.verify', ['id' => $user->id, 'hash' => sha1('newer@example.com')]))
            ->assertForbidden();

        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_new_email_confirmation_fails_if_the_address_was_taken_meanwhile(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com', 'pending_email' => 'new@example.com']);
        User::factory()->create(['email' => 'new@example.com']);
        $url = (new VerifyNewEmailNotification('new@example.com'))->verificationUrl($user);

        $this->actingAs($user)->get($url)->assertSessionHasErrors('email');

        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
