<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\House;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class DashboardUpcomingNextMonthTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_upcoming_next_month_is_null_before_the_26th(): void
    {
        $this->onDay('2026-11-25');
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->bill($house, $admin, '2026-12', 5000, [$admin->id => PaymentStatus::Unpaid]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('upcoming_next_month', null));
    }

    public function test_from_the_26th_the_current_month_view_includes_next_months_bills_and_totals(): void
    {
        $this->onDay('2026-11-26');
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);
        $rent = $this->bill($house, $admin, '2026-12', 60000, [$admin->id => PaymentStatus::Unpaid, $ali->id => PaymentStatus::Unpaid], dueDate: '2026-12-01');
        $this->bill($house, $admin, '2026-12', 4000, [$ali->id => PaymentStatus::PendingVerification, $admin->id => PaymentStatus::Paid]);
        $this->bill($house, $admin, '2026-12', 2000, [$ali->id => PaymentStatus::Paid]);
        $this->bill($house, $admin, '2026-12', 9000, [$admin->id => PaymentStatus::Unpaid]);

        $this->actingAs($ali)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('month', '2026-11')
                ->where('upcoming_next_month.year_month', '2026-12')
                ->where('upcoming_next_month.label', 'December 2026')
                ->has('upcoming_next_month.expenses', 4)
                ->where('upcoming_next_month.expenses.0.id', $rent->id)
                ->where('upcoming_next_month.expenses.0.due_date', '2026-12-01')
                ->where('upcoming_next_month.expenses.0.share.status', 'unpaid')
                ->where('upcoming_next_month.expenses.0.share.amount_sen', 30000)
                ->where('upcoming_next_month.expenses.3.share', null)
                ->where('upcoming_next_month.my_total_sen', 30000 + 2000 + 2000)
                ->where('upcoming_next_month.my_outstanding_sen', 30000 + 2000)
                ->where('upcoming_next_month.household_total_sen', 60000 + 4000 + 2000 + 9000)
                ->where('upcoming_next_month.unpaid_count', 1));
    }

    public function test_upcoming_next_month_does_not_change_the_current_month_figures(): void
    {
        $this->onDay('2026-11-26');
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->bill($house, $admin, '2026-11', 8000, [$admin->id => PaymentStatus::Unpaid]);

        $before = $this->actingAs($admin)->get(route('dashboard'))->viewData('page')['props']['summary'];

        $this->bill($house, $admin, '2026-12', 50000, [$admin->id => PaymentStatus::Unpaid]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary', $before)
                ->where('summary.household_total_sen', 8000)
                ->where('summary.my_outstanding_sen', 8000)
                ->where('upcoming_next_month.my_outstanding_sen', 50000));
    }

    public function test_upcoming_next_month_is_null_when_viewing_another_month(): void
    {
        $this->onDay('2026-11-27');
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->bill($house, $admin, '2026-12', 5000, [$admin->id => PaymentStatus::Unpaid]);

        foreach (['2026-10', '2026-12'] as $month) {
            $this->actingAs($admin)->get(route('dashboard', ['month' => $month]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('month', $month)
                    ->where('upcoming_next_month', null));
        }
    }

    public function test_on_the_26th_of_december_upcoming_is_january_of_the_next_year(): void
    {
        $this->onDay('2026-12-26');
        [$admin, $house] = $this->createHouseWithAdmin();
        $this->bill($house, $admin, '2027-01', 5000, [$admin->id => PaymentStatus::Unpaid]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('upcoming_next_month.year_month', '2027-01')
                ->where('upcoming_next_month.label', 'January 2027')
                ->has('upcoming_next_month.expenses', 1));
    }

    public function test_an_empty_next_month_still_returns_the_section_with_zero_totals(): void
    {
        $this->onDay('2026-11-26');
        [$admin] = $this->createHouseWithAdmin();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('upcoming_next_month.year_month', '2026-12')
                ->has('upcoming_next_month.expenses', 0)
                ->where('upcoming_next_month.my_total_sen', 0)
                ->where('upcoming_next_month.household_total_sen', 0)
                ->where('upcoming_next_month.unpaid_count', 0));
    }

    public function test_another_houses_next_month_bills_are_not_included(): void
    {
        $this->onDay('2026-11-26');
        [$admin, $house] = $this->createHouseWithAdmin();
        [$otherAdmin, $otherHouse] = $this->createHouseWithAdmin();
        $this->bill($otherHouse, $otherAdmin, '2026-12', 99000, [$otherAdmin->id => PaymentStatus::Unpaid]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('upcoming_next_month.expenses', 0)
                ->where('upcoming_next_month.household_total_sen', 0));
    }

    private function onDay(string $date): void
    {
        $this->travelTo(Carbon::parse($date.' 10:00', 'Asia/Kuala_Lumpur'));
    }

    /**
     * @param  array<int, PaymentStatus>  $shares  user id => status; the amount is split evenly
     */
    private function bill(House $house, User $admin, string $month, int $amountSen, array $shares, ?string $dueDate = null): Expense
    {
        $expense = Expense::factory()->create([
            'house_id' => $house->id,
            'created_by' => $admin->id,
            'year_month' => $month,
            'amount_sen' => $amountSen,
            'due_date' => $dueDate ?? $month.'-15',
        ]);

        foreach ($shares as $userId => $status) {
            $expense->participants()->create([
                'user_id' => $userId,
                'amount_sen' => intdiv($amountSen, count($shares)),
                'payment_status' => $status,
            ]);
        }

        return $expense;
    }
}
