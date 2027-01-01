# Changelog

All notable changes to GB Query Filter are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versioning follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- **Result counts on taxonomy filter options.** Turn on **Show result counts** in the block's Taxonomies panel and each option reads like "News (12)": 12 results match News with your other filters in place. The numbers update after an AJAX filter change. It is off by default, needs a Target Query Block ID and JavaScript, and is not shown on a Query block with an offset or on the legacy Query Loop block.
- **Taxonomy options with no results can be removed or disabled.** **Existing filters with a Target Query Block ID change on update:** the new setting **Remove or disable options with no results**, in the block's Taxonomies panel, is on by default, saved blocks included. Turn it off to list every term as before. Terms with no posts in the Query block are hidden, and a filter left with none of them is hidden too, as is a filter whose every term is on every post. Options your other filters have emptied are disabled in checkboxes and buttons and removed from dropdowns until they have results again, and a dropdown with only "All" left is disabled. In a form with an Apply button, option numbers and availability update as you change selections, with AJAX on or off, while the results wait for Apply; screen readers hear "Filter options updated" when something changed. A selected option always stays. It needs JavaScript, and does nothing on a Query block with an offset or on the legacy Query Loop block.
- **The search field can show a Search button.** Turn on **Show search button** in the block's Search panel to put a button beside the input, showing a magnifier icon (the default), the word "Search", or both. It submits the whole filter form, with or without AJAX, an Apply button, or JavaScript. Style it with **Search button class** under Button Styles. It is off by default, so existing blocks do not change.

### Changed
- **The plugin now requires WordPress 6.3 or later.** WordPress refuses to activate it on an older version and says why.
- **A filter block with "Update results without page reload" off now always shows the Apply button.** Before, a block set to apply immediately reloaded the page on every tick, radio change, or dropdown change, which lost the visitor's place and keyboard focus (WCAG 3.2.2). Existing blocks with that combination gain an Apply button on upgrade, with no re-save needed. To apply on selection, turn on **Update results without page reload**. A block with no Target Query Block ID also shows Apply, because there is no loop for it to update in place.
- A newly inserted block now starts with the Apply button on. In the editor, **When filters apply** appears only while **Update results without page reload** is on, and turning that off and on again keeps your choice.
- **Choosing a parent category now also returns posts in its child categories**, as every other hierarchical taxonomy already did. Before, only posts assigned to the parent itself matched, so a parent used only for grouping returned nothing. A site with parent categories in a filter will see more results.
- **Child terms are now listed under their parent**, indented in checkboxes and dropdowns. Before, every term was listed by name alone. Buttons follow the same order without the indent. Screen readers hear a child checkbox's parent after its name.
- **The choice that clears a filter now says "All" instead of "Any"**, in every dropdown, radio list, and button row, custom fields included. A translation of "Any" no longer applies to it.

### Fixed
- **Turning the Meta Box or ACF integration off left its filter controls on the page.** Choosing a value then did nothing. Those controls are now hidden and come back when the integration does. Deactivating Meta Box also hides its controls, which used to turn into text inputs labeled with the field id.
- **A field name chosen under both Meta Box and ACF showed two controls.** They shared one URL value. One control now shows, the Meta Box one.
- **The editor sidebar's "Add custom field" picker listed no Meta Box fields.** Fields from registered Meta Box groups now appear. Filters already saved on a block were not affected.
- **Some ACF filters returned no results.** A Select field with **Select multiple values** on found nothing with its automatic dropdown, as did a checkbox field set to a select, radio, button, or text control, and a single-value field set to checkboxes. All of these now match.
- **An ACF filter could be active while its control showed nothing selected.** This happened when a link's value did not fit the control, such as an old link to a checkbox field that is now a dropdown; a text input showed the word "Array". Each control now shows the value from the link, or the first of several where it can hold only one.
- **A custom field with its own empty choice, such as "Select a color", listed it as an option that filtered nothing.** Dropdowns and radio buttons showed it beside "Any", and checkboxes showed an extra box. They now leave it out, as buttons already did.
- **The editor could list a Categories or Tags filter that the page did not show**, on a block saved with either one among its additional taxonomies. The next change to the block's taxonomies then added that filter to the page. The editor now leaves them out, as the page does.

## [0.7.0] - 2026-12-22

