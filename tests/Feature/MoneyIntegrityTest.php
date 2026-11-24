<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Services\PaymentReconciler;
use App\Support\DocumentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class MoneyIntegrityTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_expense_amounts_are_capped_at_one_million_ringgit(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->post(route('expenses.store'), $this->expense($admin->id, '1000000.01'))->assertSessionHasErrors('amount');
        $this->actingAs($admin)->post(route('expenses.store'), $this->expense($admin->id, '99999999999999999999'))->assertSessionHasErrors('amount');
        $this->assertSame(0, Expense::query()->count());

        $this->actingAs($admin)->post(route('expenses.store'), $this->expense($admin->id, '1000000.00'))->assertSessionHasNoErrors();
        $this->assertSame(100_000_000, Expense::query()->sole()->amount_sen);
    }

    public function test_custom_split_amounts_are_capped(): void
    {
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                ...$this->expense($admin->id, '100.00'),
                'split_method' => 'custom',
                'custom_amounts' => [$admin->id => '1000000.01'],
            ])
            ->assertSessionHasErrors("custom_amounts.{$admin->id}");
    }

    public function test_deposit_and_deduction_amounts_are_capped(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('deposits.store'), ['user_id' => $ali->id, 'amount' => '1000000.01'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, Deposit::query()->count());

        $deposit = Deposit::factory()->create(['house_id' => $house->id, 'user_id' => $ali->id, 'amount_sen' => 100_000_000]);

        $this->actingAs($admin)
            ->post(route('deposits.deductions.store', $deposit), ['amount' => '2000000.00', 'description' => 'Too much'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, $deposit->deductions()->count());
    }

    public function test_batch_payments_are_stored_in_whole_sen_and_reconcile(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $a = $this->share($house, $admin, $ali, 33333);
        $b = $this->share($house, $admin, $ali, 1);

        $this->actingAs($ali)->post(route('payments.store'), [
            'expense_participant_ids' => [$a->id, $b->id],
            'receipt' => UploadedFile::fake()->image('r.jpg'),
        ])->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();
        $this->assertSame(33334, $payment->amount_sen);
        $this->assertSame([33333, 1], $payment->paymentAllocations()->orderBy('id')->pluck('allocated_amount_sen')->all());
        $this->assertTrue(app(PaymentReconciler::class)->mismatches()->isEmpty());
    }

    public function test_a_batch_payment_that_would_not_reconcile_is_rolled_back(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali, 1000);

        PaymentAllocation::creating(function (PaymentAllocation $allocation): void {
            $allocation->allocated_amount_sen++;
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($ali)->post(route('payments.store'), [
                'expense_participant_ids' => [$share->id],
                'receipt' => UploadedFile::fake()->image('r.jpg'),
            ]);
            $this->fail('An unbalanced payment must not be saved.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('does not reconcile', $exception->getMessage());
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], Storage::disk(DocumentStorage::DISK)->allFiles());
    }

    public function test_the_reconcile_command_reports_mismatches(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali, 1000);

        $this->artisan('payments:reconcile')->expectsOutput('All payments reconcile.')->assertSuccessful();

        $payment = Payment::query()->create([
            'user_id' => $ali->id, 'house_id' => $house->id, 'amount_sen' => 1500,
            'receipt_path' => 'payment-receipts/x.jpg', 'paid_at' => now(),
        ]);
        $payment->paymentAllocations()->create(['expense_participant_id' => $share->id, 'allocated_amount_sen' => 1000]);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain("Payment {$payment->id}: allocations total 1000 sen but the payment is 1500 sen")
            ->assertFailed();
    }

    public function test_an_allocation_that_differs_from_its_share_is_a_mismatch(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $share = $this->share($house, $admin, $ali, 1000);
        $payment = Payment::query()->create([
            'user_id' => $ali->id, 'house_id' => $house->id, 'amount_sen' => 900,
            'receipt_path' => 'payment-receipts/x.jpg', 'paid_at' => now(),
        ]);
        $payment->paymentAllocations()->create(['expense_participant_id' => $share->id, 'allocated_amount_sen' => 900]);

        $this->expectException(LogicException::class);

        app(PaymentReconciler::class)->assertBalanced($payment);
    }

    /**
     * @return array<string, mixed>
     */
    private function expense(int $adminId, string $amount): array
    {
        return [
            'name' => 'Rent', 'category' => 'House Rent', 'amount' => $amount, 'year_month' => '2026-10',
            'split_method' => 'equal', 'responsible_user_ids' => [$adminId],
        ];
    }

    private function share($house, $admin, $user, int $sen): ExpenseParticipant
    {
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => $sen]);

        return ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $user->id, 'amount_sen' => $sen]);
    }
}
