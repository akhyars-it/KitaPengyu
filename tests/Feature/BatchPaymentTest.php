<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use App\Notifications\PaymentPendingNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class BatchPaymentTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    public function test_dashboard_includes_the_tenant_share_id_for_unpaid_expenses(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 2550);

        $this->actingAs($ali)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('expenses.0.share.id', $share->id)
                ->where('expenses.0.share.status', 'unpaid')
                ->where('expenses.0.share.amount_sen', 2550));

        $adminShare = $this->createShare($house, $admin, $admin, 1200);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->has('housemates')
                ->where('summary.my_outstanding_sen', 1200)
                ->where('expenses.1.share.id', $adminShare->id)
                ->where('expenses.1.share.status', 'unpaid')
                ->where('summary.household_outstanding_sen', 3750));
    }

    public function test_payments_page_lists_unpaid_shares(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $unpaid = $this->createShare($house, $admin, $ali, 2550);
        $this->createShare($house, $admin, $ali, 1000, PaymentStatus::Paid);

        $this->actingAs($ali)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Payments/Index')
                ->has('unpaid', 1)
                ->where('unpaid.0.id', $unpaid->id)
                ->where('unpaid.0.amount_sen', 2550));
    }

    public function test_user_can_batch_pay_unpaid_shares_with_one_receipt(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $wifi = $this->createShare($house, $admin, $ali, 2550);
        $water = $this->createShare($house, $admin, $ali, 4000);
        $receipt = UploadedFile::fake()->image('transfer.jpg');

        $this->actingAs($ali)
            ->post('/payments', [
                'expense_participant_ids' => [$wifi->id, $water->id],
                'receipt' => $receipt,
                'notes' => 'Maybank transfer',
            ])
            ->assertRedirect();

        $payment = Payment::query()->first();

        $this->assertNotNull($payment);
        $this->assertSame($ali->id, $payment->user_id);
        $this->assertSame($house->id, $payment->house_id);
        $this->assertSame('65.50', $payment->amount);
        $this->assertSame('Maybank transfer', $payment->notes);
        $this->assertNotNull($payment->paid_at);
        $this->assertStringStartsWith('payment-receipts/', $payment->receipt_path);
        Storage::disk('s3')->assertExists($payment->receipt_path);

        $this->assertSame(2, PaymentAllocation::query()->count());
        $this->assertSame('25.50', $wifi->fresh()->paymentAllocation->allocated_amount);
        $this->assertSame(PaymentStatus::PendingVerification, $wifi->fresh()->payment_status);
        $this->assertSame(PaymentStatus::PendingVerification, $water->fresh()->payment_status);
        $this->assertNull($wifi->fresh()->verified_by);
        $this->assertNull($wifi->fresh()->verified_at);
        $this->assertSame($payment->receipt_path, $wifi->fresh()->payment_proof_path);
        $this->assertSame(2, AuditLog::query()->where('action', 'payment_pending')->count());
        $this->assertSame(2, $admin->unreadNotifications()->count());
        $this->assertSame(PaymentPendingNotification::class, $admin->unreadNotifications()->first()->type);
    }

    public function test_batch_payment_rejects_pending_verification_shares(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 2550, PaymentStatus::PendingVerification);

        $this->actingAs($ali)
            ->post('/payments', [
                'expense_participant_ids' => [$share->id],
                'receipt' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertSessionHasErrors('expense_participant_ids');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
    }

    public function test_batch_payment_rejects_another_users_share(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $siti = $this->addHousemate($house);
        $sitiShare = $this->createShare($house, $admin, $siti, 2550);

        $this->actingAs($ali)
            ->post('/payments', [
                'expense_participant_ids' => [$sitiShare->id],
                'receipt' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertSessionHasErrors('expense_participant_ids');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(PaymentStatus::Unpaid, $sitiShare->fresh()->payment_status);
    }

    public function test_batch_payment_rejects_already_paid_shares(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 2550, PaymentStatus::Paid);

        $this->actingAs($ali)
            ->post('/payments', [
                'expense_participant_ids' => [$share->id],
                'receipt' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertSessionHasErrors('expense_participant_ids');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_batch_payment_requires_a_receipt_and_selected_shares(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 2550);

        $this->actingAs($ali)
            ->post('/payments', [
                'notes' => 'Missing receipt and shares',
            ])
            ->assertSessionHasErrors(['expense_participant_ids', 'receipt']);

        $this->actingAs($ali)
            ->post('/payments', [
                'expense_participant_ids' => [$share->id],
            ])
            ->assertSessionHasErrors('receipt');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(PaymentStatus::Unpaid, $share->fresh()->payment_status);
    }

    public function test_a_rejected_share_can_be_batch_paid_again(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 2550);

        $this->payBatch($ali, [$share->id]);
        $firstPayment = Payment::query()->sole();

        $this->actingAs($admin)->post(route('payments.reject', $share))->assertSessionHasNoErrors();

        $share->refresh();
        $this->assertSame(PaymentStatus::Unpaid, $share->payment_status);
        $this->assertNull($share->payment_proof_path);
        $this->assertDatabaseMissing('payment_allocations', ['expense_participant_id' => $share->id]);
        $this->assertModelMissing($firstPayment);
        Storage::disk('s3')->assertExists($firstPayment->receipt_path);

        $this->payBatch($ali, [$share->id])->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
        $this->assertSame(1, PaymentAllocation::query()->where('expense_participant_id', $share->id)->count());
        $this->assertSame('25.50', Payment::query()->sole()->amount);
    }

    public function test_rejecting_one_share_of_a_batch_keeps_the_rest_and_recalculates_the_total(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $rent = $this->createShare($house, $admin, $ali, 50000);
        $wifi = $this->createShare($house, $admin, $ali, 3333);

        $this->payBatch($ali, [$rent->id, $wifi->id]);
        $payment = Payment::query()->sole();
        $this->assertSame('533.33', $payment->amount);

        $this->actingAs($admin)->post(route('payments.reject', $wifi))->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame('500.00', $payment->amount);
        $this->assertSame([$rent->id], $payment->paymentAllocations()->pluck('expense_participant_id')->all());
        $this->assertSame($payment->receipt_path, $rent->fresh()->payment_proof_path);
        Storage::disk('s3')->assertExists($payment->receipt_path);
    }

    public function test_paying_a_single_share_after_rejection_does_not_delete_the_shared_batch_receipt(): void
    {
        // In production the s3 and supabase disks share one bucket.
        Storage::set('supabase', Storage::disk('s3'));

        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $rent = $this->createShare($house, $admin, $ali, 50000);
        $wifi = $this->createShare($house, $admin, $ali, 3333);

        $this->payBatch($ali, [$rent->id, $wifi->id]);
        $receipt = Payment::query()->sole()->receipt_path;

        $this->actingAs($admin)->post(route('payments.confirm', $rent))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('payments.reject', $wifi))->assertSessionHasNoErrors();

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $wifi), [
                'payment_proof' => UploadedFile::fake()->image('new-proof.jpg'),
            ])
            ->assertSessionHasNoErrors();

        Storage::disk('s3')->assertExists($receipt);
        $this->assertSame($receipt, $rent->fresh()->payment_proof_path);
        $this->assertNotSame($receipt, $wifi->fresh()->payment_proof_path);
        Storage::disk('s3')->assertExists($wifi->fresh()->payment_proof_path);
    }

    public function test_mark_paid_never_deletes_a_proof_still_referenced_elsewhere(): void
    {
        Storage::set('supabase', Storage::disk('s3'));

        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $rent = $this->createShare($house, $admin, $ali, 50000, PaymentStatus::Paid);
        $wifi = $this->createShare($house, $admin, $ali, 3333);

        // Legacy row rejected before the fix: still points at the batch receipt.
        Storage::disk('s3')->put('payment-receipts/batch.jpg', 'receipt');
        $rent->update(['payment_proof_path' => 'payment-receipts/batch.jpg']);
        $wifi->update(['payment_proof_path' => 'payment-receipts/batch.jpg']);

        $this->actingAs($ali)
            ->post(route('payments.mark-paid', $wifi), ['payment_proof' => UploadedFile::fake()->image('p.jpg')])
            ->assertSessionHasNoErrors();

        Storage::disk('s3')->assertExists('payment-receipts/batch.jpg');
    }

    public function test_batch_payment_recovers_from_a_stale_allocation_left_by_an_old_rejection(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->createShare($house, $admin, $ali, 1000);

        // Data shape left behind by reject() before the fix.
        $stale = Payment::query()->create([
            'user_id' => $ali->id, 'house_id' => $house->id, 'amount' => '10.00',
            'receipt_path' => 'payment-receipts/old.jpg', 'paid_at' => now(),
        ]);
        $stale->paymentAllocations()->create(['expense_participant_id' => $share->id, 'allocated_amount' => '10.00']);

        $this->payBatch($ali, [$share->id])->assertSessionHasNoErrors();

        $this->assertModelMissing($stale);
        $this->assertSame(PaymentStatus::PendingVerification, $share->fresh()->payment_status);
        $this->assertSame(1, PaymentAllocation::query()->count());
    }

    /**
     * @param  list<int>  $shareIds
     */
    private function payBatch(User $user, array $shareIds): TestResponse
    {
        return $this->actingAs($user)->post(route('payments.store'), [
            'expense_participant_ids' => $shareIds,
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ]);
    }

    private function createShare(
        House $house,
        User $admin,
        User $housemate,
        int $amountSen,
        PaymentStatus $status = PaymentStatus::Unpaid,
    ): ExpenseParticipant {
        $expense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'amount_sen' => $amountSen,
            'name' => 'Utility',
        ]);

        return ExpenseParticipant::factory()->create([
            'expense_id' => $expense->id,
            'user_id' => $housemate->id,
            'amount_sen' => $amountSen,
            'payment_status' => $status,
            'paid_at' => $status === PaymentStatus::Paid ? now() : null,
        ]);
    }
}
