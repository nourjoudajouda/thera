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
        Schema::table('doctor_appointment_events', function (Blueprint $table) {
            $table->foreignId('actor_doctor_id')
                ->nullable()
                ->after('actor_facility_user_id')
                ->constrained('doctors')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctor_appointment_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('actor_doctor_id');
        });
    }
};
