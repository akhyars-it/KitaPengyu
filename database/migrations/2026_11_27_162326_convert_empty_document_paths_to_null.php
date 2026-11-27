<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Legacy rows sometimes stored '' instead of NULL for optional document paths.
 * Normalize those so callers can rely on null checks alone.
 *
 * Forward-only: empty strings cannot be restored safely.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('expenses')
            ->where('receipt_path', '')
            ->update(['receipt_path' => null]);

        DB::table('expense_participants')
            ->where('payment_proof_path', '')
            ->update(['payment_proof_path' => null]);
    }

    public function down(): void
    {
        //
    }
};
