<?php
/**
 * Counts the posts each taxonomy option of a claimed loop would return.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Result counts per taxonomy term.
 *
 * A number is the posts matching the loop's final query args (preset, other
 * plugins' constraints, search, and custom fields included), plus that term,
 * with the term's own taxonomy filter taken out.
 *
 * @since Unreleased
 *
 * shortcut: uncapped and uncached, one unpaged query per field with a selection
 * plus one shared; add a cache if a large loop measures slow (FW-10).
 */
class Counts {

	/**
	 * Key on a tax_query clause naming the filter field that added it, so
	 * counting can take that one field's clauses out again. WP_Query ignores it.
	 *
	 * @since Unreleased
	 */
	const FIELD_KEY = 'gbqf_field';

	/**
	 * Count every term of the given taxonomies.
	 *
	 * @since Unreleased
	 *
	 * @param array    $args       The args the loop's WP_Query ran with.
	 * @param string[] $taxonomies Taxonomy slugs the filter block owns.
	 * @return array Taxonomy slug => [ term id => count ]. Terms with no posts are absent.
	 */
	public static function for_args( array $args, array $taxonomies ) {
		$counts = array();
		$all    = null; // Posts matching every filter, shared by the fields with no selection.

		foreach ( $taxonomies as $taxonomy ) {
			$others = $args;
			if ( ! empty( $args['tax_query'] ) ) {
				$others['tax_query'] = self::without_field( $args['tax_query'], $taxonomy );
			}

			if ( $others === $args ) {
				$all = null === $all ? self::matching_ids( $args ) : $all;
				$ids = $all;
			} else {
				$ids = self::matching_ids( $others );
			}

			$counts[ $taxonomy ] = self::per_term( $ids, $taxonomy );
		}

		return $counts;
	}

	/**
	 * Drop one field's clauses from a tax_query, at any depth: another plugin may
	 * have nested the whole query in a group of its own.
	 *
	 * @since Unreleased
	 *
	 * @param array  $query    A tax_query or one of its groups.
	 * @param string $taxonomy The field to drop.
	 * @return array
	 */
	private static function without_field( array $query, $taxonomy ) {
		foreach ( $query as $key => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause[ self::FIELD_KEY ] ) && $taxonomy === $clause[ self::FIELD_KEY ] ) {
				unset( $query[ $key ] );
				continue;
			}
			if ( ! isset( $clause['taxonomy'] ) ) {
				$query[ $key ] = self::without_field( $clause, $taxonomy );
			}
		}
		return $query;
	}

	/**
	 * Every post the args match, ignoring paging.
	 *
	 * A real WP_Query, so constraints other plugins add through `pre_get_posts`
	 * and the SQL hooks apply. An ids query skips `posts_results` and
	 * `the_posts`, so posts removed there are still counted.
	 *
	 * @since Unreleased
	 *
	 * @param array $args WP_Query args.
	 * @return int[]
	 */
	private static function matching_ids( array $args ) {
		unset( $args['paged'], $args['page'], $args['offset'] );

		$query = new \WP_Query(
			array_merge(
				$args,
				array(
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'nopaging'       => true,
					'no_found_rows'  => true,
					'orderby'        => 'none',
				)
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * How many of the posts each term would return.
	 *
	 * Matches the filter clauses: categories and tags match directly assigned
	 * posts only, every other taxonomy includes child terms. Keep in step with
	 * `include_children` in Filters::apply_filters_to_gb_query().
	 *
	 * @since Unreleased
	 *
	 * @param int[]  $ids      Post ids.
	 * @param string $taxonomy Taxonomy slug.
	 * @return int[] Term id => count.
	 */
	private static function per_term( array $ids, $taxonomy ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- One row per post and term; the core term APIs would build an object for each. $placeholders is only %d.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id IN ($placeholders)",
				array_merge( array( $taxonomy ), $ids )
			)
		);
		// phpcs:enable

		$direct_only = in_array( $taxonomy, array( 'category', 'post_tag' ), true );
		$posts       = array(); // Term id => post ids as keys, so a post counts once per term.

		foreach ( $rows as $row ) {
			$term_ids = array( (int) $row->term_id );
			if ( ! $direct_only ) {
				$term_ids = array_merge( $term_ids, get_ancestors( (int) $row->term_id, $taxonomy, 'taxonomy' ) );
			}
			foreach ( $term_ids as $term_id ) {
				$posts[ $term_id ][ $row->object_id ] = true;
			}
		}

		return array_map( 'count', $posts );
	}
}
