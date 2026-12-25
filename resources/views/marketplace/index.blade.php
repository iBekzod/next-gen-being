@extends('layouts.app')
@php $__is3d = request('category') === '3d-scenes'; @endphp
@if($__is3d)
@section('title', '3D Scenes for websites — three.js hero backgrounds with prompt and source')
@section('description', 'Original three.js 3D hero scenes with live demos: particle galaxy, liquid glass blob, wireframe terrain. Copy the Claude prompt, get the full source. $4 each, one free.')
@else
@section('title', 'Marketplace — live products you can try before you buy')
@section('description', 'Web products with real, interactive live demos: SaaS dashboards, landing pages and 3D scenes. Try each one live. Many prompt plans are free for your email.')
@endif

@section('content')
@include('marketplace.partials.tokens')
<div id="ngb-market">
  <div class="max-w-6xl mx-auto px-4 sm:px-6 py-10">
    @php
      $__feat = $listings->getCollection()->first(fn ($l) => $l->category !== '3d-scenes' && in_array($l->demo_type, ['static', 'external'], true));
      $__featSrc = $__feat ? ($__feat->demo_type === 'static' ? asset('storage/'.$__feat->demo_path) : $__feat->demo_url) : null;
    @endphp
    <header class="m-hero mb-10">
      <div>
        <p style="color:var(--signal-ink); font-weight:600; letter-spacing:.14em; text-transform:uppercase; font-size:.72rem;">Live product marketplace</p>
        <h1 class="m-display" style="font-size:clamp(2.1rem,5vw,3.4rem); line-height:1.02; margin:.4rem 0 .8rem;">Try it live.<br>Then buy.</h1>
        <p style="color:var(--ink-soft); max-width:52ch; font-size:1.02rem; line-height:1.6;">Every product is a real, running app, not a screenshot. Open the demo and click around. Many prompt plans are free for your email; buy the design when you want the finished page.</p>
        <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:20px;">
          <a href="#m-grid" class="m-cta">Browse {{ $listings->total() }} live demos</a>
          @if($__feat)<a href="{{ route('marketplace.show', $__feat) }}" class="m-cta m-cta-ghost">Open {{ Str::before($__feat->title, ' - ') }}</a>@endif
        </div>
      </div>
      @if($__featSrc)
        <a href="{{ route('marketplace.show', $__feat) }}" class="m-frame" aria-label="Live preview: {{ $__feat->title }}">
          <span class="m-frame-bar"><i></i><i></i><i></i><span class="m-live" style="margin-left:auto;"><span class="blink"></span>LIVE</span></span>
          <span class="m-frame-body"><iframe src="{{ $__featSrc }}" title="Live preview of {{ $__feat->title }}" sandbox="allow-scripts allow-same-origin" loading="lazy" tabindex="-1" aria-hidden="true"></iframe></span>
        </a>
      @endif
    </header>

    <ol class="m-steps">
      <li><b>1</b><span><strong>Try it live</strong>Open any demo and click around, no signup.</span></li>
      <li><b>2</b><span><strong>Pick what you need</strong>A prompt plan (many are free for your email) or the finished design.</span></li>
      <li><b>3</b><span><strong>Make it yours</strong>Paste the prompt into Claude or ship the source.</span></li>
    </ol>

    @if($pass)
      <section id="all-access" class="m-pass" aria-labelledby="m-pass-h">
        <div>
          <p class="m-pass-kicker">One payment · no subscription</p>
          <h2 id="m-pass-h" class="m-display">All Access: ${{ rtrim(rtrim(number_format($pass->price, 2), '0'), '.') }}</h2>
          <p class="m-pass-lead">Get the paid download of every NextGenBeing product on this page{{ $passCount ? ' ('.$passCount.' today)' : '' }}, and of the ones we add to /market later. The bundle ZIP where there is one, otherwise the full design file.</p>
          <ul class="m-pass-list">
            <li>Products added later appear in your downloads at no extra cost.</li>
            <li>"Lifetime" means these products, for as long as this marketplace is online. It does not promise any specific future release.</li>
            <li>Not included: free prompt plans (already free), third-party sellers, and anything not yet a published download.</li>
            <li>Each file can be downloaded up to 10 times. A full refund removes access.</li>
          </ul>
        </div>
        <div class="m-pass-buy">
          @if($ownsPass)
            <a href="{{ route('digital-products.download-index') }}" class="m-cta">You own this: open your downloads</a>
          @else
            <form method="POST" action="{{ route('digital-products.purchase', $pass) }}">
              @csrf
              <button type="submit" class="m-cta">Get All Access · ${{ rtrim(rtrim(number_format($pass->price, 2), '0'), '.') }}</button>
            </form>
            <p class="m-pass-note">Secure checkout by Lemon Squeezy. You will be asked to sign in first.</p>
          @endif
        </div>
      </section>
    @endif

    @if($__is3d)
      <div style="margin:-8px 0 22px; padding:14px 16px; border:1px solid var(--line-strong); border-radius:12px; background:var(--surface); color:var(--ink-soft); font-size:.9rem; line-height:1.6; max-width:78ch;">
        <b style="color:var(--ink);">3D Scenes</b> are original three.js hero backgrounds. Each one has a live demo on its page, a master prompt you can paste into Claude to recreate or customise it, and the full single-file source. They pause off screen, respect reduced motion, and fall back gracefully without WebGL.
      </div>
    @endif

    @php $__active = request('category'); $__q = trim((string) request('q')); @endphp
    <form method="get" action="{{ route('marketplace.index') }}" class="m-bar" role="search">
      <nav class="m-chips" aria-label="Categories">
        <a href="{{ route('marketplace.index', array_filter(['q' => $__q])) }}" class="m-chip" @if(! $__active) aria-current="page" @endif>All</a>
        @foreach($categories as $cat)
          <a href="{{ route('marketplace.index', array_filter(['category' => $cat, 'q' => $__q])) }}" class="m-chip" @if($__active === $cat) aria-current="page" @endif>{{ \App\Models\MarketplaceListing::categoryLabel($cat) }}</a>
        @endforeach
      </nav>
      @if($__active)<input type="hidden" name="category" value="{{ $__active }}">@endif
      <label class="m-search"><span class="sr-only">Search products</span>
        <input type="search" name="q" value="{{ $__q }}" placeholder="Search products" maxlength="60" autocomplete="off">
      </label>
    </form>

    @if($listings->isEmpty())
      <div class="m-empty"><p>{{ $__q ? 'Nothing matches "'.e($__q).'".' : 'No products yet. Check back soon.' }}</p>@if($__q || $__active)<a href="{{ route('marketplace.index') }}" class="m-cta m-cta-ghost">Clear filters</a>@endif</div>
    @else
      <div id="m-grid" class="grid gap-5" style="grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); scroll-margin-top:90px;">
        @foreach($listings as $listing)
          @php
            $poster = $listing->posterUrl();
            $cardDemo = $listing->category === '3d-scenes' ? null : ($listing->demo_type === 'static'
              ? asset('storage/'.$listing->demo_path)
              : ($listing->demo_type === 'external' ? $listing->demo_url : null));
          @endphp
          <a href="{{ route('marketplace.show', $listing) }}" class="m-card m-reveal" style="display:block; text-decoration:none; --i:{{ $loop->index % 8 }};">
            <div class="m-thumb">
              <span class="m-live" style="position:absolute; top:10px; left:10px;"><span class="blink"></span>LIVE</span>
              @if($listing->category)<span class="m-cat">{{ \App\Models\MarketplaceListing::categoryLabel($listing->category) }}</span>@endif
              @if($poster)
                {{-- Poster shown in grid; hover shows live preview for non-3D --}}
                <img class="m-poster" src="{{ $poster }}" alt="Preview of {{ $listing->title }}" width="600" height="375" loading="lazy" decoding="async">
              @else
                <span class="m-display m-title">{{ Str::limit($listing->title, 18) }}</span>
              @endif
              @if($cardDemo)
                <iframe class="m-demo" data-src="{{ $cardDemo }}" title="Live preview of {{ $listing->title }}" sandbox="allow-scripts allow-same-origin" loading="lazy" tabindex="-1" aria-hidden="true"></iframe>
                <span class="m-hint">Hover = live · click to open</span>
              @elseif($poster)
                <span class="m-hint" style="opacity:1;">{{ $listing->category === '3d-scenes' ? '3D · ' : '' }}open for live demo</span>
              @endif
            </div>
            <div style="padding:13px 15px;">
              <div style="font-weight:700; color:var(--ink);">{{ $listing->title }}</div>
              <div style="font-size:.8rem; color:var(--ink-faint); margin-top:2px;">{{ Str::limit($listing->tagline, 48) }}</div>
              <div style="display:flex; justify-content:space-between; align-items:center; margin-top:10px;">
                <span class="m-display m-price {{ $listing->cheapestPrice() <= 0 ? 'm-free' : '' }}">{{ $listing->cheapestPrice() <= 0 ? 'Free' : ($listing->tiers->where('status', 'published')->count() > 1 ? 'from ' : '').'$'.rtrim(rtrim(number_format($listing->cheapestPrice(), 2), '0'), '.') }}</span>
                @php($__proof = array_filter([$listing->hasReviews() ? '★ '.number_format($listing->rating, 1) : null, $listing->hasSales() ? $listing->sales_count.' '.Str::plural('sale', $listing->sales_count) : null]))
                <span style="font-size:.75rem; color:var(--ink-faint);">{{ $__proof ? implode(' · ', $__proof) : 'Live demo' }}</span>
              </div>
            </div>
          </a>
        @endforeach
      </div>
      <div class="mt-8">{{ $listings->links() }}</div>
    @endif
  </div>
