<?php

namespace App\Console\Commands;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Database\Seeders\MedicalCenterWorkspaceSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

#[Signature('thera:refresh-center-demo {--center=center@thera.test : Existing owner email} {--date= : Scenario date in Y-m-d} {--apply : Replace this center operational records after a verified backup}')]
#[Description('Preview or refresh one local center workspace while preserving accounts and other centers')]
class RefreshMedicalCenterDemo extends Command
{
    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Workspace refresh is restricted to local and testing environments.');

            return self::FAILURE;
        }
        $owner = FacilityUser::query()->where('email', $this->option('center'))->where('role', 'owner')->firstOrFail();
        $date = $this->option('date') ?: CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString();
        validator(['date' => $date], ['date' => ['required', 'date_format:Y-m-d']])->validate();
        $queries = $this->operationalQueries($owner->facility_id);
        $this->info('Center: '.$owner->facility->name.' (#'.$owner->facility_id.'). Existing accounts and other centers are preserved.');
        $this->table(['Operational table', 'Rows to replace'], collect($queries)->map(fn (Builder $query, string $table): array => [$table, (clone $query)->count()])->all());
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }
        app(MedicalCenterWorkspaceSeeder::class)->assertReady($owner->facility_id);
        DB::transaction(function () use ($owner, $date): void {
            DB::table('facilities')->where('id', $owner->facility_id)->lockForUpdate()->first();
            $schema = DB::connection()->getDriverName() === 'sqlite' ? 'main' : DB::connection()->getDatabaseName();
            $snapshot = [];
            foreach (Schema::getTableListing($schema, false) as $table) {
                $snapshot[$table] = DB::table($table)->get()->all();
            }
            $payload = json_encode(['version' => 1, 'database' => DB::connection()->getDatabaseName(), 'facility_id' => $owner->facility_id, 'created_at' => now()->toIso8601String(), 'tables' => $snapshot, 'files' => 'Existing private files are retained in place.'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $path = 'facility-demo-backups/'.now()->format('Ymd-His').'-'.Str::uuid().'.json';
            $disk = Storage::disk('local');
            if (! $disk->put($path, $payload) || ! hash_equals(hash('sha256', $payload), hash('sha256', $disk->get($path)))) {
                throw new RuntimeException('Backup verification failed. No records were deleted.');
            }
            $this->info('Verified private backup: '.$disk->path($path));
            $queries = $this->operationalQueries($owner->facility_id);
            foreach (['doctor_prescriptions' => 'corrects_prescription_id', 'doctor_diagnostic_orders' => 'corrects_document_id', 'doctor_referrals' => 'corrects_document_id', 'doctor_payments' => 'reversal_of_id'] as $table => $column) {
                (clone $queries[$table])->whereNotNull($column)->update([$column => null]);
            }
            foreach ($queries as $query) {
                $query->delete();
            }
            app(MedicalCenterWorkspaceSeeder::class)->run($owner->facility_id, $date);
            foreach (['admins', 'doctors', 'facilities', 'facility_users', 'users', 'patients', 'doctor_patients', 'doctor_facilities', 'doctor_services', 'doctor_credentials', 'doctor_verification_requests', 'facility_verification_requests'] as $table) {
                foreach ($snapshot[$table] ?? [] as $row) {
                    if (DB::table($table)->where('id', $row->id)->first() != $row) {
                        throw new RuntimeException('Protected identity or settings changed; refresh rolled back: '.$table);
                    }
                }
            }
            $this->info('Workspace refreshed. Accounts, credentials, profiles, memberships and services were preserved.');
        });
        $this->table(['Refreshed operational table', 'Rows'], collect($this->operationalQueries($owner->facility_id))->map(fn (Builder $query, string $table): array => [$table, (clone $query)->count()])->all());

        return self::SUCCESS;
    }

    /** @return array<string, Builder> */
    private function operationalQueries(int $facilityId): array
    {
        $appointments = DoctorAppointment::query()->whereHas('doctorFacility', fn ($query) => $query->where('facility_id', $facilityId))->pluck('id')->all();
        $visits = DB::table('doctor_visits')->whereIn('doctor_appointment_id', $appointments)->pluck('id')->all();
        $prescriptions = DB::table('doctor_prescriptions')->whereIn('doctor_visit_id', $visits)->pluck('id')->all();
        $orders = DB::table('doctor_diagnostic_orders')->whereIn('doctor_visit_id', $visits)->pluck('id')->all();
        $referrals = DB::table('doctor_referrals')->whereIn('doctor_visit_id', $visits)->pluck('id')->all();
        $reports = DB::table('doctor_external_reports')->whereIn('doctor_diagnostic_order_id', $orders)->pluck('id')->all();
        $notifications = DB::table('patient_notifications')->where(function (Builder $query) use ($appointments, $visits, $prescriptions, $orders, $referrals, $reports): void {
            foreach (['appointment' => $appointments, 'visit' => $visits, 'prescription' => $prescriptions, 'order' => $orders, 'referral' => $referrals, 'report' => $reports] as $type => $ids) {
                $query->orWhere(fn (Builder $target): Builder => $target->where('target_type', $type)->whereIn('target_id', $ids));
            }
        })->pluck('id')->all();

        return [
            'notification_deliveries' => DB::table('notification_deliveries')->whereIn('patient_notification_id', $notifications),
            'patient_notifications' => DB::table('patient_notifications')->whereIn('id', $notifications),
            'notifications' => DB::table('notifications')->whereIn('data->appointment_id', $appointments),
            'patient_reminders' => DB::table('patient_reminders')->whereIn('prescription_id', $prescriptions),
            'patient_reviews' => DB::table('patient_reviews')->whereIn('doctor_appointment_id', $appointments),
            'patient_payment_attempts' => DB::table('patient_payment_attempts')->whereIn('doctor_appointment_id', $appointments),
            'facility_document_prints' => DB::table('facility_document_prints')->whereIn('doctor_appointment_id', $appointments),
            'doctor_patient_events' => DB::table('doctor_patient_events')->whereIn('doctor_appointment_id', $appointments),
            'patient_directory_events' => DB::table('patient_directory_events')->whereIn('doctor_appointment_id', $appointments),
            'doctor_external_reports' => DB::table('doctor_external_reports')->whereIn('id', $reports),
            'doctor_diagnostic_order_revisions' => DB::table('doctor_diagnostic_order_revisions')->whereIn('doctor_diagnostic_order_id', $orders),
            'doctor_referral_revisions' => DB::table('doctor_referral_revisions')->whereIn('doctor_referral_id', $referrals),
            'doctor_prescription_revisions' => DB::table('doctor_prescription_revisions')->whereIn('doctor_prescription_id', $prescriptions),
            'doctor_visit_revisions' => DB::table('doctor_visit_revisions')->whereIn('doctor_visit_id', $visits),
            'doctor_appointment_events' => DB::table('doctor_appointment_events')->whereIn('doctor_appointment_id', $appointments),
            'doctor_queue_entries' => DB::table('doctor_queue_entries')->whereIn('doctor_appointment_id', $appointments),
            'doctor_referrals' => DB::table('doctor_referrals')->whereIn('id', $referrals),
            'doctor_diagnostic_orders' => DB::table('doctor_diagnostic_orders')->whereIn('id', $orders),
            'doctor_prescriptions' => DB::table('doctor_prescriptions')->whereIn('id', $prescriptions),
            'doctor_visits' => DB::table('doctor_visits')->whereIn('id', $visits),
            'doctor_payments' => DB::table('doctor_payments')->whereIn('doctor_appointment_id', $appointments),
            'doctor_appointments' => DB::table('doctor_appointments')->whereIn('id', $appointments),
        ];
    }
}
