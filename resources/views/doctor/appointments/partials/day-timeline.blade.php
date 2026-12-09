<div class="table-responsive mb-3" tabindex="0"><table class="thera-data-table"><thead><tr><th scope="col">المؤشر</th><th scope="col">القيمة</th><th scope="col">التوضيح</th></tr></thead><tbody>@foreach([['مواعيد اليوم',$summary['total'],'موعدًا مسجلًا','sky','calendar_today'],['بانتظار التحصيل',$summary['waiting'],'وصلوا وبقي عليهم مبلغ','amber','hourglass_top'],['جاهزون وينتظرون',$summary['ready'],($doctor->requiresCollectionBeforeVisit()?'حضور مسجل والمبلغ مسدد':'حضور مسجل؛ التحصيل غير مشروط'),'green','how_to_reg']] as [$label,$number,$hint,$tone,$icon])
        <tr><th scope="row">{{ $label }}</th><td class="font-num">{{ $number }}</td><td>{{ $hint }}</td></tr>
    @endforeach</tbody></table></div>
<section class="appointments-timeline" aria-label="قائمة مواعيد اليوم الزمنية">
    <header class="timeline-header"><div><strong>قائمة مواعيد اليوم الزمنية</strong> <small>( مرتبة حسب الوقت )</small></div><div class="timeline-legend"><span class="text-success">حضور مسجل</span><span class="text-secondary">لم يسجل حضور</span></div></header>
<div class="table-responsive" tabindex="0"><table class="thera-data-table"><thead><tr><th scope="col">التاريخ والوقت</th><th scope="col">المريض والخدمة / الحالة</th><th scope="col">الإجراءات</th></tr></thead><tbody>    @forelse($appointments as $item)
        @php($localStart=$item->starts_at->setTimezone(config('thera.schedule_timezone')))
        <tr @class(['has-arrived'=>$item->arrived_at && $item->status==='confirmed'])><td><time class="font-num text-nowrap">{{ $localStart->format('Y/m/d H:i') }}</time></td><td>
            <div class="timeline-patient-block">

                <div class="timeline-information">
                    <div class="timeline-patient-heading"><strong>{{ $item->patient_name }}</strong><span class="timeline-service" title="{{ $item->doctorFacility->facility->name }}">{{ $item->service_name }}</span></div>
                    <div class="timeline-context">@include('doctor.appointments.partials.source-badge', ['appointment' => $item])<span class="timeline-reference font-num" title="رقم الموعد">#{{ $item->id }}</span></div>
                    <div class="timeline-badges">@include('doctor.appointments.partials.appointment-badges', ['includeSource' => false])</div>
                </div>
            </div>
            </td><td class="thera-record-actions"><div class="timeline-actions">
                @include('doctor.clinical.visit-actions',['appointment'=>$item])
                @if($item->queueState()==='ready')<form method="POST" action="{{ route('doctor.appointments.queue.store',$item) }}" data-thera-confirm="استدعاء المريض؟" data-thera-confirm-text="سيُسجل الاستدعاء فقط، ولن تُفتح زيارة طبية تلقائيًا.">@csrf<input type="hidden" name="revision" value="{{ $item->revision }}"><button class="timeline-action timeline-icon-action action-primary" type="submit" title="استدعاء المريض" aria-label="استدعاء المريض"><span class="material-symbols-outlined">record_voice_over</span><span class="timeline-action-label">استدعاء المريض</span></button></form>@endif
                @if($item->remainingMinor()>0 && in_array($item->status,['confirmed','completed']))<a class="timeline-action timeline-icon-action" href="{{ route('doctor.appointments.index',array_merge(request()->except('collection'),['collection'=>$item->id])) }}" title="تسجيل تحصيل" aria-label="تسجيل تحصيل"><span class="material-symbols-outlined">payments</span><span class="timeline-action-label">تسجيل تحصيل</span></a>@endif
                @if($item->status==='confirmed' && !$item->arrived_at && $localStart->isToday())
                    <form method="POST" action="{{ route('doctor.appointments.status',$item) }}" data-thera-confirm="تسجيل حضور المريض يدويًا؟" data-thera-confirm-text="الحضور لا يسجل تحصيلًا أو يبدأ زيارة تلقائيًا.">@csrf @method('PATCH')<input type="hidden" name="revision" value="{{ $item->revision }}"><input type="hidden" name="action" value="arrived"><button class="timeline-action timeline-icon-action" type="submit" title="تسجيل الوصول" aria-label="تسجيل الوصول"><span class="material-symbols-outlined">how_to_reg</span><span class="timeline-action-label">تسجيل الوصول</span></button></form>
                @endif
                <a href="{{ route('doctor.appointments.show',['appointment'=>$item->id]) }}" title="تفاصيل الموعد" aria-label="تفاصيل الموعد" @class(['timeline-action','timeline-icon-action','action-primary'=>$item->arrived_at && $item->status==='confirmed'])><span class="material-symbols-outlined">event_note</span><span class="timeline-action-label">تفاصيل الموعد</span></a>
            </div>
        </td></tr>
    @empty<tr><td colspan="3" class="thera-empty-cell">لا توجد مواعيد ضمن التاريخ والفلاتر المختارة. <a href="{{ route('doctor.appointments.create') }}">إضافة موعد</a></td></tr>
    @endforelse</tbody></table></div>
</section>
