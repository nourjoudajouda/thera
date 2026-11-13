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
        Schema::create('doctor_facility_staff_authorizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_facility_id');
            $table->foreignId('facility_user_id');
            $table->foreignId('granted_by_id')->nullable();
            $table->json('permissions');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['doctor_facility_id', 'facility_user_id'], 'dfsa_membership_user_unique');
            $table->index(['doctor_facility_id', 'is_active'], 'dfsa_membership_active_index');
            $table->index(['facility_user_id', 'is_active'], 'dfsa_user_active_index');
            $table->foreign('doctor_facility_id', 'dfsa_membership_fk')->references('id')->on('doctor_facilities')->cascadeOnDelete();
            $table->foreign('facility_user_id', 'dfsa_user_fk')->references('id')->on('facility_users')->cascadeOnDelete();
            $table->foreign('granted_by_id', 'dfsa_granted_by_fk')->references('id')->on('facility_users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_facility_staff_authorizations');
    }
};
