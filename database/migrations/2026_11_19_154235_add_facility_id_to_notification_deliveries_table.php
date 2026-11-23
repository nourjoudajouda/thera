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
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->foreignId('facility_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->index(['facility_id', 'created_at']);
            $table->index(['facility_id', 'channel', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Notification delivery ownership and history must be preserved.');
    }
};
