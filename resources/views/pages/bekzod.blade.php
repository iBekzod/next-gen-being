@extends('layouts.app')

@section('title', 'Bekzod Erkinov - Senior Backend Engineer (Laravel, Flutter, Telegram bots)')
@section('description', 'Bekzod Erkinov is a back-end engineer from Tashkent who builds Laravel back ends, Flutter apps and Telegram bots with Claude and Gemini. Ex-CTO at Voltiva.')
@section('keywords', 'Bekzod Erkinov, Laravel developer, PHP backend engineer, Flutter apps, Telegram bots, AI automation, Tashkent')
@section('author', 'Bekzod Erkinov')
@section('og_type', 'profile')

@php
    $eras = [
        ['2019', 'Laravel Developer', 'Uztelecom', 'Aug - Nov 2019', 'SMS mailing back end and localization.'],
        ['2020', 'PHP Web Developer', 'iOcto', 'Jan - Oct 2020', null],
        ['2020', 'Business Partner and PHP Developer', 'NAPA Automotive', 'Dec 2020 - Dec 2022', null],
        ['2021', 'PHP Laravel Developer', 'TINFIS', 'Jan 2021 - Dec 2022', 'E-commerce SaaS marketplace, including its translation module.'],
        ['2022', 'Back End Developer', 'USOFT', 'Dec 2022 - Dec 2023', 'Laravel microservices on PostgreSQL, MongoDB, Redis, RabbitMQ and gRPC, shipped in Docker.'],
        ['2024', 'Chief Technology Officer', 'Voltiva', 'Jan 2024 - Jul 2025', null],
        ['2025', 'Back End Developer', 'Xonsaroy', 'Jul 2025 - now', 'PHP and Laravel.'],
    ];
    $products = [
        ['NextGenBeing', 'AI tutorials and builder tools. You are on it.', url('/')],
        ['Hisobim', 'Personal finance app. Flutter and Laravel.', 'https://hisobim.nextgenbeing.com'],
        ['MuslimStack', 'Islamic companion app. Flutter and Laravel.', 'https://muslimstack.nextgenbeing.com'],
        ['MyStatus', 'Flutter app with a Dockerized back end.', 'https://my-status.uz'],
        ['FitLab', 'Nutrition and workout app. Flutter and Laravel.', null],
        ['Gullar Makoni', 'Flower shop site and Telegram bot in Tashkent.', null],
    ];
    $skills = [
        'Back end' => 'PHP, Laravel, PostgreSQL, MongoDB, Redis, RabbitMQ, gRPC, Docker',
        'Mobile' => 'Flutter',
        'AI and automation' => 'Telegram bots, Claude and Gemini integrations',
    ];
    $marquee = ['PHP', 'Laravel', 'Flutter', 'PostgreSQL', 'MongoDB', 'Redis', 'RabbitMQ', 'gRPC', 'Docker', 'Telegram bots', 'Claude', 'Gemini'];
    $url = url('/bekzod');
    $person = [
        '@context' => 'https://schema.org',
        '@type' => 'Person',
        '@id' => $url . '#person',
        'name' => 'Bekzod Erkinov',
        'url' => $url,
        'jobTitle' => 'Senior Backend Engineer',
        'description' => 'Back-end engineer building Laravel back ends, Flutter apps and Telegram bots with Claude and Gemini.',
        'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Tashkent', 'addressCountry' => 'UZ'],
        'alumniOf' => ['@type' => 'CollegeOrUniversity', 'name' => 'Inha University in Tashkent'],
        'worksFor' => ['@type' => 'Organization', 'name' => 'Xonsaroy'],
        'knowsAbout' => ['PHP', 'Laravel', 'Flutter', 'PostgreSQL', 'Docker', 'Telegram bots', 'AI automation'],
        'knowsLanguage' => ['uz', 'ru', 'en'],
        'sameAs' => [
            'https://www.linkedin.com/in/bekzod-erkinov-a528b8149',
            'https://github.com/iBekzod',
        ],
    ];
@endphp