</div>

<style>
  #ngb-market .m-thumb .m-poster{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; transition:transform .5s cubic-bezier(.16,1,.3,1); }
  #ngb-market .m-card:hover .m-thumb .m-poster{ transform:scale(1.04); }
  #ngb-market .m-thumb:has(.m-poster){ height:190px; background:#0b0f1c; }
  @media (prefers-reduced-motion: reduce){ #ngb-market .m-thumb .m-poster{ transition:none; } }

  #ngb-market .m-pass{ display:grid; grid-template-columns:1fr; gap:20px; align-items:center; margin:0 0 34px; padding:22px 24px; border:1px solid var(--signal); border-radius:14px; background:var(--surface); scroll-margin-top:90px; }
  @media (min-width:800px){ #ngb-market .m-pass{ grid-template-columns:1.6fr 1fr; } }
  #ngb-market .m-pass-kicker{ color:var(--signal-ink); font-weight:600; letter-spacing:.14em; text-transform:uppercase; font-size:.72rem; margin:0 0 4px; }
  #ngb-market .m-pass h2{ font-size:1.6rem; margin:0 0 8px; color:var(--ink); }
  #ngb-market .m-pass-lead{ color:var(--ink-soft); line-height:1.55; margin:0 0 10px; max-width:62ch; }
  #ngb-market .m-pass-list{ margin:0; padding-left:1.1rem; color:var(--ink-soft); font-size:.86rem; line-height:1.55; }
  #ngb-market .m-pass-buy{ text-align:center; }
  #ngb-market .m-pass-buy .m-cta{ cursor:pointer; font-family:inherit; }
  #ngb-market .m-pass-note{ color:var(--ink-faint); font-size:.78rem; margin:10px 0 0; }
  #ngb-market .m-hero{ display:grid; grid-template-columns:1fr; gap:28px; align-items:center; }
  @media (min-width:900px){ #ngb-market .m-hero{ grid-template-columns:1.05fr 1fr; gap:48px; } }
  #ngb-market .m-cta{ display:inline-flex; align-items:center; padding:11px 20px; border-radius:999px; background:var(--signal); color:#fff; font-weight:700; font-size:.92rem; text-decoration:none; border:1px solid var(--signal); transition:transform .15s, box-shadow .15s; }
  #ngb-market .m-cta:hover{ transform:translateY(-2px); box-shadow:0 12px 30px oklch(0.4 0.15 255 / .3); }
  #ngb-market .m-cta-ghost{ background:transparent; color:var(--ink); border-color:var(--line-strong); }
  #ngb-market .m-frame{ display:block; border:1px solid var(--line-strong); border-radius:14px; overflow:hidden; background:#0b1020; box-shadow:0 30px 80px oklch(0.2 0.03 264 / .22); text-decoration:none; }
  #ngb-market .m-frame-bar{ display:flex; align-items:center; gap:6px; padding:9px 12px; background:oklch(0.22 0.03 264); }
  #ngb-market .m-frame-bar i{ width:9px; height:9px; border-radius:50%; background:oklch(0.5 0.03 264); }
  #ngb-market .m-frame-body{ display:block; position:relative; aspect-ratio:16/10; overflow:hidden; }
  #ngb-market .m-frame-body iframe{ position:absolute; top:0; left:0; width:calc(250% + 30px); height:250%; border:0; transform:scale(.4); transform-origin:top left; pointer-events:none; background:#0b1020; }
  #ngb-market .m-steps{ list-style:none; margin:0 0 34px; padding:0; display:grid; grid-template-columns:1fr; gap:12px; }
  @media (min-width:700px){ #ngb-market .m-steps{ grid-template-columns:repeat(3,1fr); } }
  #ngb-market .m-steps li{ display:flex; gap:12px; align-items:flex-start; padding:14px 16px; border:1px solid var(--line); border-radius:12px; background:var(--surface); }
  #ngb-market .m-steps b{ flex:0 0 28px; height:28px; border-radius:50%; display:grid; place-items:center; background:var(--signal-wash); color:var(--signal-ink); font-size:.82rem; }
  #ngb-market .m-steps strong{ display:block; color:var(--ink); font-size:.92rem; }
  #ngb-market .m-steps span span, #ngb-market .m-steps li > span{ color:var(--ink-soft); font-size:.84rem; line-height:1.45; }
  #ngb-market .m-steps li > span strong{ margin-bottom:2px; }

  #ngb-market .m-hero{ position:relative; }
  #ngb-market .m-hero::before{ content:""; position:absolute; inset:-60px -40px auto auto; width:520px; height:520px; max-width:90%; background:radial-gradient(closest-side, oklch(0.6 0.17 255 / .22), transparent); z-index:-1; animation:mfloat 9s ease-in-out infinite alternate; pointer-events:none; }
  @keyframes mfloat{ to{ transform:translate(-30px,24px) scale(1.08); } }
  #ngb-market .m-bar{ display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; margin-bottom:22px; }
  #ngb-market .m-chips{ display:flex; gap:8px; overflow-x:auto; max-width:100%; scrollbar-width:none; padding:2px; }
  #ngb-market .m-chips::-webkit-scrollbar{ display:none; }
  #ngb-market .m-chip{ white-space:nowrap; border:1px solid var(--line-strong); border-radius:999px; padding:7px 15px; font-size:.84rem; color:var(--ink-soft); transition:background .15s,color .15s,border-color .15s; }
  #ngb-market .m-chip:hover{ border-color:var(--signal); color:var(--ink); }
  #ngb-market .m-chip[aria-current]{ background:var(--signal); border-color:var(--signal); color:#fff; font-weight:700; }
  #ngb-market .m-search input{ width:240px; max-width:100%; padding:8px 14px; border-radius:999px; border:1px solid var(--line-strong); background:var(--surface); color:var(--ink); font-size:.86rem; }
  #ngb-market .m-search input:focus{ outline:2px solid var(--signal); outline-offset:1px; }
  @media (max-width:560px){ #ngb-market .m-search, #ngb-market .m-search input{ width:100%; } }
  #ngb-market .m-cat{ position:absolute; top:9px; right:10px; z-index:2; font-size:.66rem; font-weight:700; color:#fff; background:oklch(0.15 0.03 264 / .6); backdrop-filter:blur(6px); padding:3px 9px; border-radius:999px; }
  #ngb-market .m-price{ color:var(--ink); }
  #ngb-market .m-price.m-free{ color:var(--good); }
  #ngb-market .m-empty{ text-align:center; padding:60px 0; color:var(--ink-soft); }
  #ngb-market .m-empty .m-cta{ margin-top:14px; }
  .js #ngb-market .m-reveal{ opacity:0; transform:translateY(18px); }
  .js #ngb-market .m-reveal.in{ opacity:1; transform:none; transition:opacity .6s ease calc(var(--i)*60ms), transform .6s cubic-bezier(.16,1,.3,1) calc(var(--i)*60ms), border-color .2s, box-shadow .2s; }
  .js #ngb-market .m-reveal.in:hover{ transform:translateY(-3px); transition-delay:0s; }
  @media (prefers-reduced-motion: reduce){ .js #ngb-market .m-reveal{ opacity:1; transform:none; } #ngb-market .m-hero::before{ animation:none; } }
</style>
<script>
(function () {
  var cards = document.querySelectorAll('#ngb-market .m-reveal');
  if (!('IntersectionObserver' in window)) { return; }
  document.documentElement.classList.add('js');
  var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -40px 0px' });
  cards.forEach(function (c) { io.observe(c); });
})();
</script>
<script>
(function () {
  // Lazy-load each card's live demo the first time it is hovered/focused.
  function load(card) {
    var f = card.querySelector('.m-demo');
    if (f && !f.getAttribute('src') && f.dataset.src) { f.setAttribute('src', f.dataset.src); }
  }
  document.querySelectorAll('#ngb-market .m-card').forEach(function (card) {
    card.addEventListener('mouseenter', function () { load(card); }, { once: true });
    card.addEventListener('focusin', function () { load(card); }, { once: true });
  });
})();
</script>
@endsection
