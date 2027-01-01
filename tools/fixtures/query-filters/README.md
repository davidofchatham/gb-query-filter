# query-filters blueprint

Fixtures for two rules a filter block must not be able to break:

1. **Which** GenerateBlocks Query Loop it is allowed to touch — [ADR-0001](../../../docs/adr/0001-targeted-scope-default.md) and security invariant 2 in [CONTEXT.md](../../../CONTEXT.md).
2. **Which fields** it is allowed to filter on within a loop it does own — security invariant 3 (blueprint v3).

## Why it needs a render harness

`Targeting::register()` runs from the filter block's `render_callback`, and the targeting decision runs inside `generateblocks_query_wp_query_args` while GenerateBlocks renders a `generateblocks/query` block. Under wp-cli neither fires — so all five loops look identical there no matter what the plugin does, and every "this loop was not filtered" check passes vacuously. The same is true of field ownership: it is read from a rendering block's attributes, so under wp-cli no block owns anything and §9 would pass vacuously too.

So the split is deliberate:

| file | asserts |
|---|---|
| `schema.php` | registers the Meta Box and ACF fields (loaded on every request via a mu-plugin stub, because GBQF reads both registries at *render* time) |
| `verify.php` | the fixtures are real (posts, meta values, page, five loops, three filter blocks, both fields registered, ownership disjoint, the v5 taxonomy page) |
| `render-surface.sh` | the targeting and ownership rules, against real HTTP responses |
| `run.sh` | nothing itself: runs the stages above in one call and prints only failures and totals |

## The fixture

One page, `/gbqf-targeting/`, with five Query Loops over the same four posts. They differ only in how a filter block claims them, so a difference in the rendered result set is attributable to the targeting rule and nothing else.

| loop | claimed by | expected |
|---|---|---|
| `control` | nothing | never filtered |
| `unscoped` | a filter block with `targetId ''` | not filtered under the `targeted` scope (§2) |
| `scoped` | a filter block naming its id | filtered by its own scoped params |
| `legacy` | nothing, but carries `gbqf-target-orphan` | never filtered (§4) |
| `classmatch` (v2) | a filter block naming one of its **classes** | filtered by its target's scoped params (§5) |

`classmatch` exists because every other loop is claimed by HTML ID, where the matched **target key** and the **loop's own id** happen to be equal — so v1 could not tell which of the two the code actually uses. Here they differ on purpose: target `gbqf-alias`, loop id `gbqf-loop-classmatch`.

Each loop emits `<MARKER>::<post title>` per row, so a rendered row count is a substring count and never an HTML parse. The search term is `Bravo`, which matches exactly one of the four titles: a loop that filtered shows 1 row, a loop that did not shows 4.

**v3** adds two custom fields, and their values are chosen so each filter yields a *distinct* count:

| request | rows |
|---|---|
| no filter | 4 |
| `search=Bravo` | 1 |
| `gbqf_color=red` (Meta Box) | 2 |
| `gbqf_size=large` (ACF) | 2 |
| `_gbqf_undeclared=zulu` (undeclared) | 4 — ignored |

2 is deliberately neither 1 nor 4: a field filter that silently fell back to "no filter" reads as 4, and one that collapsed onto the search reads as 1. The two fields also cut across each other — `{alpha, charlie}` vs `{bravo, charlie}` — so a mixed-up result cannot land on the right count by accident.

Ownership is **disjoint**: the `scoped` block owns only the Meta Box field, the `classmatch` block owns only the ACF field. Each §9 request therefore asks a block to filter on precisely the field the *other* block owns.

### Taxonomy labeling page (v5)

A second page, `/gbqf-taxonomy/`, carries two filter blocks and no loop: one renders Categories, Tags and the extra taxonomy as checkbox **sets**, the other as **selects**. §6 reads it for the two ways a taxonomy control gets its name (a `role="group"` named by its label, a `<label for>` on the select) and for the id-uniqueness check across both blocks. It has its own page because those controls emit a checkbox per term on the site, which would be noise in the targeting page's body.

The tags are seeded onto the four fixture posts. The extra taxonomy is `department`, **borrowed from the core-structures blueprint** (`bws-gb-dynamic-tags-extensions`) for the taxonomy only: seed core-structures first, and never assign `department` a term here — its own term counts are a baseline of theirs, and site-views hides posts that carry one. `seed.php` and `verify.php` fail by name if it is absent, and §6 fails if a branch rendered nothing, rather than passing over a control that never appeared. There is no manifest-version pin: the dependency is "the taxonomy exists and has terms".

### Buttons page (v6)

