# Tidemark (ocean expedition scroll site) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs and Instrument Serif, Schibsted Grotesk and IBM Plex Mono from Google Fonts. Palette: abyss #031418, ink-teal #06262b, sand #eadfc8, one coral accent #ff6b45 (darker #b8341a for text on sand). Sections: fixed nav, a pinned seascape that descends from sunrise to the deep, a wave divider, a sand section with a pinned horizontal voyage rail, a pinned route map, a dark departure board, a sand enquiry form, footer. Default CSS shows everything; JS adds an 'anim' class on <html> only when GSAP loaded and reduced motion is off."

## 2. Layered descent (pure SVG)
"One pinned 100vh stage (end = innerHeight * 5.2, 4.2 on phones). Stack eleven full-size SVG layers (sky with sun, far sea with islands and a sun glint, mid waves, near waves, a reef of generated branching coral, a nearer dark reef, two fish schools, bubbles, marine snow, a seabed with a pulsing lantern). Put them in a LAYERS table: id, y0, y1 in vh, x0, x1 in vw, p0, p1. One function render(p) sets each layer's transform from its own window of progress and sets opacity for light shafts, a dark overlay and the particles. Generate wave and coral paths in JS (sine via q/t path commands, seeded random recursion for branches). Fade each wave slab to transparent at its bottom so no hard edges show as layers leave. Drive render with a proxy tween for smoothing."

## 3. Captions and depth gauge
"Four captions fade in and out by progress windows (data-a, data-b). A right-edge gauge has a coral dot moving with progress and a depth readout interpolated through key points (0, 8, 32, 180, 1100 m)."

## 4. Pinned horizontal rail
"Five voyage cards in a flex track of different widths, one filled dark. gsap.matchMedia: pin the section and tween the track x by -(scrollWidth - innerWidth + padding), computed in a function with invalidateOnRefresh. Update a counter and a scaleX progress bar in onUpdate. Without animation the rail is a normal horizontally scrollable strip."

## 5. Route that draws itself
"An SVG chart with graticule, two land masses, island ellipses and a route path. Set stroke-dasharray to getTotalLength() and scrub stroke-dashoffset. Move a ship triangle with getPointAtLength and a rotate computed from neighbouring points. Precompute where each waypoint sits along the path so waypoint dots and the leg list light up as the line passes them. Pin on desktop, plain scrub on phones."

## 6. Departure board
"A mono-type table. When it enters view, each cell scrambles through random capitals and settles on its data-t value, row by row. On phones each row becomes a two-column card."

## Customisation prompts
- "Swap the five voyages for river cruises, and the descent for a dawn-to-dusk sky."
- "Change the accent from coral to a lighter sea-glass green and re-check contrast."
- "Replace the Atlantic route with my own waypoints (lon/lat to x/y)."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion shows the whole page with no pinning, and the scene stays on its sunrise frame.
- Replace the fictional name, ships, dates, berths and fares; connect the enquiry form to your own tool (it sends nothing).
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
