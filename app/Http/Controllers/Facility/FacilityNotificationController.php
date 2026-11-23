<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityUser;
use App\Models\NotificationDelivery;
use App\Notifications\FacilityDoctorInvitationResponded;
use App\Notifications\FacilityOperationalNotification;
use App\Services\FacilityNotificationPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class FacilityNotificationController extends Controller
{
    /** @var array<int, class-string> */
    public const TYPES = [
        FacilityDoctorInvitationResponded::class,
        FacilityOperationalNotification::class,
    ];

    public function index(Request $request, FacilityNotificationPresenter $presenter): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(FacilityNotificationPresenter::CATEGORIES))],
            'state' => ['nullable', Rule::in(['unread', 'read'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'delivery_channel' => ['nullable', Rule::in(['push', 'email', 'sms'])],
            'delivery_status' => ['nullable', Rule::in(['pending', 'processing', 'sent', 'failed', 'skipped'])],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();

        $base = $facilityUser->notifications()
            ->whereIn('type', self::TYPES)
            ->where('data->facility_id', $facilityUser->facility_id);
        $this->scopeToAuthorizedDoctors($base, $facilityUser);
        $query = clone $base;

        $query->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
            $query->where('data->title', 'like', '%'.$search.'%')
                ->orWhere('data->message', 'like', '%'.$search.'%')
                ->orWhere('data->doctor_name', 'like', '%'.$search.'%')
                ->orWhere('data->patient_name', 'like', '%'.$search.'%');
        }));
        $query->when($filters['category'] ?? null, function (Builder $query, string $category): void {
            if ($category === 'doctors') {
                $query->where(fn (Builder $query): Builder => $query
                    ->where('type', FacilityDoctorInvitationResponded::class)
                    ->orWhere(fn (Builder $query): Builder => $query
                        ->where('type', FacilityOperationalNotification::class)
                        ->where('data->category', 'doctors')));

                return;
            }

            $query->where('type', FacilityOperationalNotification::class)
                ->where('data->category', $category);
        });
        $query->when(($filters['state'] ?? null) === 'unread', fn (Builder $query): Builder => $query->whereNull('read_at'));
        $query->when(($filters['state'] ?? null) === 'read', fn (Builder $query): Builder => $query->whereNotNull('read_at'));
        $query->when($filters['from'] ?? null, function (Builder $query, string $from): void {
            $query->where('created_at', '>=', CarbonImmutable::parse($from, config('thera.schedule_timezone'))->startOfDay()->utc());
        });
        $query->when($filters['to'] ?? null, function (Builder $query, string $to): void {
            $query->where('created_at', '<', CarbonImmutable::parse($to, config('thera.schedule_timezone'))->addDay()->startOfDay()->utc());
        });

        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $counts = [
            'all' => (clone $base)->count(),
            'unread' => (clone $base)->whereNull('read_at')->count(),
            'today' => (clone $base)->where('created_at', '>=', $today->utc())->where('created_at', '<', $today->addDay()->utc())->count(),
            'clinical' => (clone $base)->where('type', FacilityOperationalNotification::class)->where('data->category', 'clinical')->count(),
        ];
        $notifications = $query->latest()->paginate(20)->withQueryString();
        $notifications->setCollection($notifications->getCollection()->map(fn ($notification): array => $presenter->present($notification)));

        $deliveryBase = NotificationDelivery::query()
            ->where('facility_id', $facilityUser->facility_id);
        $deliveries = (clone $deliveryBase)
            ->with('patientNotification.patient:id,name')
            ->when($filters['delivery_channel'] ?? null, fn (Builder $query, string $channel): Builder => $query->where('channel', $channel))
            ->when($filters['delivery_status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->latest('created_at')
            ->latest('id')
            ->paginate(10, pageName: 'delivery_page')
            ->withQueryString();
        $deliveryCounts = [
            'all' => (clone $deliveryBase)->count(),
            'sent' => (clone $deliveryBase)->where('status', 'sent')->count(),
            'failed' => (clone $deliveryBase)->where('status', 'failed')->count(),
        ];

        return response()->view('facility.notifications.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'notifications' => $notifications,
            'categories' => FacilityNotificationPresenter::CATEGORIES,
            'filters' => $filters,
            'counts' => $counts,
            'deliveries' => $deliveries,
            'deliveryCounts' => $deliveryCounts,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $record = $facilityUser->notifications()
            ->whereKey($notification)
            ->whereIn('type', self::TYPES)
            ->where('data->facility_id', $facilityUser->facility_id);
        $this->scopeToAuthorizedDoctors($record, $facilityUser);
        $record = $record->firstOrFail();
        $record->markAsRead();

        return response()->json([
            'message' => __('تم تعليم الإشعار كمقروء.'),
            'refresh' => true,
            'unread_total' => $this->unreadTotal($facilityUser),
        ]);
    }

    public function unreadTotal(FacilityUser $facilityUser): int
    {
        $query = $facilityUser->unreadNotifications()
            ->whereIn('type', self::TYPES)
            ->where('data->facility_id', $facilityUser->facility_id);
        $this->scopeToAuthorizedDoctors($query, $facilityUser);

        return $query->count();
    }

    public function scopeToAuthorizedDoctors(Builder|MorphMany $query, FacilityUser $facilityUser): Builder|MorphMany
    {
        if ($facilityUser->canManageAllFacilityAppointments()) {
            return $query;
        }

        return $query
            ->where('type', FacilityOperationalNotification::class)
            ->whereIn('data->doctor_facility_id', $facilityUser->accessibleDoctorFacilityIds());
    }
}
