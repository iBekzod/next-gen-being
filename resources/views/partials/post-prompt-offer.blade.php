@php $offer = app(\App\Services\PostPromptOffer::class)->for($post); @endphp
@if($offer)
<aside class="my-12 overflow-hidden bg-white border border-gray-200 rounded-xl dark:bg-slate-800 dark:border-slate-700 sm:flex" aria-label="Free prompt">
    <a href="{{ $offer['url'] }}" class="block sm:w-2/5" tabindex="-1" aria-hidden="true">
        <img src="{{ $offer['listing']->posterUrl() }}" alt="" loading="lazy" class="object-cover w-full h-48 sm:h-full">
    </a>
    <div class="p-6 sm:w-3/5">
        <p class="mb-1 text-xs font-semibold tracking-wide text-blue-600 uppercase dark:text-blue-400">Free prompt</p>
        <h2 class="mb-2 text-lg font-bold text-gray-900 dark:text-white">{{ $offer['listing']->title }}</h2>
        <p class="mb-4 text-sm text-gray-700 dark:text-gray-300">{{ $offer['listing']->tagline }}</p>
        <a href="{{ $offer['url'] }}" class="inline-block px-5 py-3 text-sm font-bold text-white bg-blue-600 rounded-lg hover:bg-blue-700">Get the prompt free</a>
    </div>
</aside>
@endif
