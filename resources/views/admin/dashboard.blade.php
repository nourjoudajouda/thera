@extends('admin.layouts.app')

@section('title', 'الرئيسية')

@section('content')
    @php
        $chartMaximum = max(1, $registrationActivity->max('count'));
        $recentRegistrationCount = $registrationActivity->sum('count');
        $professionalPendingCount = $pendingCounts['specialties'] + $pendingCounts['credentials'] + $pendingCounts['achievements'];
        $facilityPendingCount = $pendingCounts['facility_verifications'] + $pendingCounts['facility_memberships'] + $pendingCounts['facility_proposals'];
    @endphp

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

    <section class="admin-kpis" aria-label="المؤشرات الأساسية">
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">الأطباء المسجلون</span>
                <span class="admin-kpi-icon" style="--icon-color:#0b78d6;--icon-bg:#dbeeff"><span class="material-symbols-outlined">stethoscope</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $doctorCount }}</strong><span class="admin-kpi-subtitle">حساب طبيب</span></div>
        </article>
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">الأطباء الموثقون</span>
                <span class="admin-kpi-icon" style="--icon-color:#256af4;--icon-bg:#e1eafe"><span class="material-symbols-outlined">verified</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $verifiedDoctorCount }}</strong><span class="admin-kpi-subtitle">طبيب موثق</span></div>
        </article>
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">الملفات المكتملة</span>
                <span class="admin-kpi-icon" style="--icon-color:#7543c3;--icon-bg:#efe5fd"><span class="material-symbols-outlined">clinical_notes</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $completedProfileCount }}</strong><span class="admin-kpi-subtitle">ملف مكتمل</span></div>
        </article>
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">العيادات والمراكز</span>
                <span class="admin-kpi-icon" style="--icon-color:#127d68;--icon-bg:#d9f0e8"><span class="material-symbols-outlined">local_hospital</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $facilityCount }}</strong><span class="admin-kpi-subtitle">منشأة</span></div>
        </article>
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">بانتظار الاعتماد</span>
                <span class="admin-kpi-icon" style="--icon-color:#d28a00;--icon-bg:#fff2cb"><span class="material-symbols-outlined">pending_actions</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $pendingTotal }}</strong><span class="admin-kpi-subtitle">طلب معلّق</span></div>
        </article>
        <article class="admin-panel admin-kpi">
            <div class="admin-kpi-top">
                <span class="admin-kpi-title">تعريفات الأدوية</span>
                <span class="admin-kpi-icon" style="--icon-color:#0c99b1;--icon-bg:#d6f5fb"><span class="material-symbols-outlined">pill</span></span>
            </div>
            <div class="admin-kpi-bottom"><strong class="admin-kpi-number">{{ $medicationPendingCount }}</strong><span class="admin-kpi-subtitle">تحتاج مراجعة</span></div>
        </article>
    </section>

    <div class="admin-dashboard-grid">
        <section class="admin-panel" aria-labelledby="registration-activity-title">
            <div class="admin-panel-header">
                <div>
                    <h2 id="registration-activity-title">حركة تسجيل الأطباء</h2>
                    <p>مؤشرات التسجيل واستكمال الملفات خلال آخر سبعة أيام.</p>
                </div>
                <span class="status-badge bg-primary-subtle text-primary">7 أيام</span>
            </div>
            <div class="admin-panel-body">
                <div class="admin-chart-summary">
                    <div class="admin-chart-stat"><span>تسجيلات جديدة</span><strong>{{ $recentRegistrationCount }}</strong><small>خلال الفترة</small></div>
                    <div class="admin-chart-stat"><span>ملفات مكتملة</span><strong>{{ $completedProfileCount }}</strong><small>إجمالي</small></div>
                    <div class="admin-chart-stat"><span>أطباء موثقون</span><strong>{{ $verifiedDoctorCount }}</strong><small>إجمالي</small></div>
                </div>
                <div class="admin-bars" role="img" aria-label="مخطط تسجيل الأطباء خلال آخر سبعة أيام">
                    @foreach ($registrationActivity as $day)
                        <div class="admin-bar-column" title="{{ $day['count'] }} تسجيل">
                            <div class="admin-bar-track"><span class="admin-bar" style="height:{{ max(3, ($day['count'] / $chartMaximum) * 100) }}%"></span></div>
                            <span class="admin-bar-label">{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="admin-panel" aria-labelledby="review-queue-title">
            <div class="admin-panel-header">
                <div>
                    <h2 id="review-queue-title">طلبات تحتاج مراجعة</h2>
                    <p>نظرة سريعة على ملفات التحقق والاعتماد.</p>
                </div>
                <a class="admin-soft-link" href="{{ route('admin.approvals.index') }}">عرض الكل <span class="material-symbols-outlined">chevron_left</span></a>
            </div>
            <div class="admin-panel-body">
                <div class="admin-queue-list">
                    <a class="admin-queue-item" href="{{ route('admin.approvals.index') }}">
                        <span class="admin-queue-icon" style="--icon-color:#006cf8;--icon-bg:#e4efff"><span class="material-symbols-outlined">stethoscope</span></span>
                        <span class="admin-queue-body"><strong>التحقق من الأطباء</strong><small>طلبات التسجيل والمراجعة</small></span>
                        <span class="admin-queue-count">{{ $pendingCounts['doctor_verifications'] }}</span>
                    </a>
                    <a class="admin-queue-item" href="{{ route('admin.approvals.index') }}">
                        <span class="admin-queue-icon" style="--icon-color:#9e7500;--icon-bg:#fff2ce"><span class="material-symbols-outlined">workspace_premium</span></span>
                        <span class="admin-queue-body"><strong>المؤهلات والملف المهني</strong><small>وثائق وتخصصات وإنجازات</small></span>
                        <span class="admin-queue-count">{{ $professionalPendingCount }}</span>
                    </a>
                    <a class="admin-queue-item" href="{{ route('admin.approvals.index') }}">
                        <span class="admin-queue-icon" style="--icon-color:#138970;--icon-bg:#dff1e9"><span class="material-symbols-outlined">domain_verification</span></span>
                        <span class="admin-queue-body"><strong>طلبات المنشآت</strong><small>التحقق والانضمام والاقتراحات</small></span>
                        <span class="admin-queue-count">{{ $facilityPendingCount }}</span>
                    </a>
                    <a class="admin-queue-item" href="{{ route('admin.approvals.index') }}">
                        <span class="admin-queue-icon" style="--icon-color:#0c99b1;--icon-bg:#d6f5fb"><span class="material-symbols-outlined">pill</span></span>
                        <span class="admin-queue-body"><strong>تعريفات الأدوية</strong><small>مقترحات الكتالوج الطبي</small></span>
                        <span class="admin-queue-count">{{ $medicationPendingCount }}</span>
                    </a>
                </div>
            </div>
        </section>
    </div>

    <div class="admin-dashboard-grid">
        <section class="admin-panel overflow-hidden" aria-labelledby="recent-doctors-title">
            <div class="admin-panel-header">
                <div>
                    <h2 id="recent-doctors-title">أحدث الأطباء المسجلين</h2>
                    <p>آخر الحسابات التي تم إنشاؤها على المنصة.</p>
                </div>
                <a class="admin-soft-link" href="{{ route('admin.doctors.index') }}">عرض الكل <span class="material-symbols-outlined">chevron_left</span></a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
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
                </table>
            </div>
        </section>

        <section class="admin-panel" aria-labelledby="quick-links-title">
            <div class="admin-panel-header">
                <div>
                    <h2 id="quick-links-title">الوصول السريع</h2>
                    <p>انتقل مباشرة إلى الأقسام المبرمجة.</p>
                </div>
            </div>
            <div class="admin-quick-links">
                <a class="admin-quick-link" href="{{ route('admin.doctors.index') }}">
                    <span class="admin-quick-link-icon"><span class="material-symbols-outlined">stethoscope</span></span>
                    <strong>الأطباء المسجلون</strong><small>إدارة الحسابات</small><span class="material-symbols-outlined">chevron_left</span>
                </a>
                <a class="admin-quick-link" href="{{ route('admin.approvals.index') }}">
                    <span class="admin-quick-link-icon"><span class="material-symbols-outlined">approval</span></span>
                    <strong>طلبات الاعتماد</strong><small>{{ $pendingTotal }} طلب</small><span class="material-symbols-outlined">chevron_left</span>
                </a>
                <span class="admin-quick-link">
                    <span class="admin-quick-link-icon"><span class="material-symbols-outlined">local_hospital</span></span>
                    <strong>شبكة الرعاية الصحية</strong><small>قيد التطوير</small>
                </span>
            </div>
        </section>
    </div>
@endsection
