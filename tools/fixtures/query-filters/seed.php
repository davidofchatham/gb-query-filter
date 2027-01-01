<?php
/**
 * Query-filters blueprint — seed applier.
 *
 * Idempotent: reads manifest.php, upserts by slug (post_name / term slug).
 * Safe to re-run.
 *
 * Run (from the wp-litespeed env; path shown is the container mount):
 *   bin/wp.sh <site> eval-file /plugins/gb-query-filter/tools/fixtures/query-filters/seed.php
 * or, plugin-blind:
 *   bin/seed.sh <site> query-filters
 *
 * Composes on core-structures for ONE thing: the `department` taxonomy, rendered
 * by the v5 taxonomy page. This blueprint still defines its own category and
 * posts rather than borrowing core-structures' content, because its assertions
 * count rows in a result set — a shared post pool would make every count depend
 * on what a sibling blueprint last seeded. No version pin: it relies on the
 * taxonomy having terms, which is checked below, not on a manifest number.
 *
 * schema.php registers the Meta Box and ACF fields and the v9 OR presets. GBQF reads both registries
 * at render time, so this seed also writes a mu-plugin stub that loads
 * schema.php on every request.
 *
 * @package GBQF
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

$manifest = require __DIR__ . '/manifest.php';
$log      = function ( $msg ) {
	WP_CLI::log( '[query-filters] ' . $msg );
};

// v3. Registers the Meta Box and ACF fields. Required BEFORE the preconditions
// below, which assert the registration actually took.
require_once __DIR__ . '/schema.php';

// ---------------------------------------------------------------------------
// 0. Environment preconditions.
//
// Hard errors, not warnings. Each of these turns the whole blueprint into
// fixtures that render but prove nothing, and the resulting harness run would
// be green — every "loop was not filtered" assertion passes when no filtering
// could have happened in the first place.
// ---------------------------------------------------------------------------
// class_exists, not is_plugin_active(): the latter lives in wp-admin/includes
// and is not loaded under `wp eval-file`. The class is the thing that matters
// anyway — it is what has to be in memory for any of this to run.
if ( ! class_exists( '\GBQF\Filters' ) ) {
	WP_CLI::error( 'gb-query-filter is not active. Activate it before seeding, or every targeting assertion passes vacuously.' );
}

if ( ! class_exists( 'GenerateBlocks_Block_Query' ) ) {
	WP_CLI::error(
		"GenerateBlocks 2.0+ not active (GenerateBlocks_Block_Query missing).\n"
		. "This blueprint's loops are `generateblocks/query` blocks and the targeting rule runs on\n"
		. '`generateblocks_query_wp_query_args`, which only GB 2.0+ fires.'
	);
}

if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'gbqf/query-filter' ) ) {
	WP_CLI::error( 'Block gbqf/query-filter is not registered — the filter blocks would render as nothing.' );
}

// The scope this blueprint characterises. 'all' would make every loop filter,
// including the control, and the run would look like a catastrophic regression
// when it is only a setting.
$scope = \GBQF\Settings::get_filter_scope();
if ( 'targeted' !== $scope ) {
	WP_CLI::error(
		sprintf(
			"Filter scope is '%s', not 'targeted'. Every assertion here is about the targeted rule (ADR-0001);\n"
			. 'under \'all\' the control loop filters too and the results mean something else entirely.',
			$scope
		)
	);
}

// v3 preconditions. Both integrations must be present AND enabled in GBQF's
// own settings, and they are separate failure modes:
//
// plugin missing  -> the field never registers, the control renders empty
// GBQF toggle off -> Custom_Field::from_attributes() lists none of that
// integration's fields, so no control renders and nothing filters
//
// Either one turns sections 7-9 into assertions that "the unowned field did not
// filter" — which passes, loudly and wrongly, because NO field filtered.
if ( ! function_exists( 'rwmb_get_registry' ) ) {
	WP_CLI::error( 'Meta Box is not active (rwmb_get_registry missing). Sections 7 and 9 of render-surface.sh would pass vacuously.' );
}

if ( ! function_exists( 'acf_get_field' ) ) {
	WP_CLI::error( 'ACF is not active (acf_get_field missing). Sections 8 and 9 of render-surface.sh would pass vacuously.' );
}

if ( ! \GBQF\Settings::is_metabox_enabled() ) {
	WP_CLI::error( 'GBQF Meta Box integration is disabled (GenerateBlocks -> Query Filters). Meta Box field filters would no-op.' );
}

if ( ! \GBQF\Settings::is_acf_enabled() ) {
	WP_CLI::error( 'GBQF ACF integration is disabled (GenerateBlocks -> Query Filters). ACF field filters would no-op.' );
}

// v5. The extra-taxonomy control renders only a taxonomy that exists AND has a
// term with a post. `department` is core-structures' (registered by its mu-plugin
// stub, terms seeded on its posts); without it the branch emits nothing, and the
// taxonomy page's labeling checks would pass over a control that never rendered.
$extra_tax = $manifest['taxonomy']['extra'];
if ( ! taxonomy_exists( $extra_tax ) ) {
	WP_CLI::error( "Taxonomy '{$extra_tax}' is not registered. Seed core-structures first (bin/seed.sh <site> core-structures); the v5 taxonomy page borrows it." );
}
$extra_terms = get_terms(
	array(
		'taxonomy'   => $extra_tax,
		'hide_empty' => true,
		'fields'     => 'ids',
	)
);
if ( is_wp_error( $extra_terms ) || empty( $extra_terms ) ) {
	WP_CLI::error( "Taxonomy '{$extra_tax}' has no term with a post. Seed core-structures first; with none, the extra-taxonomy control renders nothing and the v5 checks would be vacuous." );
}

// ---------------------------------------------------------------------------
// 0b. Mu-plugin loader stub (v3; path computed at seed time, not committed).
//
// LOAD-BEARING for the HTTP harness, in a way that fails quietly without it.
// The field definitions in schema.php must be registered on the request that
// RENDERS the page — that is when GBQF reads the Meta Box and ACF registries to
// build its controls, and when the meta_query is assembled. Without the stub the
// fields exist only inside the wp-cli process: verify.php passes, the page
// renders, and the field controls come back label-less and option-less while
// sections 7-9 measure nothing.
//
// So a failed write is reported, never logged as success. wp-cli often runs as a
// different uid than the docroot owner; installing the stub by hand from the
// host is the normal fix, not an error in the blueprint.
// ---------------------------------------------------------------------------
$mu_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
if ( ! is_dir( $mu_dir ) ) {
	mkdir( $mu_dir, 0755, true );
}

$schema_path = __DIR__ . '/schema.php';
$stub_path   = $mu_dir . '/gbqf-fixture-query-filters.php';
$stub        = "<?php\n// Auto-installed by query-filters seed.php — includes the blueprint schema off the plugin mount.\n"
	. "if ( file_exists( '" . addslashes( $schema_path ) . "' ) ) {\n"
	. "\trequire_once '" . addslashes( $schema_path ) . "';\n"
	. "}\n";

if ( false !== @file_put_contents( $stub_path, $stub ) ) {
	$log( 'mu-plugin loader stub installed -> ' . $stub_path );
} else {
	WP_CLI::warning(
		"could not write {$stub_path} (uid mismatch?). Seeding continues — verify.php is unaffected — "
		. "but the Meta Box and ACF fields will be UNREGISTERED over HTTP until this file exists:\n" . $stub
	);
}

// ---------------------------------------------------------------------------
// 1. Category.
// ---------------------------------------------------------------------------
$cat  = $manifest['category'];
$term = get_term_by( 'slug', $cat['slug'], 'category' );
if ( ! $term ) {
	$created = wp_insert_term( $cat['name'], 'category', array( 'slug' => $cat['slug'] ) );
	if ( is_wp_error( $created ) ) {
		WP_CLI::error( 'category insert failed: ' . $created->get_error_message() );
	}
	$cat_id = (int) $created['term_id'];
	$log( "created category {$cat['slug']} (#{$cat_id})" );
} else {
	$cat_id = (int) $term->term_id;
	$log( "category {$cat['slug']} exists (#{$cat_id})" );
}

// ---------------------------------------------------------------------------
// 2. Posts.
// ---------------------------------------------------------------------------
foreach ( $manifest['posts'] as $spec ) {
	$existing = get_posts(
		array(
			'post_type'      => 'post',
			'name'           => $spec['slug'],
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	$args = array(
		'post_type'    => 'post',
		'post_title'   => $spec['title'],
		'post_name'    => $spec['slug'],
		'post_status'  => 'publish',
		'post_content' => 'Fixture post for the gb-query-filter targeting matrix.',
	);

	if ( $existing ) {
		$args['ID'] = (int) $existing[0];
		$post_id    = wp_update_post( $args, true );
	} else {
		$post_id = wp_insert_post( $args, true );
	}

	if ( is_wp_error( $post_id ) ) {
		WP_CLI::error( "post {$spec['slug']} failed: " . $post_id->get_error_message() );
	}

	// Replace, not append — re-running must not accumulate categories.
	wp_set_post_terms( (int) $post_id, array( $cat_id ), 'category', false );

	// v3. Field values, written as plain post meta under the field's own name.
	//
	// update_post_meta, not update_field(): both Meta Box and ACF store a
	// single-value select exactly this way (an ACF checkbox is an array, which
	// WordPress serializes the way ACF does), and it is what the generated
	// meta_query compares against. Going through ACF's writer would additionally
	// store the `_gbqf_size` key-reference row, which nothing under test reads —
	// GBQF queries the field NAME. Writing the row the query actually reads keeps
	// the fixture honest about what it is proving.
	foreach ( $spec['meta'] as $meta_key => $meta_value ) {
		update_post_meta( (int) $post_id, $meta_key, $meta_value );
	}

	// v12. One meta ROW per value, the way a Meta Box checkbox_list stores them.
	// Deleted first so a re-run replaces the rows rather than stacking them.
	foreach ( isset( $spec['meta_rows'] ) ? $spec['meta_rows'] : array() as $meta_key => $meta_values ) {
		delete_post_meta( (int) $post_id, $meta_key );
		foreach ( $meta_values as $meta_value ) {
			add_post_meta( (int) $post_id, $meta_key, $meta_value );
		}
	}

	$log( "post {$spec['slug']} -> #{$post_id} (" . http_build_query( $spec['meta'], '', ', ' ) . ')' );
}

// ---------------------------------------------------------------------------
// 2b. v5 tags, for the taxonomy page. The tag control renders only terms that
// have a post, so each tag goes on fixture posts. Appended: re-adding a term a
// post already has changes nothing, so re-running does not accumulate.
// ---------------------------------------------------------------------------
foreach ( $manifest['taxonomy']['tags'] as $tag_slug => $tag ) {
	$tag_term = get_term_by( 'slug', $tag_slug, 'post_tag' );
	if ( ! $tag_term ) {
		$created = wp_insert_term( $tag['name'], 'post_tag', array( 'slug' => $tag_slug ) );
		if ( is_wp_error( $created ) ) {
			WP_CLI::error( "tag {$tag_slug} insert failed: " . $created->get_error_message() );
		}
		$tag_id = (int) $created['term_id'];
	} else {
		$tag_id = (int) $tag_term->term_id;
	}

	foreach ( $tag['posts'] as $post_slug ) {
		$post = get_page_by_path( $post_slug, OBJECT, 'post' );
		if ( ! $post ) {
			WP_CLI::error( "tag {$tag_slug}: post {$post_slug} not found" );
		}
		wp_set_post_terms( $post->ID, array( $tag_id ), 'post_tag', true );
	}
	$log( "tag {$tag_slug} (#{$tag_id}) -> " . implode( ', ', $tag['posts'] ) );
}

// ---------------------------------------------------------------------------
// 3. Page markup.
//
// Built here rather than stored as a blob in the manifest so the four loops are
// provably identical apart from their id/class/marker — the whole design of the
// fixture rests on that, and a hand-maintained blob drifts.
// ---------------------------------------------------------------------------
$post_slugs = wp_list_pluck( $manifest['posts'], 'slug' );

/**
 * One Query Loop over exactly the fixture posts.
 *
 * Selecting by post_name__in (not a tax_query) is the selector the
 * GenerateBlocks fixtures on this stack already use successfully, and it
 * survives GB's own arg mapping. GBQF's search lands as `s` alongside it, and
 * WP_Query ANDs the two — which is precisely the merge behaviour under test.
 *
 * @param string   $id     HTML id, set on the block attribute AND the wrapper.
 * @param string   $css_class Extra class for the wrapper (legacy-targeting case).
 * @param string   $marker Per-loop string emitted before the post title.
 * @param string[] $slugs  Fixture post slugs.
 * @param string   $uid    Block uniqueId (stable, so re-seeding does not churn).
 * @param array    $preset Extra query args, the loop's own preset (v9).
 * @param array    $opts   `inherit` (bool) takes the template's query; `pagination`
 *                         (bool) adds a page-numbers block (v11).
 * @return string Block markup.
 */
