# Context: GB Query Filter

Domain language, architecture, and the invariants this plugin must uphold. Read this before changing code. Implementation *decisions* (the "why this way") live in [docs/adr/](docs/adr/).

## What it is

GB Query Filter is a WordPress plugin that adds front-end filters (taxonomies, custom fields, search) to GenerateBlocks Query Loop blocks, compatible with GenerateBlocks 2.0+.

- Pure PHP + vanilla JS — no build process, edit files directly.
- Does not modify GenerateBlocks core (hooks only).
- Filter state lives in URL params (shareable/bookmarkable) — see [ADR-0002](docs/adr/0002-url-params-as-filter-state.md).
- Optional AJAX filtering; optional Meta Box and ACF integrations.

## Security invariants (must never break)

These are the contract, not a decision to revisit. The rationale for *how* they are enforced lives in the ADRs.

1. **No privilege leak via filtering.** Front-end filtering must not expose anything a user couldn't see without the filter. URL-param tampering must not override a Query Loop's preset filters (e.g. changing post type, unsetting a required taxonomy term).
2. **No filtering an unconnected loop.** A user must not be able to filter a Query Loop that has no GBQF filter block connected to it — not via URL params, DOM injection, or retargeting a filter's attributes at another loop. See [ADR-0001](docs/adr/0001-targeted-scope-default.md).
3. **No filtering on a field the block does not own.** A filter block declares the custom fields it filters on (`metaBoxFields` / `acfFields`, carried on the **Target** as `fields()`) and owns the taxonomies it renders a control for (`taxonomies()`). Any other meta key or taxonomy in that block's URL namespace must be ignored. **An empty list means owns nothing, never owns everything** — the inverse was the pre-0.4.0 behaviour and made every meta key on the site filterable through a loop the block legitimately claimed, protected `_`-prefixed keys included, which is a value oracle and a breach of invariant 1. Enforced in `Filters::apply_filters_to_gb_query()`, which asks only the Target's fields for a clause and checks each taxonomy against the Target.

Enforcement: sanitize all `$_GET`/`$_POST`/`$_SERVER` input (`sanitize_text_field`, `sanitize_key`, `absint`, `esc_url`); escape all output (`esc_html`/`esc_attr`/`esc_url`/`wp_json_encode`); `$wpdb->prepare()` for any raw SQL; nonces + capability checks for state-changing/admin ops. Query args are sanitized before reaching `WP_Query`. The reset URL is built with `home_url()` (not `$_SERVER['HTTP_HOST']`) to avoid Host Header Injection — see [ADR-0002](docs/adr/0002-url-params-as-filter-state.md).

## Accessibility (invariant for code you change)

Target the current WCAG AA level (WCAG 2.2 AA as of 2026-06) — see [ADR-0003](docs/adr/0003-accessibility-target-current-wcag-aa.md). This is a hard gate on any control or output you **add or modify**: every form input needs an associated `<label>`, visible by default (a placeholder is never the only visible label; hiding a label is an explicit author opt-out only); controls without visible labels need `aria-label`; use `.screen-reader-text` for visually-hidden labels; keyboard-navigable with visible focus; ARIA live regions for AJAX content updates; sufficient contrast.

**The existing plugin is unaudited** — no formal WCAG audit has been run, so do not assume untouched code conforms or claim the plugin "is WCAG 2.2 AA compliant." A full baseline audit is a separate open task.

## Architecture

