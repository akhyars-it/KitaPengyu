<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit logs can now describe any record (deposits, memberships, houses),
 * not only expenses. Each row gets a polymorphic subject and a JSON bag of
 * structured details.
 *
 * Forward-only. Existing rows keep expense_id and get subject = expense.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('properties')->nullable();

            $table->index(['subject_type', 'subject_id']);
        });

        DB::table('audit_logs')
            ->whereNotNull('expense_id')
            ->update([
                'subject_type' => 'expense',
                'subject_id' => DB::raw('expense_id'),
            ]);
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropColumn(['subject_type', 'subject_id', 'properties']);
        });
    }
};
