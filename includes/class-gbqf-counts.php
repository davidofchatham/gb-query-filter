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
	 * Key on a tax_query or meta_query clause naming the filter field that added
	 * it, so counting can take those clauses out again. WP_Query ignores it.
	 *
	 * @since Unreleased
	 */
	const FIELD_KEY = 'gbqf_field';

	/**
	 * Query var keeping the loop's own search term, set when a visitor search
	 * replaces or extends it. WP_Query ignores it.
	 *
	 * @since Unreleased
	 */
	const SEARCH_KEY = 'gbqf_search';

	/**
	 * Count every term of the given taxonomies.
	 *
	 * @since Unreleased
	 *
	 * @param array    $args          The args the loop's WP_Query ran with.
	 * @param string[] $taxonomies    Taxonomy slugs the filter block owns.
	 * @param bool     $mark_emptied  Also list, as 0, each term the loop's own query
	 *                                has posts for, so an absent term never applies.
	 * @return array {
	 *     @type array    $counts        Taxonomy slug => [ term id => count ]. Other terms with no posts are absent.
	 *     @type string[] $cannot_narrow With $mark_emptied, the taxonomies whose every term is on
	 *                                   every post of the loop's own query, so choosing one changes nothing.
	 * }
	 */
	public static function for_args( array $args, array $taxonomies, $mark_emptied = false ) {
		$counts        = array();
		$cannot_narrow = array();
		$all           = null; // Posts matching every filter, shared by the fields with no selection.
		$own           = null; // Posts of the loop's own query, before any visitor filter.

		if ( $mark_emptied ) {
			$bare = self::without_filters( $args );
			if ( $bare === $args ) {
				$all = self::matching_ids( $args );
				$own = $all;
			} else {
				$own = self::matching_ids( $bare );
			}
		}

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

			if ( null !== $own ) {
				// Unfiltered, both sets are the same posts: don't group them twice.
				$applying             = $ids === $own ? $counts[ $taxonomy ] : self::per_term( $own, $taxonomy );
				$counts[ $taxonomy ] += array_fill_keys( array_keys( $applying ), 0 );
				if ( $applying && min( $applying ) === count( $own ) ) {
					$cannot_narrow[] = $taxonomy;
				}
			}
		}

		return compact( 'counts', 'cannot_narrow' );
	}

	/**
	 * The args without any visitor filter, keeping what the preset and other
	 * plugins put there.
	 *
	 * @since Unreleased
	 *
	 * @param array $args WP_Query args.
	 * @return array
	 */
	private static function without_filters( array $args ) {
		foreach ( array( 'tax_query', 'meta_query' ) as $key ) {
			if ( ! empty( $args[ $key ] ) && is_array( $args[ $key ] ) ) {
				$args[ $key ] = self::without_field( $args[ $key ] );
			}
		}

		if ( isset( $args[ self::SEARCH_KEY ] ) ) {
			$args['s'] = $args[ self::SEARCH_KEY ];
			unset( $args[ self::SEARCH_KEY ] );
		}

		return $args;
	}

	/**
	 * Drop one field's clauses, or every field's, from a tax_query or meta_query,
	 * at any depth: another plugin may have nested the whole query in a group of
	 * its own.
	 *
	 * @since Unreleased
	 *
	 * @param array       $query A query or one of its groups.
	 * @param string|null $field The field to drop; null drops all.
	 * @return array
	 */
	private static function without_field( array $query, $field = null ) {
		foreach ( $query as $key => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause[ self::FIELD_KEY ] ) && ( null === $field || $field === $clause[ self::FIELD_KEY ] ) ) {
				unset( $query[ $key ] );
				continue;
			}
			if ( ! isset( $clause['taxonomy'] ) ) {
				$query[ $key ] = self::without_field( $clause, $field );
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
	 * A parent term includes its children's posts. Keep in step with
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

		$branches = array(); // Term id => itself and its ancestors.
		$posts    = array(); // Term id => post ids as keys, so a post counts once per term.

		foreach ( $rows as $row ) {
			$id = (int) $row->term_id;
			if ( ! isset( $branches[ $id ] ) ) {
				$branches[ $id ] = array_merge( array( $id ), get_ancestors( $id, $taxonomy, 'taxonomy' ) );
			}
			foreach ( $branches[ $id ] as $term_id ) {
				$posts[ $term_id ][ $row->object_id ] = true;
			}
		}

		return array_map( 'count', $posts );
	}
}
