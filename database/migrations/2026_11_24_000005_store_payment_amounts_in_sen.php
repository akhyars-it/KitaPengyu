<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * payments.amount and payment_allocations.allocated_amount were the only
 * money columns stored as decimal ringgit; everything else is integer sen.
 * This moves them to amount_sen / allocated_amount_sen.
 *
 * Forward-only: new columns are added, backfilled exactly from the decimal
 * values (string arithmetic, no floats), checked, and only then are the
 * decimal columns dropped. down() restores the decimals from sen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('amount_sen')->default(0);
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->unsignedBigInteger('allocated_amount_sen')->default(0);
        });

        $this->backfill('payments', 'amount', 'amount_sen');
        $this->backfill('payment_allocations', 'allocated_amount', 'allocated_amount_sen');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('amount');
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->dropColumn('allocated_amount');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('amount', 10, 2)->default(0);
        });

        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->decimal('allocated_amount', 10, 2)->default(0);
        });

        DB::table('payments')->update(['amount' => DB::raw('amount_sen / 100.0')]);
        DB::table('payment_allocations')->update(['allocated_amount' => DB::raw('allocated_amount_sen / 100.0')]);

        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('amount_sen'));
        Schema::table('payment_allocations', fn (Blueprint $table) => $table->dropColumn('allocated_amount_sen'));
    }

    private function backfill(string $table, string $decimalColumn, string $senColumn): void
    {
        DB::table($table)->orderBy('id')->select(['id', $decimalColumn])->chunkById(500, function ($rows) use ($table, $decimalColumn, $senColumn): void {
            foreach ($rows as $row) {
                DB::table($table)->where('id', $row->id)->update([$senColumn => $this->toSen($row->{$decimalColumn})]);
            }
        });

        $mismatched = DB::table($table)
            ->whereRaw("ROUND({$decimalColumn} * 100) <> {$senColumn}")
            ->count();

        if ($mismatched > 0) {
            throw new RuntimeException("{$mismatched} row(s) in {$table} did not convert to sen exactly; nothing was dropped.");
        }
    }

    private function toSen(mixed $value): int
    {
        // PostgreSQL returns decimals as strings ("25.50"); SQLite may return
        // numbers. Format to exactly two decimals, then split on the point.
        $formatted = is_string($value) ? $value : number_format((float) $value, 2, '.', '');
        [$ringgit, $sen] = array_pad(explode('.', $formatted), 2, '0');

        return ((int) $ringgit * 100) + (int) str_pad(substr($sen, 0, 2), 2, '0');
    }
};
