<?php
/**
 * Query-filters blueprint — fixture verifier.
 *
 * Asserts the FIXTURES are real. It does not, and cannot, assert the targeting
 * behaviour: `Targeting::register()` runs when a filter block renders and
 * the targeting decision runs inside `generateblocks_query_wp_query_args`
 * during a real request. Under wp-cli neither happens, so all four loops look
 * identical here no matter what the plugin does. That is render-surface.sh's
 * job.
 *
 * Pattern 2 in seed-all.sh's VERIFY_SLUG note: query-independent, so no --url
 * entry is needed. Every read below is by slug against the DB.
 *
 * Run:
 *   bin/wp.sh <site> eval-file /plugins/gb-query-filter/tools/fixtures/query-filters/verify.php
 *
 * @package GBQF
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run via wp-cli eval-file.\n";
	exit( 1 );
}

$manifest = require __DIR__ . '/manifest.php';

$pass = 0;
$fail = 0;
$ok   = function ( $msg ) use ( &$pass ) {
	WP_CLI::log( '  PASS ' . $msg );
	++$pass;
};
$bad  = function ( $msg ) use ( &$fail ) {
	WP_CLI::log( '  FAIL ' . $msg );
	++$fail;
};

// Every version bump says what it added.
false !== strpos( file_get_contents( __DIR__ . '/manifest.php' ), "* v{$manifest['version']} " )
	? $ok( "manifest.php has a log line for v{$manifest['version']}" )
	: $bad( "manifest.php has no \"v{$manifest['version']} ...\" log line above 'version'" );

// --- category ---------------------------------------------------------------
$term = get_term_by( 'slug', $manifest['category']['slug'], 'category' );
$term ? $ok( "category {$manifest['category']['slug']} exists" )
		: $bad( "category {$manifest['category']['slug']} missing" );

// --- posts ------------------------------------------------------------------
foreach ( $manifest['posts'] as $spec ) {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'name'           => $spec['slug'],
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( ! $ids ) {
		$bad( "post {$spec['slug']} missing or unpublished" );
		continue;
	}
	$title = get_the_title( $ids[0] );
	$title === $spec['title']
		? $ok( "post {$spec['slug']} published as '{$title}'" )
		: $bad( "post {$spec['slug']} title is '{$title}', expected '{$spec['title']}'" );
}

// --- page + loop markup -----------------------------------------------------
//
// Checking each loop id and marker is present in the SOURCE guards the failure
// mode that would quietly hollow out the render harness: a page that seeded but
// lost a loop. The harness counts marker strings in a response, and a marker
// that was never authored counts zero — which reads there as "this loop was
// filtered to nothing", the most interesting possible result, arrived at by
// accident.
$pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $manifest['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);

if ( ! $pages ) {
	$bad( "page {$manifest['page']['slug']} missing or unpublished" );
} else {
	$ok( "page {$manifest['page']['slug']} published (#{$pages[0]->ID})" );
	$content = $pages[0]->post_content;

	foreach ( $manifest['loops'] as $name => $loop ) {
		false !== strpos( $content, 'id="' . $loop['id'] . '"' )
			? $ok( "loop '{$name}' wrapper carries id {$loop['id']}" )
			: $bad( "loop '{$name}' wrapper id {$loop['id']} not in page source" );

		false !== strpos( $content, $loop['marker'] . '::' )
			? $ok( "loop '{$name}' emits marker {$loop['marker']}" )
			: $bad( "loop '{$name}' marker {$loop['marker']} not in page source — the harness would read this loop as filtered-to-empty" );
	}

	// The legacy loop's whole reason for existing is its class.
	$legacy = $manifest['loops']['legacy'];
	false !== strpos( $content, $legacy['class'] )
		? $ok( "legacy loop carries class {$legacy['class']}" )
		: $bad( "legacy loop class {$legacy['class']} missing — section 4 of the harness would be vacuous" );

	// The page carries exactly the manifest's filter blocks, no more.
	$expected_filters = count( $manifest['filter_blocks'] );
	$filter_count     = substr_count( $content, 'wp:gbqf/query-filter' );
	$expected_filters === $filter_count
		? $ok( "page carries exactly {$expected_filters} filter blocks" )
		: $bad( "page carries {$filter_count} filter blocks, expected {$expected_filters}" );

	// v2: the class-match pair. The target name must appear as a CLASS on the
	// classmatch loop and must NOT be its id — if they were equal the loop
	// would match by id and section 5 of the harness would prove nothing.
	$cm = $manifest['loops']['classmatch'];
	false !== strpos( $content, '"targetId":"' . $cm['target'] . '"' )
		? $ok( "class-match filter block targets {$cm['target']}" )
		: $bad( "no filter block targets {$cm['target']}" );

	$cm['target'] !== $cm['id']
		? $ok( "classmatch loop id ({$cm['id']}) differs from its target name ({$cm['target']}) — the gap is real" )
		: $bad( 'classmatch loop id equals its target name — section 5 would match by id and prove nothing' );

	// The target name must actually be a CLASS on that loop. Without this the
	// loop is claimed by nothing, section 5 reports "not filtered", and that
	// reads as the namespace-mismatch defect when the real cause is a fixture
	// that stopped emitting className — the exact vacuous pass this file exists
	// to prevent.
	false !== strpos( $content, $cm['class'] )
		? $ok( "classmatch loop carries class {$cm['class']}" )
		: $bad( "classmatch loop class {$cm['class']} missing — section 5 would fail for the wrong reason" );

	false !== strpos( $content, '"targetId":"' . $manifest['loops']['scoped']['id'] . '"' )
		? $ok( 'scoped filter block targets ' . $manifest['loops']['scoped']['id'] )
		: $bad( 'scoped filter block does not target ' . $manifest['loops']['scoped']['id'] );

	false !== strpos( $content, '"targetId":""' )
		? $ok( 'unscoped filter block present (targetId "")' )
		: $bad( 'unscoped filter block missing' );
}

// --- v3: custom fields ------------------------------------------------------
//
// Three separate things can be missing, and they fail the HTTP harness in ways
// that look nothing like each other:
//
// values not seeded   -> field filters return 0 rows, not 2
// field not REGISTERED-> control renders without options; the filter still
// works, so only section 6 notices
// ownership not on the-> the owned-field sections report 4 (skipped as
// block attributes       unowned) while section 9 passes for the wrong reason
//
// The third is the nastiest: section 9 asserts a field does NOT filter, so a
// fixture that declared no ownership at all makes it pass trivially. Assert the
// ownership is present here, where it is a fixture fact and cheap to read.
$fields = $manifest['fields'];

foreach ( $manifest['posts'] as $spec ) {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'name'           => $spec['slug'],
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( ! $ids ) {
		continue; // Already reported above.
	}

	foreach ( $spec['meta'] as $meta_key => $expected ) {
		$actual = get_post_meta( (int) $ids[0], $meta_key, true );
		// json, because an ACF checkbox value is an array.
		$actual === $expected
			? $ok( "post {$spec['slug']} has {$meta_key}=" . wp_json_encode( $expected ) )
			: $bad( "post {$spec['slug']} {$meta_key} is " . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected ) );
	}
}

// v12. The Meta Box checkbox_list is one row per value; get_post_meta( ..., true )
// above would read only the first.
foreach ( $manifest['posts'] as $spec ) {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'name'           => $spec['slug'],
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	foreach ( isset( $spec['meta_rows'] ) ? $spec['meta_rows'] : array() as $meta_key => $expected ) {
		$actual = $ids ? get_post_meta( (int) $ids[0], $meta_key, false ) : array();
		$actual === $expected
			? $ok( "post {$spec['slug']} has one {$meta_key} row per value " . wp_json_encode( $expected ) )
			: $bad( "post {$spec['slug']} {$meta_key} rows are " . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected ) );
	}
}

// Row counts, computed from the manifest rather than hardcoded — the harness
// asserts 2 rows for each field filter, and that number is only correct while
// the values split the posts evenly. A manifest edit that broke the split would
// otherwise surface as a mysterious render-surface.sh failure.
foreach ( array(
	'gbqf_color' => 'red',
	'gbqf_size'  => 'large',
) as $split_key => $split_value ) {
	$matching = 0;
	foreach ( $manifest['posts'] as $spec ) {
		if ( isset( $spec['meta'][ $split_key ] ) && $spec['meta'][ $split_key ] === $split_value ) {
			++$matching;
		}
	}
	2 === $matching
		? $ok( "{$split_key}={$split_value} selects exactly 2 of 4 posts (the count sections 7-9 assert)" )
		: $bad( "{$split_key}={$split_value} selects {$matching} posts, but the harness asserts 2" );
}

// Registration, not just values. Both are read at RENDER time off the
// mu-plugin stub; if the stub is missing this passes under wp-cli (seed.php
// required schema.php directly) — so it is a necessary check, not a sufficient
// one. render-surface.sh section 6 is what proves the HTTP request saw them.
if ( function_exists( 'rwmb_get_registry' ) ) {
	$mb_field = rwmb_get_registry( 'field' )->get( $fields['mb']['id'], 'post' );
	! empty( $mb_field )
		? $ok( "Meta Box field {$fields['mb']['id']} is registered" )
		: $bad( "Meta Box field {$fields['mb']['id']} is NOT registered — its control renders without options" );
} else {
	$bad( 'Meta Box is not active — sections 7 and 9 would pass vacuously' );
}

if ( function_exists( 'acf_get_field' ) ) {
	$acf_field = acf_get_field( $fields['acf']['name'] );
	! empty( $acf_field )
		? $ok( "ACF field {$fields['acf']['name']} is registered" )
		: $bad( "ACF field {$fields['acf']['name']} is NOT registered — its control renders without choices" );
} else {
	$bad( 'ACF is not active — sections 8 and 9 would pass vacuously' );
}

// GBQF's own toggles. Either one off silently disables a whole integration
// branch, which makes every "unowned field did not filter" assertion pass.
\GBQF\Settings::is_metabox_enabled()
	? $ok( 'GBQF Meta Box integration enabled' )
	: $bad( 'GBQF Meta Box integration DISABLED — Meta Box field filters no-op, section 9 passes vacuously' );

\GBQF\Settings::is_acf_enabled()
	? $ok( 'GBQF ACF integration enabled' )
	: $bad( 'GBQF ACF integration DISABLED — ACF field filters no-op, section 9 passes vacuously' );

// Ownership, as authored into the page. Read from the page content for the same
// reason the targeting assertions above are: it is what the block will actually
// be rendered with.
$page_ids = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $manifest['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'fields'         => 'ids',
	)
);

if ( $page_ids ) {
	$page_content = get_post_field( 'post_content', $page_ids[0] );

	false !== strpos( $page_content, '"id":"' . $fields['mb']['id'] . '"' )
		? $ok( "a filter block declares ownership of {$fields['mb']['id']}" )
		: $bad( "no filter block declares {$fields['mb']['id']} — section 7 would report 4 rows and section 9 would pass trivially" );

	false !== strpos( $page_content, '"id":"' . $fields['acf']['name'] . '"' )
		? $ok( "a filter block declares ownership of {$fields['acf']['name']}" )
		: $bad( "no filter block declares {$fields['acf']['name']} — section 8 would report 4 rows and section 9 would pass trivially" );

	// The DISJOINTNESS is the test. If one block owned both fields, section 9
	// would be asserting that an OWNED field does not filter, and it would fail
	// — but a fixture that gave both fields to both blocks would instead make
	// section 9 unfalsifiable in the other direction.
	$mb_owner_count  = substr_count( $page_content, '"enableMetaBoxFilter":true' );
	$acf_owner_count = substr_count( $page_content, '"enableAcfFilter":true' );

	1 === $mb_owner_count && 1 === $acf_owner_count
		? $ok( 'exactly one block owns Meta Box fields and one owns ACF fields (ownership is disjoint)' )
		: $bad( "ownership is not disjoint ({$mb_owner_count} MB owners, {$acf_owner_count} ACF owners) — section 9 cannot distinguish owned from unowned" );
}

// --- v5: taxonomy page ------------------------------------------------------
//
// The labeling checks in render-surface.sh read this page's body. Each control
// renders only a taxonomy with a term that has a post, so a missing tag or an
// absent `department` leaves a branch unrendered and its checks vacuous.
$tx = $manifest['taxonomy'];

foreach ( $tx['tags'] as $tag_slug => $tag ) {
	$tag_term = get_term_by( 'slug', $tag_slug, 'post_tag' );
	$tag_term && (int) $tag_term->count >= count( $tag['posts'] )
		? $ok( "tag {$tag_slug} exists on its posts" )
		: $bad( "tag {$tag_slug} missing or not on its posts — the tag control would not render" );
}

$extra_terms = taxonomy_exists( $tx['extra'] )
	? get_terms(
		array(
			'taxonomy'   => $tx['extra'],
			'hide_empty' => true,
			'fields'     => 'ids',
		)
	)
	: array();
! empty( $extra_terms ) && ! is_wp_error( $extra_terms )
	? $ok( "taxonomy {$tx['extra']} registered with terms (borrowed from core-structures)" )
	: $bad( "taxonomy {$tx['extra']} absent or empty — seed core-structures; the extra-taxonomy control would not render" );

$tx_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $tx['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $tx_pages ) {
	$bad( "page {$tx['page']['slug']} missing or unpublished" );
} else {
	$expected_blocks = count( $tx['blocks'] );
	$block_count     = substr_count( $tx_pages[0]->post_content, 'wp:gbqf/query-filter' );
	$expected_blocks === $block_count
		? $ok( "page {$tx['page']['slug']} carries {$expected_blocks} filter blocks" )
		: $bad( "page {$tx['page']['slug']} carries {$block_count} filter blocks, expected {$expected_blocks}" );

	foreach ( $tx['blocks'] as $control ) {
		false !== strpos( $tx_pages[0]->post_content, '"categoriesControlType":"' . $control . '"' )
			? $ok( "page {$tx['page']['slug']} has a '{$control}' block" )
			: $bad( "page {$tx['page']['slug']} has no '{$control}' block — that control shape is unmeasured" );
	}
}

// --- v7: taxonomy-list page ---------------------------------------------------
$tl       = $manifest['taxlist'];
$tl_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $tl['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $tl_pages ) {
	$bad( "page {$tl['page']['slug']} missing or unpublished" );
} elseif ( false === strpos( $tl_pages[0]->post_content, '"taxonomies":[{"slug":"post_tag"' ) ) {
	$bad( "page {$tl['page']['slug']} does not carry the `taxonomies` attribute — the list rule is unmeasured" );
} else {
	$ok( "page {$tl['page']['slug']} carries a `taxonomies` list" );
}

// --- v8: search-label page ------------------------------------------------------
$sl       = $manifest['searchlabel'];
$sl_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $sl['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $sl_pages ) {
	$bad( "page {$sl['page']['slug']} missing or unpublished" );
} else {
	$sl_count = substr_count( $sl_pages[0]->post_content, 'wp:gbqf/query-filter' );
	count( $sl['blocks'] ) === $sl_count
		? $ok( "page {$sl['page']['slug']} carries {$sl_count} filter blocks" )
		: $bad( "page {$sl['page']['slug']} carries {$sl_count} filter blocks, expected " . count( $sl['blocks'] ) );
	1 === substr_count( $sl_pages[0]->post_content, '"hideSearchLabel":true' )
		? $ok( "page {$sl['page']['slug']} has exactly one block hiding the label" )
		: $bad( "page {$sl['page']['slug']} must have exactly one block with hideSearchLabel — the opt-out or the default is unmeasured" );
}

// --- v13: case-target page -----------------------------------------------------
$ct       = $manifest['casetarget'];
$ct_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $ct['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $ct_pages ) {
	$bad( "page {$ct['page']['slug']} missing or unpublished" );
} elseif ( false === strpos( $ct_pages[0]->post_content, '"targetId":"' . $ct['raw'] . '"' ) ) {
	$bad( "page {$ct['page']['slug']} does not carry the mixed-case targetId {$ct['raw']} — section 18 would measure a lowercase id" );
} else {
	$ok( "page {$ct['page']['slug']} carries the mixed-case targetId {$ct['raw']}" );
}
sanitize_key( $ct['raw'] ) === $ct['key']
	? $ok( "casetarget key {$ct['key']} is what sanitize_key() makes of {$ct['raw']}" )
	: $bad( "casetarget key {$ct['key']} is not sanitize_key( {$ct['raw']} ) — the manifest and the plugin disagree on the namespace" );

// --- v9: presets page ----------------------------------------------------------
//
// A loop missing from the source counts 0 rows in the harness, which reads as
// "narrowed to nothing", the passing answer for two of its rows.
$pr       = $manifest['presets'];
$pr_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $pr['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $pr_pages ) {
	$bad( "page {$pr['page']['slug']} missing or unpublished" );
} else {
	$pr_content = $pr_pages[0]->post_content;
	foreach ( $pr['loops'] as $name => $loop ) {
		false !== strpos( $pr_content, $loop['marker'] . '::' ) && false !== strpos( $pr_content, '"targetId":"' . $loop['id'] . '"' )
			? $ok( "presets loop '{$name}' and its filter block are in the page source" )
			: $bad( "presets loop '{$name}' or its filter block is missing from the page source" );
	}
	false !== strpos( $pr_content, '"tag__in":[' )
		? $ok( 'presets tag loop carries a tag__in preset' )
		: $bad( 'presets tag loop has no tag__in preset — its merge row would measure nothing' );
}

// --- v10: ACF checkboxes page --------------------------------------------------
//
// The field must be registered as a real `checkbox`, or its control renders as
// something else and the checkbox-set rows measure nothing.
$am = $manifest['acfmulti'];

if ( function_exists( 'acf_get_field' ) ) {
	$am_field = acf_get_field( $manifest['fields']['acf_multi']['name'] );
	! empty( $am_field ) && 'checkbox' === $am_field['type']
		? $ok( "ACF field {$manifest['fields']['acf_multi']['name']} is registered as a checkbox" )
		: $bad( "ACF field {$manifest['fields']['acf_multi']['name']} is not a registered checkbox — section 12 would measure a different control" );
}

$am_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $am['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $am_pages ) {
	$bad( "page {$am['page']['slug']} missing or unpublished" );
} else {
	$am_content = $am_pages[0]->post_content;
	false !== strpos( $am_content, $am['loop']['marker'] . '::' ) && false !== strpos( $am_content, '"targetId":"' . $am['loop']['id'] . '"' )
		? $ok( "page {$am['page']['slug']} carries its loop and filter block" )
		: $bad( "page {$am['page']['slug']} is missing its loop or filter block — section 12 would read 0 rows as a pass" );
	false !== strpos( $am_content, '"id":"gbqf_finish","controlType":"checkboxes"' )
		? $ok( 'the filter block owns gbqf_finish as a checkbox set' )
		: $bad( 'the filter block does not own gbqf_finish as a checkbox set' );
	// v12. Section 16 sends several values for this field; an unowned field would read as 4 rows.
	false !== strpos( $am_content, '"id":"' . $manifest['fields']['mb_multi']['id'] . '"' )
		? $ok( "the filter block owns the Meta Box field {$manifest['fields']['mb_multi']['id']}" )
		: $bad( "the filter block does not own {$manifest['fields']['mb_multi']['id']} — section 16 would read an unfiltered 4 rows" );
}

if ( function_exists( 'rwmb_get_registry' ) ) {
	$mb_multi = rwmb_get_registry( 'field' )->get( $manifest['fields']['mb_multi']['id'], 'post' );
	! empty( $mb_multi ) && 'checkbox_list' === $mb_multi['type']
		? $ok( "Meta Box field {$manifest['fields']['mb_multi']['id']} is registered as a checkbox_list" )
		: $bad( "Meta Box field {$manifest['fields']['mb_multi']['id']} is not a registered checkbox_list — section 16 would measure a different field" );
}

// --- v11: inherited-query archive ----------------------------------------------
$ar       = $manifest['archive'];
$ar_pages = get_posts(
	array(
		'post_type'      => 'page',
		'name'           => $ar['page']['slug'],
		'post_status'    => 'publish',
		'posts_per_page' => 1,
	)
);
if ( ! $ar_pages ) {
	$bad( "page {$ar['page']['slug']} missing or unpublished" );
} else {
	$ar_content = $ar_pages[0]->post_content;
	false !== strpos( $ar_content, $ar['claimed']['marker'] . '::' )
		&& false !== strpos( $ar_content, $ar['control']['marker'] . '::' )
		&& false !== strpos( $ar_content, '"targetId":"' . $ar['claimed']['id'] . '"' )
		&& 2 === substr_count( $ar_content, '"inheritQuery":true' )
		&& false !== strpos( $ar_content, 'wp:generateblocks/query-page-numbers' )
		? $ok( "page {$ar['page']['slug']} carries both inheriting loops, the page numbers and the filter block" )
		: $bad( "page {$ar['page']['slug']} is missing a loop, inheritQuery, the page numbers or the filter block — section 14 would read 0 rows as a pass" );
}

has_filter( 'wp_footer', 'gbqf_fixture_query_filters_archive_render' )
&& has_action( 'pre_get_posts', 'gbqf_fixture_query_filters_archive_per_page' )
	? $ok( 'archive hooks are registered (schema.php)' )
	: $bad( 'archive hooks are not registered — the inheriting loops never render on the category archive' );

has_filter( 'generateblocks_query_wp_query_args', 'gbqf_fixture_query_filters_or_presets' )
	? $ok( 'OR-preset hook is registered (schema.php)' )
	: $bad( 'OR-preset hook is not registered — the taxor and metaor loops render unpreset' );

// --- v14: basics page (browser smoke only) --------------------------------------
$bs_page = get_page_by_path( $manifest['basics']['page']['slug'] );
$bs_page && 'publish' === $bs_page->post_status
	&& 2 === substr_count( $bs_page->post_content, 'wp:gbqf/query-filter ' )
	&& 1 === substr_count( $bs_page->post_content, '"enableApplyButton":true' )
	&& false !== strpos( $bs_page->post_content, $manifest['basics']['loops']['auto']['marker'] . '::' )
	&& false !== strpos( $bs_page->post_content, $manifest['basics']['loops']['apply']['marker'] . '::' )
	? $ok( "page {$manifest['basics']['page']['slug']} carries both loops and both filter blocks" )
	: $bad( "page {$manifest['basics']['page']['slug']} is missing or lacks a filter block" );

// --- v15: search-button page ----------------------------------------------------
$sb_page = get_page_by_path( $manifest['searchbutton']['page']['slug'] );
$sb_page && 'publish' === $sb_page->post_status
	&& count( $manifest['searchbutton']['blocks'] ) === substr_count( $sb_page->post_content, 'wp:gbqf/query-filter ' )
	? $ok( "page {$manifest['searchbutton']['page']['slug']} carries every filter block" )
	: $bad( "page {$manifest['searchbutton']['page']['slug']} is missing or lacks a filter block" );

// --- v16: apply-mode page -------------------------------------------------------
$am_page = get_page_by_path( $manifest['applymode']['page']['slug'] );
$am_page && 'publish' === $am_page->post_status
	&& count( $manifest['applymode']['blocks'] ) === substr_count( $am_page->post_content, 'wp:gbqf/query-filter ' )
	? $ok( "page {$manifest['applymode']['page']['slug']} carries every filter block" )
	: $bad( "page {$manifest['applymode']['page']['slug']} is missing or lacks a filter block" );

// --- v22: controls page ---------------------------------------------------------
$ctl      = $manifest['controls'];
$ctl_page = get_page_by_path( $ctl['page']['slug'] );
$ctl_page && 'publish' === $ctl_page->post_status
	&& count( $ctl['types'] ) + count( $ctl['extra'] ) === substr_count( $ctl_page->post_content, 'wp:gbqf/query-filter ' )
	? $ok( "page {$ctl['page']['slug']} carries every filter block" )
	: $bad( "page {$ctl['page']['slug']} is missing or lacks a filter block" );

// An integration that dropped the empty choice itself would leave section 24 nothing to measure.
$ctl_shape = rwmb_get_registry( 'field' )->get( $fields['mb_empty']['id'], 'post' );
$ctl_style = acf_get_field( $fields['acf_empty']['name'] );
isset( $ctl_shape['options'][''], $ctl_style['choices'][''] )
	? $ok( 'both empty-choice fields are registered with their empty choice' )
	: $bad( 'an empty-choice field lost its empty choice' );

$ctl_flag = acf_get_field( $fields['acf_bool']['name'] );
$ctl_memo = acf_get_field( $fields['acf_text']['name'] );
$ctl_flag && 'true_false' === $ctl_flag['type'] && $ctl_memo && 'text' === $ctl_memo['type']
	&& rwmb_get_registry( 'field' )->get( $fields['mb_text']['id'], 'post' )
	? $ok( 'the true/false and text fields are registered' )
	: $bad( 'a true/false or text field is not registered with its type' );

// --- v17: result-counts page ----------------------------------------------------
$cnt      = $manifest['counts'];
$cnt_page = get_page_by_path( $cnt['page']['slug'] );
$cnt_page && 'publish' === $cnt_page->post_status
	&& 10 === substr_count( $cnt_page->post_content, 'wp:gbqf/query-filter ' )
	&& 7 === substr_count( $cnt_page->post_content, '"showCounts":true' )
	&& 5 === substr_count( $cnt_page->post_content, '"limitOptions":false' )
	&& 2 === substr_count( $cnt_page->post_content, '"enableApplyButton":true' )
	? $ok( "page {$cnt['page']['slug']} carries every filter block" )
	: $bad( "page {$cnt['page']['slug']} is missing or lacks a filter block" );

foreach ( $cnt['posts'] as $slug => list( $title, $term_slugs, $color ) ) {
	$post = get_page_by_path( $slug, OBJECT, $cnt['post_type'] );
	$has  = $post ? wp_get_object_terms( $post->ID, array( 'category', 'post_tag', $cnt['taxonomy'] ), array( 'fields' => 'slugs' ) ) : array();
	$post && ! is_wp_error( $has ) && ! array_diff( $term_slugs, $has ) && get_post_meta( $post->ID, 'gbqf_color', true ) === $color
		? $ok( "counts post {$slug} has its terms and color" )
		: $bad( "counts post {$slug} is missing, or lacks a term or its color" );
}

// --- custom field match rules (FW-18) ------------------------------------------
//
// A filter block's attributes and a submitted value in, the meta_query clause out.
$cf_attrs = array(
	'enableMetaBoxFilter' => true,
	'metaBoxFields'       => array( array( 'id' => $fields['mb']['id'] ) ),
	'enableAcfFilter'     => true,
	'acfFields'           => array( array( 'id' => $fields['acf']['name'] ) ),
);
// The clauses for a request, in the block's field order.
$cf_clauses = function ( array $attrs, array $raw ) {
	$clauses = array();
	foreach ( \GBQF\Custom_Field::from_attributes( $attrs ) as $field ) {
		$clause = $field->clause( $raw );
		if ( null !== $clause ) {
			$clauses[] = $clause;
		}
	}
	return $clauses;
};
$cf_is      = function ( $expected, array $attrs, array $raw, $label ) use ( $cf_clauses, $ok, $bad ) {
	$actual = $cf_clauses( $attrs, $raw );
	$actual === $expected
		? $ok( "custom fields: {$label}" )
		: $bad( "custom fields: {$label} - got " . wp_json_encode( $actual ) );
};
$cf_mb      = $fields['mb']['id'];
$cf_acf     = $fields['acf']['name'];

$cf_is(
	array(
		array(
			'key'   => $cf_mb,
			'value' => 'red',
		),
	),
	$cf_attrs,
	array( $cf_mb => 'red' ),
	'a Meta Box value matches exactly'
);
$cf_is(
	array(
		array(
			'key'     => $cf_mb,
			'value'   => array( 'red', 'blue' ),
			'compare' => 'IN',
		),
	),
	$cf_attrs,
	array( $cf_mb => array( 'red', '', 'blue' ) ),
	'several Meta Box values match any of them, empty ones dropped'
);
$cf_is(
	array(
		array(
			'key'   => $cf_mb,
			'value' => '0',
		),
	),
	$cf_attrs,
	array( $cf_mb => '0' ),
	'"0" is a value'
);
$cf_is(
	array(
		array(
			'relation' => 'OR',
			array(
				'key'   => $cf_acf,
				'value' => 'large',
			),
			array(
				'key'     => $cf_acf,
				'value'   => 's:5:"large";',
				'compare' => 'LIKE',
			),
		),
	),
	$cf_attrs,
	array( $cf_acf => 'large' ),
	'an ACF value matches stored alone or in a list'
);
$cf_is(
	array(),
	$cf_attrs,
	array(
		$cf_mb  => '',
		$cf_acf => array( '' ),
	),
	'empty values filter nothing'
);
$cf_is( array(), $cf_attrs, array( '_gbqf_undeclared' => 'zulu' ), 'a key the block does not list filters nothing' );

// An integration turned off owns nothing, so it renders and filters nothing.
foreach ( array(
	\GBQF\Settings::OPTION_KEY     => array( 'Meta Box', $cf_acf ),
	\GBQF\Settings::OPTION_KEY_ACF => array( 'ACF', $cf_mb ),
) as $option => list( $integration, $left ) ) {
	add_filter( 'pre_option_' . $option, '__return_zero' );
	$ids = array();
	foreach ( \GBQF\Custom_Field::from_attributes( $cf_attrs ) as $field ) {
		$ids[] = $field->id();
	}
	remove_filter( 'pre_option_' . $option, '__return_zero' );
	array( $left ) === $ids
		? $ok( "custom fields: {$integration} turned off lists no {$integration} field" )
		: $bad( "custom fields: {$integration} turned off still lists " . wp_json_encode( $ids ) );
}

// One field name in both integrations is one control and one clause, Meta Box's.
$cf_both = array(
	'enableMetaBoxFilter' => true,
	'metaBoxFields'       => array( array( 'id' => $cf_mb ) ),
	'enableAcfFilter'     => true,
	'acfFields'           => array( array( 'id' => $cf_mb ) ),
);
$cf_is(
	array(
		array(
			'key'   => $cf_mb,
			'value' => 'red',
		),
	),
	$cf_both,
	array( $cf_mb => 'red' ),
	'a name listed in both integrations is matched once'
);

// --- environment ------------------------------------------------------------
class_exists( '\GBQF\Filters' )
	? $ok( 'gb-query-filter loaded' )
	: $bad( 'gb-query-filter NOT loaded — the harness would report every loop unfiltered' );

$scope = class_exists( '\GBQF\Settings' ) ? \GBQF\Settings::get_filter_scope() : '?';
'targeted' === $scope
	? $ok( "filter scope is 'targeted'" )
	: $bad( "filter scope is '{$scope}', expected 'targeted'" );

WP_CLI::log( '' );
if ( $fail > 0 ) {
	WP_CLI::error( "[query-filters] {$fail} failed, {$pass} passed" );
}
WP_CLI::success( "[query-filters] {$pass} passed" );
