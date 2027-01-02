# Groove (record shop) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step. The record, tonearm and sleeves are inline SVG.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs, Syne for headings and Space Mono for captions, from Google Fonts. Palette: cream #f1e9d8, near-black #14110f, vermilion #e8432a and mustard #e9b949. Sections: fixed nav with a scroll progress bar, hero with a huge two-line headline and a slowly spinning record peeking in from the right, pinned turntable scene on near-black, word-by-word manifesto, pinned sideways crate of sleeves, a configurator block, footer. Default CSS shows everything; a class on <html> added by JS enables the hidden start states."

## 2. The record
"Write record(svg, bodyColour, labelColour): a body circle, 34 concentric groove circles (every seventh brighter), two faint highlight wedges, a label circle with a dashed inner ring and a spindle hole. Return the group and the label so colour can change later."

## 3. The needle drop
"Pin the section (end = innerHeight * 5) and scrub a proxy {p:0} to 1; in onUpdate call render(p). render rotates the record by p * 2160 degrees, turns the tonearm between two angles, prints a timer from p * total track time, and marks the current track. Track gaps are thin circles at radii split in proportion to each track's length. Find the arm angle for a given groove radius by bisection on the tip position, so the needle really sits on the right ring."

## 4. Crate
"Generate eight sleeves as SVG squares: concentric rings, bars or waves in two colours from a small array. Put them in a flex rail and move it with one pinned, scrubbed x tween whose end is rail.scrollWidth - innerWidth, with invalidateOnRefresh."

## 5. Press your own
"A second record whose body colour changes with four swatch buttons, two weight buttons (aria-pressed), a live price and a reserve button that prints a demo confirmation. Touch targets at least 44 px."

## Customisation prompts
- "Swap the six tracks and sleeves for my own releases."
- "Change the vermilion to deep green and the mustard to warm grey."
- "Add a B side that flips the record at the end of the scene."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion shows the record mid-play and all content.
- Replace the fictional name, hours, tracks and prices; the reserve button sends nothing.
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
