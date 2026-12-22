<!DOCTYPE html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
{{-- Standalone page: own head, no site layout, no Alpine/Livewire/cookie/help widgets, no external CDN. --}}
@php
    $url = 'https://portfolio.nextgenbeing.com/';
    $title = 'Folia - CV’ingni yukla, AI sayting yig‘adi';
    $desc = 'CV’ni yukla, AI uni jonli profil sahifasiga yig‘adi, o‘zing manzil tanlaysan: portfolio.nextgenbeing.com/sizning-ism. Ilova tez orada.';
    $og = $url . 'profile-landing/og.jpg';
    $a = fn ($f) => asset('profile-landing/' . $f);
    $ld = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => 'Folia',
        'url' => $url,
        'inLanguage' => 'uz',
        'description' => $desc,
    ];
@endphp
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#0c0d0f">
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Folia">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ $og }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:locale" content="uz_UZ">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $desc }}">
    <meta name="twitter:image" content="{{ $og }}">
    <link rel="icon" type="image/svg+xml" href="{{ $a('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ $a('apple-touch-icon.png') }}">
    <link rel="preload" href="{{ $a('Unbounded-800-clean.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ $a('Onest-500.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" as="image" href="{{ $a('poster.webp') }}">
    <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <style>
        @font-face{font-family:"Unbounded";src:url("{{ $a('Unbounded-800-clean.woff2') }}") format("woff2");font-weight:800;font-display:swap}
        @font-face{font-family:"Onest";src:url("{{ $a('Onest-500.woff2') }}") format("woff2");font-weight:500;font-display:swap}
        @font-face{font-family:"Onest";src:url("{{ $a('Onest-700.woff2') }}") format("woff2");font-weight:700;font-display:swap}
        @font-face{font-family:"JetBrains Mono";src:url("{{ $a('JetBrainsMono-500.woff2') }}") format("woff2");font-weight:500;font-display:swap}
        :root{--ink:#0c0d0f;--s1:#15171a;--s2:#1d2024;--paper:#ece8df;--mute:#9a978f;--sig:#ff5a1f;--line:rgba(236,232,223,.14)}
        *{box-sizing:border-box}
        html{overflow-x:clip;background:var(--ink);-webkit-text-size-adjust:100%;scroll-behavior:smooth}
        body{margin:0;min-height:100vh;color:var(--paper);background:var(--ink);font:500 1rem/1.55 "Onest",ui-sans-serif,system-ui,sans-serif;overflow-x:hidden}
        a{color:inherit}
        .d{font-family:"Unbounded","Onest",ui-sans-serif,sans-serif;font-weight:800;text-transform:uppercase;letter-spacing:-.02em;line-height:.98}
        .m{font-family:"JetBrains Mono",ui-monospace,Menlo,monospace;font-weight:500}
        .sig{color:var(--sig)}
        /* grain + glow so the dark is not flat */
        body::before{content:"";position:fixed;inset:0;pointer-events:none;z-index:0;background:radial-gradient(60% 40% at 78% 18%,rgba(255,90,31,.16),transparent 70%),radial-gradient(50% 40% at 8% 70%,rgba(236,232,223,.05),transparent 70%)}
        .pg{overflow-x:clip;position:relative;z-index:1;max-width:1240px;margin:0 auto;padding:max(18px,env(safe-area-inset-top)) 20px 28px;display:grid;gap:36px}
        .top{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:.78rem}
        .logo{font-size:1.15rem;text-decoration:none}
        .soon{display:inline-flex;align-items:center;gap:.55rem;border:1px solid var(--line);border-radius:99px;padding:.4rem .85rem;color:var(--paper);background:rgba(21,23,26,.7);letter-spacing:.08em;text-transform:uppercase}
        .soon i{width:.5rem;height:.5rem;border-radius:50%;background:var(--sig);box-shadow:0 0 0 0 rgba(255,90,31,.7);animation:pulse 2s infinite}
        @keyframes pulse{70%{box-shadow:0 0 0 .6rem rgba(255,90,31,0)}100%{box-shadow:0 0 0 0 rgba(255,90,31,0)}}
        h1{margin:0;font-size:clamp(2.35rem,11.4vw,4.1rem)}
        h1 .q{display:inline-block;color:var(--sig);transform:rotate(8deg)}
        .lead{margin:1rem 0 0;max-width:34ch;color:#c9c5bb;font-size:1.05rem}
        /* layered stage */
        .stage{position:relative;width:min(78vw,340px);aspect-ratio:9/16;margin:6px auto 22px;perspective:1100px}
        .rig{position:absolute;inset:0;transform-style:preserve-3d;transition:transform .25s ease-out;transform:rotateY(-9deg) rotateX(3deg)}
        .ghost{position:absolute;inset:0;border-radius:26px;overflow:hidden;border:1px solid var(--line);background:var(--s1);box-shadow:0 30px 60px rgba(0,0,0,.55)}
        .ghost img{width:100%;height:100%;object-fit:cover;display:block;opacity:.8}
        .g1{transform:translate3d(-34%,5%,-120px) rotate(-7deg) scale(.86)}
        .g2{transform:translate3d(36%,-4%,-70px) rotate(6deg) scale(.9)}
        .g3{transform:translate3d(-14%,-9%,-190px) rotate(-2deg) scale(.8);opacity:.55}
        .main{position:absolute;inset:0;border-radius:26px;overflow:hidden;background:#000;transform:translateZ(30px);border:1px solid rgba(236,232,223,.25);box-shadow:0 40px 80px rgba(0,0,0,.65),0 0 0 6px #050506,0 0 70px rgba(255,90,31,.22)}
        .main video{width:100%;height:100%;object-fit:cover;display:block}
        .snd{position:absolute;right:10px;bottom:10px;z-index:3;display:flex;align-items:center;gap:.4rem;border:1px solid rgba(236,232,223,.3);background:rgba(12,13,15,.78);color:var(--paper);border-radius:99px;padding:.5rem .8rem;font:500 .74rem "JetBrains Mono",monospace;cursor:pointer;backdrop-filter:blur(6px)}
        .snd:hover,.snd:focus-visible{border-color:var(--sig);outline:none}
        .snd svg{width:1rem;height:1rem;fill:currentColor}
        .snd .on{display:none}.snd[aria-pressed=true] .on{display:block}.snd[aria-pressed=true] .off{display:none}
        .tag{position:absolute;left:-5%;bottom:13%;transform:translateZ(80px) rotate(-6deg);background:var(--sig);color:#0c0d0f;padding:.35rem .7rem;font-size:.7rem;letter-spacing:.06em;border-radius:6px;box-shadow:0 10px 24px rgba(255,90,31,.35);z-index:2;white-space:nowrap}
        /* steps = one signal line, not cards */
        .rail{position:relative;margin:0;padding:0 0 0 2.6rem;list-style:none;display:grid;gap:1.7rem}
        .rail::before{content:"";position:absolute;left:.78rem;top:.4rem;bottom:.4rem;width:2px;background:linear-gradient(var(--sig),rgba(255,90,31,.15))}
        .rail li{position:relative}
        .rail .n{position:absolute;left:-2.6rem;top:.1rem;width:1.6rem;height:1.6rem;border-radius:50%;background:var(--ink);border:2px solid var(--sig);display:grid;place-items:center;font-size:.62rem;color:var(--sig)}
        .rail h2{margin:0 0 .3rem;font-size:1.28rem}
        .rail p{margin:0;color:#c9c5bb;max-width:38ch}
        .addr{display:block;overflow-x:auto;white-space:nowrap;margin:0;padding:1rem 1.1rem;background:var(--s1);border:1px solid var(--line);border-radius:14px;font-size:clamp(.78rem,3.7vw,1.05rem);color:#c9c5bb;scrollbar-width:none}
        .addr b{color:var(--sig);font-weight:500;border-bottom:2px solid var(--sig)}
        .addr em{display:inline-block;width:.55em;height:1.1em;margin-left:2px;vertical-align:-.18em;background:var(--sig);animation:blink 1.1s steps(2) infinite}
        @keyframes blink{50%{opacity:0}}
        .addr-l{margin:.5rem .2rem 0;font-size:.78rem;color:var(--mute)}
        .foot{display:flex;flex-wrap:wrap;gap:.6rem 1.4rem;justify-content:space-between;border-top:1px solid var(--line);padding-top:1.1rem;font-size:.85rem;color:var(--mute)}
        .foot a{color:var(--paper);text-decoration:none;border-bottom:1px solid var(--sig)}
        .foot a:hover,.foot a:focus-visible{color:var(--sig);outline:none}
        .sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
        @media(min-width:900px){
            .pg{grid-template-columns:1.05fr .95fr;column-gap:64px;row-gap:0;padding:28px 48px 36px;min-height:100vh;align-content:start}
            .top,.foot{grid-column:1/-1}
            .copy{grid-column:1;grid-row:2;align-self:center;display:grid;gap:2.2rem;padding:2rem 0}
            .stagewrap{grid-column:2;grid-row:2;display:grid;place-items:center;padding:1.5rem 0}
            .stage{width:min(30vw,380px);margin:0}
            h1{font-size:clamp(3rem,4.6vw,4.6rem)}
        }
        @media(max-width:899px){.copy{display:contents}.stagewrap{order:2}.h{order:1}.rail{order:3}.addrw{order:4}.top{order:0}.foot{order:5}.pg{display:flex;flex-direction:column}}
        @media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important}}
    </style>
</head>
<body>
<div class="pg" id="top">
    <header class="top">
        <a class="logo d" href="{{ $url }}" aria-label="Folia"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 312 100" height="34" width="106" aria-hidden="true" focusable="false"><g transform="translate(0 0)"><path fill="#f4f3ee" d="M24 14 H60 L76 30 H40 V46 H64 V62 H40 V86 H24 Z"/><path fill="#ff6a2b" d="M60 14 L76 30 H60 Z"/></g><g transform="translate(126 6.600000000000001) scale(0.62)"><g fill="none" stroke="#f4f3ee" stroke-width="11" stroke-linecap="round" stroke-linejoin="round"><path transform="translate(0 0)" d="M16 100 V32 A22 22 0 0 1 38 10"/><path transform="translate(0 0)" d="M0 40 H36"/><path transform="translate(69 0)" d="M0 70 A30 30 0 1 1 60 70 A30 30 0 1 1 0 70"/><path transform="translate(162 0)" d="M0 10 V100"/><path transform="translate(195 0)" d="M0 40 V100"/><path transform="translate(228 0)" d="M0 70 A30 30 0 1 1 60 70 A30 30 0 1 1 0 70"/><path transform="translate(228 0)" d="M60 40 V100"/></g><circle cx="195" cy="12" r="6.82" fill="#ff6a2b" stroke="none"/></g></svg></a>
        <span class="soon m"><i aria-hidden="true"></i>Tez orada: veb, Android va iOS</span>
    </header>

    <main class="copy">
        <div class="h">
            <h1 class="d">CV’ing hali PDF’dami<span class="q">?</span></h1>
            <p class="lead">CV’ni yukla. AI uni jonli profil sahifasiga yig‘adi. Havolani o‘zing tanlaysan.</p>
        </div>

        <ol class="rail">
            <li><span class="n m" aria-hidden="true">1</span><h2 class="d">CV’ni yukla.</h2><p>PDF, rasm yoki oddiy matn. Ism, lavozim va tajriba maydonlarga ajraladi.</p></li>
            <li><span class="n m" aria-hidden="true">2</span><h2 class="d">AI yig‘adi.</h2><p>Natijani chatda to‘g‘rilaysan: nimani qoldirish, nimani o‘zgartirish o‘zingda.</p></li>
            <li><span class="n m" aria-hidden="true">3</span><h2 class="d">Manzil tanla.</h2><p>Sahifang manzili ism bilan. Tayyor bo‘lgach havola, QR va PDF chiqadi.</p></li>
        </ol>

        <div class="addrw">
            <p class="addr m" aria-label="Namuna manzil: portfolio.nextgenbeing.com/sizning-ism">portfolio.nextgenbeing.com/<b>sizning-ism</b><em aria-hidden="true"></em></p>
            <p class="addr-l m">Manzil namunasi. Ilova chiqqach o‘zing tanlaysan.</p>
        </div>
    </main>

    <section class="stagewrap" aria-label="Qisqa video">
        <div class="stage" id="stage">
            <div class="rig" id="rig">
                <div class="ghost g3"><img src="{{ $a('frame-03-slug.webp') }}" alt="" width="540" height="960" loading="lazy"></div>
                <div class="ghost g1"><img src="{{ $a('frame-01-hook.webp') }}" alt="" width="540" height="960" loading="lazy"></div>
                <div class="ghost g2"><img src="{{ $a('frame-04-havola.webp') }}" alt="" width="540" height="960" loading="lazy"></div>
                <div class="main">
                    <video id="v" muted loop playsinline autoplay preload="metadata" poster="{{ $a('poster.webp') }}" aria-label="Folia: CV’dan jonli profil sahifasigacha, 18 soniya">
                        <source src="{{ $a('promo.mp4') }}" type="video/mp4">
                    </video>
                    <button class="snd" id="snd" type="button" aria-pressed="false" aria-label="Ovozni yoqish">
                        <svg class="off" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9v6h4l5 5V4L7 9H3zm13.6 3 2.4-2.4-1.4-1.4-2.4 2.4-2.4-2.4-1.4 1.4 2.4 2.4-2.4 2.4 1.4 1.4 2.4-2.4 2.4 2.4 1.4-1.4z"/></svg>
                        <svg class="on" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9v6h4l5 5V4L7 9H3zm11.5 3A4.5 4.5 0 0 0 12 8v8a4.5 4.5 0 0 0 2.5-4zM12 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg>
                        <span id="sndl">Ovoz</span>
                    </button>
                </div>
                <span class="tag m">Tez orada</span>
            </div>
        </div>
    </section>

    <footer class="foot m">
        <span>© Folia, NextGenBeing</span>
        <a href="{{ url('/bekzod') }}">Men kimman: /bekzod</a>
    </footer>
</div>
<script>
(function(){
    var v=document.getElementById('v'),b=document.getElementById('snd'),l=document.getElementById('sndl'),rig=document.getElementById('rig'),st=document.getElementById('stage');
    var reduce=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
    if(reduce){v.removeAttribute('autoplay');v.pause()}
    b.addEventListener('click',function(){
        var on=v.muted;v.muted=!on;b.setAttribute('aria-pressed',on?'true':'false');
        b.setAttribute('aria-label',on?'Ovozni o‘chirish':'Ovozni yoqish');l.textContent=on?'Ovoz yoqilgan':'Ovoz';
        if(on){v.currentTime=0}
        if(v.paused){var p=v.play();if(p&&p.catch)p.catch(function(){})}
    });
    if(!reduce&&window.matchMedia('(hover:hover)').matches){
        st.addEventListener('pointermove',function(e){var r=st.getBoundingClientRect(),x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;rig.style.transform='rotateY('+(-9+x*16)+'deg) rotateX('+(3-y*10)+'deg)'});
        st.addEventListener('pointerleave',function(){rig.style.transform=''});
    }
    if(!reduce&&'IntersectionObserver' in window){new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){var p=v.play();if(p&&p.catch)p.catch(function(){})}else{v.pause()}})},{threshold:.2}).observe(v)}
})();
</script>
</body>
</html>
