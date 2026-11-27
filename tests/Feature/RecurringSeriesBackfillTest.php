<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\RecurringSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHouses;
use Tests\TestCase;

class RecurringSeriesBackfillTest extends TestCase
{
    use CreatesHouses, RefreshDatabase;

    public function test_backfill_converts_active_and_stopped_series_and_links_soft_deleted_months(): void
    {
        [$admin, $house] = $this->createHouseWithAdmin();
        $ali = $this->addHousemate($house);

        // Wipe auto-migrated empty state and seed legacy-shaped rows.
        DB::table('expense_participants')->delete();
        DB::table('expenses')->delete();
        DB::table('recurring_series_members')->delete();
        DB::table('recurring_series')->delete();

        $activeRootId = DB::table('expenses')->insertGetId([
            'house_id' => $house->id,
            'name' => 'WiFi',
            'category' => 'WiFi / Internet',
            'amount_sen' => 10000,
            'year_month' => '2026-08',
            'description' => 'Fibre',
            'notes' => 'Unifi',
            'split_method' => 'percentage',
            'created_by' => $admin->id,
            'is_recurring' => true,
            'recurrence_day_of_month' => 5,
            'recurring_source_id' => null,
            'recurring_series_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('expense_participants')->insert([
            [
                'expense_id' => $activeRootId,
                'user_id' => $admin->id,
                'amount_sen' => 6000,
                'percentage' => 60,
                'remainder_only' => false,
                'payment_status' => 'paid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'expense_id' => $activeRootId,
                'user_id' => $ali->id,
                'amount_sen' => 4000,
                'percentage' => 40,
                'remainder_only' => false,
                'payment_status' => 'unpaid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $activeCloneId = DB::table('expenses')->insertGetId([
            'house_id' => $house->id,
            'name' => 'WiFi',
            'category' => 'WiFi / Internet',
            'amount_sen' => 10000,
            'year_month' => '2026-09',
            'description' => 'Fibre',
            'notes' => 'Unifi',
            'split_method' => 'percentage',
            'created_by' => $admin->id,
            'is_recurring' => true,
            'recurrence_day_of_month' => 5,
            'recurring_source_id' => $activeRootId,
            'recurring_series_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('expense_participants')->insert([
            [
                'expense_id' => $activeCloneId,
                'user_id' => $admin->id,
                'amount_sen' => 6000,
                'percentage' => 60,
                'remainder_only' => false,
                'payment_status' => 'unpaid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'expense_id' => $activeCloneId,
                'user_id' => $ali->id,
                'amount_sen' => 4000,
                'percentage' => 40,
                'remainder_only' => false,
                'payment_status' => 'unpaid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $skippedId = DB::table('expenses')->insertGetId([
            'house_id' => $house->id,
            'name' => 'WiFi',
            'category' => 'WiFi / Internet',
            'amount_sen' => 10000,
            'year_month' => '2026-10',
            'split_method' => 'percentage',
            'created_by' => $admin->id,
            'is_recurring' => true,
            'recurrence_day_of_month' => 5,
            'recurring_source_id' => $activeRootId,
            'recurring_series_id' => null,
            'deleted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stoppedRootId = DB::table('expenses')->insertGetId([
            'house_id' => $house->id,
            'name' => 'Old Rent',
            'category' => 'House Rent',
            'amount_sen' => 200000,
            'year_month' => '2026-07',
            'split_method' => 'custom',
            'created_by' => $admin->id,
            'is_recurring' => true,
            'recurrence_day_of_month' => 1,
            'recurring_source_id' => null,
            'recurring_series_id' => null,
            'created_at' => '2026-07-01 00:00:00',
            'updated_at' => '2026-07-15 00:00:00',
        ]);

        // Latest bill in stopped series is non-recurring → series becomes stopped.
        $stoppedLatestId = DB::table('expenses')->insertGetId([
            'house_id' => $house->id,
            'name' => 'Old Rent',
            'category' => 'House Rent',
            'amount_sen' => 200000,
            'year_month' => '2026-08',
            'split_method' => 'custom',
            'created_by' => $admin->id,
            'is_recurring' => false,
            'recurrence_day_of_month' => 1,
            'recurring_source_id' => $stoppedRootId,
            'recurring_series_id' => null,
            'created_at' => '2026-08-01 00:00:00',
            'updated_at' => '2026-08-10 00:00:00',
        ]);

        DB::table('expense_participants')->insert([
            [
                'expense_id' => $stoppedLatestId,
                'user_id' => $admin->id,
                'amount_sen' => 120000,
                'percentage' => null,
                'remainder_only' => false,
                'payment_status' => 'paid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'expense_id' => $stoppedLatestId,
                'user_id' => $ali->id,
                'amount_sen' => 80000,
                'percentage' => null,
                'remainder_only' => false,
                'payment_status' => 'paid',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $migration = require database_path('migrations/2026_11_27_165348_backfill_recurring_series_from_expenses.php');
        $migration->up();

        $this->assertSame(2, RecurringSeries::query()->count());

        $wifi = RecurringSeries::query()->where('name', 'WiFi')->sole();
        $this->assertSame('active', $wifi->status->value);
        $this->assertNull($wifi->stopped_at);
        $this->assertSame(5, $wifi->recurrence_day_of_month);
        $this->assertSame('Fibre', $wifi->description);
        $this->assertSame(2, $wifi->members()->count());
        $this->assertEqualsCanonicalizing(
            [60.0, 40.0],
            $wifi->members->pluck('percentage')->map(fn ($p) => (float) $p)->all(),
        );

        $this->assertEqualsCanonicalizing(
            [$activeRootId, $activeCloneId, $skippedId],
            Expense::withTrashed()->where('recurring_series_id', $wifi->id)->pluck('id')->all(),
        );
        $this->assertNotNull(Expense::withTrashed()->find($skippedId)?->deleted_at);

        $rent = RecurringSeries::query()->where('name', 'Old Rent')->sole();
        $this->assertSame('stopped', $rent->status->value);
        $this->assertNotNull($rent->stopped_at);
        $this->assertSame(2, $rent->members()->count());
        $this->assertEqualsCanonicalizing(
            [120000, 80000],
            $rent->members->pluck('amount_sen')->all(),
        );
    }
}
