<aside id="facility-sidebar" class="facility-sidebar" aria-labelledby="facility-sidebar-title">
    <header class="facility-sidebar-header">
        @include('facility.partials.brand')
        <button id="facility-sidebar-pin" class="facility-sidebar-pin facility-desktop-only" type="button" aria-label="تثبيت أو طي القائمة" aria-pressed="true" title="تثبيت / طي القائمة">
            <span class="material-symbols-outlined">push_pin</span>
        </button>
        <button id="facility-sidebar-close" class="facility-icon-button facility-mobile-only" type="button" aria-label="إغلاق القائمة">
            <span class="material-symbols-outlined">close</span>
        </button>
    </header>

    <nav class="facility-navigation">
        <div class="facility-nav-group">
            <p>العمل اليومي</p>
            <a class="facility-nav-link {{ request()->routeIs('facility.dashboard') ? 'is-active' : '' }}" href="{{ route('facility.dashboard') }}">
                <span class="material-symbols-outlined">dashboard</span>
                <span>الرئيسية</span>
            </a>
            <a class="facility-nav-link {{ request()->routeIs('facility.appointments.*') ? 'is-active' : '' }}" href="{{ route('facility.appointments.index') }}"><span class="material-symbols-outlined">calendar_month</span><span>المواعيد</span></a>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">personal_injury</span><span>المرضى</span></span>
            <a class="facility-nav-link {{ request()->routeIs('facility.reception.*') ? 'is-active' : '' }}" href="{{ route('facility.reception.index') }}"><span class="material-symbols-outlined">how_to_reg</span><span>الاستقبال والانتظار</span></a>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">description</span><span>المستندات والطباعة</span></span>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">notifications</span><span>الإشعارات</span></span>
        </div>

        <div class="facility-nav-group">
            <p>إدارة المركز</p>
            <a class="facility-nav-link {{ request()->routeIs('facility.doctors.*', 'facility.doctor-invitations.*') ? 'is-active' : '' }}" href="{{ route('facility.doctors.index') }}"><span class="material-symbols-outlined">stethoscope</span><span>الأطباء</span></a>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">medical_services</span><span>الخدمات والأسعار</span></span>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">event_available</span><span>الجداول وسعة الحجز</span></span>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">payments</span><span>التحصيل والمستحقات</span></span>
            <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">account_balance_wallet</span><span>تسويات الأطباء</span></span>
        </div>

        <div class="facility-nav-group">
            <p>الإدارة والنظام</p>
            @if ($facilityUser->canManageFacilityUsers())
                <a class="facility-nav-link {{ request()->routeIs('facility.staff.*') ? 'is-active' : '' }}" href="{{ route('facility.staff.index') }}"><span class="material-symbols-outlined">badge</span><span>الطاقم والصلاحيات</span></a>
            @else
                <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">badge</span><span>الطاقم والصلاحيات</span></span>
            @endif
            <a class="facility-nav-link {{ request()->routeIs('facility.onboarding.*') ? 'is-active' : '' }}" href="{{ route('facility.onboarding.profile.edit') }}"><span class="material-symbols-outlined">settings</span><span>إعدادات المنشأة</span></a>
        </div>
    </nav>

    <footer class="facility-sidebar-account">
        <div class="facility-account-card">
            <div class="facility-account-avatar">
                <div class="facility-avatar">{{ mb_substr($facility->name, 0, 1) }}</div>
                <span class="facility-account-presence" aria-hidden="true"></span>
            </div>

            <div class="facility-account-info">
                <strong>{{ $facility->name }}</strong>
                <span>{{ App\Models\FacilityUser::ROLES[$facilityUser->role] ?? 'مستخدم المركز' }}</span>
                <small>متصل الآن</small>
            </div>

            <button
                id="facility-account-menu-button"
                class="facility-account-menu-button"
                type="button"
                aria-label="فتح قائمة حساب المركز"
                aria-controls="facility-account-menu"
                aria-expanded="false"
            >
                <span class="material-symbols-outlined">more_horiz</span>
            </button>
        </div>

        <div id="facility-account-menu" class="facility-account-menu" role="menu" aria-label="قائمة حساب المركز" hidden>
            <div class="facility-account-menu-heading">
                <strong>حساب المركز</strong>
                <span>{{ $facilityUser->email }}</span>
            </div>

            <a href="{{ route('facility.onboarding.profile.edit') }}" role="menuitem">
                <span class="material-symbols-outlined">settings</span>
                <span>إعدادات المنشأة</span>
            </a>

            <form id="facility-sidebar-logout-form" method="POST" action="{{ route('facility.logout') }}">
                @csrf
                <button class="facility-account-logout" type="submit" role="menuitem">
                    <span class="material-symbols-outlined">logout</span>
                    <span>تسجيل الخروج</span>
                </button>
            </form>
        </div>
    </footer>
</aside>
<button id="facility-sidebar-backdrop" class="facility-sidebar-backdrop" type="button" aria-label="إغلاق القائمة"></button>