### Added
- **Filters now work on a Query block that inherits the template's query**, such as one on an archive. Before, search and filters did nothing there. A filter block that targets such a block now narrows what the archive shows, and the block's page numbers follow the filtered set. The conditional tags inside the block still describe the archive (on a category archive, `is_category()` stays true and `is_search()` false). Changing a filter or pressing Reset on page 2 or later returns to page 1. The legacy Query Loop block is not affected.
- **AJAX filtering now announces the new result count to screen readers**, such as "Showing 12 of 57 results", "Showing 1 result" or "No results found", without moving focus. A burst of changes (typing, ticking several boxes) produces one announcement. A Query Loop that gives no count says "Results updated". If focus was inside the swapped results, or on a Reset link that hides, it moves to the Query Loop or the filter form instead of being lost. Blocks with AJAX off are unchanged. The wording is translatable.

### Changed
- **Filter blocks defer more to your theme, and lay out in columns when wide.** The plugin no longer sets font sizes or the label color. Fields now sit in columns at least 15rem wide when the block has the width, and stack when it does not. The `buttons` control's default look no longer fills the checked button: it is bold with a doubled border, and an idle button takes your theme's text color, a transparent background and square corners. `--gbqf-button-active-bg` and `--gbqf-button-active-color` are removed; fill a checked button with your own class on `:has(input:checked)`. `--gbqf-button-border`, `--gbqf-button-bg`, `--gbqf-button-color` and `--gbqf-button-radius` still tune the rest; set a background and text color together, because the text color now inherits. The layout, label and option rules are now zero-specificity, so a theme or block class overrides them. The loading indicator is now dimming only (no "Loading…" text), and the target Query carries `aria-busy` while it updates. Expect a layout change on upgrade.
- **ACF checkbox values ticked in one field are now ORed, as taxonomy checkboxes are.** Ticking Red and Blue on an ACF checkbox field used to show only posts carrying both, which is usually none. It now shows posts with either. Different fields still combine with AND. A site that relied on the old behavior will see more results.
- **The plugin now requires PHP 7.4 or later.** On older PHP it could fatal on load. WordPress now refuses to activate it there and says why.

### Fixed
- **On GenerateBlocks 2.x, each filter ran twice per Query block render.** With the default **Merge Search Terms** setting, a loop preset to "recipe" searched `recipe term term` for a visitor's "term". The legacy Query Loop block is still filtered, once. Code that unhooked GBQF from `generateblocks_query_loop_args` must now remove `apply_legacy_loop_args` (it was `apply_filters_to_gb_query`).
- **A Meta Box field with several ticked values filtered on only the first.** The URL listed every value, but the loop ignored the rest. Values ticked in one Meta Box field are now ORed (a post with any of them shows), as for ACF and taxonomy checkboxes. Different fields still combine with AND.
- **An ACF checkbox field could not be filtered on a choice whose value is `0`.** The ticked `0` was dropped as empty, so the field stopped filtering, or the other ticked values filtered without it.
- **A slow AJAX response could overwrite newer results.** Changing filters quickly started several requests, and whichever answered last won, so the results could disagree with the URL and the controls. A new request now cancels the one in flight.
- When an AJAX response held no matching Query Loop, the old results stayed while the URL changed. The form now falls back to a full page submit, as it already did for an error page.
- **A Target ID with capital letters (or a dot) left AJAX and pagination reset off.** With the HTML ID and Target ID both `Projects`, the script looked for the lowercased `#projects`, found nothing, and fell back to full page reloads, and Reset cleared every Query's page number instead of only that loop's. The script now looks the loop up by the ID exactly as typed.
- The Target ID help text told authors to paste the auto-generated ID into the Query Loop's "HTML Anchor", but GenerateBlocks labels that field "HTML ID" (under Advanced). The text now names it correctly.
- **A dropdown with a long option label could overflow a narrow container.** In a sidebar, the widest option stretched the field past its column. The field now stays within its container, and a container narrower than 15rem gets one column that fits instead of one that sticks out.

## [0.6.0] - 2026-12-10

### Added
- **Hide search label** block setting (`hideSearchLabel`, off by default), in the editor's Search panel. When on, the search label is announced by screen readers only and "Search" returns as placeholder text. Its contrast (4.5:1) is then up to your theme.