$loop_markup = function ( $id, $css_class, $marker, $slugs, $uid, $preset = array(), $opts = array() ) {
	$query = array_merge(
		array(
			'post_type'      => 'post',
			'post_name__in'  => array_values( $slugs ),
			'posts_per_page' => 20,
			'orderby'        => 'title',
			'order'          => 'ASC',
		),
		$preset
	);

	$query_attrs = array(
		'uniqueId'       => $uid,
		'tagName'        => 'div',
		'queryType'      => 'WP_Query',
		'query'          => $query,
		'htmlAttributes' => array( 'id' => $id ),
	);
	if ( '' !== $css_class ) {
		$query_attrs['className'] = $css_class;
	}
	if ( ! empty( $opts['inherit'] ) ) {
		$query_attrs['inheritQuery'] = true;
	}

	$wrapper_class = '' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '';
	$page_numbers  = ! empty( $opts['pagination'] )
		? "\n" . '<!-- wp:generateblocks/query-page-numbers {"uniqueId":"' . $uid . 'pn"} /-->'
		: '';

	return sprintf(
		'<!-- wp:generateblocks/query %1$s -->' . "\n"
		. '<div id="%2$s"%3$s><!-- wp:generateblocks/looper {"uniqueId":"%4$slp","tagName":"ul"} -->' . "\n"
		. '<ul><!-- wp:generateblocks/loop-item {"uniqueId":"%4$sli","tagName":"li"} -->' . "\n"
		. '<li class="gb-loop-item"><!-- wp:generateblocks/text {"uniqueId":"%4$stx","tagName":"p"} -->' . "\n"
		. '<p class="gb-text">%5$s::{{post_title}}</p>' . "\n"
		. '<!-- /wp:generateblocks/text --></li>' . "\n"
		. '<!-- /wp:generateblocks/loop-item --></ul>' . "\n"
		. '<!-- /wp:generateblocks/looper -->%6$s</div>' . "\n"
		. '<!-- /wp:generateblocks/query -->',
		wp_json_encode( $query_attrs ),
		esc_attr( $id ),
		$wrapper_class,
		$uid,
		$marker,
		$page_numbers
	);
};

