<?php

namespace Database\Seeders;

use App\Models\PatientBankTransfer;
use App\Services\Finance\PatientRefundService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use LogicException;

class PatientRefundDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Refund demo data may only be prepared locally or in tests.');
        }
        $service = app(PatientRefundService::class);
        $transfers = PatientBankTransfer::where('status', 'approved')->whereDoesntHave('refunds')
            ->whereHas('doctorAppointment', fn ($query) => $query->where('is_test', true)->where('status', 'cancelled')
                ->whereHas('patient.theraPatient.user', fn ($users) => $users->where('email', 'patient.demo@thera.test')))
            ->with(['doctorAppointment.patient.theraPatient.user', 'payment'])->get();
        foreach ($transfers as $transfer) {
            if ($service->available($transfer) > 0) {
                $service->request($transfer, $transfer->doctorAppointment->patient->theraPatient->user, (string) Str::uuid(), 'طلب استرداد تجريبي لمراجعة الفلو؛ لا يمثل تحويل أموال حقيقيًا.');
            }
        }
    }
}
