<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts are now anonymised instead of deleted. Hard-deleting a user used
 * to cascade-delete their shares, deposits, payments, memberships and audit
 * logs, corrupting the shared house ledger. Those user FKs now restrict
 * deletion so the database refuses it outright.
 *
 * Forward-only and data-preserving: no rows are touched, only the FK rules.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'expense_participants',
        'deposits',
        'payments',
        'audit_logs',
        'house_members',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable();
        });

        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
    }
};
