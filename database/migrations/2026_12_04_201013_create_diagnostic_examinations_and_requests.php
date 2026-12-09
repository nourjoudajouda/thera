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
        Schema::create('diagnostic_examinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operational_department_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('instructions', 1000)->nullable();
            $table->boolean('requires_order')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['operational_department_id', 'name'], 'diagnostic_exam_department_name_unique');
        });
        Schema::create('diagnostic_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('operational_department_id')->constrained()->restrictOnDelete();
            $table->foreignId('diagnostic_examination_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_diagnostic_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('examination_name', 160);
            $table->string('source', 20);
            $table->string('status', 24)->default('pending');
            $table->string('notes', 1000)->nullable();
            $table->string('additional_notes', 1000)->nullable();
            $table->string('response_note', 1000)->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('operational_department_users')->restrictOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->uuid('request_key');
            $table->string('request_fingerprint', 64);
            $table->timestamps();
            $table->unique(['patient_id', 'request_key']);
            $table->index(['operational_department_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diagnostic_requests');
        Schema::dropIfExists('diagnostic_examinations');
    }
};