/**
 * One filter block. Dynamic (render_callback), so it is self-closing.
 *
 * Categories/tags controls are off: they would render term checkboxes for every
 * category on the site, which is noise in the response body the harness has to
 * count strings in. Search alone exercises the targeting rule.
 */
$filter_markup = function ( array $spec ) {
	$attrs = array(
		'targetId'         => $spec['target_id'],
		'enableSearch'     => true,
		'enableCategories' => false,
		'enableTags'       => false,
		'enableAjax'       => ! empty( $spec['ajax'] ),
	);

	// v3. Field ownership. Set only where the manifest declares it — a block
	// with no entry owns NO fields, which is the other half of every ownership
	// assertion (the unowned key must be ignored, not merely deprioritised).
	//
	// The repeater-style `metaBoxFields`/`acfFields` attributes are used rather
	// than the legacy CSV ones so `controlType` is explicit. 'auto' + a field
	// with options resolves to a single <select>, which is the control shape
	// section 6 can assert a <label for> against.
	if ( ! empty( $spec['mb_field'] ) ) {
		$attrs['enableMetaBoxFilter'] = true;
		$attrs['metaBoxFields']       = array(
			array(
				'id'          => $spec['mb_field'],
				'controlType' => 'auto',
			),
		);
	}

	if ( ! empty( $spec['acf_field'] ) ) {
		$attrs['enableAcfFilter'] = true;
		$attrs['acfFields']       = array(
			array(
				'id'          => $spec['acf_field'],
				'controlType' => ! empty( $spec['acf_control'] ) ? $spec['acf_control'] : 'auto',
			),
		);
	}

	return '<!-- wp:gbqf/query-filter ' . wp_json_encode( $attrs ) . ' /-->';
};