@push('structured-data')
    <script type="application/ld+json">{!! json_encode($person, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}</script>
@endpush

@push('head')
    <link rel="preload" href="{{ asset('fonts/anybody-var-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <style>
        @font-face{font-family:"Anybody";src:url("{{ asset('fonts/anybody-var-latin.woff2') }}") format("woff2");font-weight:100 900;font-stretch:50% 150%;font-display:swap}
        .bk{--ink:#0c0d0f;--paper:#ece8df;--mute:#a19d94;--acc:#ff5a1f;--line:rgba(236,232,223,.16);--ease:cubic-bezier(.16,1,.3,1);
            background:var(--ink);color:var(--paper);overflow-x:clip;font-size:1.0625rem;line-height:1.6}
        .bk *{box-sizing:border-box}
        .bk a{color:inherit}
        .bk :focus-visible{outline:2px solid var(--acc);outline-offset:4px}
        .bk .disp{font-family:"Anybody",ui-sans-serif,system-ui,sans-serif;text-transform:uppercase;letter-spacing:-.015em}
        .bk .wrap{padding-inline:clamp(1rem,4vw,4rem);max-width:112rem;margin-inline:auto}

        /* progress rule */
        .bk-rule{position:fixed;left:0;right:0;top:4rem;height:3px;background:var(--acc);transform:scaleX(0);transform-origin:0 50%;z-index:40;pointer-events:none}
        @supports (animation-timeline:scroll()){.bk-rule{animation:bk-rule linear both;animation-timeline:scroll(root)}}
        @keyframes bk-rule{to{transform:scaleX(1)}}

        /* hero */
        .bk-hero{min-height:calc(100dvh - 4rem);display:flex;flex-direction:column;justify-content:flex-end;gap:2rem;padding-block:2rem 3.5rem}
        .bk-name{margin:0;font-weight:800;font-size:clamp(2.6rem,13.4vw,13rem);line-height:.88;white-space:nowrap}
        .bk-name .ln{display:block;overflow:hidden;padding-bottom:.06em}
        .bk-name .ch{display:inline-block;font-variation-settings:"wdth" 70,"wght" 800;animation:bk-in 1s var(--ease) both;animation-delay:calc(var(--i)*50ms + 120ms);will-change:transform}
        .bk-name .ln:nth-child(2) .ch{color:var(--acc)}
        @keyframes bk-in{from{transform:translateY(105%)}to{transform:none}}
        .bk-sub{max-width:34rem;margin:0;color:var(--paper);font-size:clamp(1.05rem,1.6vw,1.35rem);animation:bk-fade 1s var(--ease) 900ms both}
        @keyframes bk-fade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}

        /* eras */
        .bk-eras{border-bottom:1px solid var(--line)}
        .bk-era{position:relative;min-height:92vh;border-top:1px solid var(--line);view-timeline-name:--era;view-timeline-axis:block;display:grid}
        .bk-yr{position:sticky;top:4.5rem;align-self:start;height:max-content;grid-area:1/1;margin:0;font-weight:900;font-size:clamp(5.5rem,23vw,22rem);line-height:.82;font-variation-settings:"wdth" 120,"wght" 900;color:transparent;-webkit-text-stroke:1.5px rgba(236,232,223,.38);padding-left:clamp(.5rem,3vw,3rem);user-select:none;pointer-events:none}
        @supports (animation-timeline:view()){.bk-yr{animation:bk-fill linear both;animation-timeline:--era}}
        @keyframes bk-fill{0%,12%{color:transparent}38%,62%{color:rgba(255,90,31,.9);-webkit-text-stroke-color:var(--acc)}88%,100%{color:transparent}}
        .bk-eb{grid-area:1/1;align-self:end;position:relative;z-index:1;padding:0 clamp(1rem,4vw,4rem) clamp(2rem,8vh,5rem);margin-left:auto;width:min(100%,46rem)}
        .bk-eb h2{margin:0 0 .35rem;font-size:clamp(1.9rem,4.6vw,3.6rem);line-height:1;font-weight:800;font-variation-settings:"wdth" 90,"wght" 800}
        .bk-eb .co{margin:0;font-size:clamp(1.2rem,2.2vw,1.7rem);color:var(--acc);font-weight:600}
        .bk-eb .span{margin:.4rem 0 0;color:var(--mute);font-size:.95rem;font-variant-numeric:tabular-nums}
        .bk-eb .note{margin:.9rem 0 0;max-width:34rem}
        @supports (animation-timeline:view()){
            .bk-eb>*{animation:bk-rise linear both;animation-timeline:view();animation-range:entry 0% entry 90%}
        }
        @keyframes bk-rise{from{opacity:0;transform:translateY(40px)}to{opacity:1;transform:none}}
        .bk-io .bk-eb>*{opacity:0;transform:translateY(40px);transition:opacity .8s var(--ease),transform .8s var(--ease)}
        .bk-io .bk-eb>*.in{opacity:1;transform:none}
        @media(max-width:767px){.bk-era{min-height:66vh}.bk-eb{margin-left:0}.bk-yr{padding-left:.25rem;font-size:28vw}.bk-name{font-size:15.4vw}.bk-hero{min-height:calc(100dvh - 4rem)}}

        /* products */
        .bk-prod{padding-block:clamp(4rem,10vw,8rem)}
        .bk-h{margin:0 0 2rem;font-size:clamp(2rem,5vw,4rem);line-height:.95;font-weight:800;font-variation-settings:"wdth" 100,"wght" 800}
        .bk-row{display:block;border-top:1px solid var(--line);padding-block:1.1rem;text-decoration:none}
        .bk-row:last-child{border-bottom:1px solid var(--line)}
        .bk-row .t{display:flex;align-items:baseline;justify-content:space-between;gap:1rem}
        .bk-row .n{font-size:clamp(2rem,7.5vw,6.5rem);line-height:1;font-weight:800;font-variation-settings:"wdth" 70,"wght" 800;transition:font-variation-settings .5s var(--ease),color .3s}
        .bk-row .ar{font-size:1.6rem;color:var(--acc);transition:transform .4s var(--ease);flex:none}
        .bk-row .d{display:grid;grid-template-rows:1fr;color:var(--mute)}
        .bk-row .d>p{margin:0;overflow:hidden}
        @media(hover:hover) and (pointer:fine){
            .bk-row .d{grid-template-rows:0fr;transition:grid-template-rows .45s var(--ease)}
            .bk-row:hover .d,.bk-row:focus-visible .d{grid-template-rows:1fr}
            .bk-row:hover .n,.bk-row:focus-visible .n{font-variation-settings:"wdth" 120,"wght" 900;color:var(--acc)}
            .bk-row:hover .ar{transform:translate(6px,-6px)}
        }

        /* stack */
        .bk-mq{border-block:1px solid var(--line);overflow:hidden;padding-block:1.2rem}
        .bk-mq .tr{display:flex;width:max-content;animation:bk-mq 38s linear infinite}
        .bk-mq .tr span{font-size:clamp(2.4rem,7vw,6rem);font-weight:800;font-variation-settings:"wdth" 100,"wght" 800;color:transparent;-webkit-text-stroke:1.2px rgba(236,232,223,.5);padding-right:2.2rem;white-space:nowrap}
        .bk-mq .tr span::after{content:"/";color:var(--acc);-webkit-text-stroke:0;padding-left:2.2rem}
        .bk-mq.off .tr{animation-play-state:paused}
        @keyframes bk-mq{to{transform:translateX(-50%)}}
        .bk-facts{display:grid;gap:2.5rem;padding-block:clamp(3rem,8vw,6rem);grid-template-columns:1fr}
        @media(min-width:900px){.bk-facts{grid-template-columns:1.2fr 1fr}}
        .bk-facts dt{font-weight:700;color:var(--acc)}
        .bk-facts dd{margin:0 0 1.1rem;color:var(--paper)}
        .bk-facts h3{margin:0 0 1rem;font-size:1.1rem;font-weight:700;color:var(--mute)}

        /* close */
        .bk-end{padding-block:clamp(4rem,10vw,8rem);border-top:1px solid var(--line)}
        .bk-end a{display:flex;align-items:baseline;justify-content:space-between;gap:1rem;font-size:clamp(2.6rem,13vw,11rem);line-height:.95;font-weight:800;font-variation-settings:"wdth" 70,"wght" 800;text-decoration:none;transition:color .3s,font-variation-settings .5s var(--ease)}
        .bk-end a+a{margin-top:.6rem}
        .bk-end a span{font-size:.4em;color:var(--acc)}
        @media(hover:hover) and (pointer:fine){.bk-end a:hover{color:var(--acc);font-variation-settings:"wdth" 110,"wght" 900}}

        @media(prefers-reduced-motion:reduce){
            .bk *,.bk-rule{animation:none!important;transition:none!important}
            .bk-rule{display:none}
            .bk-eb>*{opacity:1!important;transform:none!important}
            .bk-yr{color:transparent!important}
        }
    </style>
