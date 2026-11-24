<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\HouseMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_creating_an_expense_writes_an_audit_log(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '10.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id, $ali->id],
        ])->assertRedirect();

        $expense = Expense::query()->first();
        $log = AuditLog::query()->first();

        $this->assertSame($house->id, $log->house_id);
        $this->assertSame($expense->id, $log->expense_id);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('expense_created', $log->action);
        $this->assertSame('created this expense for RM10.00 (equal split)', $log->description);
    }

    public function test_updating_amount_and_split_method_writes_an_audit_log(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = $this->createExpense($admin, $ali);

        $this->actingAs($admin)->put(route('expenses.update', $expense), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '50.02',
            'year_month' => '2026-09',
            'split_method' => 'custom',
            'responsible_user_ids' => [$admin->id, $ali->id],
            'custom_amounts' => [
                $admin->id => '25.01',
                $ali->id => '25.01',
            ],
        ])->assertRedirect();

        $log = AuditLog::query()->where('action', 'expense_updated')->first();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(
            'updated the amount from RM10.00 to RM50.02 and the split method from equal to custom',
            $log->description,
        );
    }

    public function test_payment_state_changes_write_audit_logs(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = $this->createExpense($admin, $ali);
        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $pending = AuditLog::query()->where('action', 'payment_pending')->first();
        $this->assertSame($ali->id, $pending->user_id);
        $this->assertSame($expense->id, $pending->expense_id);
        $this->assertSame('marked their share as pending verification (RM5.00)', $pending->description);

        $this->actingAs($admin)->post(route('payments.reject', $participant));

        $rejected = AuditLog::query()->where('action', 'payment_rejected')->first();
        $this->assertSame($admin->id, $rejected->user_id);
        $this->assertSame('rejected payment of RM5.00', $rejected->description);

        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));
        $this->actingAs($admin)->post(route('payments.confirm', $participant));

        $confirmed = AuditLog::query()->where('action', 'payment_confirmed')->first();
        $this->assertSame($admin->id, $confirmed->user_id);
        $this->assertSame('confirmed payment of RM5.00', $confirmed->description);
    }

    public function test_expense_show_and_edit_pass_audit_logs_newest_first(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = $this->createExpense($admin, $ali);

        $this->actingAs($admin)
            ->get(route('expenses.edit', $expense))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Expenses/Form')
                ->has('expense.audit_logs', 1)
                ->where('expense.audit_logs.0.action', 'expense_created')
                ->where('expense.audit_logs.0.user_name', $admin->name));

        $participant = ExpenseParticipant::query()->where('user_id', $ali->id)->first();
        $this->actingAs($ali)->post(route('payments.mark-paid', $participant));

        $this->actingAs($admin)
            ->get(route('expenses.show', $expense))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Expenses/Show')
                ->has('expense.audit_logs', 2)
                ->where('expense.audit_logs.0.action', 'payment_pending')
                ->where('expense.audit_logs.0.user_name', $ali->name)
                ->where('expense.audit_logs.0.description', 'marked their share as pending verification (RM5.00)')
                ->where('expense.audit_logs.1.action', 'expense_created')
                ->where('expense.audit_logs.1.user_name', $admin->name));
    }

    private function createExpense(User $admin, User $housemate): Expense
    {
        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water',
            'category' => 'Water',
            'amount' => '10.00',
            'year_month' => '2026-09',
            'split_method' => 'equal',
            'responsible_user_ids' => [$admin->id, $housemate->id],
        ]);

        return Expense::query()->first();
    }

    public function test_writing_off_a_departed_housemates_share_is_audited(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $expense = Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'amount_sen' => 4000]);
        $share = ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $ali->id, 'amount_sen' => 4000]);
        $this->actingAs($ali)->post(route('house.leave'));

        $this->actingAs($admin)->post(route('payments.mark-inactive-paid', $share))->assertSessionHasNoErrors();

        $log = AuditLog::query()->where('action', 'share_written_off')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($expense->id, $log->expense_id);
        $this->assertTrue($log->subject->is($expense));
        $this->assertSame($share->id, $log->properties['participant_id']);
        $this->assertSame(4000, $log->properties['amount_sen']);
        $this->assertStringContainsString('RM40.00', $log->description);
        $this->assertStringContainsString('no payment received', $log->description);
    }

    public function test_every_deposit_action_is_audited(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('deposits.store'), ['user_id' => $ali->id, 'name' => 'Room deposit', 'amount' => '500.00']);
        $deposit = Deposit::query()->sole();
        $this->actingAs($admin)->post(route('deposits.deductions.store', $deposit), ['amount' => '50.00', 'description' => 'Wall paint']);
        $this->actingAs($admin)->post(route('deposits.refund', $deposit));

        $other = Deposit::factory()->create(['house_id' => $house->id, 'user_id' => $ali->id, 'amount_sen' => 10000]);
        $this->actingAs($admin)->post(route('deposits.forfeit', $other));

        $logs = AuditLog::query()->where('subject_type', 'deposit')->orderBy('id')->get();

        $this->assertSame(
            ['deposit_recorded', 'deposit_deducted', 'deposit_refunded', 'deposit_forfeited'],
            $logs->pluck('action')->all(),
        );
        $this->assertTrue($logs->every(fn (AuditLog $log) => $log->user_id === $admin->id && $log->house_id === $house->id));
        $this->assertTrue($logs[0]->subject->is($deposit));
        $this->assertSame(50000, $logs[0]->properties['amount_sen']);
        $this->assertSame(5000, $logs[1]->properties['amount_sen']);
        $this->assertSame(45000, $logs[1]->properties['net_refundable_sen']);
        $this->assertStringContainsString('Wall paint', $logs[1]->description);
        $this->assertSame(45000, $logs[2]->properties['net_refundable_sen']);
        $this->assertStringContainsString('refunded RM450.00', $logs[2]->description);
        $this->assertTrue($logs[3]->subject->is($other));
    }

    public function test_membership_and_house_code_events_are_audited(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('houses.store'), ['name' => 'Rumah Kita'])->assertRedirect();
        $house = House::query()->sole();

        $ali = User::factory()->create();
        $bala = User::factory()->create();
        $this->actingAs($ali)->post(route('houses.join'), ['house_code' => $house->house_code]);
        $this->actingAs($bala)->post(route('houses.join'), ['house_code' => $house->house_code]);

        $aliMember = HouseMember::query()->where('user_id', $ali->id)->sole();
        $baliMember = HouseMember::query()->where('user_id', $bala->id)->sole();

        $this->actingAs($owner->fresh())->delete(route('housemates.destroy', $baliMember))->assertSessionHasNoErrors();
        $this->actingAs($bala->fresh())->post(route('houses.join'), ['house_code' => $house->house_code]);
        $this->actingAs($owner->fresh())->post(route('house.code.regenerate'));
        $this->actingAs($owner->fresh())->post(route('house.code.disable'));
        $this->actingAs($owner->fresh())->post(route('house.transfer-admin'), ['member_id' => $aliMember->id])->assertSessionHasNoErrors();
        $this->actingAs($owner->fresh())->post(route('house.leave'));

        $actions = AuditLog::query()->where('house_id', $house->id)->orderBy('id')->get()
            ->map(fn (AuditLog $log) => [$log->action, $log->user_id])
            ->all();

        $this->assertSame([
            ['house_created', $owner->id],
            ['member_joined', $ali->id],
            ['member_joined', $bala->id],
            ['member_removed', $owner->id],
            ['member_joined', $bala->id],
            ['house_code_regenerated', $owner->id],
            ['house_code_disabled', $owner->id],
            ['admin_transferred', $owner->id],
            ['member_left', $owner->id],
        ], $actions);

        $rejoin = AuditLog::query()->where('action', 'member_joined')->where('user_id', $bala->id)->latest('id')->first();
        $this->assertTrue($rejoin->properties['rejoined']);
        $this->assertTrue(AuditLog::query()->where('action', 'admin_transferred')->sole()->subject->is($aliMember));
    }

    public function test_the_last_member_leaving_records_that_the_house_was_archived(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->post(route('house.leave'));

        $log = AuditLog::query()->where('action', 'member_left')->sole();
        $this->assertTrue($log->properties['archived_house']);
        $this->assertStringContainsString('archived', $log->description);
    }

    public function test_expense_logs_carry_the_expense_as_subject(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water', 'category' => 'Water', 'amount' => '10.00', 'year_month' => '2026-09',
            'split_method' => 'equal', 'responsible_user_ids' => [$admin->id],
        ]);

        $log = AuditLog::query()->where('action', 'expense_created')->sole();
        $this->assertSame('expense', $log->subject_type);
        $this->assertTrue($log->subject->is(Expense::query()->sole()));
        $this->assertSame(1000, $log->properties['amount_sen']);
    }
}
