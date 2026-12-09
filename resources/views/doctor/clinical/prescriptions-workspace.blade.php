<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>الوصفات الطبية - THERA</title>@include('doctor.partials.workspace-assets')<link rel="stylesheet" href="{{ asset('css/doctor-visits.css') }}"><link rel="stylesheet" href="{{ asset('css/doctor-documents-template.css') }}"></head><body>
@include('doctor.partials.workspace-sidebar')@include('doctor.partials.workspace-topbar')
<main id="main-content-layout" class="document-directory">
<header class="visit-page-heading"><div><nav class="small text-secondary mb-2">العمل الطبي / الوصفات الطبية</nav><h1>الوصفات الطبية <small class="document-subtitle">نظام إدارة الوصفات السريرية الآمنة</small></h1><p>إدارة ومتابعة الوصفات الطبية المرتبطة بزيارات المرضى والتحقق السريري</p></div><a class="btn btn-primary" href="{{ route('doctor.clinical.visits') }}" title="اختر زيارة المريض لإنشاء وصفته"><span class="material-symbols-outlined" aria-hidden="true">add</span>وصفة جديدة</a></header>
@include('doctor.clinical.document-status-tabs',['indexUrl'=>route('doctor.clinical.prescriptions'),'isPrescription'=>true])
<div class="document-directory-notice"><span class="material-symbols-outlined" aria-hidden="true">link</span><span><strong>السجل الأصلي للوصفة:</strong> الوصفة من الزيارة ومن هذه الصفحة هي نفس السجل الطبي. الاعتماد لا يعني الإرسال للصيدلية أو الصرف.</span></div>
<form class="document-toolbar" method="GET" action="{{ route('doctor.clinical.prescriptions') }}" data-thera-filter aria-label="تصفية الوصفات">
<div class="document-search"><label class="visually-hidden" for="rx-search">اسم المريض أو رقم التواصل</label><span class="material-symbols-outlined" aria-hidden="true">search</span><input class="form-control" type="search" id="rx-search" name="search" value="{{ request('search') }}" placeholder="ابحث باسم المريض أو رقم التواصل…"></div>
<div><label class="visually-hidden" for="rx-status">حالة الوصفة</label><select class="form-select" name="status" id="rx-status" data-appointment-select><option value="">حالة الوصفة (الكل)</option><option value="draft" @selected(request('status')==='draft') data-i18n="مسودة">مسودة</option><option value="approved" @selected(request('status')==='approved')>موثقة</option></select></div>
<div><label class="visually-hidden" for="rx-destination">جهة الصرف</label><select class="form-select" id="rx-destination" disabled title="ربط الصيدليات غير مفعّل حاليًا"><option>جهة الصرف (غير مرتبطة)</option></select></div>
<div><label class="visually-hidden" for="rx-sort">ترتيب الوصفات</label><select class="form-select" name="sort" id="rx-sort" data-appointment-select>@foreach(['newest'=>'الأحدث أولًا','oldest'=>'الأقدم أولًا','recent'=>'آخر 30 يومًا'] as $value=>$label)<option value="{{ $value }}" @selected(request('sort','newest')===$value)>{{ $label }}</option>@endforeach</select></div>
<a class="thera-filter-reset" data-filter-reset href="{{ route('doctor.clinical.prescriptions') }}" aria-label="إعادة ضبط فلاتر الوصفات" title="إعادة ضبط الفلاتر"><span class="material-symbols-outlined" aria-hidden="true">refresh</span></a>
</form>
<section class="document-table-card" aria-label="الوصفات المحفوظة">
<div class="document-table-desktop table-responsive"><table class="document-table"><thead><tr>@foreach(['المريض','الوصفة','تاريخ الوصفة','الزيارة','حالة الوصفة','جهة الصرف','حالة الصرف','إجراءات'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach($prescriptions as $prescription)@include('doctor.clinical.prescription-directory-record')@endforeach
</tbody></table></div>

@if($prescriptions->isEmpty())<div class="document-empty"><span class="material-symbols-outlined" aria-hidden="true">prescriptions</span><h2>لا توجد وصفات مطابقة</h2><p>اختر زيارة المريض لإنشاء وصفة، أو أعد ضبط الفلاتر.</p></div>@endif
</section><div class="mt-4">{{ $prescriptions->links() }}</div>
</main><script type="application/json" id="practice-page-state">{}</script>@include('doctor.appointments.partials.scripts')</body></html>
