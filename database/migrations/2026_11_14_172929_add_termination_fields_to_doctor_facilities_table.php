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
        Schema::table('doctor_facilities', function (Blueprint $table): void {
            $table->date('termination_effective_on')->nullable()->after('rejection_reason');
            $table->text('termination_reason')->nullable()->after('termination_effective_on');
            $table->timestamp('termination_scheduled_at')->nullable()->after('termination_reason');
            $table->timestamp('terminated_at')->nullable()->after('termination_scheduled_at');
            $table->foreignId('terminated_by_id')
                ->nullable()
                ->after('terminated_at')
                ->constrained('facility_users')
                ->nullOnDelete();

            $table->index(
                ['membership_status', 'termination_effective_on'],
                'df_membership_termination_date_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('doctor_facilities', function (Blueprint $table): void {
            $table->dropIndex('df_membership_termination_date_index');
            $table->dropConstrainedForeignId('terminated_by_id');
            $table->dropColumn([
                'termination_effective_on',
                'termination_reason',
                'termination_scheduled_at',
                'terminated_at',
            ]);
        });
    }
};
