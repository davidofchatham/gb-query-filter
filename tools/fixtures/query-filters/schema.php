<?php
/**
 * Query-filters blueprint — schema (code, not data).
 *
 * Registers the two custom fields the v3 assertions filter on: a Meta Box field
 * and an ACF field, both defined once in manifest.php.
 *
 * WHY THIS FILE EXISTS AT ALL. Seeding a post meta VALUE is a one-off write, so
 * seed.php can do it. Registering a field DEFINITION is not: both integrations
 * read their registries on every request, and GBQF reads them at render time —
 * `Blocks::render_query_filter_block()` calls `rwmb_get_registry('field')` and
 * `acf_get_field()` to discover a field's label and options. A field registered
 * only during a wp-cli run does not exist on the HTTP request that renders the
 * page, so the control renders as a bare text input with no options, or not at
 * all, and the ownership assertions measure the wrong thing while still going
 * green. Hence the mu-plugin stub seed.php installs, which loads this file on
 * every request and survives snapshot restores.
 *
 * Function-based, like the sibling blueprints, so seed.php can call the
 * registration directly after `init` has already fired in a CLI run.
 *
 * NOT the plugin's job and deliberately not mocked: these are real Meta Box and
 * real ACF registrations. A fake registry would test the fixture's idea of those
 * plugins rather than GBQF's integration with them, which is the entire point of
 * the two integration branches under test.
 *
 * @package GBQF
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one manifest read. Kept in a function so the file can be included more
 * than once (mu-plugin stub + a direct require from seed.php) without
 * re-reading or redeclaring anything.
 *
 * @return array The `fields` section of the manifest.
 */
function gbqf_fixture_query_filters_fields() {
	static $fields = null;

	if ( null === $fields ) {
		$manifest = require __DIR__ . '/manifest.php';
		$fields   = $manifest['fields'];
	}

	return $fields;
}

/**
 * Meta Box: register the field group.
 *
 * `post_types` is `post` because the fixture loops query posts. The group is
 * `context => 'normal'` and otherwise unremarkable — nothing here is under
 * test except that the field EXISTS in the registry with options, which is what
 * GBQF reads to render a <select> rather than falling back to a text input.
 *
 * @param array $meta_boxes Existing Meta Box definitions.
 * @return array
 */
function gbqf_fixture_query_filters_mb_boxes( $meta_boxes ) {
	$fields = array();
	foreach ( array( 'mb', 'mb_multi', 'mb_empty', 'mb_text' ) as $which ) {
		$mb       = gbqf_fixture_query_filters_fields()[ $which ];
		$fields[] = array(
			'id'      => $mb['id'],
			'name'    => $mb['name'],
			'type'    => $mb['type'],
			'options' => $mb['options'],
		);
	}

	$meta_boxes[] = array(
		'id'         => 'gbqf_fixture_box',
		'title'      => 'GBQF Fixture Fields',
		'post_types' => array( 'post' ),
		'context'    => 'normal',
		'fields'     => $fields,
	);

	return $meta_boxes;
}

/**
 * ACF: register the field group as a LOCAL group.
 *
 * Local rather than a stored `acf-field-group` post: local groups are code, so
 * they cannot drift from the manifest, they need no import step, and they
 * survive a database snapshot restore along with this file. `acf_add_local_field_group()`
 * upserts on `key`, which is why the manifest hardcodes one.
 *
 * `location` is required by ACF even though nothing here edits a post in
 * wp-admin — without it the group is registered but attached to nothing, and
 * `acf_get_field()` still resolves the field, so this is belt and braces.
 */
function gbqf_fixture_query_filters_acf_group() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	$defs = array_values(
		array_intersect_key( gbqf_fixture_query_filters_fields(), array_flip( array( 'acf', 'acf_multi', 'acf_empty', 'acf_bool', 'acf_text' ) ) )
	);

	$fields = array();
	foreach ( $defs as $acf ) {
		$fields[] = array(
			'key'     => $acf['key'],
			'name'    => $acf['name'],
			'label'   => $acf['label'],
			'type'    => $acf['type'],
			'choices' => $acf['choices'],
		);
	}

	acf_add_local_field_group(
		array(
			'key'      => 'group_gbqf_fixture',
			'title'    => 'GBQF Fixture Fields',
			'fields'   => $fields,
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'post',
					),
				),
			),
		)
	);
}

/**
 * The v9 OR presets on the presets page, added the way another plugin would.
 *
 * Priority 19, just below GBQF's 20, so GBQF meets the preset already in the
 * args (ADR-0004) and nothing else rewrites it first: on testbed another
 * plugin's priority-10 hook nests every tax_query inside an AND group, which
 * would hide the OR relation from GBQF. Scoped to two loop ids, so no other
 * query is touched. Each OR group
 * pairs a real clause with one that matches nothing, so the group selects the
 * same posts as its real clause while still being a two-clause OR.
 *
 * @param array $args       WP_Query args.
 * @param array $attributes Query block attributes.
 * @return array
 */
