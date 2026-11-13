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
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('city')->nullable()->change();
            $table->string('phone', 30)->nullable()->after('city');
            $table->string('email')->nullable()->after('phone');
            $table->string('area', 95)->nullable()->after('email');
            $table->string('address', 220)->nullable()->after('area');
            $table->string('verification_status', 30)->default('profile_incomplete')->after('is_active');
            $table->timestamp('profile_completed_at')->nullable()->after('verification_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn([
                'phone',
                'email',
                'area',
                'address',
                'verification_status',
                'profile_completed_at',
            ]);
            $table->string('city')->nullable(false)->change();
        });
    }
};
