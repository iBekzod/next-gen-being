# Tilo (language school, greeting globe) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, vanilla JavaScript and CSS, a 2D canvas globe (no WebGL), Bricolage Grotesque + Onest + Noto Sans KR from Google Fonts, no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with no libraries. Fonts: Bricolage Grotesque (300 to 800) for display, Onest (400 to 800, Latin and Cyrillic) for body, and Noto Sans KR (500, 800) for Korean text. Palette: cobalt #1535ff page, ink #0a1160, deep #070c3f, cream #f3efe4, one coral accent #ff6a4d. Pill buttons with a small arrow chip. Sections: nav with a skip link, hero with a canvas globe, 'Mistakes are the lesson.' correction cards, 'Six levels, one clear next step.' level ruler, trial call to action, one-line demo footer."

## 2. Greeting globe
"A 1060px canvas (scale the backing store to the CSS size, at most 1.5x pixel ratio). Place 520 points on a sphere with a golden-angle spiral and give each a greeting from twelve (Hello, Salom, Privet in Cyrillic, Hallo, Hola, Bonjour, Ciao, annyeonghaseyo in Hangul, Merhaba, Hej, konnichiwa in kana, Ola). Each frame rotate by yaw and a fixed tilt, project to 2D, draw a soft sphere with meridians and parallels, then draw the front-facing words sorted back to front, sized and faded by depth, skipping any word whose box overlaps one already placed. Every 3 seconds highlight the point nearest the lower middle for the next of Spanish, German, Korean and English: a coral rounded pill with deep-blue text that fades and scales in. Drag to turn with inertia, tilt slightly with the pointer on desktop, nudge the yaw on scroll. Pause when the hero is off screen, cap at 30 fps on phones, and under prefers-reduced-motion draw one still frame."

## 3. Correction cards
"Three sentence cards: English B1 ('I have went to Seoul in last summer.' with a teacher note), German A2 and Korean A1. Wrong words are struck through in coral and the fix appears beside them. Use an IntersectionObserver to add an 'in' class once so the strike-through and the fix animate in a single time. Beside them three plain stats: 6 learners at most, 75 min twice a week, 4 languages. Without JavaScript or with reduced motion show the finished state."

## 4. Level ruler
"Six buttons A1 to C2 in a row, each with a short can-do line (order food, shopping, tell a story, follow a meeting, work in the language, speak as your own), aria-pressed on the chosen one, B1 selected by default. A marker dot slides to the chosen level with a small spring (stiffness 220, damping 26) in requestAnimationFrame; on phones and with reduced motion it jumps. Arrow keys move the choice and focus. A panel below swaps its heading ('At B1 you can say') and an example sentence with the key verbs emphasised, as aria-live polite text. A second panel says five questions, one minute, no certificate."

## 5. Call to action
"One coral pill 'Find my level' and a line saying a teacher replies with two time slots. In this demo it only scrolls; leave a clearly marked place to call your own quiz or booking endpoint."

## Customisation prompts
- "Replace Tilo with my school name, languages and prices."
- "Swap the twelve greetings for the languages I teach and highlight my own list in the cycle."
- "Make the level ruler three levels and add a real five-question level check."
- "Translate all copy to Uzbek or Russian; Onest covers Cyrillic."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows a still globe, finished correction cards and a ruler that jumps.
- Replace the fictional name, classes, seat counts, times and sample sentences; connect the buttons to your own tools.
- Have a teacher check the example sentences for each level.
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts).