function gbqf_fixture_query_filters_or_presets( $args, $attributes ) {
	$id = isset( $attributes['htmlAttributes']['id'] ) ? $attributes['htmlAttributes']['id'] : '';

	if ( 'gbqf-loop-preset-taxor' === $id ) {
		$args['tax_query'] = array(
			'relation' => 'OR',
			array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => array( 'gbqf-tag-one' ),
			),
			array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => array( 'gbqf-no-such-tag' ),
			),
		);
	} elseif ( 'gbqf-loop-preset-metaor' === $id ) {
		$args['meta_query'] = array(
			'relation' => 'OR',
			array(
				'key'   => 'gbqf_color',
				'value' => 'red',
			),
			array(
				'key'   => 'gbqf_color',
				'value' => 'gbqf-no-such-color',
			),
		);
	}

	return $args;
}

/**
 * Records the search term the preset-search loop's query ends up with.
 *
 * Priority 21, one past GBQF's 20, so it sees what GBQF left. A search merged
 * twice reads "Alpha GBQF GBQF", which no row count can tell from "Alpha GBQF"
 * (issue #14). Scoped to the one loop, so nothing else is read.
 *
 * @param array $args       WP_Query args.
 * @param array $attributes Query block attributes.
 * @return array
 */
function gbqf_fixture_query_filters_probe_search( $args, $attributes ) {
	if ( isset( $attributes['htmlAttributes']['id'] ) && 'gbqf-loop-preset-search' === $attributes['htmlAttributes']['id'] ) {
		$GLOBALS['gbqf_fixture_probe_search'][] = isset( $args['s'] ) ? $args['s'] : '';
	}

	return $args;
}

/**
 * Prints each recorded search term as an HTML comment, for render-surface.sh.
 */
function gbqf_fixture_query_filters_print_probe() {
	foreach ( isset( $GLOBALS['gbqf_fixture_probe_search'] ) ? $GLOBALS['gbqf_fixture_probe_search'] : array() as $search ) {
		echo '<!-- GBQFX-PROBE-S::' . esc_html( str_replace( '--', '', $search ) ) . "::END -->\n";
	}
}

/**
 * Records what the conditional tags say while each inheriting Query block renders.
 *
 * Priority 21, one past GBQF's 20, so it runs after the query swap. `swapped` is
 * whether the global `$wp_query` is no longer the main query: without it, a pass
 * could mean the swap never happened.
 *
 * @param array  $query_data Query data.
 * @param string $query_type The Query block's query type.
 * @param array  $attributes Query block attributes.
 * @return array
 */
function gbqf_fixture_query_filters_probe_page( $query_data, $query_type, $attributes ) {
	$id = isset( $attributes['htmlAttributes']['id'] ) ? $attributes['htmlAttributes']['id'] : '';
	if ( 0 === strpos( $id, 'gbqf-loop-inherit' ) ) {
		$GLOBALS['gbqf_fixture_probe_page'][ $id ] = sprintf(
			'swapped=%d search=%d category=%d qo=%d',
			$GLOBALS['wp_query'] !== $GLOBALS['wp_the_query'],
			is_search(),
			is_category(),
			get_queried_object_id()
		);
	}

	return $query_data;
}

/**
 * Prints each recorded page state as an HTML comment, for render-surface.sh.
 */
function gbqf_fixture_query_filters_print_probe_page() {
	foreach ( isset( $GLOBALS['gbqf_fixture_probe_page'] ) ? $GLOBALS['gbqf_fixture_probe_page'] : array() as $id => $state ) {
		echo '<!-- GBQFX-PROBE-P::' . esc_html( $id ) . '::' . esc_html( $state ) . "::END -->\n";
	}
}

/**
 * Whether this request is the v11 archive: the fixture category's, on the front end.
 *
 * @return bool
 */
function gbqf_fixture_query_filters_is_archive() {
	return ! is_admin() && is_category( 'gbqf-fixture' );
}

/**
 * Pages the v11 archive at the manifest's `per_page`, so four posts span two pages.
 *
 * Only the main query of that one archive.
 *
 * @param WP_Query $query The query being built.
 */
function gbqf_fixture_query_filters_archive_per_page( $query ) {
	if ( ! $query->is_main_query() || is_admin() || ! $query->is_category( 'gbqf-fixture' ) ) {
		return;
	}

	$manifest = require __DIR__ . '/manifest.php';
	$query->set( 'posts_per_page', $manifest['archive']['per_page'] );

	// §23: a site's own constraint, on request only. It drops one post, and its
	// category clause names the default category first, which core then writes
	// into `query_vars` as `cat`.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Fixture flag.
	if ( isset( $_GET['gbqfx_constrain'] ) ) {
		$dropped = get_page_by_path( 'gbqf-delta', OBJECT, 'post' );
		$query->set( 'post__not_in', array( $dropped ? $dropped->ID : 0 ) );
		$query->set(
			'tax_query',
			array(
				array(
					'taxonomy' => 'category',
					'terms'    => array( (int) get_option( 'default_category' ), (int) get_category_by_slug( 'gbqf-fixture' )->term_id ),
				),
			)
		);
	}
}

