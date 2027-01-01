# Split the filter block render function (FW-8)

> **DESIGN HISTORY — A RECORD, NOT A CURRENT-STATE SOURCE.** This file says what was decided and built when it was written, and is not corrected when code later moves. Cite it for provenance, never as a statement of how the code works now. For current state read [CONTEXT.md](../../CONTEXT.md), the [ADRs](../adr/), and the code.

**Provenance.** A spec from an audit on 2026-12-10, revised in a grilling session and built on 2027-01-01 (`3ef26db` the fixture page, `5954331` the display fixes, `c6c6cf5` the split). It was a private local file; it is lifted here whole, headings demoted one level. Where the decisions below differ from the spec, the decisions are what was built.

## Decisions (2027-01-01)

1. **One `meta_field()` renderer, not `mb_field()` and `acf_field()`.** Once loaded, both integrations hold a label, choices, a value, and a control type. A true/false field becomes a Yes/No choice list. Each integration keeps its own loader.
2. **One select helper too**, used by taxonomies and both integrations, because FW-17 changes the dropdown's wording, disabled state, and indentation.
3. **An ACF control shows the URL's value whatever its shape**: the first of a list in a single-value control, and a plain value ticked in a checkbox set. Before, the loop was filtered while the control showed nothing selected.
4. **A field's own empty choice is dropped.** It filters nothing, and it stood beside the unfiltered choice.
5. **The wrapper, Target registration, search field, actions, and live region stay inline.** Each exists once and shares local variables.
6. **The proof is a permanent fixture page plus a one-time markup comparison.** The pages that existed never rendered several of the merged branches. 22 page requests were compared before and after; the only difference was a selected taxonomy option written `selected='selected'` instead of `selected`.

---

## Split the filter block render function

Status: done (c6c6cf5)

Found in a whole-repo audit on 2026-12-10 (findings 11 and 12).

### Problem

`Blocks::render_query_filter_block()` (`includes/class-gbqf-blocks.php`) is about 660 lines and does four jobs: it resolves the field lists, registers the Target, loads field definitions, and renders every control.

- Three radio groups are near-copies of `button_group()`: the Meta Box radio branch, the ACF true/false branch and the ACF radio branch each rebuild "radio group with a leading Any", differing only in the wrapper and option classes. An accessibility fix has to land in four places.
- The Meta Box and ACF effective-field parsing (repeater attribute first, legacy comma list as fallback, then de-duplicated ids) is the same block twice, differing only in attribute names.

### Proposed shape

- `button_group()` takes a group class and an option class, and the three radio branches call it.
- `mb_field()` and `acf_field()` render one field each, the way `taxonomy_field()` already does.
- One `effective_fields( $enabled, $list_attr, $csv_attr )` helper returns the field ids for either integration.

### Constraints

- Markup must not change: the fixture's §6 accessibility checks and the buttons page pin it. A markup diff of every fixture page before and after is the acceptance check.
- Interacts with FW-3 and #4: do this before the next accessibility change to these renderers, so that change lands once.