### Changed
- **Existing blocks now show a visible "Search" label above the search field, and the field no longer carries "Search" as placeholder text.** The label was screen-reader-only and the placeholder was the only visible prompt, which vanished on typing (WCAG 3.3.2) and failed contrast on some themes (1.4.3). To keep the old look, switch on **Hide search label**. Expect a small layout shift on upgrade.
- Text inputs and selects inside a filter block get a default border of at least 3:1 on white and a keyboard focus ring that a theme's `outline: none` does not remove (WCAG 1.4.11, 2.4.7). The border is zero-specificity: any border rule your theme sets on these controls wins, and `--gbqf-input-border` and `--gbqf-focus-color` tune the defaults. A theme whose own border is under 3:1 still needs fixing in the theme.
- **Editor sidebar reorganized into parallel groups: Search, Taxonomies, Custom Fields and Result Updates.** Taxonomies are one list, Categories and Tags included, each with its own control type, chosen from every public taxonomy through a searchable combobox paired with an Add button. Custom Fields merges Meta Box and ACF into one list: pick a field from the discovered fields instead of typing its name, and a field whose source no longer exists is flagged for removal. The source (Meta Box or ACF) is shown only when both integrations supply fields. A long field list shows the first 25 immediately, searches the whole set as you type and loads more on scroll. Result Updates replaces the two stacked toggles with a "When *Apply* is clicked / Immediately on selection" choice, an AJAX toggle and a plain-language summary of the combination.
- A taxonomy list is now stored in a new `taxonomies` block attribute (`[ { slug, controlType } ]`). Blocks saved earlier keep rendering from `enableCategories`, `enableTags` and `extraTaxonomies` until they are next edited, then use the new attribute; their front-end markup and URL parameters are unchanged. Taxonomy order now follows the order in the list, and Categories and Tags are labeled by their registered taxonomy label.
- A newly inserted block starts with every filter off, search included, and with AJAX updates off, instead of with search on. Existing blocks are unaffected.
- Taxonomy filters for Categories and Tags are labeled from the taxonomy's registered label (core's "Categories" and "Tags", including translations and relabeling) instead of fixed strings. The markup is otherwise unchanged.
- Adding a custom field in the editor drops any fields still stored behind a switched-off Meta Box or ACF filter, which the new sidebar cannot show and the front end was not rendering. Panels open on load only when they hold something or are set away from their defaults.
- ACF layout-only fields (`tab`, `message`, `accordion`) are no longer offered in the editor's field list.
- **A visitor's search is now combined with the Query Loop's own search term** instead of replacing it, so a loop preset to search "recipe" shows only recipes matching the visitor's term. This is the new default of the **Merge Search Terms** setting (`gbqf_preserve_search`). A site whose settings page was saved with it off keeps replacing; switch it on to get the new behavior.
- Selected categories and tags are applied as `tax_query` clauses instead of `category__in` and `tag__in`. Results are unchanged unless something else set those arguments (see Security).

### Removed
- `Filters::apply_filters_to_gb_query_v2()`. The GenerateBlocks 2.0+ hook now calls `apply_filters_to_gb_query()` directly. To unhook GBQF from that filter, pass `apply_filters_to_gb_query`.
- `Params::has_any_values()`, the `Plugin::$settings` property and the `Targeting` constructor's `$scope_override` argument, none of which anything used.

### Fixed
- **The editor's AJAX toggle disagreed with the front end.** The editor defaulted `enableAjax` to off while the PHP registration defaulted it to on, so a block with AJAX switched off omitted the attribute and rendered with AJAX on. The editor default now matches, so blocks show what visitors get; no front-end behavior changes.
- The control-type dropdowns for Categories, Tags and Additional taxonomies were bare `<select>` elements whose `<label>` had no `for`, so none had an accessible name. They are now labeled `SelectControl`s (WCAG 1.3.1, 4.1.2).
- **A target ID starting with a digit stopped every filter block on the page from working.** An ID such as `2024-projects` is valid HTML but not a valid bare CSS selector, so the front-end script threw before attaching its listeners, and auto-apply did nothing for that block or any after it. The ID is now escaped.
- When the AJAX request returned an error page (404 or 500), the old results stayed while the URL changed to the new filter. The form now falls back to a full page submit.
- On a site installed in a subdirectory, the Reset link rendered without JavaScript doubled the subdirectory (`/blog/blog/news/`) and led to a 404.
- A `gbqf_filter_priority` callback in a theme's `functions.php` was ignored, because the priority was read before the theme loaded. The query hooks are now added on `after_setup_theme`, so code that unhooks them must run then or later.
- The **Debug Logging** setting turned on browser console output but not the PHP error log; only the `gbqf_enable_debug_logging` filter did. The setting now controls both, and the filter still overrides it.
- A Meta Box or ACF field whose ID contains capital letters (such as `Color`) never filtered, because the URL key was lowercased before it was matched against the block's fields.

