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
        Schema::create('patient_bank_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_appointment_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('request_fingerprint', 64);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('reference', 100)->nullable();
            $table->json('proof');
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_reason', 500)->nullable();
            $table->timestamp('review_expires_at');
            $table->foreignId('doctor_payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['doctor_appointment_id', 'request_key'], 'patient_transfer_request_unique');
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Bank transfer review history must be preserved. Use a forward migration.');
    }
};
