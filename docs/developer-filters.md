# Developer Filters & Compatibility

GB Query Filter is designed to coexist with other plugins that modify GenerateBlocks Query Loop queries. It runs at hook priority 20 (after the default 10) so it merges on top of other plugins' query modifications rather than overwriting them.

## Available Filters

| Filter | Type | Default | Purpose |
|--------|------|---------|---------|
| `gbqf_filter_priority` | int | `20` | Hook priority. Higher runs later. |
| `gbqf_filter_scope` | string | `'targeted'` | `'targeted'` (match by HTML ID/class) or `'all'` (every Query Loop, legacy). |
| `gbqf_preserve_search` | bool | `true` | Combine GBQF search with the Query Loop's own or another plugin's search terms. `false` replaces them, which can show posts the loop was set up to leave out. |
| `gbqf_should_apply_to_block` | bool\|null | — | Per-block override; receives `$attributes`. |
| `gbqf_enable_debug_logging` | bool | `false` | Log query args (PHP `error_log`) and enable browser console output. Also settable via the admin page, which writes the `gbqf_enable_debug_logging` option; the filter overrides the option. |

## Per-Block Data Attributes

Query Loop blocks can override global settings (Query Loop block → Advanced → HTML attributes):

- `data-gbqf-enabled="true|false"` — force enable/disable filtering for this block
- `data-gbqf-scope="all|targeted"` — override scope for this block
- `data-gbqf-priority="15"` — override priority for this block (advanced)

## Button Controls and Style Classes

The `buttons` control type renders a single-select group of styled buttons with a leading "All" (`value=""`) that clears the field. It is offered for Categories, Tags and extra taxonomies, and in the per-field control override for Meta Box and ACF fields that have choices (an ACF true/false field renders Yes/No). The markup is a `role="group"` of `<label class="gbqf-filter-option gbqf-filter-button …">` elements (plus the `buttonClass` tokens) wrapping native radios, so the form values and URL parameters match the `select` control.

Block attributes, shared by every control in the block, take space-separated class names (any CSS classes, for example GenerateBlocks global styles):

| Attribute | Applied to |
|-----------|------------|
| `buttonClass` | Every option label, checked or not. |
| `applyClass` | The Apply `<button>`. |
| `searchClass` | The Search `<button>` beside the search input. |
| `resetClass` | The Reset link. |

Each token is stripped of a leading `.` and passed through `sanitize_html_class()`, so `.gbp-button--primary` and `gbp-button--primary` are equivalent. The selected option is styled by CSS alone, on the label containing the checked radio, so it works with or without Apply, AJAX or JavaScript. To give it an author look, style `.your-class:has(input:checked)` (or nest `&:has(input:checked) { … }` inside a GenerateBlocks style). The checked option is always bold regardless of classes (a non-color floor, deliberately outside `:where()`).

Default styling is wrapped in `:where()` (zero specificity), so any author class overrides it. With the class attributes empty, the plugin's own button look applies in full. The Apply and Reset default rules are wrapped the same way, so `applyClass` and `resetClass` win too. The Search button gets no default look, only its place beside the input and a 24 by 24 pixel minimum size, both zero-specificity.

The radios are not given the `screen-reader-text` class. One plugin rule hides them visually while they stay focusable and in the accessibility tree. Keyboard focus lands on the hidden radio, so an author class's own `:focus` effect does not fire; the plugin draws its focus outline on the label instead. That outline is deliberately outside `:where()`, so an author class with `outline: 0` cannot remove keyboard focus.

## Query Argument Merging

A filter only narrows what the Query Loop already shows. Existing query arguments stay in force:

- `tax_query` and `meta_query`: the existing query is kept as one nested group with its own relation, and GBQF's clauses are ANDed beside it, never added inside it (inside an OR group they would widen the loop).
- Categories and tags: added as `tax_query` clauses (a category includes its child categories), not merged into `category__in` or `tag__in`, whose existing IDs WordPress would OR with the new ones.
- Search (`s`): combined with any existing search term by default (WordPress requires every term). With `gbqf_preserve_search` off, the visitor's search replaces it.
- Only the taxonomies a filter block renders a control for, and the custom fields it declares, are read from its URL parameters. Any other taxonomy or field in its namespace is ignored.

Enable debug logging to inspect query args before and after GBQF's changes.

## Examples

**Targeted mode (default).** Set `targetId` on the filter block (e.g. `my-projects`), set the same value as the HTML ID on the Query Loop block. The filter then applies only to that loop.

**Switch to all mode:**
```php
add_filter( 'gbqf_filter_scope', function () {
    return 'all';
} );
```

**Let a visitor's search replace existing search terms:**
```php
add_filter( 'gbqf_preserve_search', '__return_false' );
```

**Adjust priority:**
```php
add_filter( 'gbqf_filter_priority', function () {
    return 5;  // run earlier; or 30 to run later
} );
```

**Per-block control — skip blocks with a `no-gbqf` class:**
```php
add_filter( 'gbqf_should_apply_to_block', function ( $should_apply, $attributes ) {
    if ( isset( $attributes['className'] )
        && strpos( $attributes['className'], 'no-gbqf' ) !== false ) {
        return false;
    }
    return $should_apply;
}, 10, 2 );
```

**Enable debug logging:**
```php
add_filter( 'gbqf_enable_debug_logging', '__return_true' );
```
