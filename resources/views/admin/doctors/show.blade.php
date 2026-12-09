@extends('admin.layouts.app')
@section('title', $doctor->name)
@section('content')
<div class="d-flex align-items-center gap-3 mb-4"><a class="btn btn-light border rounded-3 d-inline-flex align-items-center justify-content-center p-0" style="width:42px;height:42px" href="{{ route('admin.doctors.index') }}"><span class="material-symbols-outlined">arrow_forward</span></a><div><p class="text-primary fw-bold small mb-1">تفاصيل الطبيب</p><h1 class="admin-page-title h3 fw-bold mb-0">{{ $doctor->name }}</h1></div></div>

<section class="admin-panel overflow-hidden mb-4"><div class="table-responsive" tabindex="0"><table class="table mb-0"><thead><tr><th scope="col">بيانات الطبيب</th><th scope="col">القيمة</th></tr></thead><tbody>
@foreach(['الاسم'=>$doctor->name,'المسمى المهني'=>$doctor->professional_title ?: 'لم يحدد المسمى المهني','البريد'=>$doctor->email,'الهاتف'=>$doctor->phone,'سنوات الخبرة'=>$doctor->years_experience ?? '—','الملف الأساسي'=>$doctor->profile_completed_at ? 'مكتمل':'غير مكتمل','حالة التحقق'=>$doctor->verification_status,'التخصصات'=>$doctor->specialtyAssignments->count(),'المؤهلات'=>$doctor->credentials->count(),'الإنجازات'=>$doctor->achievements->count(),'المنشآت'=>$doctor->facilityMemberships->count()] as $label=>$value)
<tr><th scope="row">{{ $label }}</th><td class="text-break">{{ $value }}</td></tr>@endforeach
<tr><th scope="row">النبذة المهنية</th><td>{{ $doctor->professional_bio ?: $doctor->bio ?: 'لم يضف الطبيب نبذة مهنية بعد.' }}</td></tr>
</tbody></table></div></section>
<section class="admin-panel overflow-hidden"><div class="admin-panel-header"><h2>عناصر الملف</h2><a class="btn btn-sm btn-thera" href="{{ route('admin.approvals.index') }}">فتح الاعتمادات</a></div><div class="table-responsive" tabindex="0"><table class="table mb-0"><thead><tr><th scope="col">التخصص</th><th scope="col">حالة التحقق</th></tr></thead><tbody>
@forelse($doctor->specialtyAssignments as $assignment)<tr><td>{{ $assignment->specialty->name_ar }}</td><td><span class="status-badge bg-light text-secondary">{{ $assignment->verification_status }}</span></td></tr>@empty<tr><td colspan="2" class="empty-state">لا توجد تخصصات مضافة.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