$loops = $manifest['loops'];

$content = implode(
	"\n\n",
	array(
		'<!-- wp:heading --><h2 class="wp-block-heading">1. control — no filter block names this loop</h2><!-- /wp:heading -->',
		$loop_markup( $loops['control']['id'], $loops['control']['class'], $loops['control']['marker'], $post_slugs, 'gbqfctl0' ),

		'<!-- wp:heading --><h2 class="wp-block-heading">2. unscoped — filter block with targetId \'\'</h2><!-- /wp:heading -->',
		$filter_markup( $manifest['filter_blocks'][0] ),
		$loop_markup( $loops['unscoped']['id'], $loops['unscoped']['class'], $loops['unscoped']['marker'], $post_slugs, 'gbqfuns0' ),

		'<!-- wp:heading --><h2 class="wp-block-heading">3. scoped — filter block targeting this loop by id</h2><!-- /wp:heading -->',
		$filter_markup( $manifest['filter_blocks'][1] ),
		$loop_markup( $loops['scoped']['id'], $loops['scoped']['class'], $loops['scoped']['marker'], $post_slugs, 'gbqfscp0' ),

		'<!-- wp:heading --><h2 class="wp-block-heading">4. legacy — gbqf-target-* class, no filter block names it</h2><!-- /wp:heading -->',
		$loop_markup( $loops['legacy']['id'], $loops['legacy']['class'], $loops['legacy']['marker'], $post_slugs, 'gbqflgc0' ),

		'<!-- wp:heading --><h2 class="wp-block-heading">5. classmatch — filter block targets a CLASS, loop id differs</h2><!-- /wp:heading -->',
		$filter_markup( $manifest['filter_blocks'][2] ),
		$loop_markup( $loops['classmatch']['id'], $loops['classmatch']['class'], $loops['classmatch']['marker'], $post_slugs, 'gbqfcls0' ),
	)
);

