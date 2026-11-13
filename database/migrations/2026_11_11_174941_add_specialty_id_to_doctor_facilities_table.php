<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('doctor_facilities', function (Blueprint $table): void {
            $table->foreignId('specialty_id')
                ->nullable()
                ->after('facility_id')
                ->constrained()
                ->nullOnDelete();
        });

        DB::table('facility_doctor_invitations')
            ->where('status', 'accepted')
            ->whereNotNull('doctor_id')
            ->orderBy('id')
            ->get(['doctor_id', 'facility_id', 'specialty_id'])
            ->each(function (object $invitation): void {
                DB::table('doctor_facilities')
                    ->where('doctor_id', $invitation->doctor_id)
                    ->where('facility_id', $invitation->facility_id)
                    ->whereNull('specialty_id')
                    ->update(['specialty_id' => $invitation->specialty_id]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctor_facilities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('specialty_id');
        });
    }
};
