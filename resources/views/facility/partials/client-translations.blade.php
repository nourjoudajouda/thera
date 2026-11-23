<script>
    window.facilityTextDictionary = {!! json_encode(collect([
        'اختر صورة الحوالة',
        'تعذر تسجيل طلب الطباعة. تحقق من الجلسة والصلاحية ثم حاول مجددًا.',
        'لم يكتمل تحميل الشعار أو الختم. أعد فتح المعاينة قبل الطباعة.',
        'تعذر فتح الطباعة.',
        'إضافة خدمة طبية',
        'تعديل خدمة طبية',
        'شارك كلمة المرور الأولية مع الموظف بطريقة آمنة.',
        'اترك الحقل فارغًا للإبقاء على كلمة المرور الحالية.',
        'إضافة موظف',
        'أنشئ حساب دخول مستقلًا وحدد دور الموظف داخل المركز.',
        'تعديل حساب الموظف',
        'الموظف',
        'يمكن حفظ الخدمة متوقفة فقط حتى تصبح العضوية والطبيب وحجوزات المركز نشطة.',
        'تحديث بيانات ودور :name داخل المركز.',
        ':count حسابات'
    ])->mapWithKeys(fn (string $message): array => [$message => __($message)])->all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!};
    window.facilityDoctorDetailTranslations = {{ Illuminate\Support\Js::from(Illuminate\Support\Arr::only(__('facility_doctors'), ['catalog_note', 'service_subtitle'])) }};

    window.facilityText = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll(':' + name, String(value)),
        window.facilityTextDictionary?.[key] || key,
    );
</script>
