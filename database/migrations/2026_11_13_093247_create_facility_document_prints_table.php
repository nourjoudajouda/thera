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
        Schema::create('facility_document_prints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('facility_id')->constrained()->restrictOnDelete();
            $table->foreignId('facility_user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_appointment_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 30);
            $table->unsignedBigInteger('document_id');
            $table->string('document_reference', 50);
            $table->string('action', 30);
            $table->string('patient_name', 150);
            $table->string('actor_name', 150);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['facility_id', 'occurred_at']);
            $table->index(['document_type', 'document_id']);
            $table->index(['doctor_appointment_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('facility_document_prints');
    }
};
