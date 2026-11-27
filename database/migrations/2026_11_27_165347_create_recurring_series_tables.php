<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dedicated recurring bill schedules, separate from individual monthly expenses.
 * Legacy expense columns (is_recurring, recurrence_day_of_month, recurring_source_id)
 * stay in place for backward safety.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('house_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $table->string('category');
            $table->unsignedInteger('amount_sen');
            $table->string('split_method');
            $table->unsignedTinyInteger('recurrence_day_of_month');
            $table->string('status')->default('active');
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['house_id', 'status']);
        });

        Schema::create('recurring_series_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_series_id')->constrained('recurring_series')->cascadeOnDelete();
            // restrictOnDelete matches expense_participants: anonymisation keeps the
            // user row, and hard-deletes must never cascade financial history away.
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('amount_sen')->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['recurring_series_id', 'user_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('recurring_series_id')
                ->nullable()
                ->constrained('recurring_series')
                ->nullOnDelete();
            $table->unique(['recurring_series_id', 'year_month']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropUnique(['recurring_series_id', 'year_month']);
            $table->dropConstrainedForeignId('recurring_series_id');
        });

        Schema::dropIfExists('recurring_series_members');
        Schema::dropIfExists('recurring_series');
    }
};
