@extends('admin.layouts.app')
@section('title', 'الرئيسية')
@section('content')
    <div class="admin-page-intro">
        <div>
            <div class="admin-page-kicker">نظرة عامة</div>
            <h1>مرحبًا، {{ auth('admin')->user()->name }}</h1>
            <p>تابع شبكة الرعاية الصحية وملفات الأطباء وطلبات التحقق من مكان واحد.</p>
        </div>
        <span class="admin-summary-pill">
            <span class="material-symbols-outlined">info</span>
            بيانات حقيقية ومحدّثة
        </span>
    </div>


<section class="admin-panel overflow-hidden mb-4">
    <div class="admin-panel-header"><h2>المؤشرات الأساسية</h2></div>
    <div class="table-responsive" tabindex="0"><table class="table mb-0"><thead><tr><th scope="col">المؤشر</th><th scope="col">العدد</th></tr></thead><tbody>
    @foreach(['الأطباء المسجلون'=>$doctorCount,'الأطباء الموثقون'=>$verifiedDoctorCount,'الملفات المكتملة'=>$completedProfileCount,'العيادات والمراكز'=>$facilityCount,'بانتظار الاعتماد'=>$pendingTotal,'تعريفات الأدوية التي تحتاج مراجعة'=>$medicationPendingCount] as $label=>$value)
        <tr><th scope="row">{{ $label }}</th><td class="fw-bold">{{ $value }}</td></tr>
    @endforeach
    </tbody></table></div>
</section>
<section class="admin-panel overflow-hidden mb-4">
    <div class="admin-panel-header"><div><h2>حركة تسجيل الأطباء</h2><p>تسجيلات آخر سبعة أيام: {{ $registrationActivity->sum('count') }}</p></div></div>
    <div class="table-responsive" tabindex="0"><table class="table mb-0"><thead><tr><th scope="col">اليوم</th><th scope="col">التسجيلات الجديدة</th></tr></thead><tbody>
    @foreach($registrationActivity as $day)<tr><th scope="row">{{ $day['label'] }}</th><td>{{ $day['count'] }}</td></tr>@endforeach
    </tbody></table></div>
</section>
<section class="admin-panel overflow-hidden mb-4">
    <div class="admin-panel-header"><h2>طلبات تحتاج مراجعة</h2><a class="admin-soft-link" href="{{ route('admin.approvals.index') }}">عرض الكل</a></div>
    <div class="table-responsive" tabindex="0"><table class="table mb-0"><thead><tr><th scope="col">نوع الطلب</th><th scope="col">العدد</th><th scope="col">الإجراء</th></tr></thead><tbody>
    @foreach(['التحقق من الأطباء'=>$pendingCounts['doctor_verifications'],'المؤهلات والملف المهني'=>$pendingCounts['specialties']+$pendingCounts['credentials']+$pendingCounts['achievements'],'طلبات المنشآت'=>$pendingCounts['facility_verifications']+$pendingCounts['facility_memberships']+$pendingCounts['facility_proposals'],'تعريفات الأدوية'=>$medicationPendingCount] as $label=>$value)
        <tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td><td><a class="btn btn-sm btn-light border" href="{{ route('admin.approvals.index') }}">مراجعة الطلبات</a></td></tr>
    @endforeach
    </tbody></table></div>
</section>
<section class="admin-panel overflow-hidden mb-4">
    <div class="admin-panel-header"><div><h2>أحدث الأطباء المسجلين</h2><p>آخر الحسابات التي تم إنشاؤها على المنصة.</p></div><a class="admin-soft-link" href="{{ route('admin.doctors.index') }}">عرض الكل</a></div>
    <div class="table-responsive" tabindex="0"><table class="table mb-0">
                    <thead><tr><th>الطبيب</th><th>حالة الملف</th><th>تاريخ التسجيل</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($recentDoctors as $doctor)
                            <tr>
                                <td><div class="fw-bold">{{ $doctor->name }}</div><div class="text-secondary small">{{ $doctor->email }}</div></td>
                                <td>
                                    @if ($doctor->verification_status === 'verified')
                                        <span class="status-badge bg-success-subtle text-success">موثق</span>
                                    @elseif ($doctor->profile_completed_at)
                                        <span class="status-badge bg-warning-subtle text-warning-emphasis">مكتمل وينتظر التحقق</span>
                                    @else
                                        <span class="status-badge bg-secondary-subtle text-secondary">غير مكتمل</span>
                                    @endif
                                </td>
                                <td class="text-secondary small">{{ $doctor->created_at->format('Y/m/d') }}</td>
                                <td><a class="btn btn-sm btn-light border rounded-3" href="{{ route('admin.doctors.show', $doctor) }}" aria-label="عرض الطبيب"><span class="material-symbols-outlined">visibility</span></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-state">لا يوجد أطباء مسجلون حتى الآن.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
</section>
@endsection