### Security
- **A URL filter could widen a Query Loop instead of narrowing it.** Categories and tags were merged into an existing `category__in` or `tag__in`, which WordPress reads as "either", so a loop limited to one category also showed posts from the category in the URL. Taxonomy and custom-field clauses were added inside an existing `tax_query` or `meta_query`, which widened an OR group set by another plugin. GBQF's clauses are now ANDed beside whatever the loop already has, so a filter can only narrow it.
- **A filter block's URL parameters could filter on any taxonomy,** including one it shows no control for or a non-public one, which let a visitor learn which posts carry a hidden term. A block now filters only on the taxonomies it renders, as it already did for custom fields. A link that filtered by a taxonomy the block does not show stops filtering.

## [0.5.0] — 2026-10-23

### Added
- **`buttons` control type.** A single-select group of styled buttons for short choice sets, with a leading "Any" that clears the field. Available for Categories, Tags, extra taxonomies, and the per-field control override of Meta Box and ACF fields that have choices (including ACF true/false, rendered as Yes/No). Built from native radios inside labels in a named `role="group"`, so keyboard, labels and the no-JavaScript submit work as they do for the select, and the URL parameters are identical. Multi-select stays `checkboxes`.
- **Button style classes.** Three block-wide attributes, set in a new "Button Styles" editor panel, take space-separated CSS class names (GenerateBlocks styles or any theme class): `buttonClass` (every option), `applyClass` (the Apply button) and `resetClass` (the Reset link). Tokens are sanitized and a leading `.` is stripped, so a pasted `.my-button` works. Style the selected option with `.your-class:has(input:checked)`; with no class set, the plugin's zero-specificity default look applies, so any author class wins. The checked option is always bold, so selection never rests on color alone. Known gap: keyboard focus shows the plugin's outline, not the class's own `:focus` effect.
- [fork] **In-dashboard updates from GitHub Releases.** Sites running a release build now see new versions under Dashboard → Updates, via the vendored Plugin Update Checker 5.7 (`libs/plugin-update-checker/`). Only a release carrying the `gb-query-filter-<version>.zip` built by the release workflow is offered; a bare tag offers nothing.

### Changed
- Taxonomy selects are now named by a real `<label for>` whose visible text is the name, instead of an `aria-label` beside a bare `<span>`, so clicking the label focuses the control.
- Field labels (taxonomy, Meta Box, ACF) are now all `<label class="gbqf-filter-label">`. Meta Box and ACF labels pick up that class's styling (semibold, 13px), so they match the taxonomy labels; override `.gbqf-filter-label` if your theme styled them differently.
- Meta Box and ACF field labels are now built from the control actually rendered, so a future control type cannot produce a dangling `for`. No markup change.
- PHP now follows the WordPress coding standards (tabs, long arrays, docblocks), checked by `composer lint` (phpcs). No behavior change.
- [fork] `composer lint` runs as a blocking GitHub Actions check.

### Removed
- `Filters::register_target()`, deprecated in 0.4.0. Call `Targeting::register()` instead; `Filters` no longer has any part in target registration.

### Fixed
- **Changing a filter from a later page rendered an empty loop.** The AJAX request kept the Query's page param (`query-{uniqueId}-page`), so narrowing from page 3 to a one-page result asked for a page that no longer exists. A filter change now drops the target Query's page key, and Reset drops it too.
- **Taxonomy checkbox sets (Categories, Tags, extra taxonomies) had no group name.** Each option was announced ("GBQF Fixture, checkbox") without the set's name ("Categories"). The set is now a `role="group"` named by its visible label, the same as the Meta Box and ACF checkbox and radio groups (WCAG 1.3.1, 4.1.2).

## [0.4.0] — 2026-08-13

### Added
- **`Targeting` and `Target`** ([includes/class-gbqf-targeting.php](includes/class-gbqf-targeting.php), [includes/class-gbqf-target.php](includes/class-gbqf-target.php)). `Targeting::match( $attributes )` returns a `Target` or `null`, replacing a gate and a separate lookup that walked the same match chain independently and disagreed (the cause of the class-targeting and field-ownership defects below). `Targeting` owns the registry, the scope decision, the per-block `data-gbqf-*` overrides and the `gbqf_should_apply_to_block` filter; `Filters` keeps query mutation. Scope is resolved per Query Loop at render time, so `gbqf_filter_scope` works from a theme's `functions.php` or from `init`.
- [fork] **`query-filters` fixture blueprint** (`tools/fixtures/query-filters/`): the first automated coverage of the targeting rule, with five Query Loops over the same posts that differ only in how a filter block claims them, plus a Meta Box and an ACF field owned by two blocks. Checks run over real HTTP, since wp-cli never fires the render-time hooks. Every defect in this release was committed as a failing test before its fix. Dev-only; excluded from the ZIP.

