# Static Field (music festival site, TV static and radio-dial lineup) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, vanilla JavaScript and CSS, Anybody + Familjen Grotesk + Martian Mono from Google Fonts, no images, no build step, no WebGL. Brand, artists, dates and prices are invented sample data.

## 1. Scaffold
"Create ONE self-contained HTML file with no libraries. Fonts: Anybody (variable width and weight) for the huge display type, Familjen Grotesk for body, Martian Mono for small labels. Palette: void #0d0620 page, panels #170c33 and #20104a, bone text #efeadc, one acid yellow #d6ff3a, one ultraviolet #5b3dff for hard offset shadows. Sharp corners, a film-grain layer (hide it under prefers-reduced-transparency). Sections: hero with a dial, 'Tune in.' lineup, tickets with a countdown, one-line demo note."

## 2. TV-static headline
"Generate a 160px noise sprite on a 2D canvas at load (random grey speckle with random alpha and a few tinted pixels), set it as a CSS custom property data URL, and use it as a background-clip: text texture on the two-line wordmark 'Static' / 'Field' with transparent text colour. Animate the background position with a 0.6s steps(5) loop only under prefers-reduced-motion: no-preference and only while the section is on screen (IntersectionObserver toggles a 'live' class). Keep aria-label on the h1 and hide the visual copies from screen readers. Beside it: one sentence, a 'Get tickets' button, and a large '13-15 August 2027' date."

## 3. Radio dial
"At the bottom of the hero a 120px strip with a tick ruler and six mono labels (Fri 13, Main Field, The Barn, Greenhouse, Sat 14, Sun 15). A thin acid needle moves under the nearest label: on mouse pointermove find the nearest label and tune to it, on click or tap tune directly, 500ms ease-out-expo transform. Recompute after fonts load and on resize."

## 4. Lineup tuner
"A data array of ten acts with day, time and stage. Render them as buttons in a horizontally scrolling band with the day and time under each name (aria-pressed on the chosen one, ArrowLeft and ArrowRight move and wrap). The chosen name is shown huge (up to 238px, auto-shrunk to fit the width): two stacked copies, one clean and one with the static texture, with a CSS mask split at a --sp percentage that follows the pointer over the name and is randomised when you pick a new act. A side block (aria-live) prints the day, time and stage. Under reduced motion keep the split fixed."

## 5. Countdown and tickets
"A role=timer countdown in days, hours and minutes to 13 August 2027 16:00 local, refreshed every 15 seconds. Three tiers in a grid: a wide acid-yellow Weekend pass ($119) with a hard ultraviolet offset shadow, then Day ticket ($49) and Weekend and camping ($159). Each has a minus and plus stepper (0 to 10, buttons disabled at the limits, aria-live output). An order bar shows the running total ('$238' for the default two weekend passes) and a 'Reserve passes' button that is disabled at zero and otherwise shows a 4 second 'Demo only, no payment was taken' note."

## Customisation prompts
- "Swap the fictional name, dates, artists and stages for my festival and update the dial labels."
- "Change the acid yellow to vermilion and re-check every contrast pair."
- "Translate all copy to my language."
- "Turn the order bar into a link to my ticket seller with the quantities in the query string."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows still static and a fixed split on the lineup name.
- Replace the countdown date, prices, set times and the demo note; connect the buttons to your own tools (nothing is sold now).
- Run Lighthouse on mobile and test on a real phone and Safari.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts).
