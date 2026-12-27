# Steelhouse (strength gym site) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs and Oswald + Onest from Google Fonts (both have Cyrillic). Dark steel palette: bg #121314, raised #1a1c1d, line #34373a, ink #ebeae6, muted #a5a49f, one accent #f26a21 with #141414 text on it. All corners square. Sections: fixed nav, hero with a huge end-on barbell plate, pinned barbell-loading stage, horizontal week of programming, coaches accordion, plans as full-width bands, timetable with day tabs, join form on an accent band, footer."

## 2. Hero plate
"Draw one end-on 20 kg plate as an SVG (circles for rim, face, hub, hole; brand text on a circle with textPath). Wrap it in a div and scrub its rotation from 0 to 100 degrees over the hero scroll. Headline: three lines, the middle word outlined with -webkit-text-stroke. Lines rise in with yPercent on load."

## 3. The bar gets loaded
"Pin a 100dvh stage (end = innerHeight * 3.4, scrub 0.5, invalidateOnRefresh). Side-view SVG barbell: bar, centre knurl, collars, sleeves. Build three pairs of 30 px plates with JS. A GSAP timeline: for each step slide one left and one right plate in from the sides, tween a counter object from 20 to 60, 100, 140 and write it to the big number in onUpdate, swap the four captions, and highlight the matching tick (20 / 60 / 100 / 140). Default CSS shows the finished state; add an 'anim' class from JS only when GSAP loaded and motion is allowed."

## 3b. Mobile crop
"Below 760 px set the SVG viewBox to '170 0 860 380' so the plates read larger; restore the full viewBox above that."

## 4. Week of programming
"Six panels in a CSS grid by default (vertical stack). With gsap.matchMedia at min-width 900 px add a 'pan' class that turns the track into a flex row, then pin the section and tween x to minus (scrollWidth minus clientWidth) with function values and invalidateOnRefresh. Add a 3 px progress line that scales on X. Outlined day names (MON, TUE...) over an orange lift name and four short lines of work."

## 5. Coaches accordion
"Four coach names in huge Oswald, one open at a time. Each is a real button with aria-expanded and aria-controls. Open and close by animating grid-template-rows between 0fr and 1fr. The plus becomes a minus with a rotated pseudo-element. Name nudges right on hover, only for hover:hover pointers."

## 6. Plans and timetable
"Plans as three full-width bands (name, price, inclusions, button), the middle one filled with the accent. Timetable: a tablist of Mon to Sat, one tabpanel per day split into Morning, Midday and Evening groups; arrow keys, Home and End move between tabs; open on today's tab. Without JS every day shows."

## 7. Join form
"Name, email and goal with visible labels, hint text, and inline error messages (role=alert). Validate on blur and on submit, focus the first invalid field, then swap the form for a confirmation panel. The demo sends nothing."

## Customisation prompts
- "Rename the club, change the accent to blue, keep every other rule."
- "Swap barbell plates for kettlebells or rowing machines and rewrite the four captions."
- "Add a Russian or Uzbek version of all copy; fonts already cover Cyrillic."
- "Connect the join form to my booking tool."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows the finished 140 kg bar, a stacked week and every caption.
- Replace the fictional name, coaches, prices, hours and address; connect the form (it sends nothing).
- Run Lighthouse on mobile and test on a real phone and Safari.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
