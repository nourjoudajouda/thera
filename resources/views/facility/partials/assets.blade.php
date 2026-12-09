@include('partials.favicon')
@include('alerts')
@include('facility.partials.client-translations')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=block" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/facility.css') }}?v={{ filemtime(public_path('css/facility.css')) }}">
<link rel="stylesheet" href="{{ asset('css/thera-select2.css') }}">
<link rel="stylesheet" href="{{ asset('css/facility-pagination.css') }}?v={{ filemtime(public_path('css/facility-pagination.css')) }}">
<link rel="stylesheet" href="{{ asset('css/facility-theme.css') }}?v={{ filemtime(public_path('css/facility-theme.css')) }}">
<script src="{{ asset('js/facility-theme.js') }}?v={{ filemtime(public_path('js/facility-theme.js')) }}" data-facility-user-id="{{ auth('facility')->id() }}"></script>
<script src="{{ asset('js/facility-quick-actions.js') }}?v={{ filemtime(public_path('js/facility-quick-actions.js')) }}" defer></script>
<script src="{{ asset('js/facility-search.js') }}?v={{ filemtime(public_path('js/facility-search.js')) }}" defer></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js" defer></script>
<script src="{{ asset('js/thera-select2.js') }}" defer></script>
<script src="{{ asset('js/facility.js') }}" defer></script>
<script src="{{ asset('js/facility-ajax.js') }}" defer></script>
<script src="{{ asset('js/facility-onboarding-services.js') }}" defer></script>
<script src="{{ asset('js/facility-verification.js') }}" defer></script>

<link rel="stylesheet" href="{{ asset('css/thera-tables.css') }}?v={{ filemtime(public_path('css/thera-tables.css')) }}">
