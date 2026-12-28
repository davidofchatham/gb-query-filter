<?php
/**
 * Applies URL-based filters to GenerateBlocks queries.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles applying URL-based filters to GenerateBlocks queries.
 */
class Filters {

	/**
	 * Decides which Query Loops this instance may touch.
	 *
	 * @var Targeting
	 */
	protected $targeting;

	/**
	 * Whether Meta Box integration is enabled from settings.
	 *
	 * @var bool
	 */
	protected $meta_box_enabled;

	/**
	 * Whether ACF integration is enabled from settings.
	 *
	 * @var bool
	 */
	protected $acf_enabled;

	/**
	 * Main queries replaced while an inheriting Query block renders, keyed by the
	 * block's object id.
	 *
	 * @var \WP_Query[]
	 */
	private $main_queries = array();

	/**
	 * Root element attributes (status sentence, result counts) for claimed Query
	 * blocks, keyed by the block's object id, waiting for add_status_attribute().
	 *
	 * @var string[][]
	 */
	private $root_attributes = array();

	/**
	 * Debug logging helper.
	 *
	 * @param string $message Message to log.
	 * @param array  $data    Optional data to include.
	 */
	protected function debug_log( $message, $data = array() ) {
		if ( ! Settings::is_debug_enabled() ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging, gated by Settings::is_debug_enabled().
		error_log(
			sprintf(
				'[GB Query Filter] %s: %s',
				$message,
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Debug logging, gated by Settings::is_debug_enabled().
				print_r( $data, true )
			)
		);
	}

	/**
	 * Read integration settings and hook the query filters.
	 */
	public function __construct() {
		$this->meta_box_enabled = Settings::is_metabox_enabled();
		$this->acf_enabled      = Settings::is_acf_enabled();
		// No scope argument: Targeting resolves it per loop, at render time.
		// Passing Settings::get_filter_scope() here would freeze the
		// `gbqf_filter_scope` filter at plugins_loaded, before themes and
		// before init — silently ignoring the documented way to set it.
		$this->targeting = new Targeting();

		// Hooked on after_setup_theme, not here: this runs on plugins_loaded,
		// before a theme's functions.php, so reading the priority now would
		// ignore a theme's documented `gbqf_filter_priority` callback.
		add_action(
			'after_setup_theme',
			function () {
				// Default 20 (runs after most query-modifying plugins).
				$priority = Settings::get_filter_priority();

				// The legacy Query Loop block's filter, which GenerateBlocks 1.x
				// fires alone. 2.x still fires it for that block, and also for a
				// Query block, ahead of the hook below. See apply_legacy_loop_args().
				add_filter( 'generateblocks_query_loop_args', array( $this, 'apply_legacy_loop_args' ), $priority, 3 );

				// GenerateBlocks 2.0+ filter, fired once per Query block render
				// with the final WP_Query args. Its first two arguments match the
				// legacy hook.
				add_filter( 'generateblocks_query_wp_query_args', array( $this, 'apply_filters_to_gb_query' ), $priority, 2 );

				// A Query block that inherits the template's query never reaches
				// the hooks above: GenerateBlocks loops over the main query as it
				// is. This is the one hook on that path.
				add_filter( 'generateblocks_query_data', array( $this, 'apply_filters_to_inherited_query' ), $priority, 4 );
				add_filter( 'render_block_generateblocks/query', array( $this, 'restore_main_query' ), 10, 3 );

				// The status sentence for the live region, and the result
				// counts. Hooked late so the query data is final: after the
				// inherited-query replacement above and after other plugins
				// that adjust the data at the default priority.
				add_filter( 'generateblocks_query_data', array( $this, 'record_status' ), 100, 4 );
				add_filter( 'render_block_generateblocks/query', array( $this, 'add_status_attribute' ), 11, 3 );
			}
		);
	}

	/**
	 * Get Meta Box meta filters from the unified meta parameter array.
	 *
	 * Both Meta Box and ACF fields share the gbqf_meta namespace (scoped or flat).
	 * This method only processes keys that belong to configured Meta Box fields.
	 *
	 * A multi-value field stores one meta row per value (a field stored as one
	 * serialized array, such as a cloneable one, is not matched). The values ticked in one
	 * field are ORed (a post with any of them shows), as for ACF checkboxes and
	 * taxonomy checkboxes; different fields are ANDed.
	 *
	 * Format (flat, single):   gbqf_meta[meta_key]=value
	 * Format (flat, multi):    gbqf_meta[meta_key][]=value1&gbqf_meta[meta_key][]=value2
	 * Format (scoped, single): gbqf[target][meta][meta_key]=value
	 * Format (scoped, multi):  gbqf[target][meta][meta_key][]=value1&...
	 *
	 * @param string[] $allowed_field_names Meta Box field IDs owned by this block.
	 *                                      EMPTY MEANS OWNS NOTHING — see below.
	 * @param array    $raw_meta            Pre-fetched raw meta array (from Params::get_meta()).
	 * @return array[] One clause per field: [ 'key' => string, 'value' => string ], or for a
	 *                 multi-value field [ 'key' => string, 'value' => string[], 'compare' => 'IN' ].
	 */
	protected function get_meta_filters( $allowed_field_names = array(), $raw_meta = array() ) {
		if ( ! $this->meta_box_enabled ) {
			return array();
		}

		if ( empty( $raw_meta ) ) {
			return array();
		}

		// An empty ownership list means the block declared NO Meta Box fields,
		// so it filters on none. This used to fall through to "process every
		// key" (documented as legacy behaviour), which made any meta key in the
		// URL filterable through a loop the block legitimately claimed —
		// including protected `_`-prefixed keys the site never exposed. A
		// correct guess narrowed the loop and a wrong one emptied it, which is a
		// value oracle over arbitrary post meta and breaks security invariant 1
		// in CONTEXT.md.
		//
		// The default filter block enables no custom-field filtering at all, so
		// the vulnerable list was the DEFAULT one, not an edge case.
		//
		// Covered by render-surface.sh section 9.
		if ( empty( $allowed_field_names ) ) {
			return array();
		}

		$filters = array();

		foreach ( $raw_meta as $key => $value ) {
			// The owned list is the allow-list. Match the raw key: sanitize_key()
			// lowercases, so a field id like `Color` would match nothing.
			$key = (string) $key;
			if ( ! in_array( $key, $allowed_field_names, true ) ) {
				continue;
			}

			// Several ticked values: a post with any of them shows. Meta Box stores
			// each value of a multi-value field as its own meta row, so one exact
			// IN clause matches them.
			if ( is_array( $value ) ) {
				$values = $this->ticked_values( $value );

				if ( empty( $values ) ) {
					continue;
				}

				$filters[] = array(
					'key'     => $key,
					'value'   => $values,
					'compare' => 'IN',
				);
				continue;
			}

			$value = sanitize_text_field( $value );

			if ( '' === $value ) {
				continue;
			}

			$filters[] = array(
				'key'   => $key,
				'value' => $value,
			);
		}

		return $filters;
	}

	/**
	 * Submitted values (ticked, or a single one cast to an array), sanitized, with
	 * empty ones dropped.
	 *
	 * Only an empty string is dropped: "0" is a real value, and a truthiness test
	 * such as array_filter() without a callback loses it.
	 *
	 * @param array $values Raw ticked values.
	 * @return string[]
	 */
	private function ticked_values( $values ) {
		$values = array_map( 'sanitize_text_field', $values );

		return array_values(
			array_filter(
				$values,
				static function ( $value ) {
					return '' !== $value;
				}
			)
		);
	}

	/**
	 * Get ACF filters from the unified meta parameter array.
	 *
	 * Both Meta Box and ACF fields share the gbqf_meta namespace (scoped or flat).
	 * This method only processes keys that belong to configured ACF fields.
	 * A value matches a field that stores it alone or inside a serialized list.
	 * The values ticked in one field are ORed (a post with any of them shows); different
	 * fields are ANDed.
	 *
	 * Format (flat, single):   gbqf_meta[field_name]=value
	 * Format (flat, multi):    gbqf_meta[field_name][]=value1&gbqf_meta[field_name][]=value2
	 * Format (scoped, single): gbqf[target][meta][field_name]=value
	 * Format (scoped, multi):  gbqf[target][meta][field_name][]=value1&...
	 *
	 * @param string[] $allowed_field_names ACF field names owned by this block.
	 *                                      EMPTY MEANS OWNS NOTHING — see get_meta_filters().
	 * @param array    $raw_meta            Pre-fetched raw meta array (from Params::get_meta()).
	 * @return array[] One OR group per field: an exact and a LIKE clause for each value.
	 */
	protected function get_acf_filters( $allowed_field_names = array(), $raw_meta = array() ) {
		if ( ! $this->acf_enabled ) {
			return array();
		}

		if ( empty( $raw_meta ) ) {
			return array();
		}

		// Owns nothing, filters nothing. Same rule and same reason as
		// get_meta_filters() — see the comment there.
		if ( empty( $allowed_field_names ) ) {
			return array();
		}

		$filters = array();

		foreach ( $raw_meta as $field_name => $value ) {
			// Raw key against the allow-list, as in get_meta_filters().
			$field_name = (string) $field_name;
			if ( ! in_array( $field_name, $allowed_field_names, true ) ) {
				continue;
			}

			// Each value matches as the stored value or as an entry in a serialized list
			// (checkbox, multiple select). The request's shape does not say which the
			// field stores, and a field whose "multiple" setting changed stores both.
			$group = array( 'relation' => 'OR' );
			foreach ( $this->ticked_values( (array) $value ) as $single_value ) {
				$group[] = array(
					'key'   => $field_name,
					'value' => $single_value,
				);
				$group[] = array(
					'key'     => $field_name,
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Matches how WordPress stores array meta values.
					'value'   => serialize( $single_value ),
					'compare' => 'LIKE',
				);
			}

			if ( count( $group ) > 1 ) {
				$filters[] = $group;
			}
		}

		return $filters;
	}

	/**
	 * Apply the filters on `generateblocks_query_loop_args`, except to a Query block.
	 *
	 * GenerateBlocks 2.x applies this hook and then `generateblocks_query_wp_query_args`
	 * to a Query block's args, and the second one is ours too, so the filters would run
	 * twice: duplicate clauses and a merged search that repeats the visitor's terms. A
	 * Query block reaches here as a `generateblocks/query` WP_Block, or as a bare object
	 * from the editor preview, which has no block; both are left to the second hook.
	 * Anything else is the legacy Query Loop block, which only this hook reaches.
	 * Failing open is deliberate: an unrecognized block is filtered, never skipped.
	 *
	 * @since 0.7.0
	 *
	 * @param array                 $query_args Existing query args.
	 * @param array                 $attributes Block attributes.
	 * @param \WP_Block|object|null $block      The block being rendered.
	 * @return array
	 */
	public function apply_legacy_loop_args( $query_args, $attributes, $block = null ) {
		if ( $block instanceof \stdClass || ( $block instanceof \WP_Block && 'generateblocks/query' === $block->name ) ) {
			return $query_args;
		}

		return $this->apply_filters_to_gb_query( $query_args, $attributes );
	}

	/**
	 * Apply the filters to a Query block that inherits the template's query.
	 *
	 * GenerateBlocks takes the main query's `query_vars` as that block's args and
	 * loops over the main query itself, so no args filter fires and the filters
	 * had nothing to act on. The same targeting and merge run on those vars. When
	 * they change, the loop gets a new query built from them, which is also made
	 * the global `$wp_query` until the block has rendered: GenerateBlocks builds
	 * the block's page numbers from that global, and a filtered loop beside the
	 * unfiltered archive's page count would be wrong. The new query reports the
	 * main query's page identity (see adopt_page_identity()). When nothing
	 * changes, the main query passes through untouched.
	 *
	 * @since 0.7.0
	 *
	 * @param array     $query_data Query data: `data`, `no_results` and `args`.
	 * @param string    $query_type The Query block's query type.
	 * @param array     $attributes Block attributes.
	 * @param \WP_Block $block      The Query block being rendered.
	 * @return array
	 */
	public function apply_filters_to_inherited_query( $query_data, $query_type, $attributes, $block = null ) {
		if ( 'WP_Query' !== $query_type || empty( $attributes['inheritQuery'] ) || ! $block instanceof \WP_Block ) {
			return $query_data;
		}

		global $wp_query;

		$args = isset( $query_data['args'] ) ? $query_data['args'] : array();

		$args = $this->replayable_vars( $args, $wp_query );

		$filtered = $this->apply_filters_to_gb_query( $args, $attributes );

		if ( $filtered === $args ) {
			return $query_data;
		}

		$query = new \WP_Query( $filtered );
		$this->adopt_page_identity( $query, $wp_query );

		$this->main_queries[ spl_object_id( $block ) ] = $wp_query;
		$wp_query                                      = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in restore_main_query().

		$query_data['data']       = $query;
		$query_data['no_results'] = 0 === $query->found_posts;
		$query_data['args']       = $filtered;

		return $query_data;
	}

	/**
	 * A query's `query_vars`, safe to run as a new query.
	 *
	 * WP_Query::get_posts() writes the first tax_query clause that is not a
	 * category or tag back into query_vars as `taxonomy` and `term`. Replayed,
	 * that clause would also apply on its own, outside the OR group it came from,
	 * and empty a loop another plugin had only widened.
	 *
	 * @since Unreleased
	 *
	 * @param array     $vars  The query's `query_vars`.
	 * @param \WP_Query $query The query they came from.
	 * @return array
	 */
	private function replayable_vars( array $vars, $query ) {
		$requested = is_array( $query->query ) ? $query->query : array();
		foreach ( array( 'taxonomy', 'term' ) as $derived ) {
			if ( ! isset( $requested[ $derived ] ) ) {
				unset( $vars[ $derived ] );
			}
		}
		return $vars;
	}

	/**
	 * Remember the status sentence and result counts of a Query block a filter
	 * block has claimed.
	 *
	 * Only a claimed loop gets them: an unclaimed loop's result count is not ours to
	 * publish (security invariant 2). Always computed, never varied by request
	 * header, so a cached page carries the same markup as a live one.
	 *
	 * @since 0.7.0
	 *
	 * @param array     $query_data Query data: `data`, `no_results` and `args`.
	 * @param string    $query_type The Query block's query type.
	 * @param array     $attributes Block attributes.
	 * @param \WP_Block $block      The Query block being rendered.
	 * @return array Unchanged.
	 */
	public function record_status( $query_data, $query_type, $attributes, $block = null ) {
		if ( ! $block instanceof \WP_Block ) {
			return $query_data;
		}

		// Object ids are reused once a block is freed: drop anything left by one
		// that never reached add_status_attribute(), so it cannot land on this loop.
		unset( $this->root_attributes[ spl_object_id( $block ) ] );

		$target = $this->targeting->match( $attributes );

		if ( null === $target ) {
			return $query_data;
		}

		$status = $this->status_text( $query_data, $attributes );

		// No WP_Query to describe, so nothing to count either.
		if ( '' === $status ) {
			return $query_data;
		}

		$values = array( 'data-gbqf-status' => $status );
		$counts = $this->result_counts( $query_data, $attributes, $target );

		if ( $counts ) {
			$values['data-gbqf-counts'] = wp_json_encode( $counts );
		}

		$this->root_attributes[ spl_object_id( $block ) ] = $values;

		return $query_data;
	}

	/**
	 * Result counts for the taxonomies the matching filter block owns.
	 *
	 * None for an author-set offset, where the skipped posts would make the
	 * numbers wrong.
	 *
	 * @since Unreleased
	 *
	 * @param array  $query_data Query data with a WP_Query in `data`.
	 * @param array  $attributes Block attributes.
	 * @param Target $target     The claim on this loop.
	 * @return array See Counts::for_args(). Empty when there is nothing to count.
	 */
	private function result_counts( $query_data, $attributes, Target $target ) {
		// The attribute, not the args: GenerateBlocks pages with an `offset` arg.
		if ( ! $target->show_counts() || ! empty( $attributes['query']['offset'] ) ) {
			return array();
		}

		$query = $query_data['data'];
		$args  = $query->query;

		// An unfiltered inheriting block shows the main query, whose `query` is
		// only the request. What `pre_get_posts` added is in `query_vars`, which
		// GenerateBlocks passes as the block's args.
		if ( ! empty( $attributes['inheritQuery'] ) ) {
			$args = isset( $query_data['args'] ) ? $this->replayable_vars( $query_data['args'], $query ) : null;
		}

		if ( ! is_array( $args ) ) {
			return array();
		}

		return Counts::for_args( $args, $target->taxonomies() );
	}

	/**
	 * The sentence a screen reader hears after this loop's results change.
	 *
	 * Degrades rather than guesses: with no total to trust (an author-set offset,
	 * or a query that skipped counting) it says how many results are shown, and
	 * with no WP_Query to read it says nothing, leaving the filter block's generic
	 * fallback text in force.
	 *
	 * @since 0.7.0
	 *
	 * @param array $query_data Query data: `data`, `no_results` and `args`.
	 * @param array $attributes Block attributes.
	 * @return string Empty when there is no WP_Query to describe.
	 */
	private function status_text( $query_data, $attributes ) {
		$data = isset( $query_data['data'] ) ? $query_data['data'] : null;

		if ( ! $data instanceof \WP_Query ) {
			return '';
		}

		$shown = (int) $data->post_count;

		if ( 0 === $shown ) {
			return __( 'No results found', 'gb-query-filter' );
		}

		$found      = (int) $data->found_posts;
		$has_offset = ! empty( $attributes['query']['offset'] );

		// Without a trustworthy total, count what is on the page.
		if ( $has_offset || $data->get( 'no_found_rows' ) || $found < $shown ) {
			$found = $shown;
		}

		if ( $found === $shown ) {
			/* translators: %s: number of results. */
			return sprintf( _n( 'Showing %s result', 'Showing %s results', $shown, 'gb-query-filter' ), number_format_i18n( $shown ) );
		}

		/* translators: 1: number of results on this page, 2: total number of results. */
		return sprintf( _n( 'Showing %1$s of %2$s result', 'Showing %1$s of %2$s results', $found, 'gb-query-filter' ), number_format_i18n( $shown ), number_format_i18n( $found ) );
	}

	/**
	 * Put a claimed Query block's status sentence and result counts on its root
	 * element.
	 *
	 * The script reads the sentence from the fetched page and writes it to the
	 * filter block's live region, and writes the counts into the filter form.
	 * The root is the first tag that is not a style element, because
	 * GenerateBlocks can put its CSS before the markup.
	 *
	 * @since 0.7.0
	 *
	 * @param string    $block_content The rendered block.
	 * @param array     $parsed_block  The parsed block.
	 * @param \WP_Block $block         The Query block instance.
	 * @return string
	 */
	public function add_status_attribute( $block_content, $parsed_block, $block = null ) {
		$id = is_object( $block ) ? spl_object_id( $block ) : null;

		if ( null === $id || ! isset( $this->root_attributes[ $id ] ) ) {
			return $block_content;
		}

		$values = $this->root_attributes[ $id ];
		unset( $this->root_attributes[ $id ] );

		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $block_content;
		}

		$processor = new \WP_HTML_Tag_Processor( $block_content );

		// The root is the first tag that is not a style or script.
		while ( $processor->next_tag() ) {
			if ( ! in_array( $processor->get_tag(), array( 'STYLE', 'SCRIPT' ), true ) ) {
				foreach ( $values as $name => $value ) {
					$processor->set_attribute( $name, $value );
				}
				return $processor->get_updated_html();
			}
		}

		return $block_content;
	}

