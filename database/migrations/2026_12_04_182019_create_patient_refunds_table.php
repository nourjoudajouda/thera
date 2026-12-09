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
        Schema::create('patient_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_bank_transfer_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by_admin')->nullable()->constrained('admins')->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('request_fingerprint', 64);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_reason', 500)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('admins')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->string('reference', 100)->nullable();
            $table->json('proof')->nullable();
            $table->uuid('completion_key')->nullable()->unique();
            $table->string('completion_fingerprint', 64)->nullable();
            $table->foreignId('doctor_payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['patient_bank_transfer_id', 'request_key'], 'patient_refund_request_unique');
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Refund decisions and payment evidence must be preserved. Use a forward migration.');
    }
};
