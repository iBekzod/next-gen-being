# Steelhouse (strength gym site) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, vanilla JavaScript and CSS only, Big Shoulders Display + Archivo from Google Fonts, five embedded WebP images, no build step, no WebGL.

## 1. Scaffold
"Create ONE self-contained HTML file with no libraries. Fonts: Big Shoulders Display (500 to 900) for display type and Archivo for body, from Google Fonts. Near-black iron palette: #0c0d0f, #14161a, #1b1e23, chalk text #ecebe6 (62% for muted), one orange accent #ff5a1f with #140700 text on it. Buttons have a 4px radius and an inset bevel, tiles 6px. Sections: nav, hero, a pinned 'Load the bar.' stage, 'A week, planned in advance.' with a bento grid, a small footer line saying it is a demo with sample content. Add a fixed-size inline SVG noise layer as film grain (hide it under prefers-reduced-transparency)."

## 2. Hero plate
"Hero 900px tall. Three-line uppercase headline at 212px: 'Heavy,' / 'done' (transparent with a 3px -webkit-text-stroke) / 'properly.' On the right a very large 20 kg bumper plate image (embed a WebP render: dark rubber, orange ring, white STEELHOUSE and 20 KG lettering, transparent background) with a drop shadow and a 7s CSS float. On fine hover pointers only, tilt the plate up to 8 degrees from the pointer position with CSS variables --rx and --ry. Copy block bottom left with one button 'Book a free session' and a text link."

## 3. Load the bar
"Section height = pin height + 240vh; inside it a position: sticky stage. Left: a 360px kilogram counter and the h2 'Load the bar.'. Right: four stacked images of a barbell with 20, 60, 100 and 140 kg loaded (embed four WebP renders with transparent backgrounds); only one has opacity 1, with a 450ms opacity transition. Bottom: four step buttons (20 KG 'Start with the empty bar', 60 KG 'Add what you earned', 100 KG 'Hold the position', 140 KG 'Then go again'), each with aria-pressed. A passive scroll listener (throttled with requestAnimationFrame) turns progress through the section into a step index 0 to 3, highlights that step, swaps the barbell and tweens the counter to the new weight over 380ms with an ease-out cubic. Clicking a step selects it directly. Add a visually hidden aria-live line that reads '100 kilograms' style text."

## 3b. Phones and reduced motion
"Below 760 px drop the sticky pin: the stage becomes a normal block with the counter, a 580px-wide barbell image and the steps in a two-column grid (only the active step shows its sentence). Under prefers-reduced-motion also skip the pin logic and the counter tween; the steps still work as buttons."

## 4. Week bento
"Heading 'A week, planned in advance.' and one lead sentence. A grid of 5fr 4fr 3fr columns and two 300px rows with five tiles: Monday (tall, spans both rows, 150px 'Squat', the plate image cropped behind it, three lifts), Tuesday (orange fill, 'Press and pull'), Wednesday ('Conditioning'), Thursday ('Deadlift') and Saturday ('Open floor', wide). Each tile has the day label, a big title and a short list of sets and reps. Two buttons underneath. On phones use two columns with Monday full width."

## Customisation prompts
- "Rename the club, change the accent to blue, keep every other rule."
- "Re-render the plate and the four bar states for kettlebells or a rowing machine and rewrite the four captions."
- "Add Friday and Sunday tiles and rebalance the bento grid."
- "Connect the Book a free session buttons to my booking tool."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduced motion shows every caption and a working set of step buttons with no pinning.
- Replace the fictional name, programming and sessions; connect the buttons (they only scroll the page now).
- Run Lighthouse on mobile and test on a real phone and Safari.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts). The embedded WebP renders ship with this pack; if you swap them, use images you have the right to use.
