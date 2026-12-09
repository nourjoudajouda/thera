<section id="section-stamps" class="settings-section" @if($tab !== 'stamps') hidden @endif>
    <h2>الأختام والطباعة</h2>
    <p class="text-secondary small">احفظ أختامك هنا، ثم اختر بدون ختم أو أحد الأختام المحفوظة عند معاينة أي مستند للطباعة.</p>
    <div class="settings-row-group p-3 mb-4">
        <h3 class="h6 fw-bold">إضافة ختم</h3>
    <div class="table-responsive" tabindex="0"><table class="thera-data-table"><thead><tr><th scope="col">اسم الختم</th><th scope="col">المعاينة</th></tr></thead><tbody>
@forelse($stamps as $stamp)<tr><th scope="row">{{ $stamp->name }}</th><td><img src="{{ route('doctor.account.stamp.show', ['stamp' => $stamp->id]) }}" alt="{{ $stamp->name }}" style="width:180px;height:100px;object-fit:contain"></td></tr>@empty<tr><td colspan="2" class="thera-empty-cell">لا توجد أختام مضافة بعد. يمكنك الطباعة بدون ختم.</td></tr>@endforelse
</tbody></table></div>
    @if($doctor->stamp_path && !$stamps->contains('path', $doctor->stamp_path))
        <div class="settings-row-group p-3 mt-3"><strong>الختم السابق</strong><img class="d-block bg-white rounded-3 mt-2" src="{{ route('doctor.account.stamp.show') }}" alt="الختم السابق للطبيب" style="max-width:100%;width:180px;height:110px;object-fit:contain"><p class="small text-secondary mb-0">يبقى محفوظًا في الإصدارات السابقة. أعد إضافته باسم ليظهر في قائمة أختام الطباعة.</p></div>
    @endif
</section>
