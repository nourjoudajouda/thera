<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $department->name }} - THERA</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-operational-departments.css') }}">
</head>
<body class="facility-workspace-body">
    <main class="fod-page" style="max-width: 960px; margin: 28px auto; padding: 0 18px">
        <header class="fod-heading">
            <div><h1>{{ $department->name }}</h1><p>{{ $department->facility->name }}</p></div>
            <form method="post" action="{{ route('department.logout') }}">@csrf<button type="submit" class="facility-secondary-button">تسجيل الخروج</button></form>
        </header>
        <nav aria-label="بوابة القسم" class="fod-heading">
            <a href="{{ route('department.workspace') }}" @if($tab === 'requests') aria-current="page" @endif>طلبات الفحص</a>
            <a href="{{ route('department.workspace', ['tab' => 'catalog']) }}" @if($tab === 'catalog') aria-current="page" @endif>كتالوج الفحوصات</a>
        </nav>
        @if(session('status')) <p class="facility-alert facility-alert-success" role="status">{{ session('status') }}</p> @endif
        @if($errors->any()) <p class="facility-alert facility-alert-error" role="alert">{{ $errors->first() }}</p> @endif

        @if($tab === 'catalog')
            <section class="fod-panel" style="padding: 20px">
                <h2>إضافة فحص</h2>
                <form method="post" action="{{ route('department.examinations.store') }}">
                    @csrf
                    @include('operational-departments.examination-fields', ['exam' => null])
                </form>
            </section>
            @foreach($examinations as $exam)
                <section class="fod-panel" style="padding: 20px; margin-top: 16px">
                    <h2>{{ $exam->name }}</h2>
                    <form method="post" action="{{ route('department.examinations.update', $exam) }}">
                        @csrf
                        @method('PUT')
                        @include('operational-departments.examination-fields', ['exam' => $exam])
                    </form>
                </section>
            @endforeach
            {{ $examinations->links() }}
        @else
            @forelse($requests as $record)
                <section class="fod-panel" style="padding: 20px; margin-bottom: 16px">
                    <h2>{{ $record->examination_name }} <bdi>#{{ $record->id }}</bdi></h2>
                    <p>الحالة: {{ $statuses[$record->status] }}</p>
                    <p>المستفيد: {{ $record->patient->name }}</p>
                    @if($record->notes) <p>ملاحظات المستفيد: {{ $record->notes }}</p> @endif
                    @if($record->additional_notes) <p>ملاحظات الاستكمال: {{ $record->additional_notes }}</p> @endif
                    @if($record->response_note) <p>رد القسم: {{ $record->response_note }}</p> @endif
                    @if($record->source === 'internal')
                        <a href="{{ route('department.requests.order', $record) }}">تنزيل طلب الطبيب</a>
                    @endif
                    @foreach($record->attachments ?? [] as $file)
                        <p><a href="{{ route('department.requests.attachment', [$record, $file['id']]) }}">تنزيل المرفق {{ $loop->iteration }}</a></p>
                    @endforeach
                    @php($transitions = \App\Models\DiagnosticRequest::TRANSITIONS[$record->status] ?? [])
                    @if($transitions)
                        <form method="post" action="{{ route('department.requests.update', $record) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $record->revision }}">
                            <div class="facility-field">
                                <label for="status-{{ $record->id }}">الحالة الجديدة</label>
                                <select id="status-{{ $record->id }}" name="status" required>
                                    <option value="">اختر الحالة</option>
                                    @foreach($transitions as $status)
                                        <option value="{{ $status }}">{{ $statuses[$status] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="facility-field">
                                <label for="response-{{ $record->id }}">رد القسم (مطلوب عند الرفض أو طلب الاستكمال)</label>
                                <textarea id="response-{{ $record->id }}" name="response_note" maxlength="1000"></textarea>
                            </div>
                            <button class="facility-primary-button" type="submit">حفظ الحالة</button>
                        </form>
                    @endif
                </section>
            @empty
                <p class="fod-panel" style="padding: 20px">ما في طلبات فحص لهذا القسم حاليًا.</p>
            @endforelse
            {{ $requests->links() }}
        @endif
    </main>
</body>
</html>
