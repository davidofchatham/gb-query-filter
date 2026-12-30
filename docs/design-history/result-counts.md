# Result counts and unavailable taxonomy options (FW-10)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is not corrected when code later moves. Cite it for provenance, never as a statement of how the code works now. For current state read [CONTEXT.md](../../CONTEXT.md), the [ADRs](../adr/), and the code.

**Provenance.** A spec written on 2026-12-28 and built on 2026-12-28 and 29 on `feature/result-counts` (`edf1b19` to `3ccb039`). It was a private local file; it is lifted here whole, headings demoted one level. The closing section is from the build tickets.

---

## Spec: Result counts and unavailable taxonomy options

Status: done (a1d0419)

Tracker item: FW-10. Designed in a grilling session on 2026-12-28. Supersedes `idea.md`.

### Problem

A taxonomy filter lists every term that has posts anywhere on the site (`get_terms( hide_empty => true )`). Every option looks selectable, whether or not it can return anything in this Query Loop under the other active filters.

### Solution

Each option can show how many posts it would return, and an option that would return nothing is hidden, disabled, or removed. PHP computes the numbers while the Query Loop renders and writes them on the loop's root element. The front-end script applies them to the filter form.

### Scope

In: taxonomy fields, on a Query block that a filter block with a target claims, including a Query block that inherits the template's query.

Behaves exactly as today (no counts, no disabling, no hiding):

- The legacy Query Loop block, which never reaches `generateblocks_query_data`.
- A loop with an author-set offset, where the skipped posts would make the numbers wrong.
- A loop with no `WP_Query` to read, and a filter block with no target.
- Any page without JavaScript.

Out of v1:

- Meta Box and ACF fields (FW-16).
- A "hide" choice for checkboxes and buttons.
- A dedicated lightweight endpoint for counts, a custom cache, and a term limit.
- Special handling for two filter blocks on one loop (FW-2). Only the registered block's taxonomies are counted; a field with no counts in the data is left alone.

### Settings

Two independent block attributes. Suggested names; the labels are decided.

| Attribute | Label | Default |
|---|---|---|
| `showCounts` | Show result counts | off |
| `limitOptions` | Remove or disable options with no results | **on, saved blocks included** |

- Both defaults are the registered defaults, in PHP and JS alike. No entry in the default block variation is needed.
- `limitOptions` on everywhere is deliberate: it changes existing targeted filters on update, and needs a clear CHANGELOG entry. It stays off while the feature is being built; ticket 06 turns it on.
- Help text says that dropdowns remove options while checkboxes and buttons disable them, that terms which never apply to the loop are hidden, and that the editor preview shows none of this because it has no loop to count.
- Counts on with `limitOptions` off: an empty option shows "(0)" and stays selectable.
- Both off: no count query runs and no attribute is written.

### What a number means

An option's number is the posts matching **the loop's own query, plus every other active filter, plus this option**, ignoring what is selected in the same field. With "Red" ticked, "Blue (5)" means 5 posts are blue. Numbers in one field can add up to more than the results shown.

- "Other active filters" includes search and custom fields, not only taxonomies.
- The number is what choosing the option returns. Match the existing clauses: `category` and `post_tag` do not include child terms, every other taxonomy does. A parent category whose posts are all in child categories therefore counts 0.
- Count all matching posts, not one page: ignore paging.
- Constraints added by other plugins count too, including those hooked after ours. A number that ignores them would promise results the loop does not show.

**Never applies** means a count of 0 with no visitor filters at all, from the loop's own query. This set does not change as the visitor filters.

### Option states (`limitOptions` on)

| Option | Checkboxes and buttons | Dropdown |
|---|---|---|
| Selected | Visible and usable, whatever its count | Same |
| "Any" | Never numbered, never disabled | Same |
| Never applies to this loop | Hidden | Removed |
| Emptied by the other filters | Native `disabled` | Removed |
| Has results | As today | As today |

