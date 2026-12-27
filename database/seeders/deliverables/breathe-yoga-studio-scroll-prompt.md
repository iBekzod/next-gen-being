# Nilufar (yoga studio, breathing scroll) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, Onest from Google Fonts (Latin and Cyrillic), no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file for a fictional yoga and pilates studio called Nilufar. Light palette: bg #eef4f2, mint #cfe5df, sea #a6d3c8, deep teal ink #0f3b3a, one accent persimmon #c4421d. Font: Onest 400 to 700 for everything. Shape rule: pills for buttons and tabs, 24px for panels, 16px for form fields. Sections: sticky one-line nav, hero with an arch holding three breathing circles, pinned breathing section, one-minute timer, horizontal scroll-snap class cards, day-tab schedule, teachers as large typographic rows, intro offer with FAQ and booking form, footer. No emoji, no em dashes."

## 2. Breathing circle tied to scroll
"Pin #breath with ScrollTrigger (start 'top top', end = innerHeight * 3.2 as a function, invalidateOnRefresh). Write one function breath(c) for a 12 second cycle: 0 to 1/3 inhale (scale .55 to 1, sine ease out), 1/3 to 1/2 hold (scale 1), 1/2 to 1 exhale (scale 1 to .55, cosine ease). In onUpdate map progress * 2 to two cycles and set transform scale on three nested circles directly, plus the short word In, Hold, Out and the active pill. Only transform and opacity change."

## 3. The same circle as a real timer
"Reuse breath(c) in a requestAnimationFrame loop for a 60 second timer: Start and Stop button with aria-pressed, remaining seconds, and a visually hidden role=status line that announces only phase changes (Breathe in, Hold, Breathe out, Done). Under prefers-reduced-motion keep the circle still and show the phase with a countdown (In 4, In 3...)."

## 4. Class cards
"A flex track with overflow-x auto and scroll-snap-type x mandatory, five cards of different heights aligned to the bottom, each with a flat SVG made of circles, arches or waves (no photos). Previous and Next buttons call scrollBy. The track is focusable and labelled for keyboard users."

## 5. Day-tab schedule
"Seven buttons with role=tab inside role=tablist, roving tabindex, ArrowLeft, ArrowRight, Home and End. Start on today. The panel renders from a SCH array: time, class, teacher, Open or Waitlist state, and a Book button that pre-selects the class in the form below and moves focus to the name field."

## 6. Booking form
"Name, email and class select with visible labels. On submit validate: inline error text under the field, aria-invalid, focus the first bad field. Valid: disable the button, show 'Reserving...' for 900 ms, then a role=status confirmation. The form sends nothing."

## Customisation prompts
- "Rename the studio, swap the accent to deep blue and keep everything else."
- "Change the pattern to box breathing, 4 in, 4 hold, 4 out, 4 hold."
- "Replace the class list with Pilates reformer, barre and stretch classes and rebuild the timetable."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll except the class track.
- Reduced motion shows the finished state, no pinning, and the timer still works.
- Replace the fictional name, address, hours, prices, teachers and timetable; connect the form to your own booking tool (it sends nothing).
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Onest is OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
