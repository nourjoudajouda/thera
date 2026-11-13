<header class="admin-topbar">
    <div class="admin-topbar-primary">
        <button class="topbar-control admin-mobile-menu" id="admin-mobile-menu" type="button" aria-controls="admin-sidebar" aria-expanded="false" aria-label="فتح القائمة الجانبية">
            <span class="material-symbols-outlined">menu</span>
        </button>

        <div class="dropdown">
            <button class="quick-add-button" type="button" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                <span class="material-symbols-outlined">add</span>
                <span class="quick-add-label">إضافة</span>
                <span class="material-symbols-outlined quick-add-arrow">expand_more</span>
            </button>
            <ul class="dropdown-menu quick-add-menu">
                <li><h6 class="dropdown-header">إضافة جديدة</h6></li>
                <li>
                    <a class="dropdown-item" href="{{ route('doctor.register') }}" target="_blank" rel="noopener">
                        <span class="material-symbols-outlined">person_add</span>
                        <span>تسجيل طبيب جديد</span>
                    </a>
                </li>
            </ul>
        </div>

        <form data-thera-filter class="header-search" action="{{ route('admin.doctors.index') }}" method="GET" role="search">
            <span class="material-symbols-outlined">search</span>
            <input type="search" name="search" value="{{ request('search') }}" placeholder="ابحث عن طبيب بالاسم أو البريد..." aria-label="البحث عن طبيب">
        </form>
    </div>

    <div class="admin-topbar-tools">
        <a href="{{ route('admin.approvals.index') }}" class="topbar-control" aria-label="الإشعارات: {{ $adminPendingApprovalCount }} طلب معلق" title="الإشعارات" data-admin-pending-count="{{ $adminPendingApprovalCount }}">
            <span class="material-symbols-outlined">notifications</span>
            @if ($adminPendingApprovalCount > 0)
                <span class="notification-count">{{ $adminPendingApprovalCount > 99 ? '99+' : $adminPendingApprovalCount }}</span>
            @endif
        </a>
        <button class="topbar-control admin-language" type="button" aria-label="اللغة الحالية: العربية" title="اللغة الحالية">
            <span class="material-symbols-outlined">language</span>
            <span>عربي (AR)</span>
        </button>
        <button class="topbar-control" id="admin-theme-toggle" type="button" aria-label="تغيير المظهر" title="تغيير المظهر">
            <span class="material-symbols-outlined" id="admin-theme-icon">light_mode</span>
        </button>
    </div>
</header>
