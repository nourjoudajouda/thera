<header class="facility-topbar">
    <div class="facility-topbar-primary">
        <button id="facility-sidebar-toggle" class="facility-icon-button facility-mobile-only" type="button" aria-label="فتح القائمة" aria-controls="facility-sidebar" aria-expanded="false">
            <span class="material-symbols-outlined">menu</span>
        </button>
        <button class="facility-add-button" type="button" disabled title="ستتوفر الإضافة بعد تفعيل وحدات التشغيل">
            <span class="material-symbols-outlined">add</span>
            <span>إضافة</span>
            <span class="material-symbols-outlined facility-add-chevron">expand_more</span>
        </button>
        <div class="facility-search">
            <span class="material-symbols-outlined">search</span>
            <input type="search" aria-label="البحث في المركز" placeholder="ابحث عن مريض أو موعد..." disabled>
        </div>
    </div>
    <div class="facility-topbar-actions">
        <button class="facility-icon-button" type="button" aria-label="الوضع الليلي" disabled><span class="material-symbols-outlined">light_mode</span></button>
        <button class="facility-language-button" type="button" disabled><span class="material-symbols-outlined">translate</span><span>عربي (AR)</span></button>
        <div class="facility-notifications-root" data-facility-notifications-root>
            <button id="facility-notifications-toggle" class="facility-icon-button" type="button" aria-label="الإشعارات" aria-expanded="false" aria-controls="facility-notifications-menu" data-notifications-url="{{ route('facility.shell.notifications') }}" data-read-url="{{ route('facility.shell.notifications.read') }}" data-csrf-token="{{ csrf_token() }}">
                <span class="material-symbols-outlined">notifications</span>
                <span id="facility-notifications-dot" class="facility-notifications-dot" hidden></span>
            </button>
            <section id="facility-notifications-menu" class="facility-notifications-menu" aria-label="إشعارات المركز" hidden>
                <header><div><strong>الإشعارات</strong><small>آخر تحديثات دعوات الأطباء</small></div><span class="material-symbols-outlined" aria-hidden="true">notifications_active</span></header>
                <div id="facility-notifications-list" class="facility-notifications-list" aria-live="polite"><p>جارٍ تحميل الإشعارات…</p></div>
                <footer><a href="{{ route('facility.doctors.index') }}">عرض الأطباء والدعوات</a></footer>
            </section>
        </div>
    </div>
</header>
