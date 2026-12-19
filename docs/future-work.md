# Future work tracker

**Not a roadmap.** No committed timeline on anything here. This is a single *visible* index of non-bug work: the tracked, reviewable surface over detail homes that are mostly private (`.scratch/` is gitignored). It duplicates no detail; open the linked home for the full design and rationale. One heading block per **`FW-N` id**.

- **Bugs do NOT go here** → GitHub Issues. See `docs/agents/issue-tracker.md` for the split and why.
- **Detail lives in its home**: a `.scratch/<slug>/` spec and its tickets, or a `.scratch/plans/*.md` file. An item states only *that the work exists, what gates it, what it touches, where it stands, and where to read more*.
- **Cross-refs use ids, never prose**, so a reworded item never orphans a reference. `FW-7` is an item here · `#7` is a GitHub issue · `<slug>/03` is a local ticket. A bare integer is ambiguous between all three.
- **Ids are permanent.** A shipped or cut item's id retires to the Closed / retired ledger, never reused or reassigned.
- **Fork-only.** This file, `CLAUDE.md`, `docs/agents/`, `docs/design-history/` and `tools/guards/` exist on this fork's `main` only. Never include them in a pull request to `claytonschase/gb-query-filter`.

## Index

- [Item shape](#item-shape)
- [Progress, not status](#progress-not-status)
- [Trackers](#trackers)
  - [Filtering and targeting](#filtering-and-targeting)
  - [Accessibility](#accessibility)
  - [Code health](#code-health)
- [Closed / retired](#closed--retired)
- [Maintenance](#maintenance)

## Item shape

Each item is a `#### FW-N — <title>` heading followed by a fixed set of labeled lines:

- A **description** paragraph (1-3 sentences): what the item IS. Stable, rarely re-edited; not current state, not history.
- **Detail home:** where the design/rationale and the implicit certainty (concept vs planned) live. Never duplicated here.
- **Progress:** where the work actually stands. Always present, even if just "Not started." Rules below.
- **Open:** what's still undecided or unbuilt, when there's a real done/open split. Omitted when there's nothing beyond Progress worth stating separately.
- **Blocked by:** hard prerequisite, typed (below). **Interacts with:** soft coupling (reshapes, or is reshaped by) as `FW-N` ids, never a gate. Both on one line; `—` means unblocked.

### Typed blockers

A blocker is written as `<type>:<referent>`, because this field is agent-maintained and the type is what tells an agent whether it may act on the cell:

| Type | Means | Clears when |
|---|---|---|
| `row:FW-N` | Another item must land first | That item reaches Closed / retired; **an agent may clear it unasked** |
| `ship:X.Y.Z` | A version must ship first | That version is released; **an agent may clear it unasked** |
| `decision:<what>` | An open human choice | A human makes it. **Never auto-cleared, never auto-started** |
| `code:<condition>` | A state elsewhere that does not hold yet | The condition holds. Re-derivable by grep, so an agent may clear it, but must state the check in Progress |
| `—` | Unblocked | — |

**A blocker states a CODE FACT, never a scheduling preference**: "this cannot land until X", not "do this after X". If the ordering is a preference, it belongs in the description, not here.

> **Agent pickup:** an item is startable when `Blocked by:` is `—` or every `row:`/`ship:`/`code:` gate it names is satisfied. **A `decision:` gate is human-resolved. Do not auto-start it**, and do not resolve the decision yourself to unblock it. `Interacts with:` never blocks. An item whose Progress says a build is live is already being worked; read its Detail home for real state before touching it.

## Progress, not status

A `Progress:` line is allowed, but only for statements that stay true FOREVER once true: a half shipped, a measurement taken, a condition met. "Phase 2 of 3, ~60% done" is stale the moment work continues, so live estimates, phase names, percent-done and remaining-task counts belong in the branch, the plan, or the commit that owns the real state. **Progress is a few lines, never a build log.**

**There is no In-flight section.** Lifecycle is two-valued: an item is in a tracker section, or it is in **Closed / retired**. Progress carries the "someone is building this" bit by naming the branch or commit that holds the real state.

## Trackers

### Filtering and targeting

#### FW-1 — Filtered Query: a prebuilt Query Loop with its filter attached

A ready-made GenerateBlocks Element variation that holds a filter block and a Query Loop and wires them together by construction, so an author types no `targetId` and obeys no document-order rule. Adds to the existing standalone-filter route; does not replace it.

Detail home: `.scratch/filtered-query-wrapper/spec.md` and its tickets under `.scratch/filtered-query-wrapper/issues/`

Progress: Specified in a grilling session on 2026-10-14; the tickets are framed and none is started.

Blocked by: —  •  Interacts with: FW-2 (that gap is why v1 allows one filter block per container), FW-3 (the AJAX live region must sit outside the region the wrapper swaps), FW-5 (closed) (starter templates rely on the page-key fix), FW-10 (a wrapper that re-renders the form on swap eases count refresh)

#### FW-2 — Two filter blocks on one loop interfere

Two GBQF filter blocks with the same `targetId` overwrite each other's custom-field ownership in the registry, and one block's submit wipes its sibling's URL params. It fails closed, not open, but it is a functional gap.

Detail home: `.scratch/shared-target-filter-blocks/issues/01-two-filter-blocks-one-loop.md`

Progress: Not started. Found 2026-10-14.

Open: Whether two blocks on one loop is a supported configuration at all. If not, the fix is an editor and debug-log warning plus a doc line; if so, per-target field merging and per-block key sets.

Blocked by: decision:whether two filter blocks on one loop are supported  •  Interacts with: FW-1, FW-10

#### FW-7 — GenerateBlocks style picker for button classes

Replace FW-6's free-text class boxes with a picker that suggests the site's GenerateBlocks global-style class names, as GenerateBlocks itself does. The attributes stay plain strings, so it is an editor-only change.

Detail home: `docs/design-history/button-filters.md` (spec decision 9)

Progress: Not started. The `row:FW-6` blocker cleared when PR #9 merged.

Open: Whether GenerateBlocks exposes its global-style class list to the editor in a form a third-party block can read.

Blocked by: —  •  Interacts with: FW-6, FW-11 (a picker would serve the Search button's classes too)

#### FW-10 — Facet counts and disabled zero-result options

Filter options can show how many posts they would return, and an option that would return nothing under the other active filters is disabled, at least visually. Counts are conditional on the target query and the other fields, unlike today's site-wide `hide_empty` term list.

Detail home: `.scratch/facet-counts/idea.md`

Progress: Idea sketch only, written 2026-12-18; not specified.

Open: Disable versus hide, visual-only versus `aria-disabled`, opt-in attributes, OR-group count semantics, and whether v1 covers taxonomies only (custom fields have no term-count table).

Blocked by: decision:disable versus hide, and taxonomies-only scope for v1  •  Interacts with: FW-1 (a wrapper that re-renders the form on swap makes count refresh easier), FW-2 (counts need one unambiguous target per block), FW-3 (zero-count state and count announcements fall under the accessibility gate), FW-8 (both touch the control renderers)

#### FW-11 — Optional Search button for the search filter

The search field gets an optional submit button of its own, with a text label, an icon, or both. Today the field submits only on Enter or through the block's Apply button, which is easy to miss, especially on touch screens.

Detail home: `.scratch/search-button/idea.md`

Progress: Idea sketch only, written 2026-12-18; not specified.

Open: Whether the button is a new attribute set or reuses the Apply button's classes, where the icon comes from (inline SVG, a GenerateBlocks icon, or a user-supplied one), how an icon-only button gets an accessible name, and how it behaves with auto-apply on.

Blocked by: —  •  Interacts with: FW-3 (an icon-only button needs an accessible name and a visible focus state), FW-6 (closed) (its Apply and Reset button classes), FW-7 (a class picker would serve this button too)

#### FW-12 — Untested corners of the inherited-query path

A Query block that inherits the template's query is filtered through `generateblocks_query_data` and tested on one fixture archive. Four corners are untested: the legacy Query Loop block with inheritance on (no fixture renders one), a filtered set that itself spans two archive pages, a nested inheriting Query block (the visitor's search would merge twice), and filtering with AJAX on from page 2 of an archive.

Detail home: the inherited-query gotcha in `CONTEXT.md`, and the fixture README's section on the inherited-query archive

Progress: The main path shipped with a fixture archive and sections 14 and 15 of the render harness; the four corners are not started.

Open: How to author legacy Query Loop markup (it is a container structure the block editor generates), and whether a nested inheriting block is worth supporting.

Blocked by: —  •  Interacts with: FW-9 (the AJAX corner is a browser check)

#### FW-13 — The merged search term inside an inherited Query block on a search page

On a real search page, a search filter on an inheriting Query block merges the visitor's filter term into the page's own search, so `get_search_query()` inside the block reads "foo bar" where the page's search was "foo". The block's conditional tags already describe the page; this is the one value that still comes from the replacement query.

Detail home: the inherited-query gotcha in `CONTEXT.md`

Progress: Not started. Found while measuring the page-identity fix, 2026-12-18; not reproduced in a fixture.

Open: Whether to leave it (the loop does use the merged term, so a title that reads it is describing the loop), or to override `s` for readers outside the loop, which would conflict with the loop's own use of it.

Blocked by: —  •  Interacts with: FW-12 (the same inherited-query path)

#### FW-14 — A checkboxes control for Meta Box fields

Meta Box fields render as a select, radio group, or text input, so no control sends several values for one field, although the query side now ORs them (#16). A `checkboxes` control type would let a `checkbox_list` field be filtered from the page, as an ACF checkbox field already is.

Detail home: the Meta Box section of `docs/integrations.md`

Progress: Not started. Split out of #16 on 2026-12-19; the query side shipped there.

Open: Which Meta Box field types map to it (`checkbox_list`, `select` with `multiple`), and the editor control list, renderer, and docs each need the new type.

Blocked by: —  •  Interacts with: FW-10 (both touch the control renderers)

### Accessibility

#### FW-3 — WCAG 2.2 AA baseline and its follow-ups

[ADR-0003](adr/0003-accessibility-target-current-wcag-aa.md) gates new and changed code on current WCAG AA but records the existing plugin as unaudited. This item carries the baseline audit. The defects it found are GitHub issues, not rows here: #4 (AJAX live region and focus), #5 (auto-apply keyboard browsing and the fetch race) and #6 (search label and control contrast).

Detail home: `.scratch/accessibility-audit/` (the baseline findings file and the baseline ticket under `issues/`)

Progress: An agent pass ran 2026-10-15 against 0.4.0 (`61715a8`) on GeneratePress with GenerateBlocks 2.4.1. Taxonomy checkbox group names fixed in `a3ecbb9`. The follow-ups were filed as #4, #5 and #6 on 2026-10-23. #6 shipped in 0.6.0. #4 is built (status sentence, live region, focus handling) and waits on a manual NVDA pass, and the fetch-race half of #5 landed with it; #5's keyboard-browsing decision is open. The pass is not a conformance claim.

Open: The human pass over the rows the agent pass marked needs-AT or needs-judgment.

Blocked by: —  •  Interacts with: FW-1, FW-8, FW-9, FW-10, FW-11

### Code health

#### FW-8 — Split the filter block render function

`Blocks::render_query_filter_block()` resolves fields, registers the Target, loads field definitions and renders every control in one function, with three near-copy radio-group renderers and two near-copy field-list parsers. Split it by job and reuse `button_group()`, with no markup change.

Detail home: `.scratch/render-split/spec.md`

Progress: Not started. Found in a whole-repo audit on 2026-12-10.

Blocked by: —  •  Interacts with: FW-3 (its accessibility follow-ups touch the same renderers), FW-10 (counts and disabled state touch the same renderers)

#### FW-9 — Browser smoke run for AJAX, front-end JS and the editor

The fixtures assert PHP-side behavior over HTTP only. A real-browser run covers what they cannot see: the AJAX swap, `gbqf-frontend.js`, and the editor sidebar.

Detail home: `.scratch/browser-smoke/spec.md`

Progress: Not started. Raised after the 0.6.0 release, which changed all three areas with no automated coverage. First case to build: the result announcer and focus handling from #4 (one announcement per burst, focus kept or rescued, the fetch race on a throttled network), proven by hand on 2026-12-19 and recorded in the detail home.

Blocked by: —  •  Interacts with: FW-3, FW-12 (its AJAX-on-an-archive corner is a browser check)

## Closed / retired

Append-only ledger. Ids are **permanent**: a retired `FW-N` is never reused or reassigned, and this ledger is the only record of the high-water mark.

| ID | Item | Outcome | Landed / detail home |
|---|---|---|---|
| FW-4 | Targeting module follow-ups | Three follow-ups to the 0.4.0 targeting module: the deprecated `Filters::register_target()` shim dropped, a repo-wide WPCS pass with a blocking phpcs workflow, and field labels built from the rendered control instead of a predicate that re-derived the render cascade. | `2b06351`, PR #3 (`7583ae2`), `61715a8`; `docs/design-history/targeting-module.md` |
| FW-5 | Reset the Query page key on filter change | Only the AJAX path failed: it kept `query-{id}-page`, so narrowing a filter from page 3 to a one-page result came back empty. Fixed in JS and in the server-rendered Reset URL, with a paging fixture page. | `68cb68f`; `docs/design-history/ajax-page-reset.md` |
| FW-6 | Button filter control | A `buttons` control type: a labelled group of native radios with a leading "Any", styled by block-wide class boxes for the options, Apply and Reset. The checked look is pure CSS (`:has(input:checked)`), so the planned active-class box and JS toggle were dropped mid-build. The class picker is deferred to FW-7. | PR #9 (`5a5bd5d`); `docs/design-history/button-filters.md` |

## Maintenance

- **Order by id.** Items within a tracker section, and rows in Closed / retired, sit in ascending `FW-N` order. A new item goes at the end of its section; a closing row slots in by number.
- **New non-bug idea** → add a `#### FW-N` heading block under the right tracker section, using **(highest live id ∪ highest retired id) + 1**; never reuse a retired id. Put the detail in a home, not here. Don't let work exist *only* in a hidden file with no item here.
- **Build starts** → say so in `Progress:`, naming the branch or commit that owns the real state. Do not record phase, commit or remaining-task counts in the item.
- **Ships** → move the item to **Closed / retired** as a row, collapsing description + progress into one Outcome cell, and point Landed at the CHANGELOG version and the lifted `docs/design-history/` record. Then append ` (closed)` to its id wherever a live item's `Interacts with:` names it.
- **`Interacts with:` is recorded on both sides.** A one-sided link is invisible from the item that needed to see it.
- **An item may carry a COUNT only when the count IS the deliverable.** An argument count, cited as evidence for a claim, decays into a false statement that still reads as current.
- **Cut work retires too.** A withdrawn item moves to the ledger with its outcome; a deleted item reads as an id that never existed.

<!--
Detail-home paths under `.scratch/` are gitignored and unreadable to anyone but
the author -- that is the point of this file, not a defect in it. A committed
file elsewhere in the repo must cite the FW id, never the path.
-->
