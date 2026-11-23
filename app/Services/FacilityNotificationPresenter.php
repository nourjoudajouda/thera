<?php

namespace App\Services;

use App\Models\FacilityDoctorInvitation;
use App\Notifications\FacilityDoctorInvitationResponded;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;

class FacilityNotificationPresenter
{
    public const CATEGORIES = [
        'doctors' => 'الأطباء والدعوات',
        'appointments' => 'المواعيد',
        'reception' => 'الاستقبال والانتظار',
        'clinical' => 'المستندات السريرية',
    ];

    /** @return array<string, mixed> */
    public function present(DatabaseNotification $notification): array
    {
        if ($notification->type === FacilityDoctorInvitationResponded::class) {
            return $this->invitation($notification);
        }

        $data = $notification->data;
        $category = array_key_exists((string) ($data['category'] ?? ''), self::CATEGORIES)
            ? (string) $data['category']
            : 'appointments';
        $tone = in_array($data['tone'] ?? null, ['blue', 'green', 'amber', 'red', 'purple'], true)
            ? $data['tone']
            : 'blue';

        return [
            'id' => $notification->id,
            'title' => __((string) ($data['title'] ?? 'تحديث جديد في المركز')),
            'label' => __((string) ($data['title'] ?? 'تحديث جديد في المركز')),
            'message' => isset($data['patient_name'], $data['doctor_name'], $data['starts_at'])
                ? __(':patient مع :doctor — :time', ['patient' => $data['patient_name'], 'doctor' => $data['doctor_name'], 'time' => CarbonImmutable::parse($data['starts_at'])->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i')])
                : (string) ($data['message'] ?? ''),
            'icon' => (string) ($data['icon'] ?? 'notifications'),
            'tone' => $tone,
            'category' => $category,
            'category_label' => __(self::CATEGORIES[$category]),
            'kind' => (string) ($data['kind'] ?? 'update'),
            'read' => $notification->read_at !== null,
            'time' => $notification->created_at->locale(app()->getLocale())->diffForHumans(),
            'created_at' => $notification->created_at,
            'url' => $this->url($data, $category),
            'read_url' => route('facility.notifications.read', $notification->id),
        ];
    }

    /** @return array<string, mixed> */
    private function invitation(DatabaseNotification $notification): array
    {
        $accepted = ($notification->data['status'] ?? '') === FacilityDoctorInvitation::STATUS_ACCEPTED;
        $doctorName = (string) ($notification->data['doctor_name'] ?? __('الطبيب'));
        $title = $accepted ? __('قَبِل الطبيب دعوة المركز') : __('رفض الطبيب دعوة المركز');

        return [
            'id' => $notification->id,
            'title' => $title,
            'label' => $accepted ? __('قبل :doctor دعوة الانضمام إلى المركز', ['doctor' => $doctorName]) : __('رفض :doctor دعوة الانضمام إلى المركز', ['doctor' => $doctorName]),
            'message' => $doctorName,
            'icon' => $accepted ? 'person_check' : 'person_cancel',
            'tone' => $accepted ? 'green' : 'red',
            'category' => 'doctors',
            'category_label' => __(self::CATEGORIES['doctors']),
            'kind' => $accepted ? 'invitation_accepted' : 'invitation_rejected',
            'read' => $notification->read_at !== null,
            'time' => $notification->created_at->locale(app()->getLocale())->diffForHumans(),
            'created_at' => $notification->created_at,
            'url' => route('facility.doctors.index', ['status' => $accepted ? 'active' : 'rejected']),
            'read_url' => route('facility.notifications.read', $notification->id),
        ];
    }

    /** @param array<string, mixed> $data */
    private function url(array $data, string $category): string
    {
        $date = null;
        if (isset($data['starts_at'])) {
            $date = CarbonImmutable::parse($data['starts_at'])->setTimezone(config('thera.schedule_timezone'))->toDateString();
        }

        return match ($category) {
            'doctors' => route('facility.doctors.index'),
            'reception' => route('facility.reception.index', array_filter(['date' => $date])),
            'clinical' => route('facility.documents.index', array_filter(['search' => $data['appointment_id'] ?? null])),
            default => route('facility.appointments.index', array_filter(['date' => $date])),
        };
    }
}