@endpush

@section('content')
<main class="bk" id="bk">
    <div class="bk-rule" aria-hidden="true"></div>

    <section class="bk-hero wrap" id="bk-hero">
        <h1 class="bk-name disp" aria-label="Bekzod Erkinov">
            @php $i = 0; @endphp
            @foreach (['Bekzod', 'Erkinov'] as $word)
                <span class="ln" aria-hidden="true">@foreach (mb_str_split($word) as $c)<span class="ch" style="--i:{{ $i++ }}">{{ $c }}</span>@endforeach</span>
            @endforeach
        </h1>
        <p class="bk-sub">Back-end engineer in Tashkent. I build Laravel back ends, Flutter apps and Telegram bots that use Claude and Gemini.</p>
    </section>

    <section class="bk-eras" aria-label="Experience">
        @foreach ($eras as [$year, $title, $company, $span, $note])
            <article class="bk-era">
                <p class="bk-yr disp" aria-hidden="true">{{ $year }}</p>
                <div class="bk-eb">
                    <h2 class="disp">{{ $title }}</h2>
                    <p class="co">{{ $company }}</p>
                    <p class="span">{{ $span }}</p>
                    @if ($note)<p class="note">{{ $note }}</p>@endif
                </div>
            </article>
        @endforeach
    </section>

    <section class="bk-prod wrap" aria-labelledby="bk-own">
        <h2 id="bk-own" class="bk-h disp">Own products</h2>
        @foreach ($products as [$name, $desc, $href])
            @if ($href)
                <a class="bk-row" href="{{ $href }}"><span class="t"><span class="n disp">{{ $name }}</span><span class="ar" aria-hidden="true">&#8599;</span></span><span class="d"><p>{{ $desc }}</p></span></a>
            @else
                <div class="bk-row" tabindex="0"><span class="t"><span class="n disp">{{ $name }}</span></span><span class="d"><p>{{ $desc }}</p></span></div>
            @endif
        @endforeach
    </section>

    <div class="bk-mq" id="bk-mq" aria-hidden="true">
        <div class="tr disp">
            @for ($k = 0; $k < 2; $k++)
                <div style="display:flex">@foreach ($marquee as $m)<span>{{ $m }}</span>@endforeach</div>
            @endfor
        </div>
    </div>

    <section class="wrap bk-facts" aria-label="Skills, education and languages">
        <div>
            <h3>Skills</h3>
            <dl>
                @foreach ($skills as $group => $items)
                    <dt>{{ $group }}</dt><dd>{{ $items }}</dd>
                @endforeach
            </dl>
        </div>
        <div>
            <h3>Education and languages</h3>
            <dl>
                <dt>Inha University in Tashkent</dt><dd>Bachelor, Computer Software and Hardware Engineering, 2016 - 2020</dd>
                <dt>Languages</dt><dd>Uzbek (native), Russian (working), English (IELTS 6.0 overall)</dd>
            </dl>
        </div>
    </section>

    <section class="bk-end wrap" aria-label="Profiles">
        <a href="https://www.linkedin.com/in/bekzod-erkinov-a528b8149" rel="me noopener" target="_blank" class="disp">LinkedIn <span aria-hidden="true">&#8599;</span></a>
        <a href="https://github.com/iBekzod" rel="me noopener" target="_blank" class="disp">GitHub <span aria-hidden="true">&#8599;</span></a>
    </section>
