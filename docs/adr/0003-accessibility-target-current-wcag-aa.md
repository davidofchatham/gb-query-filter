# ADR-0003: Accessibility target is current WCAG AA (WCAG 2.2 AA as of 2026-06)

**Status:** Accepted

## Context

The plugin renders interactive form controls (selects, checkboxes, search inputs, reset buttons) on public-facing pages, and swaps Query Loop content via AJAX. These are exactly the surfaces where accessibility regressions are easy to introduce and hard to notice.

Two things need separating, and the original version of this ADR conflated them:

1. **What standard we hold to** — and the fact that the standard itself moves over time.
2. **What we have actually verified about the existing code** — which, so far, is nothing formal.

## Decision

**Target the current WCAG AA level, not a frozen version.** As of this ADR (2026-06) that is [WCAG 2.2 AA](https://www.w3.org/WAI/WCAG22/quickref/). When a newer version becomes the W3C Recommendation (e.g. WCAG 3.0), the target follows it; this ADR is then superseded by one naming the new version. Treat "WCAG 2.2 AA" below as the snapshot at write-time, not an eternal pin.

**AA is an invariant for code we add or change — not a verified property of the existing plugin.** Concretely:

- Any control or rendered output that this work *adds or modifies* must meet current WCAG AA before it ships. Treat an a11y miss in your own diff like a security miss — a blocker.
- Practical checklist: every form input has an associated `<label>`; controls without a visible label get an `aria-label`; visually-hidden labels use `.screen-reader-text`; all controls keyboard-navigable with a visible focus indicator; AJAX content updates announce via an ARIA live region; colour contrast meets AA.
- **Visible labels by default (decided 2026-10-15).** Every control renders a persistent visible label by default. A placeholder is never the only visible label. A visually hidden label is allowed only as an explicit opt-out chosen by the site author, never as the default.
- **Search label opt-out and inherited styles (decided 2026-10-26, issue #6).**
  - The search label is visible by default, existing blocks included. The opt-out is a `hideSearchLabel` block attribute (default off). The label text is fixed and translatable.
  - A visible label renders no `placeholder`: it would repeat the label and add a contrast obligation. Only the opt-out renders one, as the visible prompt; its 4.5:1 contrast on the field's background is then the site author's responsibility, because the theme owns that color.
  - The invariants cover plugin-rendered UI, so the plugin ships a minimal, overridable default: a border of at least 3:1 on white and a focus ring that a theme's `outline: none` cannot remove. The border sits in `:where()`, so any border rule a theme sets on these controls wins, and a theme whose own border is under 3:1 stays under it; providing 3:1 boundaries then falls to the site author. The plugin does not restyle layout: its own layout rules (the form grid, field, option, and actions rules) are in `:where()` too, so a theme or author class overrides them at any specificity.

- **AJAX result announcements and focus (decided 2026-12-19, issue #4).**
  - Each completed AJAX swap is announced through a `role="status"` region, whatever the text: a swap that returns the same count as before still announces, so the user learns their change took effect. The region is emptied when a request starts and written once, 700 ms after the last swap lands, so a burst of changes is one announcement. There is no "Loading" message: `aria-busy` marks the loop, and a spoken message on every keystroke would double the noise.
  - The sentence says how many results are shown and, where a trustworthy total exists, of how many ("Showing 12 of 57 results", "No results found"). Where it does not, it counts what is shown, and with no count at all it says "Results updated".
  - Focus stays where the user is, because the swap does not replace the form. It moves only when the focused element is removed: to the Query Loop if the focus was inside the results, to the form if it was on the Reset link as Reset hides. It is never left on `<body>`.
  - A response without the target loop falls back to a full submit, so the region never reports results that did not arrive.
  - The full-reload path announces nothing and gets a fresh page, which is accepted.

- **No reload on selection (decided 2026-12-28, issue #18).**
  - A block applies on selection only when AJAX is on and it has a target ID. Otherwise it renders the Apply button, whatever `enableApplyButton` says: a reload on every change is an unannounced change of context (3.2.2) that loses the user's place and focus.
  - It is enforced at render, not by an editor warning, so blocks already saved are covered. A visible "this reloads the page" notice might meet 3.2.2 but would leave the lost place and focus, so it was rejected.
  - Two reloads remain and are accepted: a failed AJAX request falls back to one full submit, and a target ID that matches no element on the page (a setup mistake, logged in debug mode) still reloads on selection.

- **Options with no results (decided 2026-12-28, FW-10; the dropdown and hidden filter rules 2027-01-01, FW-17).**
  - An option the other filters have emptied gets native `disabled` in checkboxes and buttons, not `aria-disabled`: the latter needs script to block selection and can trap arrow keys in a radio group. The state has a visual cue beyond color and dimming, on buttons too. Dropdowns remove the option instead, and a dropdown with only "All" left is natively disabled, with a dashed border as the cue.
  - A selected option stays usable whatever its count. The option or field that has focus is never disabled or hidden until focus leaves it.
  - A filter that cannot narrow the loop, because every term it offers is on every post, is hidden with its label unless it has a selection.
  - After a refresh before Apply, the live region says "Filter options updated", only if some option's number or availability changed since the last completed update, on the same delay as the results sentence. Re-enabling options while the request runs does not count. After an AJAX results update only the results sentence is spoken.

- **Child terms (decided 2027-01-01, FW-17).**
  - Checkboxes and dropdown options are indented under their parent. An indent is visual only (1.3.1), so a child checkbox also carries hidden text naming its direct parent: "Dogs, in Animals".
  - Known limit: a dropdown conveys the parent by order and indent alone. An `<option>` holds no hidden text, an `<optgroup>` would make the parent unselectable, and visible "Animals: Dogs" labels were rejected as noise.
  - A button row wraps, so it has the tree order and no indent, and shows no relationship that assistive technology would miss.

**The existing codebase is unaudited.** No formal WCAG audit has been run against the current plugin. Compliance of code we have not touched is *unverified* — do not assume it conforms, and do not state in docs or release notes that the plugin "is WCAG 2.2 AA compliant." A full baseline audit is a separate, open task (track it as an issue under `.scratch/` per the issue-tracker convention).

## Consequences

- The gate is enforceable because it applies to diffs we control, not to a whole codebase we have not measured.
- Until the baseline audit happens, the honest claim is "new and changed code targets WCAG AA; the plugin as a whole is not yet audited."
- When the standard version moves, write a superseding ADR rather than silently editing the version here.

## Alternatives rejected

- **Hard-pin WCAG 2.2 AA forever:** ages as the standard advances; forces the target to lie once 2.2 is superseded.
- **Claim the existing plugin is already AA-compliant:** unverified; would be a false assurance.
- **Downgrade AA to a non-binding goal:** too weak — it removes the gate on new work, which is the one place we *can* guarantee compliance.
- **WCAG 2.1 AA / AAA:** 2.1 is an older baseline (2.2 adds focus-appearance and target-size criteria relevant to these controls); AAA is stricter than the public-web norm and not warranted for this control set.
