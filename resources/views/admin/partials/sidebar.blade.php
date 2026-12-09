@php
    $adminNavigationGroups = [
        'إدارة THERA' => [
            ['label' => 'الرئيسية', 'icon' => 'grid_view', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard'],
            ['label' => 'الأطباء', 'icon' => 'stethoscope', 'route' => 'admin.doctors.index', 'active' => 'admin.doctors.*'],
            ['label' => 'طلبات الاعتماد', 'icon' => 'approval', 'route' => 'admin.approvals.index', 'active' => 'admin.approvals.*'],
            ['label' => 'تفويضات الأسرة', 'icon' => 'family_restroom', 'route' => 'admin.patient-delegations.index', 'active' => 'admin.patient-delegations.*'],
            ['label' => 'تقييمات المرضى', 'icon' => 'rate_review', 'route' => 'admin.patient-reviews.index', 'active' => 'admin.patient-reviews.*'],
        ],
        'شبكة الرعاية الصحية' => [
            ['label' => 'شبكة الرعاية الصحية', 'icon' => 'local_hospital'],
            ['label' => 'مقدمو الخدمات', 'icon' => 'group'],
            ['label' => 'المرضى', 'icon' => 'person'],
            ['label' => 'المواعيد', 'icon' => 'calendar_month'],
            ['label' => 'الإحالات', 'icon' => 'arrow_forward'],
        ],
        'المالية' => [
            ['label' => 'نظرة مالية عامة', 'icon' => 'account_balance_wallet'],
            ['label' => 'حوالات المرضى', 'icon' => 'account_balance', 'route' => 'admin.patient-bank-transfers.index', 'active' => 'admin.patient-bank-transfers.*'],
            ['label' => 'المعاملات', 'icon' => 'receipt_long'],
            ['label' => 'الاستردادات', 'icon' => 'sync', 'route' => 'admin.patient-refunds.index', 'active' => 'admin.patient-refunds.*'],
            ['label' => 'التسويات', 'icon' => 'check_circle'],
            ['label' => 'رسوم المنصة', 'icon' => 'percent'],
            ['label' => 'المبالغ المستحقة', 'icon' => 'schedule'],
        ],
        'التشغيل والمحتوى' => [
            ['label' => 'الاشتراكات', 'icon' => 'credit_card'],
            ['label' => 'التقييمات', 'icon' => 'star'],
            ['label' => 'التوصيات', 'icon' => 'auto_awesome'],
            ['label' => 'المحتوى', 'icon' => 'description'],
            ['label' => 'الإشعارات', 'icon' => 'notifications'],
        ],
        'الأمان والإدارة' => [
            ['label' => 'التدقيق والأمان', 'icon' => 'verified_user'],
            ['label' => 'المستخدمون والصلاحيات', 'icon' => 'lock'],
        ],
    ];
@endphp

<aside class="admin-sidebar" id="admin-sidebar" aria-label="التنقل الرئيسي">
    <div class="admin-brand" aria-label="THERA — لوحة الإدارة">
        <a class="admin-brand-link" href="{{ route('admin.dashboard') }}" aria-label="الانتقال إلى الرئيسية">
            <img class="admin-brand-symbol" src="{{ asset('images/admin/thera-symbol.png') }}" alt="">
            <span class="admin-brand-words">
                <img src="{{ asset('images/admin/thera-wordmark.png') }}" alt="THERA">
                <span>لوحة الإدارة</span>
            </span>
        </a>
        <button class="admin-sidebar-pin" id="admin-sidebar-pin" type="button" aria-label="طي القائمة الجانبية" aria-pressed="false" title="طي القائمة الجانبية">
            <span class="material-symbols-outlined">push_pin</span>
        </button>
        <button class="admin-sidebar-close" id="admin-sidebar-close" type="button" aria-label="إغلاق القائمة الجانبية">
            <span class="material-symbols-outlined">close</span>
        </button>
    </div>

    <nav class="admin-sidebar-navigation">
        @foreach ($adminNavigationGroups as $groupLabel => $items)
            <div class="admin-nav-group-label">{{ $groupLabel }}</div>
            @foreach ($items as $item)
                @if (isset($item['route']))
                    <a
                        class="admin-nav-link {{ request()->routeIs($item['active']) ? 'active' : '' }}"
                        href="{{ route($item['route']) }}"
                        @if (request()->routeIs($item['active'])) aria-current="page" @endif
                        title="{{ $item['label'] }}"
                    >
                        <span class="material-symbols-outlined admin-nav-icon">{{ $item['icon'] }}</span>
                        <span class="admin-nav-label">{{ $item['label'] }}</span>
                    </a>
                @else
                    <span class="admin-nav-link is-disabled" aria-disabled="true" title="{{ $item['label'] }} — قيد التطوير">
                        <span class="material-symbols-outlined admin-nav-icon">{{ $item['icon'] }}</span>
                        <span class="admin-nav-label">{{ $item['label'] }}</span>
                    </span>
                @endif
            @endforeach
        @endforeach
    </nav>

    <div class="admin-sidebar-account">
        <div class="admin-profile">
            <div class="admin-avatar" aria-hidden="true">{{ mb_substr(auth('admin')->user()->name, 0, 1) }}</div>
            <div class="admin-profile-meta">
                <strong>{{ auth('admin')->user()->name }}</strong>
                <span>مدير النظام</span>
            </div>
        </div>
        <form action="{{ route('admin.logout') }}" method="POST">
            @csrf
            <button class="admin-signout" type="submit">
                <span class="material-symbols-outlined">logout</span>
                <span class="admin-nav-label">تسجيل الخروج</span>
            </button>
        </form>
    </div>
</aside>
