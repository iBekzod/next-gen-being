<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
{{-- Standalone page: own head, no site layout, no Alpine/Livewire/cookie/help widgets. --}}
@php
    // Dates intentionally omitted until the owner confirms them (sources disagree). Order = newest first; only the current role carries a 'Current' label, no dates.
    $eras = [
        ['Xonsaroy', 'Back End Developer', 'PHP and Laravel.', true],
        ['Voltiva', 'Chief Technology Officer', null, false],
        ['USOFT', 'Back End Developer', 'Laravel microservices on PostgreSQL, MongoDB, Redis, RabbitMQ and gRPC, shipped in Docker.', false],
        ['TINFIS', 'PHP Laravel Developer', 'E-commerce SaaS marketplace, including its translation module.', false],
        ['NAPA Automotive', 'Business Partner and PHP Developer', null, false],
        ['iOcto', 'PHP Web Developer', null, false],
        ['Uztelecom', 'Laravel Developer', 'SMS mailing back end and localization.', false],
    ];
    $products = [
        ['NextGenBeing', 'AI tutorials and builder tools.', 'https://nextgenbeing.com'],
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
    $base = 'https://portfolio.nextgenbeing.com/';
    $url = $base . 'bekzod';
    $title = 'Bekzod Erkinov - Senior Backend Engineer (Laravel, Flutter, Telegram bots)';
    $desc = 'Bekzod Erkinov is a back-end engineer from Tashkent who builds Laravel back ends, Flutter apps and Telegram bots with Claude and Gemini. Ex-CTO at Voltiva.';
    $ogImage = $base . 'uploads/bekzod-og.png';
    $person = [
        '@context' => 'https://schema.org',
        '@type' => 'Person',
        '@id' => $url . '#person',
        'image' => $ogImage,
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
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta name="author" content="Bekzod Erkinov">
    <meta name="keywords" content="Bekzod Erkinov, Laravel developer, PHP backend engineer, Flutter apps, Telegram bots, AI automation, Tashkent">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#0c0d0f">
    <link rel="canonical" href="{{ $url }}">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%230c0d0f'/%3E%3Ctext x='16' y='24' font-family='Arial Black,Arial' font-weight='900' font-size='22' text-anchor='middle' fill='%23ff5a1f'%3EB%3C/text%3E%3C/svg%3E">
    <meta property="og:site_name" content="Next Gen Being">
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:locale" content="en_US">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Bekzod Erkinov, back-end engineer in Tashkent">
    <meta property="profile:first_name" content="Bekzod">
    <meta property="profile:last_name" content="Erkinov">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $desc }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <script type="application/ld+json">{!! json_encode($person, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}</script>
    <link rel="preload" href="{{ asset('fonts/anybody-var-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <style>
        @font-face{font-family:"Anybody";src:url("{{ asset('fonts/anybody-var-latin.woff2') }}") format("woff2");font-weight:100 900;font-stretch:50% 150%;font-display:swap}

        html{background:#0c0d0f;color-scheme:dark;scroll-padding-top:3.5rem}
        @media(prefers-reduced-motion:no-preference){html{scroll-behavior:smooth}}
        body{margin:0;background:#0c0d0f;font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;-webkit-text-size-adjust:100%}
        .bk{--ink:#0c0d0f;--paper:#ece8df;--mute:#a19d94;--acc:#ff5a1f;--line:rgba(236,232,223,.16);--ease:cubic-bezier(.16,1,.3,1);
            background:var(--ink);color:var(--paper);overflow-x:clip;font-size:1.0625rem;line-height:1.6}
        .bk *{box-sizing:border-box}
        .bk a{color:inherit}
        .bk dl,.bk dd,.bk dt{margin:0}
        .bk :focus-visible{outline:2px solid var(--acc);outline-offset:4px}
        .bk .disp{font-family:"Anybody",ui-sans-serif,system-ui,sans-serif;text-transform:uppercase;letter-spacing:-.015em}
        .bk .wrap{padding-inline:clamp(1rem,4vw,4rem);max-width:112rem;margin-inline:auto}

        /* page-own identity bar under the site nav + progress rule */
        .bk-bar{position:fixed;left:0;right:0;top:0;height:2.5rem;z-index:40;background:var(--ink);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding-inline:clamp(1rem,4vw,4rem)}
        .bk-bar>a{text-decoration:none}
        .bk-bar b{font-size:.95rem;font-weight:800;font-variation-settings:"wdth" 120,"wght" 800;letter-spacing:.02em}
        .bk-bar b i{color:var(--acc);font-style:normal}
        .bk-bar nav{display:flex;gap:1.4rem;font-size:.85rem}
        .bk-bar nav a{text-decoration:none;color:var(--mute);transition:color .2s}
        .bk-bar nav a:hover{color:var(--paper)}
        .bk-rule{position:absolute;left:0;right:0;bottom:-1px;height:3px;background:var(--acc);transform:scaleX(0);transform-origin:0 50%}
        @supports (animation-timeline:scroll()){.bk-rule{animation:bk-rule linear both;animation-timeline:scroll(root)}}
        @keyframes bk-rule{to{transform:scaleX(1)}}
        .bk-top{height:2.5rem}

        /* hero: pinned scene. name -> shatters -> orange iris floods -> "Experience" */
        .bk-pin{position:relative}
        .bk-stage{position:relative;height:calc(100dvh - 2.5rem);min-height:30rem;overflow:hidden;display:flex;flex-direction:column;justify-content:flex-end;gap:2rem;padding-block:1.5rem 2.5rem}
        .bk-glow{position:absolute;left:0;top:0;width:80vmax;height:80vmax;margin:-40vmax 0 0 -40vmax;background:radial-gradient(closest-side,rgba(255,90,31,.34),rgba(255,90,31,.08) 55%,transparent);pointer-events:none;transform:translate(70vw,30vh)}
        .bk-name{position:relative;margin:0;font-weight:800;font-size:21vw;line-height:.86;white-space:nowrap}
        .bk-name .ln{display:block;padding-bottom:.04em}
        .bk-name .ch{display:inline-block;font-variation-settings:"wdth" 92,"wght" 800;animation:bk-in 1s var(--ease) both;animation-delay:calc(var(--i)*50ms + 120ms)}
        .bk-name .ln:nth-child(2) .ch{color:var(--acc)}
        @keyframes bk-in{from{transform:translateY(60%) rotate(var(--r0,6deg));opacity:0}to{transform:none;opacity:1}}
        .bk-foot{position:relative;display:flex;justify-content:space-between;align-items:flex-end;gap:2rem}
        .bk-sub{max-width:30rem;margin:0;font-size:clamp(1.05rem,1.5vw,1.3rem);animation:bk-fade 1s var(--ease) 900ms both}
        .bk-tags{margin:0 4.5rem 0 0;padding:0;list-style:none;text-align:right;font-size:clamp(1.1rem,2.2vw,2rem);font-weight:800;font-variation-settings:"wdth" 110,"wght" 800;line-height:1.1;color:transparent;-webkit-text-stroke:1px rgba(236,232,223,.6);animation:bk-fade 1s var(--ease) 1100ms both}
        .bk-tags li+li{margin-top:.1em}
        @keyframes bk-fade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}
        .bk-iris{position:absolute;inset:0;background:var(--acc);color:var(--ink);display:grid;place-items:center;clip-path:circle(0% at 50% 50%);visibility:hidden}
        .bk-iris span{font-size:13vw;font-weight:900;font-variation-settings:"wdth" 100,"wght" 900;white-space:nowrap;line-height:.9;opacity:0;text-align:center}
        @supports (animation-timeline:scroll()){
            .bk-pin{height:300vh}
            .bk-stage{position:sticky;top:2.5rem}
            .bk-name .ch{translate:0 0;rotate:0deg;animation:bk-in 1s var(--ease) both,bk-scatter linear both;animation-delay:calc(var(--i)*50ms + 120ms),0s;animation-timeline:auto,scroll(root);animation-range:normal,10vh 110vh}
            .bk-sub,.bk-tags{animation:bk-fade 1s var(--ease) 900ms both,bk-gone linear both;animation-timeline:auto,scroll(root);animation-range:normal,0vh 60vh}
            .bk-iris{visibility:visible;animation:bk-iris linear both;animation-timeline:scroll(root);animation-range:70vh 190vh}
            .bk-iris span{animation:bk-irisT linear both;animation-timeline:scroll(root);animation-range:140vh 200vh}
            .bk-glow{animation:bk-gone linear both;animation-timeline:scroll(root);animation-range:40vh 110vh}
        }
        @keyframes bk-scatter{to{translate:var(--dx) var(--dy);rotate:var(--r);opacity:0}}
        @keyframes bk-gone{to{opacity:0;transform:translateY(-30px)}}
        @keyframes bk-iris{to{clip-path:circle(75% at 50% 50%)}}
        @keyframes bk-irisT{from{opacity:0;transform:scale(.9)}to{opacity:1;transform:none}}

        /* eras: company name is the giant sticky word */
        .bk-eras{border-bottom:1px solid var(--line)}
        .bk-era{position:relative;min-height:92vh;border-top:1px solid var(--line);view-timeline-name:--era;view-timeline-axis:block;display:grid}
        .bk-yr{position:sticky;top:3.5rem;align-self:start;height:max-content;grid-area:1/1;margin:0;font-weight:900;font-size:var(--fs);line-height:.84;font-variation-settings:"wdth" 105,"wght" 900;color:transparent;-webkit-text-stroke:1.5px rgba(236,232,223,.38);padding-left:clamp(.5rem,3vw,3rem);user-select:none;pointer-events:none}
        @supports (animation-timeline:view()){.bk-yr{animation:bk-fill linear both;animation-timeline:--era}}
        @keyframes bk-fill{0%,12%{color:transparent}38%,62%{color:rgba(255,90,31,.9);-webkit-text-stroke-color:var(--acc)}88%,100%{color:transparent}}
        .bk-eb{grid-area:1/1;align-self:end;position:relative;z-index:1;padding:0 clamp(1rem,4vw,4rem) clamp(2rem,8vh,5rem);margin-left:auto;width:min(100%,46rem)}
        .bk-eb h2{margin:0 0 .35rem;font-size:clamp(1.9rem,4.6vw,3.6rem);line-height:1;font-weight:800;font-variation-settings:"wdth" 90,"wght" 800}
        .bk-eb .co{margin:0;font-size:clamp(1.2rem,2.2vw,1.7rem);color:var(--acc);font-weight:600}
        .bk-eb .cur{display:inline-block;margin-left:.6rem;padding:.1rem .6rem;border:1px solid var(--acc);border-radius:999px;font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;vertical-align:middle}
        .bk-eb .note{margin:.9rem 0 0;max-width:34rem}
        @supports (animation-timeline:view()){
            .bk-eb>*{animation:bk-rise linear both;animation-timeline:view();animation-range:entry 0% entry 90%}
        }
        @keyframes bk-rise{from{opacity:0;transform:translateY(40px)}to{opacity:1;transform:none}}
        .bk-io .bk-eb>*{opacity:0;transform:translateY(40px);transition:opacity .8s var(--ease),transform .8s var(--ease)}
        .bk-io .bk-eb>*.in{opacity:1;transform:none}
        @media(max-width:767px){.bk-era{min-height:66vh}.bk-eb{margin-left:0}.bk-yr{padding-left:.25rem;font-size:var(--fsm)}.bk-bar nav{gap:.9rem;font-size:.8rem}.bk-bar b{font-size:.82rem}.bk-name{font-size:20.5vw}.bk-tags{display:none}}

        .bk-row.st .d{grid-template-rows:1fr}
        .bk-foot-note{padding-block:2rem;border-top:1px solid var(--line);color:var(--mute);font-size:.9rem}

        /* products */
        .bk-prod{padding-block:clamp(4rem,10vw,8rem)}
        .bk-h{margin:0 0 2rem;font-size:clamp(2rem,5vw,4rem);line-height:.95;font-weight:800;font-variation-settings:"wdth" 100,"wght" 800}
        .bk-row{display:block;border-top:1px solid var(--line);padding-block:1.1rem;text-decoration:none}
        .bk-row:last-child{border-bottom:1px solid var(--line)}
        @supports (animation-timeline:view()){.bk-row{animation:bk-wipe linear both;animation-timeline:view();animation-range:entry 5% entry 75%}}
        @keyframes bk-wipe{from{clip-path:inset(0 100% 0 0)}to{clip-path:inset(0 0 0 0)}}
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
            .bk *{animation:none!important;transition:none!important}
            .bk-rule,.bk-iris,.bk-glow{display:none}
            .bk-pin{height:auto!important}.bk-stage{position:relative!important}
            .bk-row{clip-path:none!important}
            html{scroll-behavior:auto}
            .bk-eb>*{opacity:1!important;transform:none!important}
            
        }
    </style>
</head>
<body>
<main class="bk" id="bk">
    <span id="top"></span>
    <div class="bk-bar"><a href="#top" aria-label="Back to top"><b class="disp">Bekzod <i>Erkinov</i></b></a><nav aria-label="Page sections"><a href="#experience">Experience</a><a href="#products">Products</a><a href="#stack">Stack</a></nav><div class="bk-rule" aria-hidden="true"></div></div>
    <div class="bk-top" aria-hidden="true"></div>

    <section class="bk-pin" id="bk-hero">
        <div class="bk-stage wrap">
            <div class="bk-glow" id="bk-glow" aria-hidden="true"></div>
            <h1 class="bk-name disp" aria-label="Bekzod Erkinov">
                @php
                    $i = 0;
                    // deterministic scatter vectors (no randomness between renders)
                    $sc = fn ($n, $m) => (((($n * 7919 + 13) % 200) - 100) / 100) * $m;
                @endphp
                @foreach (['Bekzod', 'Erkinov'] as $word)
                    <span class="ln" aria-hidden="true">@foreach (mb_str_split($word) as $c)<span class="ch" style="--i:{{ $i }};--dx:{{ round($sc($i, 55)) }}vw;--dy:{{ round($sc($i + 5, 70)) }}vh;--r:{{ round($sc($i + 9, 160)) }}deg;--r0:{{ round($sc($i + 3, 12)) }}deg">{{ $c }}</span>@php $i++; @endphp@endforeach</span>
                @endforeach
            </h1>
            <div class="bk-foot">
                <p class="bk-sub">Back-end engineer in Tashkent. I build Laravel back ends, Flutter apps and Telegram bots that use Claude and Gemini.</p>
                <ul class="bk-tags disp" aria-hidden="true"><li>Laravel</li><li>Flutter</li><li>Telegram bots</li><li>Claude + Gemini</li></ul>
            </div>
            <div class="bk-iris" aria-hidden="true"><span class="disp">Experience</span></div>
        </div>
    </section>

    <section class="bk-eras" id="experience" aria-label="Experience">
        @foreach ($eras as [$company, $title, $note, $current])
            @php
                $words = explode(' ', strtoupper($company));
                $longest = max(array_map('strlen', $words));
                $fs = round(min(23, 88 / max(1, $longest * 0.95)), 1);
            @endphp
            <article class="bk-era" style="--fs:{{ $fs }}vw;--fsm:{{ round(min(30, $fs * 1.3), 1) }}vw">
                <p class="bk-yr disp" aria-hidden="true">{!! implode('<br>', array_map('e', $words)) !!}</p>
                <div class="bk-eb">
                    <h2 class="disp">{{ $title }}</h2>
                    <p class="co">{{ $company }}@if ($current) <span class="cur">Current</span>@endif</p>
                    @if ($note)<p class="note">{{ $note }}</p>@endif
                </div>
            </article>
        @endforeach
    </section>

    <section class="bk-prod wrap" id="products" aria-labelledby="bk-own">
        <h2 id="bk-own" class="bk-h disp">Own products</h2>
        @foreach ($products as [$name, $desc, $href])
            @if ($href)
                <a class="bk-row" href="{{ $href }}"><span class="t"><span class="n disp">{{ $name }}</span><span class="ar" aria-hidden="true">&#8599;</span></span><span class="d"><p>{{ $desc }}</p></span></a>
            @else
                <div class="bk-row st"><span class="t"><span class="n disp">{{ $name }}</span></span><span class="d"><p>{{ $desc }}</p></span></div>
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

    <section class="wrap bk-facts" id="stack" aria-label="Skills, education and languages">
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
                <dt>Languages</dt><dd>Uzbek (native), Russian (working), English (IELTS 6.0 overall, self-reported)</dd>
            </dl>
        </div>
    </section>

    <section class="bk-end wrap" aria-label="Profiles">
        <a href="https://www.linkedin.com/in/bekzod-erkinov-a528b8149" rel="me noopener" target="_blank" class="disp">LinkedIn <span aria-hidden="true">&#8599;</span></a>
        <a href="https://github.com/iBekzod" rel="me noopener" target="_blank" class="disp">GitHub <span aria-hidden="true">&#8599;</span></a>
    </section>
    <footer class="bk-foot-note wrap">&copy; {{ date('Y') }} Bekzod Erkinov. Tashkent.</footer>
</main>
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

    /* Hero: letters stretch toward the pointer, light follows it; idle drift when untouched. Runs only while the stage is on screen. */
    var stage = document.querySelector('.bk-stage');
    var glow = document.getElementById('bk-glow');
    var chars = stage ? Array.prototype.slice.call(stage.querySelectorAll('.ch')) : [];
    if (!chars.length || reduce) return;
    var px = 0, py = 0, lastMove = -1e5, raf = 0, visible = false, rects = [];
    function measure() { rects = chars.map(function (c) { var r = c.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; }); }
    function frame(t) {
        raf = 0; if (!visible) return;
        var live = t - lastMove < 1800, w = window.innerWidth, h = window.innerHeight;
        if (!live) { px = w * (0.5 + 0.38 * Math.sin(t / 2600)); py = h * (0.5 + 0.25 * Math.sin(t / 1900 + 1)); }
        measure();
        for (var i = 0; i < chars.length; i++) {
            var dx = rects[i].x - px, dy = rects[i].y - py, k = Math.max(0, 1 - Math.sqrt(dx * dx + dy * dy) / (w * 0.22));
            chars[i].style.fontVariationSettings = '"wdth" ' + (88 + k * 34).toFixed(1) + ',"wght" ' + (800 + k * 100).toFixed(0);
        }
        glow.style.transform = 'translate(' + px.toFixed(0) + 'px,' + (py - 100).toFixed(0) + 'px)';
        raf = requestAnimationFrame(frame);
    }
    stage.addEventListener('pointermove', function (e) { px = e.clientX; py = e.clientY; lastMove = performance.now(); }, { passive: true });
    new IntersectionObserver(function (es) { visible = es[0].isIntersecting; if (visible && !raf) raf = requestAnimationFrame(frame); }).observe(stage);
})();
</script>
</body>
</html>
