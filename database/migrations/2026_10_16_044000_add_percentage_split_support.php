<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('expense_participants', function (Blueprint $table) {
            $table->decimal('percentage', 5, 2)->nullable();
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE expenses DROP CONSTRAINT IF EXISTS expenses_split_method_check');
            DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_split_method_check CHECK (split_method IN ('equal', 'custom', 'percentage'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE expenses DROP CONSTRAINT IF EXISTS expenses_split_method_check');
        }

        Schema::table('expense_participants', function (Blueprint $table) {
            $table->dropColumn('percentage');
        });
    }
};
