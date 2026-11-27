<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RecurringSeriesStatus;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\RecurringSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHouses;
use Tests\Concerns\CreatesRecurringSeries;
use Tests\TestCase;

class RecurringSeriesGeneratorTest extends TestCase
{
    use CreatesHouses, CreatesRecurringSeries, RefreshDatabase;

    public function test_active_series_generates_on_the_due_day(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill($house, $admin, day: 12, members: [$admin], month: '2026-09');

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-11']);
        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-12']);
        $this->assertSame(1, Expense::query()->where('year_month', '2026-10')->count());
    }

    public function test_active_series_generates_next_month_from_the_26th(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $bill = $this->recurringBill($house, $admin, day: 3, members: [$admin], month: '2026-11');

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-11-26']);

        $december = Expense::query()->where('year_month', '2026-12')->sole();
        $this->assertSame($bill->recurring_series_id, $december->recurring_series_id);
    }

    public function test_paused_series_skips_generation(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill(
            $house,
            $admin,
            day: 1,
            members: [$admin],
            month: '2026-09',
            status: RecurringSeriesStatus::Paused,
        );

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());
    }

    public function test_resumed_series_generates_again(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $bill = $this->recurringBill(
            $house,
            $admin,
            day: 1,
            members: [$admin],
            month: '2026-09',
            status: RecurringSeriesStatus::Paused,
        );

        $this->actingAs($admin)->post(route('recurring.resume', $bill->recurring_series_id))->assertRedirect();
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);

        $this->assertSame(1, Expense::query()->where('year_month', '2026-10')->count());
    }

    public function test_stopped_series_never_generates(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->recurringBill(
            $house,
            $admin,
            day: 1,
            members: [$admin],
            month: '2026-09',
            status: RecurringSeriesStatus::Stopped,
        );

        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-01']);
        $this->artisan('expenses:generate-recurring', ['--date' => '2026-10-26']);

        $this->assertFalse(Expense::query()->where('year_month', '2026-10')->exists());
        $this->assertFalse(Expense::query()->where('year_month', '2026-11')->exists());
    }

    public function test_paid_bills_do_not_block_editing_pausing_or_stopping_the_series(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $bill = $this->recurringBill($house, $admin, day: 1, members: [$admin, $ali], month: '2026-09');

        ExpenseParticipant::query()->where('expense_id', $bill->id)->update([
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => now(),
            'verified_at' => now(),
            'verified_by' => $admin->id,
        ]);

        $this->assertTrue($bill->fresh()->isLocked());

        $this->actingAs($admin)
            ->patch(route('recurring.update', $bill->recurring_series_id), [
                'name' => 'Updated WiFi',
                'category' => 'WiFi / Internet',
                'amount' => '120.00',
                'split_method' => 'equal',
                'recurrence_day_of_month' => 2,
                'responsible_user_ids' => [$admin->id, $ali->id],
            ])
            ->assertRedirect(route('recurring.index'));

        $this->assertSame('Updated WiFi', RecurringSeries::query()->find($bill->recurring_series_id)->name);
        $this->assertSame('WiFi', $bill->fresh()->name);
        $this->assertSame(10000, $bill->fresh()->amount_sen);

        $this->actingAs($admin)->post(route('recurring.pause', $bill->recurring_series_id))->assertRedirect();
        $this->assertTrue(RecurringSeries::query()->find($bill->recurring_series_id)->isPaused());

        $this->actingAs($admin)->post(route('recurring.resume', $bill->recurring_series_id))->assertRedirect();
        $this->actingAs($admin)->post(route('recurring.stop', $bill->recurring_series_id))->assertRedirect();
        $this->assertTrue(RecurringSeries::query()->find($bill->recurring_series_id)->isStopped());
    }
}
