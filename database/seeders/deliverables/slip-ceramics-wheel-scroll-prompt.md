# Slip (ceramics studio) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step. Every pot is inline SVG.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs, Bricolage Grotesque for headings and DM Mono for captions, from Google Fonts. Palette: paper #efe9df, sand #e2d8c7, ink #1c1916, raw clay #c98a62 and one cobalt accent #2447c8. Sections: fixed nav with a scroll progress bar, hero with a huge two-line headline, pinned wheel scene on near-black, word-by-word manifesto, pinned sideways shelf, class list, cobalt contact block. Default CSS shows everything; a class on <html> added by JS enables the hidden start states."

## 2. One profile, six shapes
"Describe each pot as an object {hs, f(h)}: hs is the height scale and f gives the radius (0..1) at height h (0..1). Write six shapes: lump, cylinder, wide cylinder, belly cylinder, vase, glazed amphora. A function prof(p) takes p from 0 to 5 and blends the two neighbouring shapes with smoothstep. outline() samples 44 heights and returns one closed SVG path (right side up, left side down)."

## 3. The wheel scene
"Pin the section (end = innerHeight * 4.6) and scrub a proxy {p:0} to 5; in onUpdate call render(p). render sets the body path, a shading gradient path, nine front-facing ring arcs, and nine spinning ribs: rib x = cx + radius * sin(theta + p * 7.2), stroke-opacity = max(0, cos(theta + phase)). Fade the rim ellipse in at step 3. Interpolate body colour from dark clay to clay, then to cobalt over the last 10 percent. Highlight the active step in the list and show a big percent counter."

## 4. Shelf
"Build six pots from the same outline() function with different radius functions, heights and glaze colours. Pin the section and tween the flex track by -(scrollWidth - innerWidth) with scrub. Draw a one-pixel shelf line under the bases."

## 5. Manifesto and classes
"Split the sentence into word spans at 14 percent opacity; a scrubbed stagger brings them to 100. Class rows are links with a hover that shifts padding and turns the text cobalt. The email form validates the address and prints a note; nothing is sent."

## 6. Responsive and fallback
"At max-width 860: stack the wheel text above the pot, show steps in three columns, make shelf pots 62vw wide. Give pin triggers refreshPriority 1. With reduced motion or no GSAP, skip the html class: render(5) shows the finished vase and every section flows normally."

## Customisation prompts
- "Swap the six shelf pots for my own products and change glaze names."
- "Change the cobalt to deep green and the raw clay to warm grey."
- "Add a seventh shape (teapot) to the morph."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion shows the finished vase and all content.
- Replace the fictional name, address, classes and prices; connect the email form to your own tool (it sends nothing).
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