/**
 * Create or update a published page by slug.
 *
 * @param array  $spec    Manifest page entry (slug, title).
 * @param string $content Block markup.
 */
$upsert_page = function ( array $spec, $content ) use ( $log ) {
	$existing = get_posts(
		array(
			'post_type'      => 'page',
			'name'           => $spec['slug'],
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	$page_args = array(
		'post_type'    => 'page',
		'post_title'   => $spec['title'],
		'post_name'    => $spec['slug'],
		'post_status'  => 'publish',
		'post_content' => $content,
	);

	if ( $existing ) {
		$page_args['ID'] = (int) $existing[0];
		$page_id         = wp_update_post( $page_args, true );
	} else {
		$page_id = wp_insert_post( $page_args, true );
	}

	if ( is_wp_error( $page_id ) ) {
		WP_CLI::error( "page {$spec['slug']} insert failed: " . $page_id->get_error_message() );
	}

	$log( "page {$spec['slug']} -> #{$page_id}" );
};

$upsert_page( $manifest['page'], $content );

// ---------------------------------------------------------------------------
// v4. The paging page: ONE paginated loop with an AJAX filter block.
//
// Separate from the targeting page on purpose — that page keeps enableAjax
// false so a JS-side decision cannot color a PHP-side result. This page exists
// for the pagination key: 4 posts at 1 per page = 4 pages, so page 3 exists
// unfiltered but not once a search narrows the set to 1 row.
//
// The wrapper carries `gb-query gb-query-{uniqueId}` the way the editor's save
// output does; the frontend derives the Query's pagination key from that class.
// ---------------------------------------------------------------------------
$paging = $manifest['paging'];
$pg_uid = $paging['uid'];

$paging_query = array(
	'uniqueId'       => $pg_uid,
	'tagName'        => 'div',
	'queryType'      => 'WP_Query',
	'query'          => array(
		'post_type'      => 'post',
		'post_name__in'  => array_values( $post_slugs ),
		'posts_per_page' => $paging['per_page'],
		'orderby'        => 'title',
		'order'          => 'ASC',
	),
	'htmlAttributes' => array( 'id' => $paging['id'] ),
);

$paging_markup = sprintf(
	implode(
		"\n",
		array(
			'<!-- wp:generateblocks/query %1$s -->',
			'<div id="%2$s" class="gb-query gb-query-%3$s"><!-- wp:generateblocks/looper {"uniqueId":"%3$slp","tagName":"ul"} -->',
			'<ul><!-- wp:generateblocks/loop-item {"uniqueId":"%3$sli","tagName":"li"} -->',
			'<li class="gb-loop-item"><!-- wp:generateblocks/text {"uniqueId":"%3$stx","tagName":"p"} -->',
			'<p class="gb-text">%4$s::{{post_title}}</p>',
			'<!-- /wp:generateblocks/text --></li>',
			'<!-- /wp:generateblocks/loop-item --></ul>',
			'<!-- /wp:generateblocks/looper -->',
			'<!-- wp:generateblocks/query-page-numbers {"uniqueId":"%3$spn"} /--></div>',
			'<!-- /wp:generateblocks/query -->',
		)
	),
	wp_json_encode( $paging_query ),
	esc_attr( $paging['id'] ),
	$pg_uid,
	$paging['marker']
);

$upsert_page(
	$paging['page'],
	$filter_markup( $paging['filter_block'] ) . '

' . $paging_markup
);

// ---------------------------------------------------------------------------
// v5. The taxonomy page: one filter block per control shape, no loop.
// ---------------------------------------------------------------------------
$tax_blocks = array();
foreach ( $manifest['taxonomy']['blocks'] as $control ) {
	$tax_blocks[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode(
		array(
			'targetId'                   => '',
			'enableSearch'               => true,
			'enableCategories'           => true,
			'enableTags'                 => true,
			'enableExtraTaxonomies'      => true,
			'extraTaxonomies'            => $manifest['taxonomy']['extra'],
			'categoriesControlType'      => $control,
			'tagsControlType'            => $control,
			'extraTaxonomiesControlType' => $control,
			'enableAjax'                 => false,
		)
	) . ' /-->';
}
$upsert_page( $manifest['taxonomy']['page'], implode( "\n\n", $tax_blocks ) );

// ---------------------------------------------------------------------------
// v6. The buttons page: one filter block, Categories as `buttons`, no loop.
// ---------------------------------------------------------------------------
$upsert_page(
	$manifest['buttons']['page'],
	// JSON_HEX_TAG, as the block editor serializes: a raw `<` in the comment is
	// stripped by kses (wp-cli runs with no user). wp_slash, because the insert
	// unslashes and would eat the JSON backslashes. Either corrupts the JSON and
	// silently renders the block with default attributes.
	wp_slash( '<!-- wp:gbqf/query-filter ' . wp_json_encode( $manifest['buttons']['attrs'], JSON_HEX_TAG ) . ' /-->' )
);

// ---------------------------------------------------------------------------
// v7. The taxonomy-list page: one filter block driven by `taxonomies`, no loop.
// ---------------------------------------------------------------------------
$upsert_page(
	$manifest['taxlist']['page'],
	wp_slash( '<!-- wp:gbqf/query-filter ' . wp_json_encode( $manifest['taxlist']['attrs'], JSON_HEX_TAG ) . ' /-->' )
);

// ---------------------------------------------------------------------------
// v8. The search-label page: one block with the default label, one hiding it.
// ---------------------------------------------------------------------------
$sl_blocks = array();
foreach ( $manifest['searchlabel']['blocks'] as $sl_attrs ) {
	$sl_blocks[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $sl_attrs, JSON_HEX_TAG ) . ' /-->';
}
$upsert_page( $manifest['searchlabel']['page'], wp_slash( implode( "\n\n", $sl_blocks ) ) );

// ---------------------------------------------------------------------------
// v9. The presets page: each loop with its own scoped filter block, above it.
// The OR presets of `taxor` and `metaor` are added at render time by schema.php.
// ---------------------------------------------------------------------------
$preset_parts = array();
foreach ( $manifest['presets']['loops'] as $name => $spec ) {
	$preset = $spec['query'];
	if ( ! empty( $spec['tag_in'] ) ) {
		$preset['tag__in'] = array();
		foreach ( $spec['tag_in'] as $tag_slug ) {
			$tag_term = get_term_by( 'slug', $tag_slug, 'post_tag' );
			if ( ! $tag_term ) {
				WP_CLI::error( "presets loop {$name}: tag {$tag_slug} not found" );
			}
			$preset['tag__in'][] = (int) $tag_term->term_id;
		}
	}

	$block_attrs = array_merge(
		array(
			'targetId'     => $spec['id'],
			'enableSearch' => false,
			'enableAjax'   => false,
		),
		$spec['block']
	);

	$preset_parts[] = '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $name ) . '</h2><!-- /wp:heading -->';
	$preset_parts[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $block_attrs, JSON_HEX_TAG ) . ' /-->';
	$preset_parts[] = $loop_markup( $spec['id'], '', $spec['marker'], $post_slugs, $spec['uid'], $preset );
}
$upsert_page( $manifest['presets']['page'], wp_slash( implode( "\n\n", $preset_parts ) ) );

// ---------------------------------------------------------------------------
// v10. The ACF checkboxes page: one loop, one scoped filter block above it.
// ---------------------------------------------------------------------------
$am = $manifest['acfmulti'];
$upsert_page(
	$am['page'],
	wp_slash(
		'<!-- wp:gbqf/query-filter ' . wp_json_encode( $am['block'], JSON_HEX_TAG ) . ' /-->' . "\n\n"
		. $loop_markup( $am['loop']['id'], '', $am['loop']['marker'], $post_slugs, $am['loop']['uid'] )
	)
);

// ---------------------------------------------------------------------------
// v11. The inherited-query archive's markup: a claimed loop (filter block above
// it, page numbers inside) and a control no block claims. The page is never
// visited; schema.php prints its content in the footer of the category archive.
// ---------------------------------------------------------------------------
$ar         = $manifest['archive'];
$ar_inherit = array( 'inherit' => true );
$ar_block   = array_merge(
	array(
		'targetId'   => $ar['claimed']['id'],
		'enableAjax' => false,
	),
	$ar['claimed']['block']
);
$upsert_page(
	$ar['page'],
	wp_slash(
		'<!-- wp:gbqf/query-filter ' . wp_json_encode( $ar_block, JSON_HEX_TAG ) . ' /-->' . "\n\n"
		. $loop_markup( $ar['claimed']['id'], '', $ar['claimed']['marker'], $post_slugs, $ar['claimed']['uid'], array(), $ar_inherit + array( 'pagination' => true ) ) . "\n\n"
		. $loop_markup( $ar['control']['id'], '', $ar['control']['marker'], $post_slugs, $ar['control']['uid'], array(), $ar_inherit )
	)
);

// ---------------------------------------------------------------------------
// v13. The case-target page: one filter block with a mixed-case targetId.
// ---------------------------------------------------------------------------
$upsert_page(
	$manifest['casetarget']['page'],
	wp_slash( '<!-- wp:gbqf/query-filter ' . wp_json_encode( $manifest['casetarget']['block'], JSON_HEX_TAG ) . ' /-->' )
);

// ---------------------------------------------------------------------------
// v14. The basics page: an auto-apply block and an Apply-button block, both AJAX.
// ---------------------------------------------------------------------------
$basics_markup = array();
foreach ( $manifest['basics']['loops'] as $loop ) {
	$basics_block    = array(
		'targetId'            => $loop['id'],
		'enableSearch'        => false,
		'enableApplyButton'   => $loop['apply'],
		'enableMetaBoxFilter' => true,
		'metaBoxFields'       => array(
			array(
				'id'          => 'gbqf_color',
				'controlType' => 'auto',
			),
		),
	);
	$basics_markup[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $basics_block, JSON_HEX_TAG ) . ' /-->';
	$basics_markup[] = $loop_markup( $loop['id'], '', $loop['marker'], $post_slugs, $loop['uid'] );
}
$upsert_page( $manifest['basics']['page'], wp_slash( implode( "\n\n", $basics_markup ) ) );

// ---------------------------------------------------------------------------
// v15. The search-button page: one filter block per button shape, no loop.
// ---------------------------------------------------------------------------
$sb_blocks = array();
foreach ( $manifest['searchbutton']['blocks'] as $sb_attrs ) {
	$sb_blocks[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $sb_attrs, JSON_HEX_TAG ) . ' /-->';
}
$upsert_page( $manifest['searchbutton']['page'], wp_slash( implode( "\n\n", $sb_blocks ) ) );

// ---------------------------------------------------------------------------
// v16. The apply-mode page: one filter block per AJAX, target and Apply mix.
// ---------------------------------------------------------------------------
$am_blocks = array();
foreach ( $manifest['applymode']['blocks'] as $am_attrs ) {
	$am_blocks[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $am_attrs, JSON_HEX_TAG ) . ' /-->';
}
$upsert_page( $manifest['applymode']['page'], wp_slash( implode( "\n\n", $am_blocks ) ) );

// ---------------------------------------------------------------------------
// v22. The controls page: one filter block per control type, no loop.
// ---------------------------------------------------------------------------
$ctl        = $manifest['controls'];
$ctl_blocks = array();
foreach ( $ctl['types'] as $ctl_type ) {
	$ctl_entry    = static function ( $id ) use ( $ctl_type ) {
		return array(
			'id'          => $id,
			'controlType' => $ctl_type,
		);
	};
	$ctl_blocks[] = array(
		'targetId'            => 'ctl-' . $ctl_type,
		'enableSearch'        => false,
		'enableAjax'          => false,
		'buttonClass'         => 'fx-btn',
		'enableMetaBoxFilter' => true,
		'metaBoxFields'       => array_map( $ctl_entry, $ctl['mb'] ),
		'enableAcfFilter'     => true,
		'acfFields'           => array_map( $ctl_entry, $ctl['acf'] ),
	);
}
$ctl_markup = array();
foreach ( array_merge( $ctl_blocks, $ctl['extra'] ) as $ctl_attrs ) {
	$ctl_markup[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $ctl_attrs, JSON_HEX_TAG ) . ' /-->';
}
$upsert_page( $ctl['page'], wp_slash( implode( "\n\n", $ctl_markup ) ) );

// ---------------------------------------------------------------------------
// v17. The result-counts page: its own terms and posts, then one loop per case.
// ---------------------------------------------------------------------------
$cnt     = $manifest['counts'];
$cnt_ids = array();
foreach ( $cnt['terms'] as $slug => list( $taxonomy, $name, $parent ) ) {
	$term = get_term_by( 'slug', $slug, $taxonomy );
	if ( ! $term ) {
		$created = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'   => $slug,
				'parent' => '' === $parent ? 0 : $cnt_ids[ $parent ],
			)
		);
		if ( is_wp_error( $created ) ) {
			WP_CLI::error( "counts term {$slug} insert failed: " . $created->get_error_message() );
		}
		$cnt_ids[ $slug ] = (int) $created['term_id'];
	} else {
		$cnt_ids[ $slug ] = (int) $term->term_id;
	}
}

foreach ( $cnt['posts'] as $slug => list( $title, $term_slugs, $color ) ) {
	$existing = get_page_by_path( $slug, OBJECT, $cnt['post_type'] );
	$post_id  = wp_insert_post(
		array(
			'ID'           => $existing ? $existing->ID : 0,
			'post_type'    => $cnt['post_type'],
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_status'  => 'publish',
			'post_content' => 'Fixture post for the result counts.',
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		WP_CLI::error( "counts post {$slug} insert failed: " . $post_id->get_error_message() );
	}
	foreach ( $term_slugs as $term_slug ) {
		wp_set_object_terms( $post_id, array( $cnt_ids[ $term_slug ] ), $cnt['terms'][ $term_slug ][0] );
	}
	update_post_meta( $post_id, 'gbqf_color', $color );
}

$cnt_parts = array();
foreach ( $cnt['loops'] as $spec ) {
	if ( $spec['block'] ) {
		$taxonomies = array();
		foreach ( $spec['block'] as $slug => $control ) {
			$taxonomies[] = array(
				'slug'        => $slug,
				'controlType' => $control,
			);
		}
		$block_attrs = array(
			'targetId'   => $spec['id'],
			'taxonomies' => $taxonomies,
			'enableAjax' => ! empty( $spec['ajax'] ),
		);
		if ( ! empty( $spec['apply'] ) ) {
			$block_attrs['enableApplyButton'] = true;
		}
		if ( $spec['counts'] ) {
			$block_attrs['showCounts'] = true;
		}
		// On is the default, so a `limit` loop is saved without the attribute, as the editor saves it.
		if ( empty( $spec['limit'] ) ) {
			$block_attrs['limitOptions'] = false;
		}
		if ( ! empty( $spec['color'] ) ) {
			$block_attrs['enableMetaBoxFilter'] = true;
			$block_attrs['metaBoxFields']       = array(
				array(
					'id'          => 'gbqf_color',
					'controlType' => 'auto',
				),
			);
		}
		$cnt_parts[] = '<!-- wp:gbqf/query-filter ' . wp_json_encode( $block_attrs, JSON_HEX_TAG ) . ' /-->';
	}
	$cnt_parts[] = $loop_markup(
		$spec['id'],
		'',
		$spec['marker'],
		null === $spec['posts'] ? array_values( array_diff( array_keys( $cnt['posts'] ), $cnt['apart'] ) ) : $spec['posts'],
		$spec['uid'],
		array_merge( array( 'post_type' => $cnt['post_type'] ), $spec['query'] )
	);
}
$upsert_page( $cnt['page'], wp_slash( implode( "\n\n", $cnt_parts ) ) );

// The presets page's search row measures the default merge. A site that saved
// the setting off reads as a widening bug there, so say why up front.
if ( ! \GBQF\Settings::should_preserve_search() ) {
	WP_CLI::warning( 'gbqf_preserve_search is off on this site; the presets page search row will report widening by configuration, not by a defect.' );
}

WP_CLI::success( '[query-filters] seeded (manifest v' . $manifest['version'] . ')' );
