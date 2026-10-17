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
