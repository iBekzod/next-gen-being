# Plinth (architecture and furniture studio) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step. Every drawing is inline SVG.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs, Archivo (variable width axis) for headings and Fragment Mono for captions, from Google Fonts. Palette: paper #f3eee1, bone #e8e1d0, ink #15130f, burnt clay #b5462a as the only accent, plus flat material colours (stone #cfc6b0, oak #c49a62, sage #aab3a6). Sections: fixed hairline nav, hero with a big uppercase headline and a section drawing, manifesto with an index list, pinned elevation scene, pinned project reel on near-black, furniture catalogue, materials strip, contact. Default CSS shows everything; a class on <html> added by JS enables the hidden start states."

## 2. Elevation that draws and fills
"Pin a section (end = innerHeight * 5.2). Draw a building elevation as rect and path elements, each with pathLength=1, stroke-dasharray 1. Build one scrubbed gsap timeline: ground and plinth lines, then the volumes, then openings and timber slats (slats are one path built in JS), then dimension lines and level marks. After the lines, fill each flat material rectangle by tweening its y and height attributes from the ground up. In onUpdate set the active step (Line, Mass, Openings, Material) and a percent counter."

## 3. Pinned project reel
"Four .proj articles, each with text on the left and a plan or section on the right, stacked with position:absolute inside one pinned 100vh section. One timeline per article: title lines slide up inside overflow:hidden wrappers, the metadata rows fade in, the drawing strokes draw, fills fade in, then the article fades out before the next one fades in. Four small ticks in the corner show progress."

## 4. Catalogue
"Six rows as buttons plus one sticky view holding six furniture elevations. Hover, focus, click or scrolling a row to 62 percent of the viewport makes it active: its drawing fades in, strokes draw, then colours fill. On mobile the view sticks above the list."

## 5. Materials and contact
"Seven full-height bands in a flex row; hovering or focusing one grows it and reveals a note. Bands grow from the bottom on first view. On mobile they become stacked rows. The form is a stub: it validates the address and prints a note, nothing is sent."

## 6. Responsive and fallback
"Use gsap.matchMedia with min-width 861 and max-width 860: same pinned timelines, different pin lengths, and a mobile layout with the drawing above the text. Give pin triggers refreshPriority 1 so later triggers measure after the pin spacing. With reduced motion or no GSAP, skip the html class: all drawings are complete and every section flows normally."

## Customisation prompts
- "Swap the four projects for my own and redraw the plans."
- "Replace the elevation with a section through a shop front."
- "Change the accent to deep green and the stone to warm grey."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion shows the finished drawings and all content.
- Replace the fictional name, address, areas and dimensions; connect the email form to your own tool (it sends nothing).
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
