# Ledgerline (fintech card dashboard scroll) - Build Prompts

Prompts to rebuild or restyle this exact page with Claude Code. One HTML file, GSAP 3.12.5 + ScrollTrigger from cdnjs, no images, no build step.

## 1. Scaffold
"Create ONE self-contained HTML file with GSAP 3.12.5 + ScrollTrigger from cdnjs, Familjen Grotesk and Martian Mono from Google Fonts. Warm graphite palette: bg #171612, panel #1f1d18, line #3a362c, ink #efe9da, acid lime #c9f23a, signal orange #ff6b2c (only for frozen/declined states). Motif: ledger paper (ruled lines, an orange margin line, double underline on totals). Sections: fixed nav, hero with a dashed blueprint of the unprinted card, a rates tape, a pinned scroll scene, a ruled feature table, three pricing tiers of different widths, a security section with a rotating dial and an audit log, FAQ, waitlist CTA, footer."

## 2. The pinned card-to-dashboard scene
"Pin a 100vh stage (end = innerHeight * 6 on desktop, * 5.4 on mobile) and drive it with ONE progress value: gsap.to({p:0},{p:1,scrub:.5,onUpdate:()=>render(p)}). Write render(p) that sets styles directly. 0-0.2: the card prints (SVG outline draws with stroke-dashoffset, lime body wipes in with clip-path, logo, chip, number groups and name fade in, card tilts flat). 0.2-0.3: the card glides from stage centre to its dashboard cell (measure the cell on refreshInit). Then panels fade up in order: balance counts to 12,480.62, spend ring segments draw, six ledger rows stream in with a flash, a freeze switch flips and a hatched FROZEN overlay stamps the card, a seventh row arrives as DECLINED, then the FX strip counts up. Show a step counter, six step dots and a progress rule."

## 3. Fit the dashboard to any stage
"Lay the dashboard out at a natural size (1240 px wide desktop, viewport minus 24 px mobile) inside a wrapper, then scale it with transform to fit the stage height. Use gsap.matchMedia for desktop and mobile; on mobile switch to a stacked grid and hide the secondary rows."

## 4. Freeze switch
"A real button with role=switch and aria-checked. Scroll drives it, but a click overrides it until the next scroll."

## 5. Pricing, security, details
"Three tiers (Spare, Line, Steel) in columns of 0.92fr / 1.15fr / 0.98fr with the middle one filled lime and taller. Security: six numbered controls, a CSS repeating-conic-gradient dial that rotates on scrub, a four-line mono audit log. Rates tape is a CSS transform animation on duplicated content."

## Customisation prompts
- "Swap the fictional name, currencies and tiers for my product."
- "Change the accent from lime to signal orange and the frozen state to ice blue."
- "Add a transactions filter that responds to clicks on the spend ring."
- "Translate all copy to my language."

## Pre-launch checklist
- Check 390 px and 1440 px; no sideways scroll.
- Reduce motion shows the finished dashboard with no pinning; with GSAP blocked all content is visible.
- Replace every placeholder name, rate, balance and price. Do not publish security or compliance claims you cannot evidence. Connect the email form to your own tool (it sends nothing).
- Run Lighthouse on mobile.

## Licence
Use in your own and your clients' projects. Do not resell the prompt or the source as a template pack. Fonts are OFL (Google Fonts), GSAP is loaded from cdnjs under its standard free licence.
