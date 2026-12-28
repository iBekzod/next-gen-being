# Nilufar (yoga studio, WebGL water and breathing exercise) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, raw WebGL for the hero shader, vanilla JavaScript and CSS, Hanken Grotesk from Google Fonts, two embedded WebP images, no build step and no libraries.

## 1. Scaffold
"Create ONE self-contained HTML file with no libraries. Font: Hanken Grotesk (200 to 700) from Google Fonts. Palette: pearl #eef8f5, aqua #bfe6df and #86cfc3, deep teal ink #0b3b3a, one coral accent #e2502f (hover #c2401d). Sections: nav with a skip link, hero with a WebGL water canvas, 'Five ways to spend an hour.' class cards, 'One minute, right now.' breathing exercise plus a first-week offer, one-line demo footer. Respect prefers-reduced-transparency by hiding the grain layer."

## 2. Water caustics shader
"A full-bleed canvas behind the hero text. Raw WebGL, one full-screen triangle strip and one fragment shader (highp float, check getShaderPrecisionFormat first). The shader draws animated caustic light (a five-iteration sine-warped loop, then pow(abs(c), 8)) over a vertical aqua gradient, plus a ripple ring whose radius is a uniform. Drive the radius from a 12 second breathing curve: 0 to 4s grows to .55 with a cosine ease (in), 4 to 6s holds (hold), 6 to 12s shrinks back (out). Keep a pink water lily image (embedded WebP with transparent edges) floating at the right. Render at 1x on desktop and half resolution at 30 fps on phones, pause when the hero is off screen, draw a single frame under prefers-reduced-motion. If WebGL, precision or linking fails, or the context is lost, add a 'nogl' class that hides the canvas and shows a still aqua background."

## 3. Phase pills
"Three pills in the hero (In for 4, Hold for 2, Out for 6) where the active one follows the same breathing curve. Hero buttons: 'See the schedule' and a ghost 'Try one minute' that smooth-scrolls to the breathing section and starts the exercise."

## 4. Arch class cards
"Five arch-shaped links (rounded top) with a big minute count, class name, one sentence and a level tag: Vinyasa Flow 60, Mat Pilates 55 (highlighted), Yin and Restore 75, Prenatal 60 with a 'ask your midwife or doctor first' note, Morning Mobility 30. Add them with an IntersectionObserver that adds an 'in' class once so the arches rise with a stagger from a --i variable."

## 5. One-minute breathing exercise
"Concentric rings with a central circle showing a big seconds number and a label (Start state: 60 and 'seconds'). A Start button (label changes to Stop, and 'Go again' at the end) runs a 60 second requestAnimationFrame loop on the 4-2-6 pattern: the core scales by 1 + .28 * radius(t) / .55, a dot orbits once per cycle, the number counts down inside each phase, the three step labels highlight, and a 'N s left' readout updates. A visually hidden role=status line announces only phase changes and 'One minute done.' Under prefers-reduced-motion keep the circle still and show the phase and countdown as text."

## 6. First-week offer
"A strip with '$29 for 7 days', one sentence (any class on the timetable, a mat and a locker) and a coral button. In this demo it only scrolls; leave a marked place for your own booking link."

## Customisation prompts
- "Rename the studio, swap the accent to deep blue and keep everything else."
- "Change the pattern to box breathing, 4 in, 4 hold, 4 out, 4 hold, in the shader curve and the exercise."
- "Swap the lily for my own photo and tint the shader to my brand colours."
- "Replace the five classes with my timetable and add a schedule section."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Test with WebGL disabled: the still aqua fallback shows and the exercise still works.
- Reduced motion shows a still water frame and the exercise still runs.
- Replace the fictional name, classes, minutes and price; connect the buttons to your own booking tool.
- Run Lighthouse on mobile and test on a real phone and Safari.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Hanken Grotesk is OFL (Google Fonts). The embedded WebP images ship with this pack; if you swap them, use images you have the right to use.
