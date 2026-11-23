@if ($paginator->hasPages())
    <nav class="thera-pagination" role="navigation" aria-label="{{ __('التنقل بين صفحات النتائج') }}">
        <p class="thera-pagination-summary">
            {{ __('عرض') }} <strong class="font-num">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong>
            {{ __('من') }} <strong class="font-num">{{ $paginator->total() }}</strong> {{ __('نتيجة') }}
        </p>

        <div class="thera-pagination-pages">
            @if ($paginator->onFirstPage())
                <span class="thera-pagination-arrow is-disabled" aria-disabled="true"><span class="material-symbols-outlined">chevron_right</span></span>
            @else
                <a class="thera-pagination-arrow" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('الصفحة السابقة') }}" @if($ajax ?? true) data-facility-ajax-link @endif><span class="material-symbols-outlined">chevron_right</span></a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="thera-pagination-ellipsis" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="thera-pagination-page is-current" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="thera-pagination-page" href="{{ $url }}" aria-label="{{ __('الصفحة') }} {{ $page }}" @if($ajax ?? true) data-facility-ajax-link @endif>{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="thera-pagination-arrow" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('الصفحة التالية') }}" @if($ajax ?? true) data-facility-ajax-link @endif><span class="material-symbols-outlined">chevron_left</span></a>
            @else
                <span class="thera-pagination-arrow is-disabled" aria-disabled="true"><span class="material-symbols-outlined">chevron_left</span></span>
            @endif
        </div>
    </nav>
@endif
