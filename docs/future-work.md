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

Blocked by: —  •  Interacts with: FW-2 (that gap is why v1 allows one filter block per container), FW-3 (the AJAX live region must sit outside the region the wrapper swaps), FW-5 (closed) (starter templates rely on the page-key fix), FW-10 (closed) (a wrapped loop is claimed by a new path, which must carry the count settings too)

#### FW-2 — Two filter blocks on one loop interfere

Two GBQF filter blocks with the same `targetId` overwrite each other's custom-field ownership in the registry, and one block's submit wipes its sibling's URL params. It fails closed, not open, but it is a functional gap.

Detail home: `.scratch/shared-target-filter-blocks/issues/01-two-filter-blocks-one-loop.md`

Progress: Not started. Found 2026-10-14.

Open: Whether two blocks on one loop is a supported configuration at all. If not, the fix is an editor and debug-log warning plus a doc line; if so, per-target field merging and per-block key sets.

Blocked by: decision:whether two filter blocks on one loop are supported  •  Interacts with: FW-1, FW-10 (closed)

#### FW-7 — GenerateBlocks style picker for button classes

Replace FW-6's free-text class boxes with a picker that suggests the site's GenerateBlocks global-style class names, as GenerateBlocks itself does. The attributes stay plain strings, so it is an editor-only change.

Detail home: `docs/design-history/button-filters.md` (spec decision 9)

Progress: Not started. The `row:FW-6` blocker cleared when PR #9 merged.

Open: Whether GenerateBlocks exposes its global-style class list to the editor in a form a third-party block can read.

Blocked by: —  •  Interacts with: FW-6, FW-11 (closed) (a picker would serve the Search button's classes too)

#### FW-12 — Untested corners of the inherited-query path

A Query block that inherits the template's query is filtered through `generateblocks_query_data` and tested on one fixture archive. Four corners are untested: the legacy Query Loop block with inheritance on (no fixture renders one), a filtered set that itself spans two archive pages, a nested inheriting Query block (the visitor's search would merge twice), and filtering with AJAX on from page 2 of an archive.

Detail home: the inherited-query gotcha in `CONTEXT.md`, and the fixture README's section on the inherited-query archive

Progress: The main path shipped with a fixture archive and sections 14 and 15 of the render harness; the four corners are not started.

Open: How to author legacy Query Loop markup (it is a container structure the block editor generates), and whether a nested inheriting block is worth supporting.

Blocked by: —  •  Interacts with: FW-9 (closed) (the AJAX corner is a browser check)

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

Blocked by: —  •  Interacts with: FW-10 (closed) (both touch the control renderers), FW-16 (a new control type would need counts too), FW-18

#### FW-15 — Partial matching for custom field text inputs

A text input over a custom field finds only posts whose value equals what the visitor typed. Partial (or fuzzy) matching would make the control usable for free text.

Detail home: the Meta Box and ACF query mechanics in `docs/integrations.md`

Progress: Not started. Moved from the README's Roadmap section on 2026-12-28.

Open: Partial only or fuzzy too, and whether it is a per-field setting.

Blocked by: —  •  Interacts with: FW-10 (closed) (its matching decides which posts are counted), FW-16 (option counts must match the way values are compared), FW-18

#### FW-16 — Facet counts for custom field options

Extend FW-10's counts and unavailable options to Meta Box and ACF fields with a fixed list of choices. There is no term-count table for them, and ACF can store a list serialized in one row, so counting needs its own method.

Detail home: the scope section of `docs/design-history/result-counts.md`, and the query mechanics in `docs/integrations.md`

Progress: Not started. Split out of FW-10 on 2026-12-28. The `row:FW-10` blocker cleared when FW-10 closed.

Open: How to count serialized values without one query per choice, and whether the cost is acceptable. Once counted, these fields also take the two taxonomy rules from FW-17: a filter that cannot narrow the loop is hidden, and a dropdown with only "All" left is disabled.

Blocked by: —  •  Interacts with: FW-10 (closed), FW-14 (a new control type would need counts too), FW-15 (counts must match the way values are compared), FW-17 (closed), FW-18

### Accessibility

#### FW-3 — WCAG 2.2 AA baseline and its follow-ups

[ADR-0003](adr/0003-accessibility-target-current-wcag-aa.md) gates new and changed code on current WCAG AA but records the existing plugin as unaudited. This item carries the baseline audit. The defects it found are GitHub issues, not rows here: #4 (AJAX live region and focus), #5 (auto-apply keyboard browsing and the fetch race) and #6 (search label and control contrast).

Detail home: `.scratch/accessibility-audit/` (the baseline findings file and the baseline ticket under `issues/`)

