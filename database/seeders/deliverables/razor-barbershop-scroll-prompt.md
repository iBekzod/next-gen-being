# Halden Barbers (barbershop site, neon pole and live booking) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, vanilla JavaScript and CSS, Bodoni Moda + Schibsted Grotesk from Google Fonts, one embedded WebP hero image, no build step, no WebGL.

## 1. Scaffold
"Create ONE self-contained HTML file with no libraries. Fonts: Bodoni Moda (500 to 700, italic too) for display, Schibsted Grotesk (400 to 700) for body. Palette: night #070913, wall #0d0a12, paper #efe6d4, ink #12101a, neon red #ff2b3f, button red #d1112a. Sections: nav with 'Book a chair', hero, 'Pick your ticket.' service tickets, 'Who is in the chair.' booking, one demo line. Same label for the same action everywhere."

## 2. Neon pole hero
"Full-bleed hero on a dark brick wall with a glowing red, white and blue barber pole at the right (embed one WebP render, positioned with background-position 78% 40%; on phones use auto 70% height so the pole stays visible). Over it a screen-blended radial red glow that flickers with a 6.5s steps(1) keyframe animation, which is off under prefers-reduced-motion. Left: h1 'Sharp lines,' / 'quiet chairs.' (second line italic paper colour) at 124px, one sentence ('Four barbers, one room. Pick a cut, a barber and a time in four taps.') and a 'Book a chair' button plus a 'See the cuts' link. A 'Next free chair' strip (for example Tue 29 Dec, 09:30) with a 'Take it' button that selects that barber, day and time in the booking."

## 3. Perforated service tickets
"Five tickets in an asymmetric grid: two large (Signature cut 45 min $38, Skin fade 50 min $42 in the hot red) and three smaller (Beard line-up 25 min $24, Hot towel shave 35 min $34, Cut and beard 70 min $58). Each is paper with a dashed divider and a stub holding minutes and price, with half-circle notches cut into the left and right edges using radial-gradient masks. Each has a 'Pick this ticket' button with data-svc, data-min and data-price; clicking it marks the ticket selected, updates the booking summary and smooth-scrolls to it."

## 4. Booking widget
"Four barbers as a radiogroup of rows (name, speciality, 'Choose' or 'Chosen'), five days (Mon 28 to Fri 1) as radio chips, and ten time slots (09:00, 09:30, 10:15, 11:00, 11:45, 13:00, 13:45, 14:30, 15:15, 16:00) as radio chips. Taken slots are disabled, struck through and labelled 'taken'; compute them from a small string hash of barber, day and time so they are stable, with fixed taken times for the default barber and day. If the current time becomes taken, move to the first free one. A live summary line (service with barber, day, time, minutes and price) updates on every choice. 'Confirm booking' only changes the summary to a 'Chair held (demo)' state; nothing is sent."

## Customisation prompts
- "Swap the five services, prices and the four barbers for my shop."
- "Change the red accent to my brand colour and re-check contrast."
- "Replace the hash availability with a real calendar API call."
- "Translate all copy to Russian or Uzbek and load a Cyrillic display face."

## Pre-launch checklist
- Replace the fictional name, barber names, prices and dates; the dates in the widget are fixed sample dates.
- Connect the booking widget to your calendar or SMS tool; it sends nothing now.
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows a steady glow with no flicker.
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts). The embedded WebP image ships with this pack; if you swap it, use an image you have the right to use.
