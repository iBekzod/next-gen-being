# Tilo (Swiss poster language school) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, Onest from Google Fonts (Latin and Cyrillic), no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs and Onest (400 to 900) from Google Fonts. Light Swiss poster look: paper #f3f2ed, ink #12141a, three flat colour blocks only: cobalt #1c3dff, sun #ffc72c, tomato #ee4b2b. Radius 0, no gradients, no shadows, 2px ink rules. Sections: fixed nav, pinned hero, level ladder, sticky-stack of course formats, three-language band, working level test, price rows, booking form, oversized footer wordmark. Build the static layout first; add the class 'motion' to <html> from JS only when GSAP loaded and reduced motion is off, and put every pin and absolute stack behind that class."

## 2. Pinned hello stack
"Split hero: headline left, a column of seven colour blocks right (Hello, Salom, Privet in Cyrillic, Hallo, Hola, Bonjour, Ciao), each with the language name top left and the word huge bottom left. Pin the hero with end = innerHeight * 3.4 as a function and invalidateOnRefresh. One scrubbed timeline: each block fromTo yPercent 100 to 0 over 1 unit with 0.3 hold, and its word moves from xPercent -16 to 0. Without the motion class the blocks render as a plain two-column grid."

## 3. Level ladder
"Six columns A1 to C2 with increasing heights (CSS variable --h). Each column has a .lv-fill child that scales from scaleY 0 to 1 with transform-origin bottom. Pin the section; in onUpdate compute index = min(5, floor(progress * 6)) and toggle an 'on' class on the matching description and column. Colour A cobalt, B sun, C tomato. In the static layout all six descriptions are listed."

## 4. Sticky stack of formats
"Three full-viewport blocks (Group, One to one, Intensive). Pin every card except the last with start 'top top', endTrigger the last card, pinSpacing false. Scale the inner block to 0.92 as the next card arrives (trigger = next card, start 'top bottom', end 'top top', scrub). Never pin and transform the same element. Ascending z-index."

## 5. Three-language band
"Three huge lines (English, Uzbek, Russian) set with lang attributes. Scrub each line xPercent between -5 and 5 in alternating directions as the section crosses the viewport; the section uses overflow: clip."

## 6. Level test
"A form with a fieldset and legend per question, radio inputs inside styled labels (inputs stay focusable, opacity 0). Five English questions from A1 to C1. Next without an answer shows an inline role=alert message. Score 0 to 5 maps to A1, A1, A2, B1, B2, C1. Show the level on a colour block, a one line description, a suggested format and a 'Take it again' button. Move focus to the result."

## 7. Prices and booking form
"Three price rows with a colour fill that scales up on hover (hover media query only). A booking form with label above input, inline errors tied with aria-describedby and aria-invalid, a sending state on the button and a success panel. It sends nothing; leave a clearly marked place to call your own endpoint."

## Customisation prompts
- "Replace Tilo with my school name, languages and prices."
- "Swap the seven greetings for the languages I teach, keep the colour order so neighbours never match."
- "Add a Korean greeting; load Noto Sans KR for that block only."
- "Make the level test ten questions and weight harder questions more."
- "Translate all copy to Uzbek or Russian and keep the three-language band."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows every greeting, every level and every format with no pinning.
- Replace the fictional name, prices, class times and email; connect the booking form to your own tool.
- Check the test answers and level thresholds with a real teacher before you rely on them.
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Onest is OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
