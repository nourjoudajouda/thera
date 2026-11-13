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
        Schema::table('doctor_services', function (Blueprint $table): void {
            $table->foreignId('facility_service_id')
                ->nullable()
                ->after('doctor_facility_id')
                ->constrained()
                ->nullOnDelete();
            $table->unique(['doctor_facility_id', 'facility_service_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctor_services', function (Blueprint $table): void {
            $table->dropUnique(['doctor_facility_id', 'facility_service_id']);
            $table->dropConstrainedForeignId('facility_service_id');
        });
    }
};