	/**
	 * Make a replacement query answer the conditional tags as the main query does.
	 *
	 * Replayed into `new WP_Query()`, the main query's vars would otherwise turn
	 * `is_search()` on (the empty `s` key is enough) and let a taxonomy filter
	 * claim `is_category()`, `is_tag()`, or `is_tax()`, and the queried object, so
	 * anything inside the block would describe a search or the filter's term, not
	 * the archive. The page is still the archive: copy every `is_*` flag and the
	 * queried object. The posts, `found_posts`, and `max_num_pages` stay the new
	 * query's own, which is what the block's page numbers read.
	 *
	 * @since 0.7.0
	 *
	 * @param \WP_Query $query The replacement query, already run.
	 * @param \WP_Query $main  The main query it replaces.
	 */
	private function adopt_page_identity( $query, $main ) {
		$main->get_queried_object(); // Fills `queried_object` and its id, which are looked up lazily.

		foreach ( get_object_vars( $main ) as $name => $value ) {
			if ( 0 === strpos( $name, 'is_' ) || 'queried_object' === $name || 'queried_object_id' === $name ) {
				$query->$name = $value;
			}
		}
	}

	/**
	 * Put the main query back once a Query block that replaced it has rendered.
	 *
	 * @since 0.7.0
	 *
	 * @param string    $block_content The rendered block.
	 * @param array     $parsed_block  The parsed block.
	 * @param \WP_Block $block         The Query block instance.
	 * @return string
	 */
	public function restore_main_query( $block_content, $parsed_block, $block = null ) {
		$id = is_object( $block ) ? spl_object_id( $block ) : null;

		if ( null !== $id && isset( $this->main_queries[ $id ] ) ) {
			$GLOBALS['wp_query'] = $this->main_queries[ $id ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back what apply_filters_to_inherited_query() replaced.
			unset( $this->main_queries[ $id ] );
		}

		return $block_content;
	}

	/**
	 * Apply search + taxonomy + meta filters to a GenerateBlocks loop's query args.
	 *
	 * @param array $query_args Existing query args.
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	public function apply_filters_to_gb_query( $query_args, $attributes ) {
		// One question, one answer. null means this loop is not ours to touch;
		// anything else carries both the permission and the context.
		//
		// Do not reintroduce a separate "may I?" check here. This used to be a
		// gate plus a second lookup that re-derived the same match, and the two
		// disagreed — which filtered a Query Loop no filter block had claimed
		// (security invariant 2). See ADR-0001 and Targeting's class docblock.
		$target = $this->targeting->match( $attributes );

		if ( null === $target ) {
			return $query_args;
		}

		$this->debug_log( 'Query args before GBQF', $query_args );

		// scope_id() is the key the matching filter block REGISTERED — never
		// this loop's own HTML id. They differ whenever the match was by class,
		// and reading the loop's id there is exactly the bug that made
		// class-based targeting a silent no-op before 0.4.0.
		$params = new \GBQF\Params( $target->scope_id() );
		$search = $params->get_search();

		// Search. Merged by default, so a preset search term stays in force;
		// replacing it would widen the loop (security invariant 1). Replacing
		// is the `gbqf_preserve_search` opt-out.
		if ( '' !== $search ) {
			$query_args['s'] = Settings::should_preserve_search() && ! empty( $query_args['s'] )
				? trim( $query_args['s'] ) . ' ' . $search
				: $search;
		}

		// Taxonomies: only those the block owns (security invariant 3). Each
		// becomes a tax_query clause, never a merge into category__in or
		// tag__in, whose existing values WordPress would OR with ours.
		$owned  = $target->taxonomies();
		$routes = array(); // Each: taxonomy, term ids, include children.
		if ( in_array( 'category', $owned, true ) ) {
			// The cat and tag routes keep category__in semantics: no children.
			$routes[] = array( 'category', $params->get_cat_ids(), false );
		}
		if ( in_array( 'post_tag', $owned, true ) ) {
			$routes[] = array( 'post_tag', $params->get_tag_ids(), false );
		}
		foreach ( $params->get_tax_terms() as $slug => $term_ids ) {
			if ( in_array( $slug, $owned, true ) ) {
				$routes[] = array( $slug, $term_ids, true );
			}
		}

		$tax_clauses = array();
		foreach ( $routes as list( $slug, $term_ids, $children ) ) {
			if ( ! empty( $term_ids ) ) {
				$tax_clauses[] = array(
					Counts::FIELD_KEY  => $slug,
					'taxonomy'         => $slug,
					'field'            => 'term_id',
					'terms'            => $term_ids,
					'operator'         => 'IN',
					'include_children' => $children,
				);
			}
		}
		$this->and_into( $query_args, 'tax_query', $tax_clauses );

		// Custom fields, Meta Box and ACF alike: each builder returns ready clauses.
		$raw_meta = $params->get_meta();
		$this->and_into(
			$query_args,
			'meta_query',
			array_merge(
				$this->get_meta_filters( $target->mb_fields(), $raw_meta ),
				$this->get_acf_filters( $target->acf_fields(), $raw_meta )
			)
		);

		$this->debug_log( 'Query args after GBQF', $query_args );

		return $query_args;
	}

	/**
	 * AND clauses beside a tax_query or meta_query, never inside it.
	 *
	 * The existing query becomes one nested group that keeps its own relation, so
	 * a filter can only narrow what the loop already shows (security invariant
	 * 1). Appended into an OR group, the same clauses would widen it.
	 *
	 * @since 0.6.0
	 *
	 * @param array  $query_args WP_Query args, changed in place.
	 * @param string $key        'tax_query' or 'meta_query'.
	 * @param array  $clauses    Clauses to add; none leaves the args untouched.
	 */
	private function and_into( array &$query_args, $key, array $clauses ) {
		if ( empty( $clauses ) ) {
			return;
		}
		if ( ! empty( $query_args[ $key ] ) && is_array( $query_args[ $key ] ) ) {
			array_unshift( $clauses, $query_args[ $key ] );
		}
		$query_args[ $key ] = array_merge( array( 'relation' => 'AND' ), $clauses );
	}
}
