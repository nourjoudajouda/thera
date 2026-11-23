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
        Schema::create('operational_department_users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('operational_department_id')->unique('op_dept_users_department_unique');
            $table->foreign('operational_department_id', 'op_dept_users_department_fk')->references('id')->on('operational_departments')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status', 20)->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operational_department_users');
    }
};
