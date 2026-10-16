<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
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
}
