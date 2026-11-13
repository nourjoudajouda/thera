@php
    $statusIcon = match($item->status) {
        'completed' => 'task_alt',
        'cancelled' => 'event_busy',
        'no_show' => 'person_off',
        default => 'event_available',
    };
@endphp
<span class="appointment-status status-{{ $item->status }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $statusIcon }}</span>{{ App\Models\DoctorAppointment::STATUSES[$item->status] }}</span>
@if($includeSource ?? true)@include('doctor.appointments.partials.source-badge', ['appointment' => $item])@endif
<span @class(['appointment-status','arrival-recorded'=>(bool)$item->arrived_at])><span class="material-symbols-outlined" aria-hidden="true">{{ $item->arrived_at ? 'how_to_reg' : 'person_off' }}</span>{{ $item->arrived_at?'حضر':'لم يصل' }}</span>
@if($item->arrived_at)<time class="appointment-status arrival-time" datetime="{{ $item->arrived_at->toIso8601String() }}" title="وقت الوصول: {{ $item->arrived_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}"><span class="material-symbols-outlined" aria-hidden="true">schedule</span><bdi class="font-num">{{ $item->arrived_at->setTimezone(config('thera.schedule_timezone'))->format('H:i') }}</bdi></time>@endif
@if(in_array($item->status,['confirmed','completed']))<span class="appointment-status payment-{{ $item->paymentStatus() }}"><span class="material-symbols-outlined" aria-hidden="true">payments</span>{{ ['paid'=>'مسدد','partial'=>'جزئي','unpaid'=>'غير مدفوع'][$item->paymentStatus()] }}</span>@elseif($item->paidMinor()>0)<span class="appointment-status status-no_show"><span class="material-symbols-outlined" aria-hidden="true">account_balance_wallet</span>رصيد محفوظ — مراجعة مالية</span>@endif
@if($item->queueState()==='waiting_payment')<span class="appointment-status status-no_show"><span class="material-symbols-outlined" aria-hidden="true">hourglass_top</span>وصل — بانتظار التحصيل</span>@elseif($item->queueState()==='ready')<span class="appointment-status status-completed"><span class="material-symbols-outlined" aria-hidden="true">groups</span>جاهز وينتظر</span>@elseif($item->queueState()==='called')<span class="appointment-status"><span class="material-symbols-outlined" aria-hidden="true">record_voice_over</span>تم الاستدعاء</span>@endif
@if($item->status==='confirmed' && $item->visit && !$item->visit->closed_at && $item->visit->status==='pending_results')<span class="appointment-status status-pending-results"><span class="material-symbols-outlined" aria-hidden="true">science</span>بانتظار الفحوصات والتحاليل</span>@elseif($item->queueState()==='in_visit')<span class="appointment-status"><span class="material-symbols-outlined" aria-hidden="true">stethoscope</span>داخل الزيارة</span>@endif
