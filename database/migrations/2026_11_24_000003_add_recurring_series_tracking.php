<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring bills are now tracked as explicit series.
 *
 * - expenses.recurring_source_id points a generated bill at the first bill
 *   of its series (the root, which itself stays null). A unique index on
 *   (recurring_source_id, year_month) makes a duplicate month impossible.
 * - expense_participants.remainder_only marks the admin's leftover-sen row
 *   so splits can be rebuilt from who was actually responsible.
 * - audit_logs.user_id becomes nullable for entries written by the system.
 *
 * Forward-only. Existing bills are grouped into series the same way the old
 * generator matched them (house, name, recurrence day). Amounts, statuses
 * and payments are never modified.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('recurring_source_id')->nullable()->constrained('expenses')->nullOnDelete();
        });

        Schema::table('expense_participants', function (Blueprint $table) {
            $table->boolean('remainder_only')->default(false);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        $this->backfillSeries();
        $this->backfillRemainderOnlyRows();

        Schema::table('expenses', function (Blueprint $table) {
            $table->unique(['recurring_source_id', 'year_month']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropUnique(['recurring_source_id', 'year_month']);
            $table->dropConstrainedForeignId('recurring_source_id');
        });

        Schema::table('expense_participants', function (Blueprint $table) {
            $table->dropColumn('remainder_only');
        });

        // audit_logs.user_id is left nullable: system rows may exist by now.
    }

    private function backfillSeries(): void
    {
        $rows = DB::table('expenses')
            ->where('is_recurring', true)
            ->orderBy('year_month')
            ->orderBy('id')
            ->get(['id', 'house_id', 'name', 'recurrence_day_of_month', 'year_month']);

        foreach ($rows->groupBy(fn ($row) => $row->house_id.'|'.$row->name.'|'.$row->recurrence_day_of_month) as $series) {
            $root = $series->first();
            $seenMonths = [$root->year_month => true];

            foreach ($series->slice(1) as $row) {
                if (isset($seenMonths[$row->year_month])) {
                    // A same-month duplicate from the old race. Keep the row,
                    // but stop it seeding a second series.
                    DB::table('expenses')->where('id', $row->id)->update(['is_recurring' => false]);

                    continue;
                }

                $seenMonths[$row->year_month] = true;
                DB::table('expenses')->where('id', $row->id)->update(['recurring_source_id' => $root->id]);
            }
        }
    }

    private function backfillRemainderOnlyRows(): void
    {
        // Percentage splits already mark leftover-only rows with a null percentage.
        DB::table('expense_participants')
            ->whereNull('percentage')
            ->whereIn('expense_id', DB::table('expenses')->where('split_method', 'percentage')->select('id'))
            ->update(['remainder_only' => true]);

        // Equal splits: a leftover-only row is the one row smaller than every
        // other row, where the others are all equal and it is below their count.
        DB::table('expenses')
            ->where('split_method', 'equal')
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($expenses): void {
                $shares = DB::table('expense_participants')
                    ->whereIn('expense_id', $expenses->pluck('id'))
                    ->get(['id', 'expense_id', 'amount_sen'])
                    ->groupBy('expense_id');

                foreach ($shares as $rows) {
                    if ($rows->count() < 2) {
                        continue;
                    }

                    $smallest = $rows->sortBy('amount_sen')->first();
                    $others = $rows->reject(fn ($row) => $row->id === $smallest->id);

                    if ($others->pluck('amount_sen')->unique()->count() === 1
                        && $smallest->amount_sen < $others->first()->amount_sen
                        && $smallest->amount_sen < $others->count()) {
                        DB::table('expense_participants')->where('id', $smallest->id)->update(['remainder_only' => true]);
                    }
                }
            });
    }
};