Progress: An agent pass ran 2026-10-15 against 0.4.0 (`61715a8`) on GeneratePress with GenerateBlocks 2.4.1. Taxonomy checkbox group names fixed in `a3ecbb9`. The follow-ups were filed as #4, #5 and #6 on 2026-10-23. #6 shipped in 0.6.0. #4 is built (status sentence, live region, focus handling) and waits on a manual NVDA pass, and the fetch-race half of #5 landed with it; #5's keyboard-browsing decision is open. The pass is not a conformance claim.

Open: The human pass over the rows the agent pass marked needs-AT or needs-judgment.

Blocked by: —  •  Interacts with: FW-1, FW-8 (closed), FW-9 (closed), FW-10 (closed), FW-11 (closed)

### Code health

#### FW-18 — One module for custom fields

Gather what a Meta Box or ACF field is (label, choices, control type, selected values, and match rule) in one module with an adapter for each plugin, so rendering and querying ask the same place. A field is available only when its plugin is active and its integration is on.

Detail home: this item and the "Custom field" entry in `CONTEXT.md`

Progress: Being built on `feature/custom-fields`.

Blocked by: —  •  Interacts with: FW-14, FW-15, FW-16

## Closed / retired

Append-only ledger. Ids are **permanent**: a retired `FW-N` is never reused or reassigned, and this ledger is the only record of the high-water mark.

| ID | Item | Outcome | Landed / detail home |
|---|---|---|---|
| FW-4 | Targeting module follow-ups | Three follow-ups to the 0.4.0 targeting module: the deprecated `Filters::register_target()` shim dropped, a repo-wide WPCS pass with a blocking phpcs workflow, and field labels built from the rendered control instead of a predicate that re-derived the render cascade. | `2b06351`, PR #3 (`7583ae2`), `61715a8`; `docs/design-history/targeting-module.md` |
| FW-5 | Reset the Query page key on filter change | Only the AJAX path failed: it kept `query-{id}-page`, so narrowing a filter from page 3 to a one-page result came back empty. Fixed in JS and in the server-rendered Reset URL, with a paging fixture page. | `68cb68f`; `docs/design-history/ajax-page-reset.md` |
| FW-6 | Button filter control | A `buttons` control type: a labelled group of native radios with a leading "Any", styled by block-wide class boxes for the options, Apply and Reset. The checked look is pure CSS (`:has(input:checked)`), so the planned active-class box and JS toggle were dropped mid-build. The class picker is deferred to FW-7. | PR #9 (`5a5bd5d`); `docs/design-history/button-filters.md` |
| FW-8 | Split the filter block render function | Meta Box and ACF fields share one renderer, and every radio group and dropdown, taxonomies included, comes from one helper each. The form markup did not change. Two display bugs found on the way were fixed first, and a fixture page now renders every custom field control. | `3ef26db`, `5954331`, `c6c6cf5`, CHANGELOG `[Unreleased]`; `docs/design-history/render-split.md` |
| FW-9 | Browser smoke run for AJAX, front-end JS and the editor | A local Playwright run (`tools/browser-smoke/`) over the AJAX announcer and focus handling, the front-end basics, and saving from the editor sidebar. Not a release gate and not run in CI. | `f38d82a`, `6488848`; `docs/design-history/browser-smoke.md` |
| FW-10 | Facet counts and unavailable options for taxonomy filters | Optional result counts on taxonomy options, and options with no results hidden, disabled, or removed (on by default), refreshed before Apply. Ships without a cache: on 5,000 posts with no persistent object cache, a median 46 to 67 ms added per uncached render. Custom fields are FW-16. A screen reader run is not recorded. | `a1d0419`, CHANGELOG `[Unreleased]`; `docs/design-history/result-counts.md` |
| FW-11 | Optional Search button for the search filter | An off-by-default submit button beside the search input, showing a magnifier icon, "Search", or both, with its own class box. A screen reader run was not done. | `69ea74e`, CHANGELOG `[Unreleased]`; `docs/design-history/search-button.md` |
| FW-17 | Bring the filter controls in line with the shared filter rules | The unfiltered choice says "All" everywhere. Terms are listed as an indented tree, a taxonomy filter that cannot narrow its loop is hidden, and a dropdown with only "All" left is disabled. A parent category now includes its child categories, decided on the way because the indent exposed the difference. A screen reader run was not done. | `9a8165e`, `1d31247`, `ccb93c4`, `6cefc99`, `c2c1137`, CHANGELOG `[Unreleased]`; [ADR-0003](adr/0003-accessibility-target-current-wcag-aa.md) |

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
