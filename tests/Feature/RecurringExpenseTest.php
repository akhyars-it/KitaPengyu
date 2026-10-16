<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class RecurringExpenseTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_admin_can_create_a_recurring_expense(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id, $ali->id],
                'is_recurring' => true,
                'recurrence_day_of_month' => 16,
            ])
            ->assertRedirect();

        $expense = Expense::query()->first();

        $this->assertTrue($expense->is_recurring);
        $this->assertEquals(16, $expense->recurrence_day_of_month);
    }

    public function test_recurring_expense_requires_a_day_of_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        $this->actingAs($admin)
            ->post(route('expenses.store'), [
                'name' => 'WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '100.00',
                'year_month' => '2026-09',
                'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'is_recurring' => true,
            ])
            ->assertSessionHasErrors('recurrence_day_of_month');
    }

    public function test_command_clones_due_recurring_expenses_for_the_new_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        $source = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => 'WiFi',
            'category' => 'WiFi / Internet',
            'amount_sen' => 10000,
            'year_month' => '2026-09',
            'split_method' => SplitMethod::Equal,
            'receipt_path' => 'receipts/old.pdf',
            'due_date' => '2026-09-16',
            'is_recurring' => true,
            'recurrence_day_of_month' => 16,
        ]);

        ExpenseParticipant::factory()->paid()->create([
            'expense_id' => $source->id,
            'user_id' => $admin->id,
            'amount_sen' => 5000,
            'percentage' => 50,
            'payment_proof_path' => 'proofs/old.pdf',
        ]);
        ExpenseParticipant::factory()->create([
            'expense_id' => $source->id,
            'user_id' => $ali->id,
            'amount_sen' => 5000,
            'percentage' => 50,
        ]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-16'])
            ->assertSuccessful();

        $clone = Expense::query()->where('year_month', '2026-10')->first();

        $this->assertNotNull($clone);
        $this->assertSame($house->id, $clone->house_id);
        $this->assertSame('WiFi', $clone->name);
        $this->assertSame(10000, $clone->amount_sen);
        $this->assertSame(SplitMethod::Equal, $clone->split_method);
        $this->assertTrue($clone->is_recurring);
        $this->assertEquals(16, $clone->recurrence_day_of_month);
        $this->assertNull($clone->receipt_path);
        $this->assertSame('2026-10-16', $clone->due_date?->toDateString());
        $this->assertSame(2, $clone->participants()->count());

        $shares = $clone->participants()->get()->keyBy('user_id');
        $this->assertSame(5000, $shares[$admin->id]->amount_sen);
        $this->assertEquals(50, (float) $shares[$admin->id]->percentage);
        $this->assertSame(PaymentStatus::Unpaid, $shares[$admin->id]->payment_status);
        $this->assertNull($shares[$admin->id]->paid_at);
        $this->assertNull($shares[$admin->id]->payment_proof_path);
        $this->assertSame(PaymentStatus::Unpaid, $shares[$ali->id]->payment_status);
    }

    public function test_command_does_not_duplicate_when_run_twice(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => 'WiFi',
            'year_month' => '2026-09',
            'is_recurring' => true,
            'recurrence_day_of_month' => 16,
        ]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-16']);
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-16']);

        $this->assertSame(1, Expense::query()->where('year_month', '2026-10')->count());
    }

    public function test_command_clones_only_the_latest_prior_month_for_a_series(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => 'WiFi',
            'amount_sen' => 8000,
            'year_month' => '2026-08',
            'is_recurring' => true,
            'recurrence_day_of_month' => 16,
        ]);
        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => 'WiFi',
            'amount_sen' => 10000,
            'year_month' => '2026-09',
            'is_recurring' => true,
            'recurrence_day_of_month' => 16,
        ]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-16']);

        $clone = Expense::query()->where('year_month', '2026-10')->sole();
        $this->assertSame(10000, $clone->amount_sen);
        $this->assertSame(3, Expense::query()->count());
    }

    public function test_command_skips_expenses_that_are_not_due_today(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();

        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'year_month' => '2026-09',
            'is_recurring' => true,
            'recurrence_day_of_month' => 1,
        ]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-16']);

        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());
    }

    public function test_recurring_generation_is_scheduled_daily(): void
    {
        $this->assertTrue(
            collect(Schedule::events())->contains(
                fn ($event) => str_contains((string) $event->command, 'expenses:generate-recurring')
                    && $event->expression === '0 0 * * *',
            ),
        );
    }
}
