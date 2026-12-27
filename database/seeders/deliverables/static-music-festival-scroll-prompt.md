# Static Field (music festival site) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step. Brand, artists, dates and prices are invented placeholders.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs and Unbounded (800) + Onest from Google Fonts, both with Cyrillic. One flat field colour #2733E0 as the page background, ink #F6F3EC, night panels #0A0B1F, soft text #D6D9FF. No gradients, radius 0 everywhere, a fixed pointer-events-none halftone dot layer behind the content. Sections: hero poster, one marquee, pinned lineup, timetable, tickets on a night panel, presale form, accordion, footer."

## 2. Poster hero
"Huge two-line wordmark in Unbounded 800 at about 18vw, each letter wrapped in a span inside an overflow-clip line. On load, stagger the letters up from yPercent 110. While scrolling out of the hero, scrub the first line left and the second line right by 7 percent. Add a rotated (-5deg) off-white sticker with the dates. Keep the hero to a headline, one short sentence and one button."

## 3. Spotlight lineup (pinned)
"Pin the lineup section at top top. Render ten artist names in a tall ordered list, one per row, Unbounded 800 uppercase. Put a fixed off-white band at the vertical centre of the list, and inside it an overflow-hidden clone of the list in the field colour. In ScrollTrigger onUpdate compute t = progress * (count - 1) and set both lists' transform to translate3d(0, H/2 - (t + .5) * rowHeight, 0), the clone offset by the band top, so a name inverts as it passes through the band. Snap to whole rows. When round(t) changes, update a side panel (day, set time, stage) and light the matching shape on an inline SVG stage map. Measure row and wrap heights on refresh. Under reduced motion or without GSAP, render a plain list with the day, time and stage printed under each name."

## 4. Timetable tabs
"Three tab buttons (Fri 13, Sat 14, Sun 15) with role tab, roving tabindex and arrow, Home and End keys. Render the active day from a small data object: three stage lanes on a 17:00 to 02:00 axis, each set positioned with left = start / 540 and width = duration / 540. Headliners are off-white blocks, support acts are night blocks. Below 860 px, drop the axis and stack each stage as a list. Fade the sets in with a short stagger when the day changes."

## 5. Tickets with a running total
"Three tiers in an asymmetric 12-column grid: a large off-white Weekend pass spanning two rows on the left, Day ticket and Weekend plus camping stacked on the right. Each has a - and + stepper (48 px buttons, 0 to 8). A summary bar shows the total with Intl-style formatting and the ticket lines. Checkout is disabled-looking at zero and shows a demo message otherwise. Above the grid add a countdown (days, hours, minutes, seconds) computed from a target date in JS."

## 6. Presale form with real states
"Label above the input. On submit: empty gives 'Enter your email address.', a malformed address gives 'That email looks incomplete. Check the @ and the domain.' (aria-invalid, focus the field, message below). A valid address shows a short sending state, then a success line. Clear the error as soon as the user types."

## 7. Accordion
"Five native details elements with a CSS plus icon that rotates 45 degrees when open, heading sticky on the left on desktop."

## Customisation prompts
- "Swap the fictional name, dates, artists and stage names for my festival and rebuild the stage map shapes to match my site plan."
- "Change the field colour to vermilion and re-check every contrast pair."
- "Translate all copy to my language; Unbounded and Onest cover Latin and Cyrillic."
- "Turn the ticket summary into a link to my ticket seller with the quantities in the query string."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion: lineup becomes a plain list with times, nothing is pinned.
- Replace the countdown date, prices, set times, policies and the footer disclaimer.
- Connect the presale form and the checkout button to your own tools (both send nothing now).
- Run Lighthouse on mobile and test on a real phone and Safari.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
