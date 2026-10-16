<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('houses', function (Blueprint $table) {
                $table->text('address')->nullable()->change();
            });
        }

        Schema::table('house_members', function (Blueprint $table) {
            $table->string('room_type')->nullable();
            $table->date('residence_start_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->string('parking_lot_number')->nullable();
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->string('name')->default('');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('houses', function (Blueprint $table) {
                $table->string('address')->nullable()->change();
            });
        }

        Schema::table('house_members', function (Blueprint $table) {
            $table->dropColumn([
                'room_type',
                'residence_start_date',
                'contract_end_date',
                'parking_lot_number',
            ]);
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
