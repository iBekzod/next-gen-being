/**
 * home-motion.js  –  Tasteful motion for the NextGenBeing landing page (#171)
 *
 * Strategy
 * --------
 * • The hero already has CSS `ngb-reveal` / `ngbRise` for load animations and
 *   an IntersectionObserver-driven `ngb-io` system for scroll reveals.
 * • This module layers *additional* polish on top:
 *     1. Staggered per-card reveal for post article cards in the Featured section.
 *     2. Staggered reveal for category / grid cards.
 *     3. Smooth hover lift on article cards and feature cards (CSS injection).
 *     4. Trust block fade-up on scroll.
 *
 * Rules
 * -----
 * • animate transform / opacity ONLY  →  no layout shift, GPU-composited.
 * • `prefers-reduced-motion: reduce`  →  all animations skipped.
 * • Only runs on `#ngb-landing` (home page guard).
 * • Tree-shaken: only `animate` + `inView` imported from motion.
 */

import { animate, inView, scroll, stagger } from 'motion';

(function ngbHomeMotion() {
    // -----------------------------------------------------------------------
    // Guard: home page only
    // -----------------------------------------------------------------------
    const landing = document.getElementById('ngb-landing');
    if (!landing) return;

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // -----------------------------------------------------------------------
    // 1. Staggered article card reveal (Featured Articles section)
    // -----------------------------------------------------------------------
    function initArticleCards() {
        const cards = landing.querySelectorAll('section article');
        if (!cards.length) return;

        if (reduced) {
            cards.forEach(function (el) { el.style.opacity = '1'; el.style.transform = 'none'; });
            return;
        }

        cards.forEach(function (card, i) {
            card.style.opacity = '0';
            card.style.transform = 'translateY(22px)';
            card.style.willChange = 'transform, opacity';

            inView(card, function () {
                animate(
                    card,
                    { opacity: [0, 1], transform: ['translateY(22px)', 'none'] },
                    { duration: 0.55, delay: (i % 4) * 0.1, easing: [0.16, 1, 0.3, 1] }
                );
                setTimeout(function () { card.style.willChange = 'auto'; }, 900);
                return function () {}; // one-shot
            }, { amount: 0.12 });
        });
    }

    // -----------------------------------------------------------------------
    // 2. Staggered category / grid card reveal
    // -----------------------------------------------------------------------
    function initGridCards() {
        if (reduced) return;

        // Category cards (.grid.md:grid-cols-3 > div) and feature cards (#features .group)
        var selectors = [
            'section .grid > div.group',
            '#features .group',
        ];
        var seen = new WeakSet();

        selectors.forEach(function (sel) {
            landing.querySelectorAll(sel).forEach(function (card, i) {
                if (seen.has(card)) return;
                seen.add(card);

                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.willChange = 'transform, opacity';

                inView(card, function () {
                    animate(
                        card,
                        { opacity: [0, 1], transform: ['translateY(20px)', 'none'] },
                        { duration: 0.5, delay: (i % 3) * 0.09, easing: [0.16, 1, 0.3, 1] }
                    );
                    setTimeout(function () { card.style.willChange = 'auto'; }, 800);
                    return function () {};
                }, { amount: 0.1 });
            });
        });
    }

    // -----------------------------------------------------------------------
    // 3. "Why readers stay" numbered feature items — stagger on scroll
    // -----------------------------------------------------------------------
    function initFeatureItems() {
        if (reduced) return;

        landing.querySelectorAll('section .group.relative.pb-1').forEach(function (item, i) {
            item.style.opacity = '0';
            item.style.transform = 'translateY(16px)';
            item.style.willChange = 'transform, opacity';

            inView(item, function () {
                animate(
                    item,
                    { opacity: [0, 1], transform: ['translateY(16px)', 'none'] },
                    { duration: 0.48, delay: (i % 3) * 0.08, easing: [0.16, 1, 0.3, 1] }
                );
                setTimeout(function () { item.style.willChange = 'auto'; }, 750);
                return function () {};
            }, { amount: 0.12 });
        });
    }

    // -----------------------------------------------------------------------
    // 4. Trust / authority icon blocks — fade up on scroll
    // -----------------------------------------------------------------------
    function initTrustBlocks() {
        if (reduced) return;

        landing.querySelectorAll('.mt-16.pt-12 .text-center').forEach(function (block, i) {
            block.style.opacity = '0';
            block.style.transform = 'translateY(14px)';
            block.style.willChange = 'transform, opacity';

            inView(block, function () {
                animate(
                    block,
                    { opacity: [0, 1], transform: ['translateY(14px)', 'none'] },
                    { duration: 0.5, delay: i * 0.1, easing: [0.16, 1, 0.3, 1] }
                );
                setTimeout(function () { block.style.willChange = 'auto'; }, 850);
                return function () {};
            }, { amount: 0.2 });
        });
    }

    // -----------------------------------------------------------------------
    // 5. Hover micro-states — injected once as a <style> tag (zero runtime cost)
    // -----------------------------------------------------------------------
    function injectHoverStyles() {
        if (document.getElementById('ngb-motion-hover-styles')) return;
        var style = document.createElement('style');
        style.id = 'ngb-motion-hover-styles';
        style.textContent = [
            /* Post/article card lift */
            '#ngb-landing section article {',
            '  transition: transform 0.28s cubic-bezier(.2,.9,.2,1), box-shadow 0.28s;',
            '}',
            '#ngb-landing section article:hover {',
            '  transform: translateY(-3px);',
            '  box-shadow: 0 10px 28px rgba(0,0,0,0.10);',
            '}',
            /* Dark-bg feature cards glow on hover */
            '#ngb-landing #features .group {',
            '  transition: transform 0.28s cubic-bezier(.2,.9,.2,1), border-color 0.28s, box-shadow 0.28s;',
            '}',
            '#ngb-landing #features .group:hover {',
            '  transform: translateY(-2px);',
            '  box-shadow: 0 8px 24px rgba(96,130,255,0.18);',
            '}',
            /* Policy/legal link cards (reinforce Tailwind hover) */
            '#ngb-landing a.group.block.rounded-2xl {',
            '  transition: transform 0.28s cubic-bezier(.2,.9,.2,1), box-shadow 0.28s, border-color 0.28s;',
            '}',
            /* Reduced-motion override */
            '@media (prefers-reduced-motion: reduce) {',
            '  #ngb-landing section article,',
            '  #ngb-landing #features .group,',
            '  #ngb-landing a.group.block.rounded-2xl {',
            '    transition: none !important;',
            '    transform: none !important;',
            '  }',
            '}',
        ].join('\n');
        document.head.appendChild(style);
    }


    // -----------------------------------------------------------------------
    // 6. Hero polish (#171 v2): underline draw, scroll-linked hero fade,
    //    count-up metric, magnetic CTA, page progress bar, h2 word reveal.
    //    All transform/opacity only; skipped entirely under reduced motion.
    // -----------------------------------------------------------------------
    function initHeroPolish() {
        if (reduced) return;
        var hero = document.getElementById('product-overview');
        var ease = [0.16, 1, 0.3, 1];

        // Underline that draws under the accent word (scaleX, no layout).
        var word = landing.querySelector('.ngb-word');
        if (word) {
            var line = document.createElement('span');
            line.setAttribute('aria-hidden', 'true');
            line.style.cssText = 'position:absolute;left:0;right:0;bottom:-0.06em;height:0.07em;border-radius:99px;background:var(--signal);opacity:.85;transform:scaleX(0);transform-origin:left center;pointer-events:none';
            word.appendChild(line);
            animate(line, { transform: ['scaleX(0)', 'scaleX(1)'] }, { duration: 0.9, delay: 0.9, easing: ease });
        }

        // Scroll-linked hero content: drifts up and fades as it leaves.
        if (hero) {
            var inner = hero.querySelector('.max-w-4xl');
            if (inner) {
                inner.style.willChange = 'transform, opacity';
                scroll(
                    animate(inner, { transform: ['translateY(0px)', 'translateY(-48px)'], opacity: [1, 0.15] }, { easing: 'linear' }),
                    { target: hero, offset: ['start start', 'end start'] }
                );
            }
        }

        // Reading-progress bar (scaleX, fixed, compositor only).
        var bar = document.createElement('div');
        bar.setAttribute('aria-hidden', 'true');
        bar.style.cssText = 'position:fixed;top:0;left:0;right:0;height:2px;z-index:60;background:linear-gradient(90deg,oklch(0.6 0.2 255),oklch(0.65 0.22 300));transform:scaleX(0);transform-origin:left center;pointer-events:none';
        document.body.appendChild(bar);
        scroll(animate(bar, { transform: ['scaleX(0)', 'scaleX(1)'] }, { easing: 'linear' }));

        // Count-up for the "deep-dives published" number.
        var num = landing.querySelector('.ngb-metric b');
        if (num) {
            var target = parseInt(num.textContent.replace(/[^0-9]/g, ''), 10);
            if (target > 1) {
                var fmt = new Intl.NumberFormat('en-US');
                num.style.fontVariantNumeric = 'tabular-nums';
                num.style.display = 'inline-block';
                num.style.minWidth = num.getBoundingClientRect().width + 'px';
                animate(0, target, {
                    duration: 1.4, delay: 0.7, easing: ease,
                    onUpdate: function (v) { num.textContent = fmt.format(Math.round(v)); },
                });
            }
        }

        // Magnetic primary CTA (fine pointers only).
        if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            var cta = landing.querySelector('.ngb-cta');
            if (cta) {
                cta.addEventListener('pointermove', function (e) {
                    var r = cta.getBoundingClientRect();
                    var x = (e.clientX - (r.left + r.width / 2)) * 0.18;
                    var y = (e.clientY - (r.top + r.height / 2)) * 0.28;
                    cta.style.transform = 'translate(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px)';
                });
                cta.addEventListener('pointerleave', function () { cta.style.transform = ''; });
            }
        }

        // Section headings: words rise in one by one.
        landing.querySelectorAll('section h2').forEach(function (h) {
            if (h.children.length || !h.textContent.trim()) return;
            var words = h.textContent.trim().split(/\s+/);
            h.setAttribute('aria-label', words.join(' '));
            h.textContent = '';
            var spans = words.map(function (w, i) {
                var sp = document.createElement('span');
                sp.setAttribute('aria-hidden', 'true');
                sp.textContent = w + (i < words.length - 1 ? ' ' : '');
                sp.style.cssText = 'display:inline-block;opacity:0;transform:translateY(0.5em)';
                h.appendChild(sp);
                return sp;
            });
            inView(h, function () {
                animate(spans, { opacity: [0, 1], transform: ['translateY(0.5em)', 'none'] },
                    { duration: 0.6, delay: stagger(0.045), easing: ease });
                return function () {};
            }, { amount: 0.4 });
        });
    }

    // -----------------------------------------------------------------------
    // Boot — wait for DOM, then a rAF so first paint is never blocked
    // -----------------------------------------------------------------------
    function boot() {
        injectHoverStyles();
        requestAnimationFrame(function () {
            initArticleCards();
            initGridCards();
            initFeatureItems();
            initTrustBlocks();
            initHeroPolish();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}());