- A field left with no options other than "Any" because none applies to the loop is hidden, label included. A selected option keeps its field visible.
- Selection is read from the form's live state.
- The option that has focus is never disabled or hidden until focus leaves it.
- Dropdown options are removed from and restored to the DOM in their original order; hiding `<option>` with CSS is unreliable across browsers.
- Native `disabled`, not `aria-disabled`: the latter needs script to block selection and can trap arrow keys in a radio group.
- The disabled state has a visual cue beyond color and dimming, on buttons too, where the radio itself is not visible.
- Counts are plain text inside the label or option: "Term name (12)".

### Delivery

- The counts travel on the loop's root element, beside `data-gbqf-status`, for claimed loops only (security invariant 2) and only for taxonomies the block owns (invariant 3). Markup does not vary by request header, so cached pages stay correct.
- The filter block renders before its loop, so its settings must reach the loop's render through the Target registration. The registry does not hold query args, contrary to `idea.md`.
- The script applies the counts on page load and after each AJAX swap, reading them from the fetched loop. The form is never re-rendered, so focus and pending input survive.
- Accepted: hiding by script can shift the layout once, on page load.

### Refresh before Apply

In a form with an Apply button, each change refreshes the *options* for the pending selections. The results, the URL, and the Reset link do not change until Apply.

- Applies whether AJAX is on or off, as long as the target is found. The AJAX setting governs only how results update. New blocks start with AJAX off and an Apply button, so this is the common case.
- Runs only when `showCounts` or `limitOptions` is on.
- Uses the existing full-page fetch with the pending values and page keys dropped. Combine rapid changes into one request and abort outdated ones; Apply cancels a pending refresh.
- Text inputs refresh on `change`, not on every keystroke.
- While a request runs, and if it fails, options emptied by other filters are selectable again (disabled ones enabled, removed dropdown options restored). Numbers stay as last known. Terms that never apply stay hidden. A failed refresh never submits the form.

An auto-apply form needs none of this: its results and options arrive in the same response.

### Announcements

- After an AJAX results update, only the existing sentence ("Showing 12 of 57 results").
- After a refresh before Apply, "Filter options updated", only if some option's availability or number changed since the last completed update. Same delay as the results sentence, so a burst gives one message. Re-enabling options during the request does not count as a change.
- The live region is rendered today only with AJAX on. It must also be rendered for an AJAX-off Apply form that can refresh.

### Cost

Per uncached render of a claimed loop, roughly: one lookup of matching posts with no visitor filters, one with all of them, and one for each taxonomy with a selection, each followed by a grouped term count. With no active filters, the first two are the same.

**Release check:** measure on a site with about 5,000 matching posts. Add a cache only if counting adds more than about 100 ms. Record the measurement in FW-10's Progress line.

### Tests

- Render harness (`tools/fixtures/query-filters/`): seeded posts with known counts. Cover no filters, own-field exclusion, two fields together, search plus taxonomy, a preset constraint, child terms (category versus custom taxonomy), an inheriting Query block, a later page, a term that never applies, an unowned taxonomy, an unclaimed loop, an offset loop, and both settings off.
- Browser smoke run (`tools/browser-smoke/`): each option state per control type, a selected option with no results, focus on an option about to be disabled, refresh before Apply with AJAX on and off, out-of-order and failed refreshes, results and URL unchanged before Apply, and the announcement.

### Docs on ship

- `CHANGELOG.md`: the feature, and that existing targeted filters change on update.
- `README.md`: both settings, and the offset and legacy-loop limits.
- `CONTEXT.md`: the counts attribute beside the AJAX announcements section, and the refresh before Apply.
- ADR-0003: native `disabled`, the focus rule, and the refresh announcement.

### Left to the implementer

- Attribute names, the counts attribute's name and format, and the debounce length.
- How per-field queries are built. Removing one field's clause from the final args keeps constraints from later-hooked plugins; replaying from the args before our filters does not.

---

## Known limits at merge

- Posts another plugin removes in `posts_results` or `the_posts` are still counted.
- Apply followed by another change before its response can give both the results sentence and "Filter options updated".
- A focused option disabled only after focus leaves can cause one extra announcement on the next refresh.
- No test clicks Apply while a refresh request is in flight, lets a superseded request answer, or types during the delay.
- No screen reader run is recorded.
