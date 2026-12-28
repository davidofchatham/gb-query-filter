# Optional Search button (FW-11)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is not corrected when code later moves. Cite it for provenance, never as a statement of how the code works now. For current state read [CONTEXT.md](../../CONTEXT.md), the [ADRs](../adr/), and the code.

**Provenance.** A spec written and built on 2026-12-28 (feature commit `69ea74e`). It was a private local file; it is lifted here whole, headings demoted one level.

---

## Optional Search button for the search filter (FW-11)

Status: done (69ea74e)

### Problem Statement

The search field submits only on Enter or through the block's Apply button. Visitors can easily miss that, especially on touch screens, and a block that updates on selection has no visible way to run a search.

### Solution

The author can turn on a Search button that sits beside the search input, showing a magnifier icon, the word "Search", or both.

### User Stories

1. As a visitor on a touch screen, I want a button beside the search input, so that I know how to run my search.
2. As a visitor, I want the button to search without a page reload when the block updates that way, so that it behaves like the rest of the filters.
3. As a visitor without JavaScript, I want the button to submit the search, so that searching still works.
4. As a visitor, I want Enter in the search input to keep working, so that my habits still apply.
5. As a keyboard user, I want to tab from the input to the button and see focus on it, so that I can activate it without a pointer.
6. As a screen reader user, I want an icon-only button announced as "Search", so that I know what it does.
7. As a screen reader user, I want the icon ignored, so that I hear the name once.
8. As a visitor with limited dexterity, I want the button to be at least 24 by 24 CSS pixels, so that I can hit it.
9. As a visitor on a narrow screen, I want the input and button to stay on one row, so that the field stays compact.
10. As a visitor using a translated site, I want the word "Search" translated, so that the button reads in my language.
11. As a site author, I want a "Show search button" toggle that is off by default, so that existing blocks do not change.
12. As a site author, I want to choose icon only, text only, or icon and text, so that the button suits my layout.
13. As a site author, I want icon only as the default once the button is on, so that it is compact without more setup.
14. As a site author, I want the button available with or without an Apply button, so that I decide whether two submit buttons make sense.
15. As a site author, I want a "Search button class" box, so that I can style it differently from Apply.
16. As a site author, I want the Button Styles panel to appear when the Search button is on, even with no Apply button, so that I can reach that box.
17. As a site author, I want no button when search is turned off, so that nothing is left stranded.
18. As a site author, I want the button shown in the editor preview, so that I see what visitors will see.
19. As a site author who hides the search label, I want the placeholder and button to work together, so that the compact form still makes sense.
20. As a theme developer, I want the layout rules to have zero specificity and the icon to follow text size and color, so that I can restyle without fighting the plugin.

### Implementation Decisions

- Three new block attributes, defined where the block is registered and mirrored in the editor script: `enableSearchButton` (boolean, default false), `searchButtonDisplay` (`icon`, `text`, or `both`; default `icon`; any other value is treated as `icon`), and `searchClass` (string, default empty, reduced to class tokens like the other button classes).
- The block renderer outputs a `type="submit"` button inside the search field, after the input. No new frontend JavaScript: the existing form submit handler covers the AJAX swap, and native submission covers the rest.
- Like Enter and Apply, the button submits every field in the block, not only the search text.
- Wording is a fixed, translatable "Search", as Apply and Reset are fixed. There is no label attribute.
- Icon only keeps "Search" as visually hidden text. "Icon and text" puts the icon first.
- The icon is one built-in inline SVG magnifier: `aria-hidden="true"`, not focusable, sized in `em`, colored with `currentColor`.
- Plugin CSS adds only the row layout (input flexes, button follows, label stays above) and the 24 by 24 minimum size, all zero-specificity. The theme styles the button and its focus ring, as with Apply.
- Editor: the toggle and display choice go in the Search panel; "Search button class" goes under Button Styles.
- Allowed together with the Apply button, with no rules linking the two.
- CHANGELOG, `[Unreleased]`, Added.

### Testing Decisions

- A good test reads the rendered front end, not renderer internals.
- Primary seam: the `query-filters` fixture's `render-surface.sh`, over real HTTP. Cases: button off by default; each display value; accessible name present and icon hidden in icon only; class applied; no button when search is off.
- Click behavior uses the existing form submit path, so it gets a manual check with AJAX on and off, with auto-apply on and off. No new browser-smoke case.
- Manual accessibility check: tab order, visible focus, and the announced name.

### Out of Scope

- An editable button label.
- A custom or picked icon, or a PHP filter for swapping the icon.
- A class picker (FW-7).
- Submitting on each keystroke.

### Further Notes

- Upstream PR hygiene: core-path changes and fixture changes go in separate commits.

### Resolution

Built in 69ea74e (fixtures b64c7b8, 3d3117d). Render harness 160 passed. Click, Enter, and keyboard checked on testbed with AJAX and auto-apply on and off, and without JavaScript. Editor toggle, display choice, class box, and preview checked. No screen reader run.
