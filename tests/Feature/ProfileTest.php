<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\HouseMember;
use App\Models\User;
use App\Notifications\VerifyNewEmailNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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

        $user->refresh();
        $this->assertTrue($user->isAnonymised());
        $this->assertSame('Deleted user', $user->name);
        $this->assertSame('deleted+'.$user->id.'@invalid.rumah', $user->email);
        $this->assertNull($user->password);
        $this->assertNull($user->google_id);
    }

    public function test_deleting_an_account_keeps_shared_financial_history(): void
    {
        Storage::fake('public');
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $ali->forceFill(['profile_picture' => 'profile-pictures/ali.jpg', 'google_id' => 'g-ali'])->save();
        Storage::disk('public')->put('profile-pictures/ali.jpg', 'x');

        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 2000]);
        $share = ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id, 'user_id' => $ali->id, 'amount_sen' => 1000, 'payment_status' => PaymentStatus::Paid,
        ]);
        $deposit = Deposit::factory()->create(['house_id' => $house->id, 'user_id' => $ali->id]);
        $log = AuditLog::query()->create([
            'house_id' => $house->id, 'expense_id' => $expense->id, 'user_id' => $ali->id,
            'action' => 'payment_pending', 'description' => 'marked their share',
        ]);

        $this->actingAs($ali)->post(route('house.leave'))->assertRedirect();
        $this->actingAs($ali->fresh())
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertDatabaseHas('expense_participants', ['id' => $share->id, 'user_id' => $ali->id]);
        $this->assertDatabaseHas('deposits', ['id' => $deposit->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
        $this->assertDatabaseHas('house_members', ['house_id' => $house->id, 'user_id' => $ali->id]);
        Storage::disk('public')->assertMissing('profile-pictures/ali.jpg');

        $this->post('/login', ['email' => $ali->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_former_admin_who_created_expenses_can_delete_their_account(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);

        $this->actingAs($admin)->post(route('house.leave'))->assertRedirect();
        $this->actingAs($admin->fresh())
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertTrue($admin->fresh()->isAnonymised());
        $this->assertSame($admin->id, $expense->fresh()->created_by);
    }

    public function test_the_database_refuses_to_hard_delete_a_user_with_financial_history(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id]);

        $this->expectException(QueryException::class);

        $ali->delete();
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
