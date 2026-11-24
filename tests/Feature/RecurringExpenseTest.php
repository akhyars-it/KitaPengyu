<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\User;
use App\Services\SplitCalculator;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $this->assertSame(5000, $shares[$ali->id]->amount_sen);
        $this->assertSame($source->id, $clone->recurring_source_id);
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

        $root = Expense::factory()->create([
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
            'recurring_source_id' => $root->id,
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

    public function test_command_waits_until_the_recurrence_day_arrives(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 20, members: [$admin]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-19']);
        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-20']);
        $this->assertTrue(Expense::query()->where('year_month', '2026-10')->exists());
    }

    public function test_recurring_generation_is_scheduled_hourly_on_one_server_without_overlap(): void
    {
        $event = collect(Schedule::events())->first(
            fn ($event) => str_contains((string) $event->command, 'expenses:generate-recurring'),
        );

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertSame('Asia/Kuala_Lumpur', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_a_day_31_bill_is_generated_on_the_last_day_of_february(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 31, members: [$admin], month: '2027-01', dueDate: '2027-01-31');

        foreach (range(1, 27) as $day) {
            $this->artisan('expenses:generate-recurring', ['--date' => sprintf('2027-02-%02d', $day)]);
        }
        $this->assertFalse(Expense::query()->where('year_month', '2027-02')->exists());

        $this->artisan('expenses:generate-recurring', ['--date' => '2027-02-28']);

        $february = Expense::query()->where('year_month', '2027-02')->sole();
        $this->assertSame('2027-02-28', $february->due_date?->toDateString());
    }

    public function test_day_29_to_31_bills_are_generated_in_30_day_months(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        foreach ([29, 30, 31] as $day) {
            $this->recurringBill($house, $admin, day: $day, members: [$admin], month: '2026-10', name: "Bill {$day}");
        }

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-11-30']);

        $this->assertSame(3, Expense::query()->where('year_month', '2026-11')->count());
    }

    public function test_a_missed_day_is_caught_up_later_in_the_same_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 5, members: [$admin]);

        // The scheduler was down on the 5th; the next run is on the 9th.
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-09']);

        $this->assertSame(1, Expense::query()->where('year_month', '2026-10')->count());
    }

    public function test_catch_up_does_not_regenerate_a_month_the_admin_deleted(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 5, members: [$admin]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-05']);
        Expense::query()->where('year_month', '2026-10')->sole()->delete();

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-06']);

        $this->assertSame(0, Expense::query()->where('year_month', '2026-10')->count());
    }

    public function test_housemates_who_left_are_not_billed_again(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        $this->recurringBill($house, $admin, day: 1, members: [$admin, $ali, $bala], amountSen: 30000);

        $this->actingAs($bala)->post(route('house.leave'))->assertRedirect();

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $shares = Expense::query()->where('year_month', '2026-10')->sole()->participants->pluck('amount_sen', 'user_id');
        $this->assertEqualsCanonicalizing([$admin->id, $ali->id], $shares->keys()->all());
        $this->assertSame(15000, $shares[$admin->id]);
        $this->assertSame(15000, $shares[$ali->id]);
        $this->assertStringContainsString(
            '1 housemate(s) who have left were removed from the split',
            AuditLog::query()->where('action', 'expense_generated')->sole()->description,
        );
    }

    public function test_an_equal_split_keeps_the_admin_remainder_only_row_as_remainder_only(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);

        // Admin is not on the bill but absorbs the leftover sen.
        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Electricity', 'category' => 'Electricity', 'amount' => '100.01',
            'year_month' => '2026-09', 'split_method' => 'equal',
            'responsible_user_ids' => [$ali->id, $bala->id],
            'is_recurring' => true, 'recurrence_day_of_month' => 1,
        ])->assertSessionHasNoErrors();

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $shares = Expense::query()->where('year_month', '2026-10')->sole()->participants->keyBy('user_id');
        $this->assertSame(5000, $shares[$ali->id]->amount_sen);
        $this->assertSame(5000, $shares[$bala->id]->amount_sen);
        $this->assertSame(1, $shares[$admin->id]->amount_sen);
        $this->assertTrue($shares[$admin->id]->remainder_only);
    }

    public function test_a_departed_custom_share_goes_to_the_admin_and_is_logged(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Rent', 'category' => 'House Rent', 'amount' => '1000.00',
            'year_month' => '2026-09', 'split_method' => 'custom',
            'responsible_user_ids' => [$admin->id, $ali->id, $bala->id],
            'custom_amounts' => [$admin->id => '400.00', $ali->id => '300.00', $bala->id => '300.00'],
            'is_recurring' => true, 'recurrence_day_of_month' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($bala)->post(route('house.leave'))->assertRedirect();
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $clone = Expense::query()->where('year_month', '2026-10')->sole();
        $shares = $clone->participants->pluck('amount_sen', 'user_id');
        $this->assertSame(70000, $shares[$admin->id]);
        $this->assertSame(30000, $shares[$ali->id]);
        $this->assertFalse($shares->has($bala->id));
        $this->assertSame(100000, $shares->sum());

        $log = AuditLog::query()->where('expense_id', $clone->id)->sole();
        $this->assertSame('expense_generated', $log->action);
        $this->assertNull($log->user_id);
        $this->assertStringContainsString('RM300.00', $log->description);
    }

    public function test_a_departed_percentage_goes_to_the_admin(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'name' => 'Water', 'category' => 'Water', 'amount' => '90.00',
            'year_month' => '2026-09', 'split_method' => 'percentage',
            'responsible_user_ids' => [$ali->id, $bala->id],
            'percentages' => [$ali->id => '60', $bala->id => '40'],
            'is_recurring' => true, 'recurrence_day_of_month' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($bala)->post(route('house.leave'))->assertRedirect();
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $shares = Expense::query()->where('year_month', '2026-10')->sole()->participants->keyBy('user_id');
        $this->assertSame(5400, $shares[$ali->id]->amount_sen);
        $this->assertSame(3600, $shares[$admin->id]->amount_sen);
        $this->assertEquals(40, (float) $shares[$admin->id]->percentage);
        $this->assertFalse($shares->has($bala->id));
    }

    public function test_archived_houses_do_not_generate_bills(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, members: [$admin]);
        $house->update(['archived_at' => now()]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());
    }

    public function test_switching_off_recurrence_on_the_latest_bill_stops_the_series(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, members: [$admin]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);
        Expense::query()->where('year_month', '2026-10')->sole()->update(['is_recurring' => false]);

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-11-01']);

        $this->assertFalse(Expense::query()->where('year_month', '2026-11')->exists());
    }

    public function test_the_database_refuses_a_second_bill_for_the_same_series_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $root = $this->recurringBill($house, $admin, day: 1, members: [$admin]);
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $this->expectException(UniqueConstraintViolationException::class);

        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'recurring_source_id' => $root->id,
            'year_month' => '2026-10',
        ]);
    }

    public function test_a_generated_bill_shows_the_system_as_author_in_its_history(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, members: [$admin]);
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $clone = Expense::query()->where('year_month', '2026-10')->sole();

        $this->actingAs($admin)
            ->get(route('expenses.show', $clone))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('expense.audit_logs.0.user_name', 'Rumah (automatic)'));
    }

    public function test_moving_a_bill_onto_a_month_its_series_already_has_is_rejected(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, members: [$admin]);
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);
        $october = Expense::query()->where('year_month', '2026-10')->sole();

        $this->actingAs($admin)
            ->put(route('expenses.update', $october), [
                'name' => 'WiFi', 'category' => 'WiFi / Internet', 'amount' => '100.00',
                'year_month' => '2026-09', 'split_method' => 'equal',
                'responsible_user_ids' => [$admin->id],
                'is_recurring' => true, 'recurrence_day_of_month' => 1,
            ])
            ->assertSessionHasErrors('year_month');

        $this->assertSame('2026-10', $october->fresh()->year_month);
    }

    /**
     * @param  list<User>  $members
     */
    private function recurringBill(
        House $house,
        User $admin,
        int $day,
        array $members,
        string $month = '2026-09',
        int $amountSen = 10000,
        ?string $dueDate = null,
        string $name = 'WiFi',
    ): Expense {
        $expense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => $name,
            'amount_sen' => $amountSen,
            'year_month' => $month,
            'split_method' => SplitMethod::Equal,
            'due_date' => $dueDate,
            'is_recurring' => true,
            'recurrence_day_of_month' => $day,
        ]);

        $shares = app(SplitCalculator::class)->equal($amountSen, array_map(fn (User $user) => $user->id, $members), $admin->id);

        foreach ($shares as $userId => $amount) {
            ExpenseParticipant::factory()->create(['expense_id' => $expense->id, 'user_id' => $userId, 'amount_sen' => $amount]);
        }

        return $expense;
    }
}
