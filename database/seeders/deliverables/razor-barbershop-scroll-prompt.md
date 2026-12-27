# Halden Barber Room (barbershop site) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, Oswald + Onest from Google Fonts (both include Cyrillic), no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs and Oswald (500, 600, 700) + Onest (400, 500, 600) from Google Fonts. Light cool paper page: bg #f3f6f9, ink navy #0f1f3d, muted text #4a5873, ONE accent barber red #c8102e (hover #a80d26). One radius for everything: 4px. Display type is uppercase Oswald, body is Onest. Sections: sticky one-line nav with a single 'Book a chair' button, hero, pinned 'Four cuts' stage, price tickets, barbers, booking, hours and address, footer. Use the same label for the same action everywhere."

## 2. Barber pole hero
"Left: two-line headline 'Sharp lines, quiet chairs.' (second line in red), one short sentence, two buttons. Right: a navy panel with a barber pole. Build the pole from a rounded 112px wide element with a 6px light border and overflow hidden. Inside, a taller 'roll' div with repeating-linear-gradient(45deg) stripes (red, white, navy, white). Pick the stripe width so the vertical period is exactly 80px (band = 10px * 1.41421356) and translate the roll by 80px in a linear infinite loop, so the loop has no jump. Add a cylinder shading overlay (dark edges, white highlight at 44%). Put two light caps top and bottom. At the bottom of the panel add a paper card 'Next free chair' that shows the first open slot from your booking data."

## 3. Pole speeds up with scroll
"With GSAP, drive the roll with a repeating tween (y: 80, ease none). In a ScrollTrigger onUpdate read self.getVelocity(), set the tween timeScale to 1 + min(abs(velocity) / 900, 3) and let it decay back to 1 in gsap.ticker. Skip all of it under prefers-reduced-motion and keep the CSS animation off."

## 4. One head, four cuts
"Pin a section (end = innerHeight * 2.8, function form, invalidateOnRefresh). Left: one SVG (viewBox 0 0 400 480) with a side-profile head, neck and cape drawn as flat shapes in cool greys and navy. Add four hair paths (skin fade with a vertical navy-to-transparent gradient on the sides, textured crop with a jagged fringe, pompadour, buzz cut at 62% opacity), each in a <g> with its own clipPath rect. Write setCut(p) for p from 0 to 3: k = floor(p), eased edge e = smoothstep((frac - 0.18) / 0.64), edge x = 88 + e * 260. Layer k is visible to the right of the edge, layer k+1 to the left, all other layers have width 0. Draw a red vertical 'clipper' bar at the edge only while 0 < e < 1. Right: the four cut names as a list; the active one turns red and opens its description (grid-template-rows 0fr to 1fr). Clicking a name scrolls to that cut."

## 5. Perforated price tickets
"Five tickets in an asymmetric grid: one big ticket spanning three columns and two rows, two stacked on the right, two across the bottom (the last one navy). Each ticket is a wrapper with filter drop-shadow and an inner element masked by two radial gradients (mask-composite intersect) so half-circle notches appear on the top and bottom edge at the stub divider, which is controlled by a --stub custom property. A dashed border separates the price stub. A 12px red/white/navy stripe runs down the left edge. 'Pick this ticket' selects that service in the booking form."

## 6. Typographic barbers
"A list of four huge uppercase names (clamp to 140px) on navy with a hairline under each. The row is a button with aria-expanded; opening it reveals a short bio and a 'Book a chair' link that preselects that barber."

## 7. Booking widget
"A form with fieldsets: Service (radio chips), Barber (Any barber plus four), Day (next 7 open days, Tuesday to Saturday), Time (30 minute slots from 9:00, until 20:00 on weekdays and 17:00 on Saturday, as radio chips). Taken slots are disabled and struck through, computed from a small hash of date, barber and time so it is stable. Name and phone fields with labels above and inline errors (aria-invalid, role=alert). A live 'Your ticket' summary with total. On submit validate, focus the first problem, then replace the form with a confirmation ticket and a reference code. Nothing is sent."

## 8. Reveals
"Headings rise once, tickets deal in with a small alternating rotation, barber rows slide in. Everything is added through GSAP only, so without GSAP or with reduced motion the full page shows."

## Customisation prompts
- "Swap the four cuts for my shop's signature styles and redraw the hair paths."
- "Change the red accent to my brand colour and re-check contrast."
- "Replace the demo hash availability with a real API call."
- "Translate all copy to Russian or Uzbek (Oswald and Onest both ship Cyrillic)."
- "Turn the barber list into photo cards when I have real photos."

## Pre-launch checklist
- Replace the fictional name, barber names, prices, hours, address, phone and email.
- Connect the booking form to your calendar or SMS tool; it sends nothing by default.
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows the finished page with no pinning.
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
