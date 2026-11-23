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
        Schema::create('operational_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('facility_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_id')->constrained('facility_users')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('name', 120);
            $table->string('phone', 30);
            $table->string('email');
            $table->string('address', 220)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('accepts_internal_orders')->default(true);
            $table->timestamps();
            $table->unique(['facility_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operational_departments');
    }
};
