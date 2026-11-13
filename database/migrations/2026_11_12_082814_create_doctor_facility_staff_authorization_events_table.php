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
        Schema::create('doctor_facility_staff_authorization_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_facility_staff_authorization_id');
            $table->foreignId('actor_facility_user_id')->nullable();
            $table->string('event_type', 30);
            $table->json('before_permissions')->nullable();
            $table->json('after_permissions')->nullable();
            $table->boolean('before_active')->nullable();
            $table->boolean('after_active')->nullable();
            $table->timestamp('created_at');

            $table->index(['doctor_facility_staff_authorization_id', 'created_at'], 'dfsae_authorization_created_index');
            $table->foreign('doctor_facility_staff_authorization_id', 'dfsae_authorization_fk')
                ->references('id')->on('doctor_facility_staff_authorizations')->cascadeOnDelete();
            $table->foreign('actor_facility_user_id', 'dfsae_actor_fk')
                ->references('id')->on('facility_users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_facility_staff_authorization_events');
    }
};
