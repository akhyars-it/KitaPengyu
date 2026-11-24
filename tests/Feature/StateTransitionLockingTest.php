<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\DepositController;
use App\Http\Requests\Deposit\StoreDepositDeductionRequest;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

/**
 * Each transition is given a model that is stale compared with the
 * database, which is what the losing request sees in a race. The service
 * must re-read the row under lock and refuse, rather than trusting the
 * stale copy and overwriting the winner.
 */
class StateTransitionLockingTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        Storage::fake('supabase');
    }

    public function test_confirm_refuses_when_the_share_was_already_confirmed(): void
    {
        [$admin, $house, $share] = $this->shareInState(PaymentStatus::PendingVerification);
        $stale = $share->fresh();
        $share->update(['payment_status' => PaymentStatus::Paid]);

        $this->expectValidation(fn () => app(ExpenseService::class)->confirm($stale, $admin));

        $this->assertSame(0, AuditLog::query()->where('action', 'payment_confirmed')->count());
    }

    public function test_reject_refuses_when_the_share_was_confirmed_meanwhile(): void
    {
        [$admin, $house, $share] = $this->shareInState(PaymentStatus::PendingVerification);
        $stale = $share->fresh();
        $share->update(['payment_status' => PaymentStatus::Paid, 'verified_by' => $admin->id]);

        $this->expectValidation(fn () => app(ExpenseService::class)->reject($stale, $admin));

        $this->assertSame(PaymentStatus::Paid, $share->fresh()->payment_status);
        $this->assertSame(0, AuditLog::query()->where('action', 'payment_rejected')->count());
    }

    public function test_mark_paid_refuses_a_stale_share_and_cleans_up_the_upload(): void
    {
        [$admin, $house, $share, $ali] = $this->shareInState(PaymentStatus::Unpaid);
        $stale = $share->fresh();
        $share->update(['payment_status' => PaymentStatus::PendingVerification]);

        $this->expectValidation(fn () => app(ExpenseService::class)->markPaid(
            $stale,
            $ali,
            UploadedFile::fake()->image('proof.jpg'),
        ));

        $this->assertSame([], Storage::disk('supabase')->allFiles());
        $this->assertSame(0, AuditLog::query()->where('action', 'payment_pending')->count());
    }

    public function test_mark_inactive_paid_refuses_a_stale_share(): void
    {
        [$admin, $house, $share, $ali] = $this->shareInState(PaymentStatus::Unpaid);
        HouseMember::query()->where('user_id', $ali->id)->update(['status' => MemberStatus::Left, 'left_at' => now()]);
        $stale = $share->fresh();
        $share->update(['payment_status' => PaymentStatus::PendingVerification]);

        $this->expectValidation(fn () => app(ExpenseService::class)->markInactivePaid($stale, $admin, $house));

        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
    }

    public function test_expense_update_refuses_once_a_payment_arrived_after_the_policy_check(): void
    {
        [$admin, $house, $share, $ali] = $this->shareInState(PaymentStatus::Unpaid);
        $expense = $share->expense;
        $share->update(['payment_status' => PaymentStatus::PendingVerification]);

        $this->expectValidation(fn () => app(ExpenseService::class)->update(
            $expense,
            $house,
            $admin,
            [
                'name' => 'Changed',
                'category' => 'Other',
                'amount_sen' => 5000,
                'year_month' => $expense->year_month,
                'split_method' => 'equal',
            ],
            [$ali->id],
        ));

        $this->assertNotSame('Changed', $expense->fresh()->name);
        $this->assertTrue(ExpenseParticipant::query()->whereKey($share->id)->exists());
    }

    public function test_expense_delete_refuses_once_a_payment_arrived_after_the_policy_check(): void
    {
        [$admin, $house, $share] = $this->shareInState(PaymentStatus::Unpaid);
        $expense = $share->expense;
        $share->update(['payment_status' => PaymentStatus::PendingVerification]);

        $this->expectValidation(fn () => app(ExpenseService::class)->delete($expense));

        $this->assertNotSoftDeleted($expense);
    }

    public function test_double_submitted_batch_payment_creates_one_payment(): void
    {
        [$admin, $house, $share, $ali] = $this->shareInState(PaymentStatus::Unpaid);

        foreach ([1, 2] as $attempt) {
            $response = $this->actingAs($ali)->post(route('payments.store'), [
                'expense_participant_ids' => [$share->id],
                'receipt' => UploadedFile::fake()->image("receipt-{$attempt}.jpg"),
            ]);
        }

        $response->assertSessionHasErrors('expense_participant_ids');
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertCount(1, Storage::disk('s3')->allFiles());
    }

    public function test_a_failed_batch_payment_rolls_back_and_deletes_its_receipt(): void
    {
        [$admin, $house, $share, $ali] = $this->shareInState(PaymentStatus::Unpaid);
        PaymentAllocation::creating(fn () => throw new RuntimeException('simulated failure'));

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($ali)->post(route('payments.store'), [
                'expense_participant_ids' => [$share->id],
                'receipt' => UploadedFile::fake()->image('receipt.jpg'),
            ]);
            $this->fail('The simulated failure should have propagated.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame(PaymentStatus::Unpaid, $share->fresh()->payment_status);
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_deduction_refuses_when_the_deposit_was_refunded_meanwhile(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(10000);
        $stale = $deposit->fresh();
        $deposit->update(['status' => DepositStatus::Refunded]);

        $this->expectValidation(fn () => $this->deduct($admin, $house, $stale, '10.00'));

        $this->assertSame(0, $deposit->deductions()->count());
    }

    public function test_deductions_cannot_overdraw_using_a_stale_balance(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(10000);
        $stale = $deposit->fresh();
        $deposit->deductions()->create(['amount_sen' => 7000, 'description' => 'Paint']);

        // The stale copy still believes RM100 is refundable.
        $this->expectValidation(fn () => $this->deduct($admin, $house, $stale, '50.00'));

        $this->assertSame(3000, $deposit->fresh()->netRefundableSen());
    }

    public function test_refund_and_forfeit_cannot_both_apply(): void
    {
        [$admin, $house, $deposit] = $this->heldDeposit(10000);

        $this->actingAs($admin)->post(route('deposits.refund', $deposit))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('deposits.forfeit', $deposit))->assertSessionHasErrors('deposit');

        $this->assertSame(DepositStatus::Refunded, $deposit->fresh()->status);
    }

    /**
     * @return array{0: User, 1: House, 2: ExpenseParticipant, 3: User}
     */
    private function shareInState(PaymentStatus $status): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 1000]);
        $share = ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id,
            'user_id' => $ali->id,
            'amount_sen' => 1000,
            'payment_status' => $status,
        ]);

        return [$admin, $house, $share, $ali];
    }

    /**
     * @return array{0: User, 1: House, 2: Deposit}
     */
    private function heldDeposit(int $amountSen): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $deposit = Deposit::factory()->create([
            'house_id' => $house->id,
            'user_id' => $ali->id,
            'amount_sen' => $amountSen,
            'status' => DepositStatus::Held,
        ]);

        return [$admin, $house, $deposit];
    }

    private function deduct(User $admin, House $house, Deposit $deposit, string $amount): void
    {
        $request = StoreDepositDeductionRequest::create('/', 'POST', ['amount' => $amount, 'description' => 'Repairs']);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $admin);
        $request->attributes->set('house', $house);
        $request->validateResolved();

        app(DepositController::class)->storeDeduction($request, $deposit);
    }

    private function expectValidation(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a ValidationException.');
    }
}