A third page, `/gbqf-buttons/`, carries one filter block and no loop: Categories as the `buttons` control, Apply on, and `buttonClass` / `applyClass` seeded with dirty values (leading dots, a quote, angle brackets). §6 reads the radio group (`role="group"` named by its label, "All" first with `value=""` and checked, one radio per term), the sanitized `buttonClass` tokens on every option (the checked one included) and no class data attributes, the Apply button, and the id checks. Rendering `buttons` as a select instead fails 8 of its 12 assertions. The seeder JSON-encodes the block with `JSON_HEX_TAG` and `wp_slash`es it: a raw `<` is stripped by kses under wp-cli, and an unslashed insert eats the JSON backslashes, either of which renders the block with default attributes and no error.

### Taxonomy-list page (v7)

A fourth page, `/gbqf-taxlist/`, carries one filter block and no loop, driven by the `taxonomies` attribute: `[post_tag select, category buttons, an unregistered slug, category again]`, with the legacy attributes seeded to contradict it (categories and tags on, as checkbox sets). §6 reads the rendered form for the four rules the list adds: display order is the list's (tags before categories; the legacy order is the reverse), control type is per taxonomy, the unregistered and repeated entries render nothing extra, and the legacy attributes are ignored once the list exists (any checkbox set means the fallback fired). Blocks saved before the attribute existed take the legacy path, which pages `taxonomy` and `buttons` still exercise.

### Search-label page (v8)

A fifth page, `/gbqf-searchlabel/`, carries two search-only filter blocks and no loop: one leaves `hideSearchLabel` unset (which is also what a block saved before the attribute looks like), the other sets it. §6 counts each shape across the page: one visible `gbqf-filter-label` "Search" label, one `screen-reader-text` label, no placeholder after a visible label, and the placeholder kept after the hidden one. Counting across the page means a visible-label block that kept its placeholder fails as a second placeholder instead of hiding behind the opt-out block. Written first against the old markup, it failed 3 of its 5 assertions (the "no placeholder after a visible label" check passes vacuously until a visible label exists).

### Presets page (v9)

A sixth page, `/gbqf-presets/`, carries five loops, each claimed by its own scoped filter block, for security invariant 1 (a URL filter may only narrow a loop) and for taxonomy ownership. Four loops carry a preset that narrows them: `tag__in` and `s` in the loop's own query, and an OR `tax_query` and an OR `meta_query` added by `schema.php` on `generateblocks_query_wp_query_args` just below GBQF's priority, the way another plugin would. §11 asks each for something outside its preset. ANDed beside the preset, the filter narrows; merged into the preset's list or OR group, it widens to a different count, so a failure says which happened (table in `manifest.php` `presets`). The fifth loop's block owns only `category`, and §11 sends it a tag by the `[tag]` and the `[tax][post_tag]` routes; both must be ignored, while a search on the same block still filters.

The OR presets sit at priority 19, not 10: on `testbed` another plugin's priority-10 hook nests every `tax_query` inside an AND group, which hid the OR relation and let the merge row pass against the unfixed code. The search row measures the default `gbqf_preserve_search`; `seed.php` warns when a site has it off. Written first against the unfixed merge, §11 failed 6 of its 9 assertions.

### ACF checkboxes page (v10)