/**
 * Prints the v11 inherited-query markup in the archive's footer.
 *
 * The theme's archive template has no Query block, so the blocks live in a page
 * (`archive.page`, seeded) and are rendered here, before the probe at priority 10.
 */
function gbqf_fixture_query_filters_archive_render() {
	if ( ! gbqf_fixture_query_filters_is_archive() ) {
		return;
	}

	$manifest = require __DIR__ . '/manifest.php';
	$page     = get_page_by_path( $manifest['archive']['page']['slug'] );
	if ( $page ) {
		echo do_blocks( $page->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixture markup seeded by this blueprint.
	}
}

/**
 * The v17 result-counts page's post type and its hierarchical taxonomy.
 */
function gbqf_fixture_query_filters_counts_types() {
	register_post_type(
		'gbqf_item',
		array(
			'public'     => true,
			'label'      => 'GBQF Items',
			'taxonomies' => array( 'category', 'post_tag' ),
		)
	);
	register_taxonomy(
		'gbqf_topic',
		'gbqf_item',
		array(
			'public'       => true,
			'hierarchical' => true,
			'label'        => 'GBQF Topics',
		)
	);
}

/**
 * A v17 constraint added after GBQF's own hook, as another plugin might. The
 * counts must obey it too.
 *
 * @param array $args       WP_Query args.
 * @param array $attributes Query block attributes.
 * @return array
 */
function gbqf_fixture_query_filters_late_constraint( $args, $attributes ) {
	if ( isset( $attributes['htmlAttributes']['id'] ) && 'gbqf-loop-cnt-late' === $attributes['htmlAttributes']['id'] ) {
		$post = get_page_by_path( 'gbqf-cnt-5', OBJECT, 'gbqf_item' );
		if ( $post ) {
			$args['post__not_in'] = array( $post->ID );
		}
	}
	return $args;
}

/**
 * Register both.
 *
 * Meta Box hooks `rwmb_meta_boxes` (a filter, so it must be added before Meta
 * Box builds its registry — mu-plugin load time is early enough). ACF is
 * registered on `acf/init`, the point ACF documents as safe for local field
 * groups.
 *
 * Guarded on each plugin being present rather than asserted here: this file is
 * loaded on every request including ones where the assertion would be noise.
 * seed.php does the asserting, once, where a missing plugin is actionable.
 */
function gbqf_fixture_query_filters_register() {
	// render-surface.sh section 25 turns one integration off for a single request.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Fixture flag.
	$off = isset( $_GET['gbqfx_off'] ) ? sanitize_key( wp_unslash( $_GET['gbqfx_off'] ) ) : '';
	if ( 'metabox' === $off || 'acf' === $off ) {
		add_filter( "pre_option_gbqf_enable_{$off}_integration", '__return_zero' );
	}

	add_filter( 'rwmb_meta_boxes', 'gbqf_fixture_query_filters_mb_boxes' );

	// Hooked UNCONDITIONALLY, and this is the whole subtlety of the file.
	//
	// The mu-plugin stub loads this before any regular plugin, so ACF is not in
	// memory yet and `function_exists( 'acf_add_local_field_group' )` is false
	// here on every web request. Guarding the hook on it therefore skipped
	// registration entirely and the ACF control rendered with no choices, while
	// the Meta Box half — a filter, evaluated later — worked fine. The guard
	// belongs inside the callback, which runs late, not around the hook.
	//
	// `acf/init` simply never fires when ACF is absent, so the hook is free.
	add_action( 'acf/init', 'gbqf_fixture_query_filters_acf_group' );

	// Already past `acf/init` (seed.php requiring this file mid-CLI-run, where
	// ACF loaded long ago). Adding the hook above was a no-op in that case, so
	// register directly. Not both: an action added after it fired never runs.
	if ( did_action( 'acf/init' ) ) {
		gbqf_fixture_query_filters_acf_group();
	}

	if ( did_action( 'init' ) ) {
		gbqf_fixture_query_filters_counts_types();
	} else {
		add_action( 'init', 'gbqf_fixture_query_filters_counts_types', 5 );
	}
	add_filter( 'generateblocks_query_wp_query_args', 'gbqf_fixture_query_filters_late_constraint', 30, 2 );
	add_filter( 'generateblocks_query_wp_query_args', 'gbqf_fixture_query_filters_or_presets', 19, 2 );
	add_filter( 'generateblocks_query_wp_query_args', 'gbqf_fixture_query_filters_probe_search', 21, 2 );
	add_action( 'wp_footer', 'gbqf_fixture_query_filters_print_probe' );
	add_filter( 'generateblocks_query_data', 'gbqf_fixture_query_filters_probe_page', 21, 3 );
	add_action( 'wp_footer', 'gbqf_fixture_query_filters_print_probe_page', 20 );
	add_action( 'pre_get_posts', 'gbqf_fixture_query_filters_archive_per_page' );
	add_action( 'wp_footer', 'gbqf_fixture_query_filters_archive_render', 5 );
}

gbqf_fixture_query_filters_register();
