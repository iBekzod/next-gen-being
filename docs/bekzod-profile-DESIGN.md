# /bekzod - design brief

Idea: the page is a stretch. Type is the only material. Anybody (variable width 50-150, weight 100-900, self-hosted, OFL) lets the name physically widen under the pointer and as you scroll, and the career is told as a stack of giant year numerals that stick, then get covered by the next one. One scene, one gesture: scroll forward in time, 2019 to now.

Not templated: no hero image, no cards, no gradient blobs, no bento. Differs from Ledgerline/Tidemark/Plinth (those are image/section templates; this is type-only, one sticky-numeral mechanic).

Tokens: ink #0c0d0f, paper #ece8df, mute #8d8a83, accent #ff5a1f (one accent, large type and rules only). Radius: none (0). Font: Anybody for display, system sans (site Inter) for body at 17px/1.6.

Motion plan (each has a reason):
1. Hero letters: width/weight follow pointer distance (feedback, tactile). Touch: slow auto-wave while visible. rAF runs only while hero intersects (IntersectionObserver).
2. Eras: sticky year numeral per role; role lines rise via CSS animation-timeline: view() (storytelling order). Fallback for no support: IntersectionObserver adds .in; if JS or CSS fails, everything is visible by default.
3. Top progress rule: animation-timeline: scroll(root) scaleX (orientation in a long page).
4. Products: rows widen the title on hover/focus/tap (affordance). Only transform/opacity except hero font-variation on ~13 glyphs.
5. One marquee (skills), paused off-screen.
Reduced motion: no transforms, no auto-wave, static final state.
Data: only public facts from LinkedIn read of 2026-12-05 and owner CV. Nothing invented.

## Revision 2 (2026-12-20)
Signature moment: pinned hero (300vh). Name fills the full width, letters stretch toward the pointer, an orange light follows it (idle drift on touch). Scroll shatters the letters outward (scroll-driven translate/rotate), then an orange iris (clip-path circle) floods the stage and lands on "Experience". Second transition: product rows wipe in (clip-path inset). Page identity bar (name, section anchors, progress) sits under the site nav. Eras are giant sticky company names; no dates shown until the owner confirms them.
