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
        Schema::table('doctor_appointments', function (Blueprint $table): void {
            $table->unsignedInteger('queue_order')->nullable()->after('arrived_at');
            $table->string('queue_status', 20)->nullable()->after('queue_order');
            $table->index(['doctor_facility_id', 'queue_status', 'queue_order'], 'appointments_waiting_queue_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctor_appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_waiting_queue_index');
            $table->dropColumn(['queue_order', 'queue_status']);
        });
    }
};
