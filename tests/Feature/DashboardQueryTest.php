<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\ExpenseParticipant;
use App\Models\House;
use App\Models\User;
use App\Notifications\PaymentConfirmedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class DashboardQueryTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    /**
     * Notifications (1), members + users (2), expenses + shares (2),
     * available months (1), held deposits with deductions (1).
     */
    private const DASHBOARD_QUERY_BUDGET = 7;

    protected function setUp(): void
    {
        parent::setUp();

        // Before the 26th, so the Upcoming (next month) section is off and
        // the budget does not depend on the day the suite runs.
        $this->travelTo(Carbon::parse('2026-11-15 10:00', 'Asia/Kuala_Lumpur'));
    }

    public function test_the_dashboard_stays_within_its_query_budget_for_admins_and_housemates(): void
    {
        [$admin, $house, $mates] = $this->busyHouse(housemates: 3, expenses: 4);

        $this->assertSame(self::DASHBOARD_QUERY_BUDGET, $this->dashboardQueries($admin));
        $this->assertSame(self::DASHBOARD_QUERY_BUDGET, $this->dashboardQueries($mates[0]));
    }

    public function test_the_upcoming_section_adds_two_queries_from_the_26th(): void
    {
        $this->travelTo(Carbon::parse('2026-11-26 10:00', 'Asia/Kuala_Lumpur'));
        [$admin, $house] = $this->busyHouse(housemates: 3, expenses: 4);
        Expense::factory()->create(['house_id' => $house->id, 'created_by' => $admin->id, 'year_month' => '2026-12']);

        $this->assertSame(self::DASHBOARD_QUERY_BUDGET + 2, $this->dashboardQueries($admin));
    }

    public function test_the_query_count_does_not_grow_with_more_members_expenses_or_notifications(): void
    {
        [$admin] = $this->busyHouse(housemates: 2, expenses: 2);
        $small = $this->dashboardQueries($admin);

        [$bigAdmin] = $this->busyHouse(housemates: 8, expenses: 12, notifications: 40);
        $big = $this->dashboardQueries($bigAdmin);

        $this->assertSame($small, $big);
    }

    public function test_one_query_returns_the_capped_list_and_the_full_unread_count(): void
    {
        [$admin] = $this->busyHouse(housemates: 1, expenses: 1, notifications: 25);
        $admin->unreadNotifications()->limit(3)->get()->each->markAsRead();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $summary = $admin->unreadNotificationSummary();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $queries);
        $this->assertCount(User::NOTIFICATION_PREVIEW_LIMIT, $summary['items']);
        $this->assertSame(22, $summary['count']);
    }

    public function test_no_unread_notifications_means_a_zero_count(): void
    {
        $user = User::factory()->create();

        $this->assertSame(['items' => [], 'count' => 0], $user->unreadNotificationSummary());
    }

    public function test_dashboard_totals_and_names_are_unchanged(): void
    {
        [$admin, $house, $mates] = $this->busyHouse(housemates: 2, expenses: 2);

        $props = $this->actingAs($admin)->get(route('dashboard'))->viewData('page')['props'];

        $this->assertSame(3, $props['summary']['member_count']);
        $this->assertSame(600, $props['summary']['household_total_sen']);
        $this->assertCount(3, $props['housemates']);
        $this->assertSame(
            collect([$admin, ...$mates])->pluck('name')->sort()->values()->all(),
            collect($props['expenses'][0]['participants'])->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_a_share_for_someone_outside_the_house_still_shows_their_name(): void
    {
        // Possible in data written before custom splits were restricted.
        [$admin, $house] = $this->busyHouse(housemates: 1, expenses: 1);
        $outsider = User::factory()->create(['name' => 'Legacy Outsider']);
        ExpenseParticipant::factory()->create([
            'expense_id' => Expense::query()->where('house_id', $house->id)->value('id'),
            'user_id' => $outsider->id,
        ]);

        $props = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->viewData('page')['props'];

        $this->assertContains('Legacy Outsider', collect($props['expenses'][0]['participants'])->pluck('name')->all());
    }

    /**
     * @return array{0: User, 1: House, 2: list<User>}
     */
    private function busyHouse(int $housemates, int $expenses, int $notifications = 5): array
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $mates = collect(range(1, $housemates))->map(fn () => $this->addHousemate($house))->all();
        $month = now('Asia/Kuala_Lumpur')->format('Y-m');

        foreach (range(1, $expenses) as $i) {
            $expense = Expense::factory()->create([
                'house_id' => $house->id,
                'created_by' => $admin->id,
                'year_month' => $month,
                'amount_sen' => 100 * ($housemates + 1),
            ]);

            foreach ([$admin, ...$mates] as $user) {
                ExpenseParticipant::factory()->create([
                    'expense_id' => $expense->id,
                    'user_id' => $user->id,
                    'amount_sen' => 100,
                    'payment_status' => $i % 2 ? PaymentStatus::Paid : PaymentStatus::Unpaid,
                ]);
            }
        }

        Deposit::factory()->create(['house_id' => $house->id, 'user_id' => $mates[0]->id]);
        $share = ExpenseParticipant::query()->whereHas('expense', fn ($q) => $q->where('house_id', $house->id))->firstOrFail();

        foreach (range(1, $notifications) as $i) {
            $admin->notify(new PaymentConfirmedNotification($share, $admin));
        }

        return [$admin->fresh(), $house, array_map(fn (User $user) => $user->fresh(), $mates)];
    }

    private function dashboardQueries(User $viewer): int
    {
        $this->actingAs($viewer)->get(route('dashboard'))->assertOk(); // loads auth relations

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($viewer)->get(route('dashboard'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
