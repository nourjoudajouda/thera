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
        Schema::create('facility_user_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_user_id');
            $table->foreignId('actor_facility_user_id')->nullable();
            $table->string('event_type', 30);
            $table->string('before_role', 30)->nullable();
            $table->string('after_role', 30)->nullable();
            $table->string('before_status', 30)->nullable();
            $table->string('after_status', 30)->nullable();
            $table->timestamp('created_at');

            $table->index(['facility_user_id', 'created_at'], 'fue_user_created_index');
            $table->foreign('facility_user_id', 'fue_user_fk')
                ->references('id')->on('facility_users')->cascadeOnDelete();
            $table->foreign('actor_facility_user_id', 'fue_actor_fk')
                ->references('id')->on('facility_users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('facility_user_events');
    }
};