A seventh page, `/gbqf-acfmulti/`, carries one loop and one scoped filter block that owns the ACF checkbox field `gbqf_finish` and the select `gbqf_size`. §12 ticks values and counts rows: two values on one field show posts with either (3, where ANDing them gives 0), a post carrying both ticked values shows once, a single value is the control (2), and ORed values are still ANDed with `gbqf_size` (2, where ORing the two fields gives 3). It also checks that the set renders as a named `role="group"` of three checkboxes. The OR and AND counts for each request are tabled in `manifest.php` beside the post meta. Written first against the AND code, §12 failed 3 of its 8 assertions (issue #12).

The same page carries two more fields for issue #16 (v12), measured by §16. The Meta Box `checkbox_list` `gbqf_tone` stores one meta row per value (`meta_rows` on a post, written with `add_post_meta`), and no Meta Box control emits several values, so §16 builds the request by hand. The ACF field `gbqf_finish` gains a choice whose value is `0`, carried by one post. The count tables are in `manifest.php`. Written first against the old code, §16 failed 6 of its 7 assertions.

§21 reads the same page for the case where the request's shape does not fit the field's storage: one value sent to the checkbox field (including `0`), and an array sent to the single-value `gbqf_size`. A multiple select stores its values as a checkbox field does, so it needs no field of its own. Written first against the old code, all 3 of its assertions failed.

### Application count (§13)

No new page: §13 reuses the presets page's search loop, whose preset term is `Alpha`. GenerateBlocks 2.x fires `generateblocks_query_loop_args` and then `generateblocks_query_wp_query_args` for one Query block, so a filter hooked on both runs twice per render. A search merged twice repeats the visitor's term, which no row count can show, so `schema.php` hooks `generateblocks_query_wp_query_args` at priority 21, one past GBQF's, and prints that loop's final `s` as an HTML comment in the footer. §13 expects `Alpha GBQF` and fails on `Alpha GBQF GBQF`. Written first against the unfixed code, it failed 1 of its 2 assertions (issue #14). It covers the 2.x Query block only: the legacy `query-loop` block fires `generateblocks_query_loop_args` alone, and no fixture renders one.

### Inherited-query archive (v11, §14)

No page of its own to visit: the Query blocks live in a seeded page, `gbqf-archive-inherit`, and `schema.php` prints that page's content in the footer of the fixture category's archive, `/category/gbqf-fixture/`, because the test theme's archive template has no Query block. Both loops have "inherit query from template" on, so GenerateBlocks loops over the main `$wp_query` and never builds query args. `schema.php` also pages that archive at 3, so the four posts span two pages. The `claimed` loop has a scoped filter block (search and the Meta Box color field) and a page-numbers block; the `control` loop follows it with nothing claiming it.

| request on the archive | claimed rows | control rows | page numbers |
|---|---|---|---|
| no filter | 3 | 3 | present |
| `search=Bravo` | 1 | 3 | fewer than unfiltered |
| `gbqf_color=red` | 2 | 3 | |
| params for the control, and flat `gbqf_search` | 3 | 3 | |

`schema.php` also prints, per loop, what the conditional tags say while that block renders (`GBQFX-PROBE-P` comments: whether the global query is swapped, `is_search()`, `is_category()`, and the queried object's id). The claimed loop under a search or a color filter must read swapped, not a search, and still a category archive with the category's id; the control loop and the unfiltered claimed loop must read not swapped, with the same flags. Before the page-identity copy, both filtered requests read `is_search()` true. The queried object does not discriminate on this archive, because the category's own `cat` var keeps it; the other archive types and taxonomy filters that would are not reachable from this blueprint's filter block.

The page numbers are compared between requests rather than counted, because the theme's own pagination is in every response. GenerateBlocks builds them from the global `$wp_query`, so a filtered loop that left the main query alone would still show two pages. The control row also catches a swapped-in query that is not restored for the next block. Written first against the code that ignored inherited queries, §14 failed 3 of its 6 assertions. It covers the 2.x Query block only: no fixture renders a legacy `query-loop` block with inheritance on.

§15 reads the same archive at `/category/gbqf-fixture/page/2/`, for what a filter change must not carry to page 1: the form's `action` (the unpaged archive path) and the Reset href (no `/page/N/` in the path). `?paged=2` is not tested: WordPress redirects it to the pretty path before the page renders. Only the server-rendered halves are reachable here; the AJAX request is built in JS, so filtering from page 2 with AJAX on is a manual browser check. No fixture filter yields a set longer than one archive page, so a filtered set that itself spans two pages is untested.

### Status sentence and live region (issue #4)

§17 reads `data-gbqf-status` on the loop root and the `role="status"` region. It reuses the targeting page (AJAX off: claimed loops carry the sentence, the `control` and orphan-class loops carry none, and no region renders) and the paging page (AJAX on: "Showing 1 of 4 results", "Showing 1 result", "No results found", and the empty region with its fallback text). Writing the region and moving focus are JS and a manual browser check.

### Mixed-case target id (issue #13)

A page, `/gbqf-casetarget/`, carries one filter block and no loop, with `targetId` `Gbqf-Case.Target`. §18 reads the rendered block for the two ids it must carry: `data-gbqf-target-id` is the id as the author wrote it (the script's DOM lookup), `data-gbqf-scope-id` is the `sanitize_key()` result `gbqf-casetarget` (the URL scope), and the search field is still named `gbqf[gbqf-casetarget][search]`. HTTP cannot see the script's lookup, so that half is a manual browser check: on the page, add a `div` with the mixed-case id and re-run `gbqf-frontend.js`; with `window.GBQF_DEBUG` on it logs "Linked filter block".

### Basics page (v14)

The `/gbqf-basics/` page (v14) is read only by the browser smoke run (`tools/browser-smoke/`): two AJAX filter blocks with a `gbqf_color` select, one auto-applying and one with the Apply button, each with its own loop.

### Search-button page (v15)

The `/gbqf-searchbutton/` page (v15) carries six search blocks and no loop, one per button shape plus the two that must have none (toggle unset, search off). §19 counts each shape across the page. The expected counts are in `manifest.php` `searchbutton`.

### Apply-mode page (v16)

The `/gbqf-applymode/` page (v16) carries four search blocks and no loop, for issue #18: AJAX off, no target ID, AJAX with a target, and AJAX with a target and the Apply button saved on. §20 reads each block's `data-gbqf-auto-apply` and its Apply button; the expected values are tabled in `manifest.php` `applymode`. The two failing cases of the old rule are the first two blocks, which applied on selection and so reloaded the page. A target ID that no loop on the page carries is not covered: the script finds nothing to swap and reloads on selection.

### Result-counts page (v17, §22)

A page, `/gbqf-counts/`, carries eleven loops over seven posts of its own post type `gbqf_item` (registered with the hierarchical taxonomy `gbqf_topic` in `schema.php`), so no other page's row count moves. §22 reads `data-gbqf-counts` on each loop root for FW-10's "Show result counts": a `main` loop whose block owns categories, tags, the custom taxonomy, search, and the color field; a loop with its own post list; a loop that a hook after GBQF's narrows; and loops with an offset, with the setting off, and with no filter block, which must carry nothing. Two loops are there for limitOptions (v19), which every `counts` loop using it gets by omitting the attribute, its default, while the others save it off (v21): `limit`, with two posts, so some terms never apply, and `empty`, whose own query matches nothing. Two more (v20) set both options and have the Apply button, `apply` with AJAX on and `noajax` with it off, for the refresh before Apply (case M). One more (v23), `idle`, holds only posts of one category and one topic, so neither of those filters can narrow it (case N); two posts are kept apart from every loop that does not name them. §22 also reads the tree order and indent of the terms in each control type (FW-17). The post table and the reason for each number are in `manifest.php` `counts`. The browser smoke run reads the same page's labels (case K).

### Result counts on the inherited-query archive (v18, §23)

The v11 archive's claimed block also owns categories and has "Show result counts" on. §23 reads its counts with no filter, under a search, and from page 2, each scoped to the archive's four posts.

### Custom field controls page (v22, §24)

A page, `/gbqf-controls/`, carries eight filter blocks and no loop, for FW-8. Six hold the same eight Meta Box and ACF fields, one block per control type, because a block shows a field with one control type only; the seventh has only the legacy comma-separated attributes, and the eighth lists one field twice. The control each cell renders is tabled in `manifest.php` `controls`. §24 reads the control kind, that every field is labeled, the selection for no value, a plain value, and a list, and how many empty choices a field that defines its own offers. It also reads that every unfiltered choice says "All" (FW-17). Written first against the old code, 7 of its 21 assertions failed: a list showed nothing in ACF radios and selects and "Array" in a text input, a plain value ticked no checkbox, and a field's own empty choice showed beside "Any".

## Adding a page or field

A new page or field touches these files, in this order. Copy the nearest existing page: v9 (presets) for a loop with its own scoped block, v10 (acfmulti) for one block that owns several fields.

1. `manifest.php`: bump `version`, add the data (a field under `fields`, values in each post's `meta`, a page entry), and comment a table of the count each request should return and the count each wrong implementation would.
2. `schema.php`: register a new field. It loads on every request through the mu-plugin stub, which is why the registration lives here and not in `seed.php`.
3. `seed.php`: build the page through `$upsert_page( ... wp_slash( ... JSON_HEX_TAG ... ) )`, with loops from `$loop_markup`.
4. `verify.php`: assert the fixture is real (field registered with the right type, page carries its loop marker and block), so a missing piece cannot read as a zero-row pass.
5. `render-surface.sh`: add a numbered section after the last, reusing `fetch`, `rows`, `expect`, `scoped`, `count_re` and `check_refs`. Choose values so the right count differs from every wrong one.
6. This README: a paragraph under the page sections above, and strike the control from Known gaps if it was listed there.

Commit the fixture alone as a `test:` commit and watch it fail on the unfixed code first (`run.sh --seed`, see Running it). The totals are printed by `run.sh`; this file does not record them.

## What it caught

Every defect below was committed here as a **failing** test before being fixed, so "this was broken and now is not" is a diff between two runs rather than a claim. v2 reported **2 failed, 23 passed** against 0.3.0 (`34602da` for §4 only, `28363e8` for §4 and §5); v3 reported **4 failed, 42 passed** before the ownership and label fixes (`be4f8d9`).

**§4 — security invariant 2 was violated.** The `legacy` loop, which no filter block targets, was filtered by flat `?gbqf_search=` params: the gate accepted any class matching `gbqf-target-*` without checking that a filter block had registered that name, and the separate target lookup then returned an unscoped struct, so `Params` read the flat namespace. The legacy rule was removed in 0.4.0.

**§5 — class-based scoped matching never filtered.** The `classmatch` loop is claimed by class, but the `Params` scope was taken from the **loop's own id** rather than the **matched target key** — the form wrote `gbqf[gbqf-alias][…]` while the query read `gbqf[gbqf-loop-classmatch][…]`, which nothing writes. Silent no-op. Callers now receive a `Target` carrying the registered key and cannot re-derive an id.

**§9 — an empty ownership list meant "owns everything".** The guard in `get_meta_filters()` / `get_acf_filters()` was skipped entirely when a block declared no fields, so every meta key in that block's URL namespace filtered. The default filter block enables no custom-field filtering at all, so the vulnerable list was the *default* one. Probed separately with an undeclared, protected `_`-prefixed key: correct value → 1 row, wrong value → 0 — a value oracle over arbitrary post meta, unauthenticated. Now: owns nothing, filters nothing.

**§6 — custom-field labels were not associated, and control ids collided.** Unreachable before v3, because no fixture rendered either branch; the check reported SKIPPED rather than passed and said so. Once reachable it found two things: the ACF label was bare in every case, and — separately — all three filter blocks emitted `id="gbqf_search_input"`, so every `for` on the page resolved to whichever control came first. §6 now asserts that each label reference resolves to **exactly one** element, which is the assertion a presence-only check could never make. See [ADR-0003](../../../docs/adr/0003-accessibility-target-current-wcag-aa.md).

§4 and §5 had one root cause: the targeting decision was derived in more than one place. `Targeting::match()` is now the only place it is derived. §9 is the same shape one level down — a Target carries field lists as well as a scope, and §8 exists to prove both travel off the matched target key rather than only the scope.

Sections 1 and 3 pass — scoped targeting works by id, and forged params for an unregistered target are ignored — which is what kept §4 and §5 attributable to the targeting rule rather than to the plugin being broken generally.

### Integration turned off (§25)

`gbqfx_off=metabox` or `gbqfx_off=acf` turns that integration off for one request (`schema.php`), so the shared site's settings are never changed. §25 asks the controls page for the fields that must disappear and the targeting page for a value that must no longer filter. `verify.php` checks each match rule directly: a filter block's attributes and a submitted value in, the `meta_query` clause out.

A deactivated Meta Box or ACF plugin is not automated, because switching a plugin off affects everyone on the site.

## Running it

`run.sh [--seed]` does the whole run in one call from any directory inside WSL: it recycles lsphp, seeds when asked, then runs verify and the render harness, printing only FAIL lines and each stage's total. From Windows Git Bash, `bash tools/fixtures/query-filters/run.sh` relaunches itself inside WSL. The stages by hand, for a full log:

```bash
# from the wp-litespeed env root, in WSL
bin/seed.sh testbed query-filters
bin/wp.sh testbed eval-file /plugins/gb-query-filter/tools/fixtures/query-filters/verify.php
tools/fixtures/query-filters/render-surface.sh --site testbed
```

Preconditions the seed asserts rather than assumes: gb-query-filter active, GenerateBlocks 2.0+, the `gbqf/query-filter` block registered, filter scope `targeted`, Meta Box and ACF active, and GBQF's own Meta Box and ACF toggles enabled. Each one, if wrong, turns the whole run green for the wrong reason — the integration toggles especially, since §9 asserts that a field does *not* filter, which passes trivially when no field filtering happens at all.

If the field controls render without options, the mu-plugin stub is missing — `seed.php` warns rather than fails when it cannot write it (wp-cli often runs as a different uid than the docroot owner). Installing it by hand is the normal fix.

To show that a refactor left the markup alone, run `bash tools/fixtures/query-filters/markup-diff.sh save` before the change and `... compare` after it.

## Known gaps

- **AJAX is off** on every fixture filter block except the v4 paging page and the v14 basics page. The AJAX path re-derives targeting in JS (`assets/js/gbqf-frontend.js`), and the targeting page measures the PHP rule; leaving it on would let a JS-side decision color a PHP-side result. This harness does not test the JS rule. The paging page (`/gbqf-paging/`, blueprint v4) has AJAX on but only pins the server-rendered Reset href; the JS half of the pagination-key fix is a manual browser check (`docs/design-history/ajax-page-reset.md`).
