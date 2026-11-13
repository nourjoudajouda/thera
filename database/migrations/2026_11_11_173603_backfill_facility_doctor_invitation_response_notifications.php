<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('facility_doctor_invitations')
            ->whereIn('status', ['accepted', 'rejected'])
            ->whereNotNull('responded_at')
            ->orderBy('id')
            ->chunkById(100, function ($invitations): void {
                $usersByFacility = DB::table('facility_users')
                    ->whereIn('facility_id', $invitations->pluck('facility_id')->unique())
                    ->where('status', 'active')
                    ->get(['id', 'facility_id'])
                    ->groupBy('facility_id');
                $rows = [];

                foreach ($invitations as $invitation) {
                    foreach ($usersByFacility->get($invitation->facility_id, collect()) as $facilityUser) {
                        $rows[] = [
                            'id' => (string) Str::uuid(),
                            'type' => 'App\\Notifications\\FacilityDoctorInvitationResponded',
                            'notifiable_type' => 'App\\Models\\FacilityUser',
                            'notifiable_id' => $facilityUser->id,
                            'data' => json_encode([
                                'facility_id' => $invitation->facility_id,
                                'invitation_id' => $invitation->id,
                                'doctor_name' => $invitation->name,
                                'status' => $invitation->status,
                                'responded_at' => $invitation->responded_at,
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                            'read_at' => null,
                            'created_at' => $invitation->responded_at,
                            'updated_at' => $invitation->responded_at,
                        ];
                    }
                }

                if ($rows !== []) {
                    DB::table('notifications')->insert($rows);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('notifications')
            ->where('type', 'App\\Notifications\\FacilityDoctorInvitationResponded')
            ->delete();
    }
};
