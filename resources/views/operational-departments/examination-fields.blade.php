@php($suffix = $exam?->id ?? 'new')
<div class="facility-field">
    <label for="exam-name-{{ $suffix }}">اسم الفحص</label>
    <input id="exam-name-{{ $suffix }}" name="name" value="{{ $exam?->name }}" maxlength="160" required>
</div>
<div class="facility-field">
    <label for="exam-instructions-{{ $suffix }}">تعليمات التحضير</label>
    <textarea id="exam-instructions-{{ $suffix }}" name="instructions" maxlength="1000">{{ $exam?->instructions }}</textarea>
</div>
<input type="hidden" name="requires_order" value="0">
<label><input type="checkbox" name="requires_order" value="1" @checked($exam?->requires_order)> يتطلب طلبًا طبيًا</label>
<input type="hidden" name="is_active" value="0">
<label><input type="checkbox" name="is_active" value="1" @checked($exam?->is_active ?? true)> يظهر للمريض</label>
<button class="facility-primary-button" type="submit">حفظ الفحص</button>
