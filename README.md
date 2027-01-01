# GB Query Filter

GB Query Filter is a lightweight WordPress plugin that adds customizable front-end filters to the GenerateBlocks Query Loop block. It enables live filtering based on taxonomies, custom fields, sort order, and search terms while maintaining full compatibility with GenerateBlocks 2.0+.

The plugin integrates with a custom block that links directly to the Query Loop, supports optional AJAX filtering, and syncs all filter states to the URL for shareable filter results.

## Features

### Front-End Filters

Supports filtering by:
- Taxonomies (built-in and custom)
- Meta Box Custom Fields
- Advanced Custom Fields (ACF)
- Search Term

Filter control types include:
- Select dropdowns
- Checkboxes (with multi-select support)
- Radio buttons
- Button groups (single-select, styled with your own CSS classes)
- Text inputs

Additional filter features:
- Multiple selections
- Auto-apply mode (with AJAX filtering)
- Reset button
- AJAX filtering

### Block-Based Integration

The plugin registers a custom block that connects to GenerateBlocks' Query Loop. Users can configure:
- Post types
- Taxonomy filters (categories, tags, custom taxonomies)
- Meta Box field filters
- ACF field filters
- Search functionality
- Control types (select, radio, checkboxes, buttons, text)
- Front-end filter behavior
- AJAX vs. full-page reload mode
- Auto-apply vs. manual apply button (auto-apply needs AJAX and a target ID)

### URL Parameter Sync

Filter states are synced to the URL, and the plugin restores them on page load, making filtered results shareable and bookmarkable. See [URL Structure](#url-structure) for the format.

### Optional AJAX Support

Two filtering modes are available:
1. Full page reloads
2. AJAX filtering and pagination (if enabled)

## Installation

### From GitHub

1. Download `gb-query-filter-<version>.zip` from the [latest release](https://github.com/davidofchatham/gb-query-filter/releases/latest). This is a clean build; the repository ZIP contains development files and an extra nested directory, so prefer the release asset.
2. Upload it to WordPress under Plugins → Add New → Upload Plugin.
3. Activate the plugin.
4. Add the GB Query Filter block to any page containing a GenerateBlocks Query Loop.

### Upgrading from 0.2.x

Version 0.3.0 renamed the main plugin file from `gb-query-filters.php` to `gb-query-filter.php`. WordPress identifies a plugin by that path, so an existing install **deactivates itself** on upgrade and must be reactivated once. No settings are lost. If you sync files rather than reinstalling, delete the stale `gb-query-filters.php` from the plugin directory first — otherwise both files register the plugin and activating both is a fatal error.

## Usage

1.  Create or edit a page with a GenerateBlocks Query Loop block.
2.  Add the GB Query Filter block above the Query Loop.
3.  Configure the filter settings:
    - Link the filter to a Query Loop (required: set the target ID to the loop's HTML ID or CSS class)
    - Enable search field (the label is visible by default; switch on **Hide search label** to show "Search" as placeholder text instead)
    - Show a Search button beside the input (icon, text, or both)
    - Choose taxonomies (categories, tags, custom)
    - Add Meta Box fields (if Meta Box plugin is active)
    - Add ACF fields (if ACF plugin is active)
    - Select control types (auto, select, radio, checkboxes, buttons, text)
    - Style buttons and the Search, Apply, and Reset controls with your own CSS classes (Button Styles panel)
    - Enable or disable AJAX filtering
    - With AJAX filtering on and a target ID set, choose whether filters apply on selection or when Apply is clicked (otherwise the Apply button always shows)
4.  Publish or update the page.

A Query block set to inherit the template's query (an archive, for example) works the same way: the filters narrow what the archive already shows.

## Result Counts and Empty Options

Two settings in the block's Taxonomies panel tell visitors what each taxonomy option would return:

- **Show result counts** (off by default): each option reads like "News (12)", the number of results that match it together with your other filters.
- **Remove or disable options with no results** (on by default): terms with no posts in the Query Loop are hidden, and a filter left with none of them is hidden too. So is a filter whose every term is on every post in the loop, because choosing one would change nothing; it shows again while it has a selection. Options emptied by your other filters are disabled in checkboxes and buttons and removed from dropdowns, and a dropdown with only "All" left is disabled. A selected option always stays.

In a form with an Apply button, the options update as selections change, while the results wait for Apply.

Both settings apply to taxonomy filters only, and need a Target Query Block ID and JavaScript. Neither has any effect on a Query block with an offset or on the legacy Query Loop block. The editor preview does not show them.

## URL Structure

Parameters are nested under the filter block's target ID, so several filters on one page stay independent. For a target ID of `my-projects`:

**Search term**

    ?gbqf[my-projects][search]=modern+stairs

**Category filters**

    ?gbqf[my-projects][cat][]=1&gbqf[my-projects][cat][]=2

**Tag filters**

    ?gbqf[my-projects][tag][]=5&gbqf[my-projects][tag][]=7

**Custom taxonomy filters**

    ?gbqf[my-projects][tax][project_type][]=10&gbqf[my-projects][tax][project_type][]=15

**Meta Box and ACF field filters**

    ?gbqf[my-projects][meta][color]=blue
    ?gbqf[my-projects][meta][colors][]=red&gbqf[my-projects][meta][colors][]=blue

Resetting a filter clears only its own parameters.

A legacy flat format (`?gbqf_search=modern+stairs`, `?gbqf_cat[]=1`) is used when a filter block has no target ID. It filters nothing unless a developer [changes the filter scope](docs/developer-filters.md).

## Accessibility and Styling

The search field has a visible "Search" label by default. **Hide search label** is an opt-out for compact layouts: screen readers still get the label and the placeholder becomes the visible prompt, so your theme must give placeholder text at least 4.5:1 contrast.

Text inputs and selects get a default border of at least 3:1 on white and a visible keyboard focus ring. The border default has zero specificity, so any border rule your theme sets on these controls wins; the theme is responsible for its own contrast. Two custom properties tune the defaults:

    .gbqf-query-filter-block {
        --gbqf-input-border: #767676;
        --gbqf-focus-color: #0b57d0;
    }

## Developer Notes

- Uses native WordPress block APIs and WP_Query modifications.
- Does not modify GenerateBlocks core.
- Filters only affect the inner post query of the Query Loop block.
- Works with page caching, provided the cache varies by query string.
- Pure PHP + vanilla JavaScript (no build process required).
- Optional integrations: Meta Box and Advanced Custom Fields (ACF).
- ACF checkbox and multiple select fields are supported.
- Designed for extensibility and future integrations.
- Not affiliated with GeneratePress, GenerateBlocks, GenerateOne, Meta Box, or Advanced Custom Fields
- Use at your own risk

## Contributing

Pull requests and issues are welcome. Contributions should follow WordPress coding standards and Git-based workflows.

## License

Licensed under the GPL-2.0-or-later license. You are free to modify, extend, and distribute the plugin.