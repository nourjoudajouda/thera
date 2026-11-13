<div class="fq-actions">
    <button type="button" class="fq-action" data-facility-modal-open="facility-reception-details-modal" data-reception-details-button @foreach($details as $key => $value) data-{{ $key }}="{{ $value }}" @endforeach><span class="material-symbols-outlined">visibility</span><span>التفاصيل</span></button>
    @if($canCheckIn)
        <form method="POST" action="{{ route('facility.appointments.status', $appointment) }}" data-facility-ajax data-reception-operation-form>@csrf @method('PATCH')<input type="hidden" name="action" value="arrived"><input type="hidden" name="revision" value="{{ $appointment->revision }}"><input type="hidden" name="return_to" value="reception"><button type="button" class="fq-action fq-primary" data-reception-confirm data-title="تأكيد وصول المريض؟" data-text="سيُسجل وقت الوصول ويضاف المريض إلى حالة الانتظار، دون تسجيل تحصيل أو بدء زيارة."><span class="material-symbols-outlined">how_to_reg</span><span>تأكيد الوصول</span></button></form>
    @elseif($canCall)
        <form method="POST" action="{{ route('facility.reception.queue.store', $appointment) }}" data-facility-ajax data-reception-operation-form>@csrf<input type="hidden" name="revision" value="{{ $appointment->revision }}"><button type="button" class="fq-action fq-primary" data-reception-confirm data-title="استدعاء المريض؟" data-text="سيُسجل الاستدعاء ويصل تحديث للطبيب، ولن تبدأ زيارة طبية تلقائيًا."><span class="material-symbols-outlined">record_voice_over</span><span>استدعاء</span></button></form>
    @endif
</div>
