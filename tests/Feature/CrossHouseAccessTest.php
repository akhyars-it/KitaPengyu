<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\MemberStatus;
use App\Enums\PaymentStatus;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

/**
 * Every house-scoped route, attacked by the admin of a different house.
 * Each case asserts both the denial and that nothing changed.
 */
class CrossHouseAccessTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    private User $victimAdmin;

    private House $victimHouse;

    private User $victimTenant;

    private User $attacker;

    private House $attackerHouse;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->victimAdmin, $this->victimHouse] = $this->createHouseWithAdmin();
        $this->victimTenant = $this->addHousemate($this->victimHouse);
        [$this->attacker, $this->attackerHouse] = $this->createHouseWithAdmin();
    }

    public function test_expense_show_and_edit_from_another_house_are_denied(): void
    {
        $expense = $this->victimExpense();

        $this->assertDenied($this->actingAs($this->attacker)->get(route('expenses.show', $expense)));
        $this->assertDenied($this->actingAs($this->attacker)->get(route('expenses.edit', $expense)));
    }

    public function test_expense_update_from_another_house_is_denied(): void
    {
        $expense = $this->victimExpense();

        $this->assertDenied($this->actingAs($this->attacker)->put(route('expenses.update', $expense), [
            'name' => 'Hijacked', 'category' => 'Other', 'amount' => '1.00', 'year_month' => '2026-10',
            'split_method' => 'equal', 'responsible_user_ids' => [$this->attacker->id],
        ]));

        $this->assertSame('Rent', $expense->fresh()->name);
        $this->assertSame(0, ExpenseParticipant::query()->where('user_id', $this->attacker->id)->count());
    }

    public function test_expense_destroy_from_another_house_is_denied(): void
    {
        $expense = $this->victimExpense();

        $this->assertDenied($this->actingAs($this->attacker)->delete(route('expenses.destroy', $expense)));

        $this->assertNotSoftDeleted($expense);
    }

    public function test_confirm_reject_and_write_off_from_another_house_are_denied(): void
    {
        $pending = $this->victimShare(PaymentStatus::PendingVerification);

        $this->assertDenied($this->actingAs($this->attacker)->post(route('payments.confirm', $pending)));
        $this->assertDenied($this->actingAs($this->attacker)->post(route('payments.reject', $pending)));
        $this->assertSame(PaymentStatus::PendingVerification, $pending->fresh()->payment_status);

        $unpaid = $this->victimShare(PaymentStatus::Unpaid);
        HouseMember::query()->where('user_id', $this->victimTenant->id)->update(['status' => MemberStatus::Left]);

        $this->assertDenied($this->actingAs($this->attacker)->post(route('payments.mark-inactive-paid', $unpaid)));
        $this->assertSame(PaymentStatus::Unpaid, $unpaid->fresh()->payment_status);
    }

    public function test_mark_paid_on_another_houses_share_is_denied(): void
    {
        $share = $this->victimShare(PaymentStatus::Unpaid);

        $this->assertDenied($this->actingAs($this->attacker)->post(route('payments.mark-paid', $share)));

        $this->assertSame(PaymentStatus::Unpaid, $share->fresh()->payment_status);
    }

    public function test_batch_paying_another_houses_share_is_rejected(): void
    {
        $share = $this->victimShare(PaymentStatus::Unpaid);

        $this->actingAs($this->attacker)->post(route('payments.store'), [
            'expense_participant_ids' => [$share->id],
            'receipt' => UploadedFile::fake()->image('r.jpg'),
        ])->assertSessionHasErrors('expense_participant_ids');

        $this->assertSame(PaymentStatus::Unpaid, $share->fresh()->payment_status);
    }

    public function test_deposit_receipt_from_another_house_is_denied(): void
    {
        $deposit = $this->victimDeposit(DepositStatus::Refunded);

        $this->assertDenied($this->actingAs($this->attacker)->get(route('deposits.receipt', $deposit)));
    }

    public function test_deposit_deductions_refund_and_forfeit_from_another_house_are_denied(): void
    {
        $deposit = $this->victimDeposit(DepositStatus::Held);

        $this->assertDenied($this->actingAs($this->attacker)->post(route('deposits.deductions.store', $deposit), [
            'amount' => '10.00', 'description' => 'Hijack',
        ]));
        $this->assertDenied($this->actingAs($this->attacker)->post(route('deposits.refund', $deposit)));
        $this->assertDenied($this->actingAs($this->attacker)->post(route('deposits.forfeit', $deposit)));

        $this->assertSame(0, $deposit->deductions()->count());
        $this->assertSame(DepositStatus::Held, $deposit->fresh()->status);
    }

    public function test_managing_another_houses_members_is_denied(): void
    {
        $member = HouseMember::query()->where('user_id', $this->victimTenant->id)->sole();

        $this->assertDenied($this->actingAs($this->attacker)->patch(route('housemates.update', $member), ['room_type' => 'Hijacked']));
        $this->assertDenied($this->actingAs($this->attacker)->delete(route('housemates.destroy', $member)));
        $this->actingAs($this->attacker)
            ->post(route('house.transfer-admin'), ['member_id' => $member->id])
            ->assertSessionHasErrors('member_id');

        $member->refresh();
        $this->assertNull($member->room_type);
        $this->assertSame(MemberStatus::Active, $member->status);
        $this->assertTrue(HouseMember::query()->where('user_id', $this->attacker->id)->sole()->isAdmin());
    }

    public function test_documents_from_another_house_are_denied(): void
    {
        $expense = $this->victimExpense(['receipt_path' => 'receipts/r.pdf']);

        $this->assertDenied($this->actingAs($this->attacker)->get(route('documents.show', ['expense-receipt', $expense->id])));
    }

    public function test_a_housemate_cannot_confirm_their_own_payment_or_pay_someone_elses_share(): void
    {
        $bala = $this->addHousemate($this->victimHouse);
        $own = $this->victimShare(PaymentStatus::PendingVerification);
        $balasShare = ExpenseParticipant::factory()->create([
            'expense_id' => $own->expense_id, 'user_id' => $bala->id, 'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->assertDenied($this->actingAs($this->victimTenant)->post(route('payments.confirm', $own)));
        $this->assertDenied($this->actingAs($this->victimTenant)->post(route('payments.mark-paid', $balasShare)));

        $this->assertSame(PaymentStatus::PendingVerification, $own->fresh()->payment_status);
        $this->assertSame(PaymentStatus::Unpaid, $balasShare->fresh()->payment_status);
    }

    private function assertDenied(TestResponse $response): void
    {
        $this->assertContains($response->status(), [403, 404], 'Expected 403 or 404, got '.$response->status());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function victimExpense(array $overrides = []): Expense
    {
        return Expense::factory()->create([
            'house_id' => $this->victimHouse->id,
            'created_by' => $this->victimAdmin->id,
            'name' => 'Rent',
            ...$overrides,
        ]);
    }

    private function victimShare(PaymentStatus $status): ExpenseParticipant
    {
        return ExpenseParticipant::factory()->create([
            'expense_id' => $this->victimExpense()->id,
            'user_id' => $this->victimTenant->id,
            'payment_status' => $status,
        ]);
    }

    private function victimDeposit(DepositStatus $status): Deposit
    {
        return Deposit::factory()->create([
            'house_id' => $this->victimHouse->id,
            'user_id' => $this->victimTenant->id,
            'amount_sen' => 10000,
            'status' => $status,
        ]);
    }
}
