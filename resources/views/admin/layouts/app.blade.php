<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'لوحة الإدارة') - THERA</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/thera-filters.css') }}">
    <link rel="stylesheet" href="{{ asset('css/thera-brand.css') }}">
    <link rel="stylesheet" href="{{ asset('css/thera-select2.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">

<link rel="stylesheet" href="{{ asset('css/thera-tables.css') }}?v={{ filemtime(public_path('css/thera-tables.css')) }}">
    @stack('styles')
</head>
<body class="admin-app">
    @include('admin.partials.sidebar')

    <div class="admin-sidebar-overlay" id="admin-sidebar-overlay" aria-hidden="true"></div>

    <div class="admin-shell">
        @include('admin.partials.topbar')

        <main class="content-wrap" id="admin-main-content">
            @yield('content')
        </main>
    </div>
    @stack('review-modals')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/thera-select2.js') }}"></script>
    @include('alerts')
    <script src="{{ asset('js/thera-filters.js') }}" defer></script>
    <script src="{{ asset('js/admin-shell.js') }}" defer></script>
    @if($errors->any() && old('review_modal'))
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById(@js(old('review_modal')));
            if (modal?.classList.contains('admin-review-modal')) bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    </script>
    @endif
    @stack('scripts')
</body>
</html>
