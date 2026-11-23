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
        Schema::table('facilities', function (Blueprint $table): void {
            $table->string('logo_path')->nullable()->after('address');
            $table->decimal('latitude', 10, 7)->nullable()->after('logo_path');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('location_url', 500)->nullable()->after('longitude');
            $table->string('responsible_name', 120)->nullable()->after('location_url');
            $table->string('responsible_job_title', 100)->nullable()->after('responsible_name');
            $table->string('administrative_phone', 30)->nullable()->after('responsible_job_title');
            $table->string('administrative_email')->nullable()->after('administrative_phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->dropColumn([
                'logo_path',
                'latitude',
                'longitude',
                'location_url',
                'responsible_name',
                'responsible_job_title',
                'administrative_phone',
                'administrative_email',
            ]);
        });
    }
};
