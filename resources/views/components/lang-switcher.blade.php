{{-- Language switcher (task #837). $i18nSwitch is built in layouts/app.blade.php:
     real <a> links (crawlable), lang/hreflang set, current language marked. --}}
@props(["variant" => "desktop", "items" => []])
@php
    $__cur = app()->getLocale();
    $__items = $items;
@endphp
@if (count($__items) > 1)
    <div class="{{ $variant === 'mobile' ? 'flex items-center gap-2 px-3 py-2' : 'relative' }}"
         @if ($variant !== 'mobile') x-data="{ open: false }" @endif>
        @if ($variant === 'mobile')
            @foreach ($__items as $__l => $__i)
                <a href="{{ $__i['url'] }}" hreflang="{{ config("i18n.locales.$__l.hreflang") }}" lang="{{ $__l }}"
                   @if ($__l === $__cur) aria-current="true" @endif
                   @unless ($__i['exact']) title="{{ __('Not translated yet') }}" @endunless
                   class="px-3 py-1 text-sm font-semibold rounded-md border {{ $__l === $__cur ? 'bg-blue-600 text-white border-blue-600' : 'text-gray-700 border-gray-300 dark:text-gray-200 dark:border-gray-600' }}">{{ strtoupper($__l) }}</a>
            @endforeach
        @else
            <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
                    aria-label="{{ __('Language') }}"
                    class="inline-flex items-center gap-1 px-2 py-2 text-sm font-semibold text-gray-700 transition-colors dark:text-gray-200 hover:text-blue-600 dark:hover:text-blue-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"></path></svg>
                {{ strtoupper($__cur) }}
            </button>
            <div x-show="open" x-cloak @click.outside="open = false" x-transition
                 class="absolute right-0 z-50 w-40 py-1 mt-1 bg-white border border-gray-300 rounded-lg shadow-xl dark:bg-gray-800 dark:border-gray-700">
                @foreach ($__items as $__l => $__i)
                    <a href="{{ $__i['url'] }}" hreflang="{{ config("i18n.locales.$__l.hreflang") }}" lang="{{ $__l }}"
                       @if ($__l === $__cur) aria-current="true" @endif
                       @unless ($__i['exact']) title="{{ __('Not translated yet') }}" @endunless
                       class="block px-4 py-2 text-sm hover:bg-blue-100 dark:hover:bg-gray-700 {{ $__l === $__cur ? 'font-bold text-blue-700 dark:text-blue-300' : 'text-gray-900 dark:text-gray-200' }}">{{ config("i18n.locales.$__l.native") }}</a>
                @endforeach
            </div>
        @endif
    </div>
@endif
