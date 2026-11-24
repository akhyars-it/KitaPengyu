<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\Payment;
use App\Models\User;
use App\Services\HouseMembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class CleanupTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_unused_sanctum_and_the_inspire_command_are_gone(): void
    {
        $this->assertFalse(class_exists('Laravel\\Sanctum\\Sanctum'));
        $this->assertArrayNotHasKey('inspire', Artisan::all());
    }

    public function test_batch_pay_gives_one_answer_for_missing_and_foreign_shares(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        $balasShare = ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $bala->id]);

        $same = ['expense_participant_ids' => 'One or more selected expenses cannot be paid.'];

        $this->batchPay($ali, [999999])->assertSessionHasErrors($same);
        $this->batchPay($ali, [$balasShare->id])->assertSessionHasErrors($same);
    }

    public function test_admin_transfer_gives_one_answer_for_missing_and_other_house_members(): void
    {
        [$admin] = $this->createHouseWithAdmin();
        [, $otherHouse] = $this->createHouseWithAdmin();
        $outsider = HouseMember::query()->where('house_id', $otherHouse->id)->sole();

        $same = ['member_id' => 'The selected member id is invalid.'];

        $this->actingAs($admin)->post(route('house.transfer-admin'), ['member_id' => 999999])->assertSessionHasErrors($same);
        $this->actingAs($admin)->post(route('house.transfer-admin'), ['member_id' => $outsider->id])->assertSessionHasErrors($same);
    }

    public function test_deposit_gives_one_answer_for_missing_users_and_outsiders(): void
    {
        [$admin] = $this->createHouseWithAdmin();
        $outsider = User::factory()->create();

        $same = ['user_id' => 'You can only log a deposit for an active housemate.'];

        $this->actingAs($admin)->post(route('deposits.store'), ['user_id' => 999999, 'amount' => '10.00'])->assertSessionHasErrors($same);
        $this->actingAs($admin)->post(route('deposits.store'), ['user_id' => $outsider->id, 'amount' => '10.00'])->assertSessionHasErrors($same);
    }

    public function test_batch_receipts_use_the_shared_upload_rules(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id]);
        $share = ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id]);

        $this->actingAs($ali)->post(route('payments.store'), [
            'expense_participant_ids' => [$share->id],
            'receipt' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'),
        ])->assertSessionHasErrors('receipt');

        $this->actingAs($ali)->post(route('payments.store'), [
            'expense_participant_ids' => [$share->id],
            'receipt' => UploadedFile::fake()->create('receipt.gif', 10, 'image/gif'),
        ])->assertSessionHasErrors('receipt');

        $this->actingAs($ali)->post(route('payments.store'), [
            'expense_participant_ids' => [$share->id],
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
            'notes' => str_repeat('x', 2001),
        ])->assertSessionHasErrors('notes');

        // PDFs are accepted, like everywhere else receipts are uploaded.
        $this->actingAs($ali)->post(route('payments.store'), [
            'expense_participant_ids' => [$share->id],
            'receipt' => UploadedFile::fake()->create('transfer.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_racing_second_join_is_a_validation_error_not_a_500(): void
    {
        $user = User::factory()->create();
        $first = House::factory()->create(['house_code' => 'FIRSTCODE1']);
        $second = House::factory()->create(['house_code' => 'SECONDCOD2']);

        // The request has already passed its "no active house" check...
        $user->setRelation('activeMembership', null);

        // ...when a parallel request makes the user a member elsewhere.
        HouseMember::query()->create([
            'house_id' => $first->id, 'user_id' => $user->id, 'role' => MemberRole::Housemate,
            'status' => MemberStatus::Active, 'joined_at' => now(),
        ]);

        try {
            app(HouseMembershipService::class)->join($user, 'SECONDCOD2');
            $this->fail('Joining a second house must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('house', $exception->errors());
        }

        $this->assertSame(0, HouseMember::query()->where('house_id', $second->id)->count());
    }

    public function test_google_sign_in_returns_to_the_intended_page(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));

        $googleUser = (new \Laravel\Socialite\Two\User)
            ->setRaw(['email_verified' => true])
            ->map(['id' => 'g-1', 'name' => 'Ali', 'email' => 'ali@example.com']);
        $provider = \Mockery::mock();
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect(route('profile.edit'));
    }

    /**
     * @param  list<int>  $ids
     */
    private function batchPay(User $user, array $ids): TestResponse
    {
        return $this->actingAs($user)->post(route('payments.store'), [
            'expense_participant_ids' => $ids,
            'receipt' => UploadedFile::fake()->image('r.jpg'),
        ]);
    }
}
