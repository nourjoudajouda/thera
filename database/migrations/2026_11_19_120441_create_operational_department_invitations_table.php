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
        Schema::create('operational_department_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('operational_department_id')->unique('op_dept_inv_department_unique');
            $table->foreign('operational_department_id', 'op_dept_inv_department_fk')->references('id')->on('operational_departments')->restrictOnDelete();
            $table->foreignId('invited_by_id')->constrained('facility_users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('email');
            $table->char('token_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operational_department_invitations');
    }
};