### Changed
- Flat (`gbqf_*`) URL parameters reach a loop **only** under the legacy `all` scope or when the loop is force-enabled. Under the default `targeted` scope an unscoped filter block claims nothing. Not new behavior (ADR-0001 as designed); CONTEXT.md had wrongly described flat mode as generally supported.

### Deprecated
- `Filters::register_target()`. Use `Targeting::register()`. Removed in 0.5.0.

### Removed
- `Filters::should_apply_to_attributes()`, `get_matched_target()`, `is_targeted()`, `get_block_id_from_attributes()`, `class_contains()` and `get_block_override()` (all `protected`, undocumented). Their behavior moved into `Targeting`, mostly as private methods.

### Fixed
- **Custom-field filter labels were not associated with their control** ([ADR-0003](docs/adr/0003-accessibility-target-current-wcag-aa.md)). ACF labels had no `for`, and the Meta Box radio label pointed `for` at an id no element carried. Labels now set `for` only over a single control; group controls (Meta Box radio; ACF radio, checkboxes, true/false) are named by `role="group"` + `aria-labelledby`.
- **Two filter blocks on one page produced duplicate control ids**, so a label could point at a control in the other form. Ids now carry a per-block prefix. Nothing documented, styled or scripted used the old ids.
- **Class-based scoped targeting never filtered anything.** The query read its scope from the loop's own id instead of the matched target key, so the form wrote `gbqf[<target>][…]` while the query read `gbqf[<loop-id>][…]`. Callers now receive a `Target` carrying the registered key.

### Security
- **Any post meta key was filterable through a block that declared no fields.** An empty `metaBoxFields` / `acfFields` list meant "process all keys", and empty is the default, so `gbqf[<target>][meta][<any-key>]=<value>` filtered results on any claimed loop, including protected `_`-prefixed keys. Comparing row counts let an unauthenticated visitor confirm or deny meta values (security invariant 1 in [CONTEXT.md](CONTEXT.md)). An empty list now means the block owns no fields. This applies per list: a block declaring only ACF fields no longer runs URL meta keys through `get_meta_filters()` as well, which could also add a duplicate meta clause.
- **A Query Loop no filter block targets could be filtered from the URL.** Any loop with a `gbqf-target-*` class passed the gate without a registration check and took flat `?gbqf_search=`-style parameters (security invariant 2 in [CONTEXT.md](CONTEXT.md), [ADR-0001](docs/adr/0001-targeted-scope-default.md)). The legacy `gbqf-target-*` branch, added by this fork in 0.2.0 and never relied on upstream, is removed. A loop is claimed only by a **registered** HTML ID or target name among its classes.
- **An unrecognized filter scope failed open.** Any value other than `all` or `targeted` (a callback typo, a stale `data-gbqf-scope`) applied filtering to every Query Loop. Unknown scopes are now treated as `targeted`.

## [0.3.0] — 2026-08-13

### Added
- [fork] GitHub Actions release workflow: pushing a `v*` tag builds `gb-query-filter-<version>.zip` (excluding `.distignore` paths) and attaches it to the release. The build fails unless the tag matches both the header `Version:` and `GBQF_VERSION`. Workflow input reaches the shell only through the environment, and `contents: write` is scoped to the build job.
- [fork] README documents the upgrade step the rename needs and points to the release asset instead of the repository ZIP.

### Changed
- Plugin display name is now **GB Query Filter** (was "GB Query Filters"). The admin menu entry stays **GenerateBlocks → Query Filters**.
- [fork] `Plugin URI` points at <https://github.com/davidofchatham/gb-query-filter>.
- **Slug is now `gb-query-filter` (singular) everywhere:** main file `gb-query-filters.php` → `gb-query-filter.php`, text domain `gb-query-filters` → `gb-query-filter`. The block name, `gbqf_*` options and script/style handles are unchanged, so no settings are lost, but WordPress tracks a plugin by its main file, so existing installs show it deactivated after updating and must reactivate it once.

## [0.2.1] — 2026-08-13

### Changed
- Editor script dependencies: `wp-editor` → `wp-block-editor`, plus `wp-server-side-render`, so `ServerSideRender` no longer comes from the deprecated `wp.components` alias.
- Removed a hidden, no-op `TextControl` from the Additional Taxonomies panel.