Singleton bootstrap in [includes/class-gbqf-plugin.php](includes/class-gbqf-plugin.php) loads these classes (all in the `GBQF\` namespace):

- **Settings** ([class-gbqf-settings.php](includes/class-gbqf-settings.php)) — admin page under GenerateBlocks → Query Filters (`admin.php?page=gb-query-filter`). Static accessors (`is_metabox_enabled`, `is_acf_enabled`, `is_debug_enabled`, `get_filter_priority`, `get_filter_scope`, `should_preserve_search`) each wrap `get_option()` + `apply_filters()` so PHP filters still override the stored option. **Never call `get_option()` for these directly elsewhere — go through Settings.**
- **Params** ([class-gbqf-params.php](includes/class-gbqf-params.php)) — single source for reading filter state from the URL (flat or scoped) and building reset/field-name URLs. Constructed with a `$target_id` (`''` = flat mode). Used by both Blocks and Filters; do not re-read `$_GET` for filter params outside this class.
- **Custom_Field** ([class-gbqf-custom-field.php](includes/class-gbqf-custom-field.php)) — what one custom field is: label, choices, control type, selected values, and match rule, with no markup. `from_attributes()` lists a filter block's fields. Two adapters, [Meta_Box_Field](includes/class-gbqf-meta-box-field.php) and [ACF_Field](includes/class-gbqf-acf-field.php), hold each plugin's quirks, including the editor picker's field list.
- **Blocks** ([class-gbqf-blocks.php](includes/class-gbqf-blocks.php)) — registers the `gbqf/query-filter` block (server-side render), enqueues assets, renders the filter form, feeds taxonomy/MB/ACF field data to the editor via inline scripts (`window.GBQF_TAXONOMIES`, `window.GBQF_META_FIELDS`, `window.GBQF_ACF_FIELDS`, `window.GBQF_SETTINGS_URL`).
- **Counts** ([class-gbqf-counts.php](includes/class-gbqf-counts.php)) — how many posts each term of the block's taxonomies would return. Runs the loop's final query args again, without the term's own field, so preset and third-party constraints apply. `Filters` writes the result on a claimed loop's root as `data-gbqf-counts`, and the script writes it into the form on page load and after each AJAX swap, reading the fetched loop, without re-rendering the form. With the block's `limitOptions` (on by default, so an attribute absent from a saved block means on; `showCounts` is off by default), the loop's own query is counted too (visitor filters removed, which is why they are tagged or keep the original search), and each term it holds is listed even at 0: the script hides an omitted term and disables or removes one at 0, and disables a dropdown with only "All" left. A taxonomy whose every term is on every post of that unfiltered query is named in `data-gbqf-cannot-narrow`, and the script hides its field unless it has a selection or focus.
- **Target** ([class-gbqf-target.php](includes/class-gbqf-target.php)) — immutable value object: a claimed Query Loop plus the fields its filter block owns. Built only by Targeting. See Domain language below for why `scope_id()` matters.
- **Targeting** ([class-gbqf-targeting.php](includes/class-gbqf-targeting.php)) — decides which Query Loop a filter block may touch. `Targeting::register()` records a rendering filter block; `match( $attributes )` returns a **Target** or `null`. This is the enforcement point for security invariant 2 and [ADR-0001](docs/adr/0001-targeted-scope-default.md). **One question, one answer — do not add a second "should this apply?" check anywhere else.** Before 0.4.0 the decision was split across a gate and a separate lookup that disagreed, which filtered loops no filter block had claimed.
- **Filters** ([class-gbqf-filters.php](includes/class-gbqf-filters.php)) — hooks `generateblocks_query_loop_args` and `generateblocks_query_wp_query_args` to modify `WP_Query` args, for whichever loops `Targeting` hands it a Target for. GB 2.x fires the first for the legacy Query Loop block (the only hook GB 1.x has) and for a Query block, where it is followed by the second. `apply_legacy_loop_args()` skips the Query block on the first, so each render is filtered once. A Query block that inherits the template's query reaches neither, and is filtered through `generateblocks_query_data` (see Non-obvious gotchas).

**Frontend JS** ([assets/js/gbqf-frontend.js](assets/js/gbqf-frontend.js)): AJAX fetch + Query Loop content swap + URL update via `history.replaceState`; auto-apply on change/Enter; reset-button visibility; graceful fallback to plain form submit. **Editor JS** ([assets/js/gbqf-query-filter-block.js](assets/js/gbqf-query-filter-block.js)): registers the block and its attribute UI.

## AJAX result announcements

Decisions are recorded in [ADR-0003](docs/adr/0003-accessibility-target-current-wcag-aa.md); the pieces and their limits are:

- **The sentence is built in PHP** (`Filters::record_status()` / `status_text()`) for every Query block a filter block claims, and written onto the loop's root element as `data-gbqf-status` (`add_status_attribute()`). Unclaimed loops get none: their result count is not ours to publish (security invariant 2). It never varies by request header, so cached pages carry the same markup.
- **The live region** is an empty `role="status"` div that `Blocks` renders after the form, only when the block has AJAX on, or has an Apply button and a counting setting on, so it is in the DOM before its text changes and sits outside the swapped loop. After a swap the script writes the fetched loop's sentence into it, or the region's `data-gbqf-fallback` ("Results updated") when the loop has none: the legacy Query Loop block, which never reaches `generateblocks_query_data`.
- **Degrading, not guessing:** with an author-set offset or a query that skipped counting, the sentence counts what is on the page ("Showing 12 results") instead of quoting a total it cannot trust.
- **Refresh before Apply:** in an Apply form with `showCounts` or `limitOptions` on, each committed change fetches the page for the pending values and applies only its counts; the results, URL, and Reset wait for Apply. While it runs, and if it fails, no option stays emptied, and it never submits the form. The region says `data-gbqf-options-updated` ("Filter options updated") when an option's number or availability changed.
- **Known limits:** GenerateBlocks' own instant pagination swaps the loop with no announcement, and that is not our swap. A filter block inside a panel that closes on Apply hides its region, so the announcement is lost. The full-reload paths (Apply with AJAX off) announce no results and get a fresh page, which is acceptable.

## Applying on selection

A block applies on selection only when AJAX is on **and** it has a `targetId`; otherwise `Blocks::render_query_filter_block()` renders the Apply button whatever `enableApplyButton` says, because a reload on every change fails WCAG 3.2.2 ([ADR-0003](docs/adr/0003-accessibility-target-current-wcag-aa.md)). The editor script repeats the rule as `hasApply`; keep the two in step.

## Domain language

- **Target** — a Query Loop that a filter block has claimed, plus what that block owns (its custom fields and taxonomies). Represented by [class-gbqf-target.php](includes/class-gbqf-target.php), immutable, built only by Targeting.
- **Scope ID** — a Target's `scope_id()`: the key the matching filter block *registered*, which is what selects the URL namespace. **Never the Query Loop's own HTML ID** — the two differ whenever the match was by class, and confusing them made class-based targeting a silent no-op before 0.4.0. Empty string means flat mode.
- **Custom field** — a field defined in Meta Box or ACF. Not a *meta key*, which is any stored post value, private ones included: a visitor can put any meta key in the URL, but only a custom field the filter block owns may filter (security invariant 3). _Avoid_: meta field.
- **Targeting rule** — registered HTML ID, then registered target name as a whole class name. Nothing else claims a loop.

## Non-obvious gotchas

- **Update checker is fork-only.** `libs/plugin-update-checker/` (PUC 6.0, vendored verbatim, see the shared PUC reference) and its block in `gb-query-filter.php` poll `davidofchatham/gb-query-filter` releases. Never include them in a PR to `claytonschase/gb-query-filter`. `.gitignore`/`.distignore` must anchor `/vendor`; an unanchored `vendor` strips `libs/.../vendor/Parsedown.php` and fatals the update check on any release with a body.
- **HTML ID location:** GenerateBlocks stores a block's HTML ID at `attributes['htmlAttributes']['id']`, *not* the standard `attributes['anchor']`. Check both. For GB Query blocks with no manual ID, the unique class is `gb-query-{uniqueId}`.
- **Targeting is the default invariant:** default scope is `'targeted'` — a filter only affects the Query Loop whose HTML ID or class matches the filter block's `targetId`. `'all'` mode exists as a legacy escape hatch via the `gbqf_filter_scope` filter, but targeted is the contract. Do not reintroduce blanket "apply to every loop" behavior. An **unrecognised** scope value is treated as `'targeted'` (fail closed) — it used to mean "apply to everything", so a typo re-enabled the blanket behavior. See [ADR-0001](docs/adr/0001-targeted-scope-default.md).
- **An unscoped filter block claims nothing under targeted scope.** It registers the key `''`, and a Query Loop's derived ID is never empty, so no loop can match it. That is ADR-0001 working, not a bug — but it means the flat `gbqf_*` URL convention below is reachable *only* under `'all'` scope or a force-enabled loop, even though `Blocks` still renders flat field names and a flat reset URL for such a block.
- **Block attribute defaults are a compatibility surface.** A dynamic block omits an attribute from its saved markup when it equals the registered default, so changing a default changes every existing block that never set it. To change what a *new* block starts with, leave the registered default alone and set the value in the default block variation in [gbqf-query-filter-block.js](assets/js/gbqf-query-filter-block.js) (done for `enableSearch`, `enableAjax`, and `enableApplyButton`). Attributes are registered in PHP only and WordPress hands them to the editor script; do not add an `attributes` list to `registerBlockType()` there, because a second list can drift.
- **Taxonomy filters live in the `taxonomies` attribute** (`[ { slug, controlType } ]`, display order). It has no default on purpose: absent means a block saved before it existed, and `Blocks::effective_taxonomies()` then derives the list from the legacy `enableCategories` / `enableTags` / `enableExtraTaxonomies` attributes. Once `taxonomies` is present, even empty, the legacy attributes are ignored. The editor script translates the legacy attributes too (`legacyTaxonomies()`), and the two must agree.
- **A Query block that inherits the template's query is filtered by a third hook.** With `inheritQuery` on, GenerateBlocks loops over the main `$wp_query` and never calls `get_wp_query_args()`, so neither args filter fires. `Filters::apply_filters_to_inherited_query()` hooks `generateblocks_query_data`, runs the same `apply_filters_to_gb_query()` on the main query's vars, and, only when that changed them, builds a new `WP_Query` and makes it the global `$wp_query` until `render_block_generateblocks/query` (`restore_main_query()`). The swap is what makes the block's page numbers follow the filtered set: GenerateBlocks builds them from the global. The vars replayed (here and for counts) are a snapshot taken at the last `pre_get_posts` priority (`remember_main_query_vars()`), not `query_vars` after the query ran: `get_posts()` writes the first queried terms back as `cat`, `tag_id`, `taxonomy`, and `term`, which would narrow the replay to one term. The new query adopts the main query's `is_*` flags and queried object (`Filters::adopt_page_identity()`), so conditional tags inside the block still describe the archive: replayed bare, the empty `s` key turns `is_search()` on and a taxonomy filter's clause makes `is_category()`, `is_tag()`, or `is_tax()` true and the queried object the filter's term. Its posts, `found_posts`, and `max_num_pages` stay its own, which is what the page numbers read. The legacy Query Loop block never takes this path: it merges the main query's vars and fires `generateblocks_query_loop_args` as before, though no fixture covers it.
- **Hook priority 20** (not WP default 10, configurable via `gbqf_filter_priority`): a best-effort attempt to run *after* other query-modifying plugins. It is **not** a guarantee — a plugin at >20 or a 20-tie defeats it. The real contract is the *merge semantics* (GBQF preserves existing query args at any priority); losing the ordering race makes the filter silently no-op, never a security breach. See [ADR-0004](docs/adr/0004-merge-preserving-query-modification.md).
- **Filter changes and Reset clear the Query's page key.** GB pages a Query through `query-{uniqueId}-page`; a stale key (page 3 of a result set that now fits on one page) renders an empty loop. The JS derives the key from the target element's own `gb-query-{uniqueId}` class (so it works for custom-anchor targets) and removes only that one, leaving other Queries' pagination alone; with no such 8-character class, or more than one, it removes every `query-*-page`. PHP `Params::get_reset_url()` cannot map a target to a `uniqueId`, so the server-rendered Reset href strips every `query-*-page`, and the JS narrows it to the exact key at init. Without JS, Reset therefore resets all loops' pages. An archive (and so an inheriting Query block) pages through its path and core's `paged` instead: the form gets an `action` for the unpaged path (`Params::get_form_action()`, only when the path has `/page/N/`), and Reset and the AJAX request drop `/page/N/` and `paged`. `?paged=N` is untested because WordPress redirects it to the pretty path.

## URL parameter conventions

Flat mode (no `targetId`) — prefix `gbqf_`. **Reachable only under `'all'` scope or a force-enabled loop** (see gotchas above); under the default `'targeted'` scope these params reach no Query Loop:
- Search `?gbqf_search=kw` · Categories `?gbqf_cat[]=1` · Tags `?gbqf_tag[]=5`
- Custom taxonomies `?gbqf_tax[slug][]=10`
- Meta + ACF (unified, source-agnostic) `?gbqf_meta[field]=value`, arrays `?gbqf_meta[colors][]=red`

Scoped mode (`targetId` set — isolates multiple filters on one page), nested under `gbqf[targetId]`:
- `?gbqf[my-projects][search]=kw` · `[cat][]=1` · `[meta][color]=blue` · `[meta][colors][]=red`

Reset clears only the owning block's params, plus Query pagination. Legacy `gbqf_acf[...]` params are silently ignored (superseded by `gbqf_meta`); reset still strips them for cleanup.

Full param/data-attribute reference: [docs/developer-filters.md](docs/developer-filters.md).

## Conventions

- `GBQF\` namespace; WordPress coding standards, tabs in all PHP. `composer install && composer lint` runs phpcs ([phpcs.xml](phpcs.xml), `WordPress-Extra` + `WordPress-Docs`); CI blocks on it. Declined rules are listed in `phpcs.xml`, each with its reason. JS and CSS are not linted.
- No build step — edit PHP/JS/CSS directly.
- Version constant in [gb-query-filter.php](gb-query-filter.php) (`GBQF_VERSION`). Semantic versioning. Keep [CHANGELOG.md](CHANGELOG.md) current (Keep a Changelog format).
- `gbqf_loaded` action fires once the plugin is initialized.

## Testing

Requires a live WordPress install with GenerateBlocks active, a page with a Query Loop, and the GB Query Filter block above it. Meta Box / ACF optional for those integrations.

**Automated coverage exists for the targeting rule and custom-field ownership:** the `query-filters` fixture blueprint at [tools/fixtures/query-filters/](tools/fixtures/query-filters/) — see its README. It seeds real Meta Box and ACF fields (not mocks) and renders them over HTTP; page `/gbqf-controls/` renders every custom field control type. Preset merging (security invariant 1) and taxonomy ownership are covered on page `/gbqf-presets/`. Other taxonomy filtering, the AJAX path, and the JS-side targeting rule in `gbqf-frontend.js` are **not** covered — the blueprint keeps `enableAjax` false throughout so a JS-side decision cannot colour a PHP-side result. Everything else is manual.

[fork] A local Playwright smoke run for the AJAX path and the editor sidebar (`tools/browser-smoke/`, Windows, `node run.js`) covers only the result announcer, focus handling, out-of-order responses, the full-submit fallback, auto-apply, the Apply button, Reset, pagination reset, result counts and limited options, the refresh before Apply, and saving the sidebar's taxonomy and custom field choices, so the rest of the AJAX path and the editor stays manual; see its README.

wp-cli cannot see targeting at all: registration happens in the filter block's `render_callback` and the decision inside `generateblocks_query_wp_query_args` during a render, so under wp-cli neither fires and every "this loop was not filtered" check passes vacuously. Hence the split between `verify.php` (fixtures are real) and `render-surface.sh` (behaviour, over real HTTP).
