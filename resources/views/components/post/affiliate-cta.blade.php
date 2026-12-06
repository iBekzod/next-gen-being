@props(['post'])
@php
    $svc = app(\App\Services\Content\RelatedPosts::class);
    $slug = $svc->affiliateSlug($post);
    $link = $slug ? config("affiliate.links.{$slug}") : null;
    $compare = $slug ? $svc->comparisons($post, 3)->reject(fn ($c) => $c['id'] === $post->id) : collect();
@endphp
@if($slug && $link)
<aside class="mb-8 p-4 bg-blue-50 border border-blue-200 rounded-xl dark:bg-slate-800 dark:border-slate-600" aria-label="{{ __(':name quick link', ['name' => $link['anchor']]) }}" data-affiliate-cta="{{ $slug }}">
    <p class="text-sm text-gray-800 dark:text-slate-200">
        {{ __('Checking out :name? See current plans and pricing:', ['name' => $link['anchor']]) }}
        <a href="{{ route('go', ['slug' => $slug, 'p' => $post->id]) }}" rel="sponsored nofollow noopener" target="_blank"
           class="font-semibold text-blue-700 underline dark:text-blue-300">{{ __('Visit :name', ['name' => $link['anchor']]) }}</a>
        <span class="text-xs text-gray-600 dark:text-slate-400">({{ __('affiliate link') }}, <a href="{{ route('affiliate.disclosure') }}" class="underline">{{ __('disclosure') }}</a>)</span>
    </p>
    @if($compare->isNotEmpty())
    <p class="mt-2 text-sm text-gray-700 dark:text-slate-300">
        {{ __('Compare:') }}
        @foreach($compare as $c)
            <a href="{{ route('posts.show', $c['slug']) }}" class="text-blue-700 underline dark:text-blue-300">{{ $c['title'] }}</a>@if(! $loop->last) &middot; @endif
        @endforeach
    </p>
    @endif
</aside>
@endif