### Fixed
- Block registers with API version 3: clears the WordPress 6.9 "API version 2 or lower is deprecated" warning and works in the iframed editor (preview wrapped in `useBlockProps()`).
- PHP 8 deprecation on every request: optional `$allowed_field_names` preceded required `$raw_meta` in `Filters::get_meta_filters()` and `get_acf_filters()`. Both now default to `[]`.
- Editor "36px default size" deprecation warnings: controls opt in to `__next40pxDefaultSize` and `__nextHasNoMarginBottom`.

## [0.2.0] — 2026-06-15

Everything built on top of the upstream 0.1.2 baseline before the first tagged fork release, collapsed into one version.

### Added
- Advanced Custom Fields (ACF) integration
- Targeted mode (default): filters apply only to Query Loops with a matching HTML ID or class
- Scoped URL parameters (`gbqf[targetId][key]`) for multiple independent filter groups per page
- Class-based targeting via GenerateBlocks' `gb-query-*` classes
- Developer filters: `gbqf_filter_scope`, `gbqf_filter_priority`, `gbqf_preserve_search`, `gbqf_should_apply_to_block`, `gbqf_enable_debug_logging`
- Per-Query-Loop overrides via `data-gbqf-enabled`, `data-gbqf-scope`, `data-gbqf-priority`
- Admin settings page under GenerateBlocks → Query Filters, read through a `Settings` class of static accessors
- Debug logging setting, which also sets `window.GBQF_DEBUG` to gate frontend console output
- After each AJAX submit, every filter block recomputes its Reset href from the live URL (`window.GBQF_resetUpdaters`), so each Reset clears only its own scoped parameters
- `GBQF\Params` class for all scoped/flat URL parameter reads and URL building

### Changed
- Default filter scope: "all" → "targeted"
- Default hook priority: 10 → 20 (runs after most other plugins)
- ACF fields identified by field name, not field key
- Meta Box and ACF share the `gbqf_meta` URL namespace
- `Filters` reads options through `Settings::*()`, not `get_option()`

### Deprecated
- `gbqf_acf[field]` URL parameters (ignored; use `gbqf_meta[field]`)

### Removed
- Always-on `GBQF_META_FIELDS` console.log in the editor

### Fixed
- LICENSE shipped GPLv3 while the plugin declared GPL-2.0-or-later; now GPLv2, with `License` / `License URI` headers
- Internal `gbqf_preserve_existing_search` filter renamed to the canonical `gbqf_preserve_search`
- Duplicate `gbqf-editor` style registration
- Reset URL built from `home_url()` instead of `$_SERVER['HTTP_HOST']` (Host Header Injection)
- After AJAX `history.replaceState`, Reset links kept stale server-rendered URLs
- Stale numeric-indexed params (`[0]=31`) blocked clearing a filter over AJAX
- Multiple checkbox values dropped from AJAX params (`params.set` → `params.append`)
- `http_build_query()` honored `arg_separator.output`, producing `&#038;` in scoped Reset URLs on some servers; now uses `'&'` and decodes `home_url()` entities, and stray `#038;` fragments are stripped
- Class-based targeting failed for GB Query blocks without a manual HTML ID; `gb-query-{uniqueId}` is now derived
- PHP default for `enableApplyButton` was `true` while the editor's was `false`; aligned to `false` so auto-apply works for new blocks
- Empty values (cleared inputs, "Any" options) added `key=` entries to the AJAX URL

## [0.1.2] — Upstream baseline

Inherited from the upstream source; no earlier history exists. Reconstructed from the imported code.

### Added
- `gbqf/query-filter` block with server-side rendering
- Search field filtering (`gbqf_search`)
- Category and tag filtering (`gbqf_cat`, `gbqf_tag`)
- Extra (custom) taxonomy filtering (`gbqf_tax[slug][]`)
- Checkbox and select control types for taxonomy filters
- Meta Box field filtering (`gbqf_meta[field]`), via `metaBoxFieldId` (legacy CSV) and `metaBoxFields` (per-field control type) attributes
- AJAX filtering with full-page-reload fallback
- Apply button / auto-apply modes
- GenerateBlocks 1.x (`generateblocks_query_loop_args`) and 2.0+ (`generateblocks_query_wp_query_args`) hook support
- `targetId` block attribute (defined; scoping logic added in 0.2.0)
- `Settings::is_metabox_enabled()` Meta Box integration toggle
