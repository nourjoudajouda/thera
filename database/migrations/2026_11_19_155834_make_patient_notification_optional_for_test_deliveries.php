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
            $table->unsignedBigInteger('patient_notification_id')->nullable()->change();
            $table->string('event_key', 150)->nullable()->after('patient_notification_id');
            $table->string('recipient_label', 255)->nullable()->after('recipient_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Generic notification delivery history must be preserved.');
    }
};
