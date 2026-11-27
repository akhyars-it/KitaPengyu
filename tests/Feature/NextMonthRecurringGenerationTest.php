<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SplitMethod;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\User;
use App\Services\SplitCalculator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class NextMonthRecurringGenerationTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_the_25th_does_not_generate_next_months_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);

        $this->generateOn('2026-11-25');

        $this->assertFalse(Expense::query()->where('year_month', '2026-12')->exists());
    }

    public function test_the_26th_generates_next_months_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $series = $this->recurringBill($house, $admin, day: 5, month: '2026-11', members: [$admin, $ali], dueDate: '2026-11-05');

        $this->generateOn('2026-11-26');

        $december = Expense::query()->where('year_month', '2026-12')->sole();
        $this->assertSame($series->id, $december->recurring_source_id);
        $this->assertSame('2026-12-05', $december->due_date?->toDateString());
        $this->assertSame(
            [PaymentStatus::Unpaid, PaymentStatus::Unpaid],
            $december->participants->pluck('payment_status')->all(),
        );
        $this->assertEqualsCanonicalizing([$admin->id, $ali->id], $december->participants->pluck('user_id')->all());
    }

    public function test_next_months_due_date_is_clamped_to_next_months_length(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 31, month: '2027-01', members: [$admin], dueDate: '2027-01-31');

        $this->generateOn('2027-01-26');

        $this->assertSame('2027-02-28', Expense::query()->where('year_month', '2027-02')->sole()->due_date?->toDateString());
    }

    public function test_december_rolls_over_to_january_of_the_next_year(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-12', members: [$admin], dueDate: '2026-12-01');

        $this->generateOn('2026-12-26');

        $january = Expense::query()->where('year_month', '2027-01')->sole();
        $this->assertSame('2027-01-01', $january->due_date?->toDateString());
    }

    public function test_running_again_after_the_26th_does_not_duplicate_next_month(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);

        $this->generateOn('2026-11-26');
        $this->generateOn('2026-11-26');
        $this->generateOn('2026-11-30');

        $this->assertSame(1, Expense::query()->where('year_month', '2026-12')->count());
    }

    public function test_the_first_of_next_month_does_not_duplicate_an_early_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);

        $this->generateOn('2026-11-26');
        $this->generateOn('2026-12-01');

        $this->assertSame(1, Expense::query()->where('year_month', '2026-12')->count());
    }

    public function test_a_next_month_bill_the_admin_deleted_is_not_recreated(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);

        $this->generateOn('2026-11-26');
        Expense::query()->where('year_month', '2026-12')->sole()->delete();
        $this->generateOn('2026-11-27');

        $this->assertSame(0, Expense::query()->where('year_month', '2026-12')->count());
        $this->assertSame(1, Expense::withTrashed()->where('year_month', '2026-12')->count());
    }

    public function test_the_database_refuses_a_second_next_month_bill_for_the_same_series(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $series = $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);
        $this->generateOn('2026-11-26');

        $this->expectException(UniqueConstraintViolationException::class);

        Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'recurring_source_id' => $series->id,
            'year_month' => '2026-12',
        ]);
    }

    public function test_next_month_uses_this_months_bill_as_its_template(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-10', members: [$admin], amountSen: 10000);
        $this->generateOn('2026-11-01');
        Expense::query()->where('year_month', '2026-11')->sole()->update(['amount_sen' => 12500]);
        ExpenseParticipant::query()->whereHas('expense', fn ($q) => $q->where('year_month', '2026-11'))->update(['amount_sen' => 12500]);

        $this->generateOn('2026-11-26');

        $this->assertSame(12500, Expense::query()->where('year_month', '2026-12')->sole()->amount_sen);
    }

    public function test_a_series_not_yet_due_this_month_still_gets_next_months_bill_from_the_26th(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 28, month: '2026-10', members: [$admin]);

        $this->generateOn('2026-11-26');

        $this->assertFalse(Expense::query()->where('year_month', '2026-11')->exists());
        $this->assertTrue(Expense::query()->where('year_month', '2026-12')->exists());

        $this->generateOn('2026-11-28');

        $this->assertSame(1, Expense::query()->where('year_month', '2026-11')->count());
        $this->assertSame(1, Expense::query()->where('year_month', '2026-12')->count());
    }

    public function test_archived_houses_get_no_next_month_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);
        $house->update(['archived_at' => now()]);

        $this->generateOn('2026-11-26');

        $this->assertFalse(Expense::query()->where('year_month', '2026-12')->exists());
    }

    public function test_housemates_who_left_are_not_on_next_months_bill(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bala = $this->addHousemate($house);
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin, $ali, $bala], amountSen: 30000);
        $this->actingAs($bala)->post(route('house.leave'));

        $this->generateOn('2026-11-26');

        $shares = Expense::query()->where('year_month', '2026-12')->sole()->participants->pluck('amount_sen', 'user_id');
        $this->assertEqualsCanonicalizing([$admin->id, $ali->id], $shares->keys()->all());
        $this->assertSame(30000, $shares->sum());
    }

    public function test_next_month_generation_sends_no_notifications(): void
    {
        Notification::fake();
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->addHousemate($house);
        $this->recurringBill($house, $admin, day: 1, month: '2026-11', members: [$admin]);

        $this->generateOn('2026-11-26');

        $this->assertTrue(Expense::query()->where('year_month', '2026-12')->exists());
        Notification::assertNothingSent();
    }

    private function generateOn(string $date): void
    {
        $this->artisan('expenses:generate-recurring', ['--date' => $date])->assertSuccessful();
    }

    /**
     * @param  list<User>  $members
     */
    private function recurringBill(
        House $house,
        User $admin,
        int $day,
        string $month,
        array $members,
        int $amountSen = 10000,
        ?string $dueDate = null,
    ): Expense {
        $expense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'name' => 'WiFi',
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