</main>
@endsection

@push('scripts')
<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var root = document.getElementById('bk');
    if (!root) return;

    /* Fallback for browsers without scroll-driven animations: reveal once via IntersectionObserver. */
    if (!reduce && !(window.CSS && CSS.supports('animation-timeline: view()')) && 'IntersectionObserver' in window) {
        root.classList.add('bk-io');
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
        }, { threshold: 0.2 });
        root.querySelectorAll('.bk-eb > *').forEach(function (el) { io.observe(el); });
    }

    /* Marquee runs only while visible. */
    var mq = document.getElementById('bk-mq');
    if (mq && 'IntersectionObserver' in window) {
        new IntersectionObserver(function (es) { mq.classList.toggle('off', !es[0].isIntersecting); }).observe(mq);
        mq.classList.add('off');
    }

    /* Hero: letters stretch toward the pointer; idle wave when nobody is touching it. */
    var hero = document.getElementById('bk-hero');
    var chars = hero ? Array.prototype.slice.call(hero.querySelectorAll('.ch')) : [];
    if (!chars.length || reduce) return;
    var px = -1e4, py = -1e4, lastMove = 0, raf = 0, visible = false, rects = [];
    function measure() { rects = chars.map(function (c) { var r = c.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; }); }
    function frame(t) {
        raf = 0; if (!visible) return;
        var pointerLive = t - lastMove < 1800;
        for (var i = 0; i < chars.length; i++) {
            var k;
            if (pointerLive) {
                if (i === 0) measure();
                var dx = rects[i].x - px, dy = rects[i].y - py, d = Math.sqrt(dx * dx + dy * dy);
                k = Math.max(0, 1 - d / 320);
            } else {
                k = 0.5 + 0.5 * Math.sin(t / 700 - i * 0.55);
                k *= 0.85;
            }
            chars[i].style.fontVariationSettings = '"wdth" ' + (70 + k * 40).toFixed(1) + ',"wght" ' + (800 + k * 100).toFixed(0);
        }
        raf = requestAnimationFrame(frame);
    }
    function start() { if (!raf && visible) raf = requestAnimationFrame(frame); }
    hero.addEventListener('pointermove', function (e) { px = e.clientX; py = e.clientY; lastMove = performance.now(); }, { passive: true });
    hero.addEventListener('pointerleave', function () { lastMove = 0; });
    new IntersectionObserver(function (es) { visible = es[0].isIntersecting; if (visible) { measure(); start(); } }).observe(hero);
    window.addEventListener('resize', function () { if (visible) measure(); });
})();
</script>
@endpush
