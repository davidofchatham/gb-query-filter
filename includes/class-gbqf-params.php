<?php
/**
 * URL parameter reading and construction for one filter scope.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encapsulates all URL parameter reading and URL construction for a single filter scope.
 *
 * Instantiate with the sanitized target ID string:
 * - Empty string '' → flat mode (reads from gbqf_* params)
 * - Non-empty string → scoped mode (reads from gbqf[target_id][*] params)
 */
class Params {

	/** GenerateBlocks Query pagination key: `query-{uniqueId}-page` (or `query-page` without an id). */
	const PAGE_KEY_PATTERN = '/^query(?:-.+)?-page$/';

	/** Archive paging in a URL: a trailing `/page/N/` path segment, before any query string. */
	const PAGE_PATH_PATTERN = '#/page/\d+/?(?=[?\\#]|$)#';

	/**
	 * Sanitized target ID; empty string for flat/unscoped mode.
	 *
	 * @var string
	 */
	private $target_id;

	/**
	 * True when target_id is non-empty (scoped mode).
	 *
	 * @var bool
	 */
	private $is_scoped;

	/**
	 * Cached scoped data from $_GET['gbqf'][$target_id], unslashed. Empty if flat or absent.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Read this scope's data from the URL.
	 *
	 * @param string $target_id Sanitized target ID. Pass '' for flat/unscoped mode.
	 */
	public function __construct( $target_id ) {
		$this->target_id = $target_id;
		$this->is_scoped = '' !== $target_id;
		if ( $this->is_scoped
			&& isset( $_GET['gbqf'][ $target_id ] )
			&& is_array( $_GET['gbqf'][ $target_id ] ) ) {
			$this->data = (array) wp_unslash( $_GET['gbqf'][ $target_id ] );
		} else {
			$this->data = array();
		}
	}

	/**
	 * Returns the sanitized search term, or '' if none.
	 *
	 * @return string
	 */
	public function get_search() {
		if ( $this->is_scoped ) {
			return isset( $this->data['search'] )
				? sanitize_text_field( $this->data['search'] )
				: '';
		}
		return isset( $_GET['gbqf_search'] ) && '' !== $_GET['gbqf_search']
			? sanitize_text_field( wp_unslash( $_GET['gbqf_search'] ) )
			: '';
	}

	/**
	 * Returns selected category term IDs.
	 *
	 * @return int[]
	 */
	public function get_cat_ids() {
		if ( $this->is_scoped ) {
			$raw = isset( $this->data['cat'] ) ? (array) $this->data['cat'] : array();
		} else {
			if ( ! isset( $_GET['gbqf_cat'] ) ) {
				return array();
			}
			$raw = wp_unslash( $_GET['gbqf_cat'] );
			if ( ! is_array( $raw ) ) {
				$raw = array( $raw );
			}
		}
		return array_values( array_filter( array_map( 'absint', $raw ) ) );
	}

	/**
	 * Returns selected tag term IDs.
	 *
	 * @return int[]
	 */
	public function get_tag_ids() {
		if ( $this->is_scoped ) {
			$raw = isset( $this->data['tag'] ) ? (array) $this->data['tag'] : array();
		} else {
			if ( ! isset( $_GET['gbqf_tag'] ) ) {
				return array();
			}
			$raw = wp_unslash( $_GET['gbqf_tag'] );
			if ( ! is_array( $raw ) ) {
				$raw = array( $raw );
			}
		}
		return array_values( array_filter( array_map( 'absint', $raw ) ) );
	}

	/**
	 * Returns extra taxonomy terms keyed by taxonomy slug.
	 *
	 * @return array<string, int[]>
	 */
	public function get_tax_terms() {
		if ( $this->is_scoped ) {
			$raw_tax = ( isset( $this->data['tax'] ) && is_array( $this->data['tax'] ) )
				? $this->data['tax'] : array();
		} else {
			if ( ! isset( $_GET['gbqf_tax'] ) || ! is_array( $_GET['gbqf_tax'] ) ) {
				return array();
			}
			$raw_tax = wp_unslash( $_GET['gbqf_tax'] );
		}
		$result = array();
		foreach ( $raw_tax as $slug => $term_ids ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug ) {
				continue;
			}
			if ( ! is_array( $term_ids ) ) {
				$term_ids = array( $term_ids );
			}
			$ids = array_values( array_filter( array_map( 'absint', $term_ids ) ) );
			if ( ! empty( $ids ) ) {
				$result[ $slug ] = $ids;
			}
		}
		return $result;
	}

	/**
	 * Returns the raw meta key=>value(s) array, unslashed (not yet sanitized).
	 * Used by get_meta_filters() and get_acf_filters().
	 *
	 * @return array<string, mixed>
	 */
	public function get_meta() {
		if ( $this->is_scoped ) {
			return ( isset( $this->data['meta'] ) && is_array( $this->data['meta'] ) )
				? (array) $this->data['meta']
				: array();
		}
		return ( isset( $_GET['gbqf_meta'] ) && is_array( $_GET['gbqf_meta'] ) )
			? wp_unslash( $_GET['gbqf_meta'] )
			: array();
	}

	/**
	 * Returns all form input name strings for this scope.
	 *
	 * Keys: search, cat, tag, tax_fmt, meta_fmt, meta_arr_fmt
	 * tax_fmt / meta_fmt / meta_arr_fmt contain a %s placeholder for the slug/field name.
	 *
	 * @return array<string, string>
	 */
	public function get_field_names() {
		if ( $this->is_scoped ) {
			$p = 'gbqf[' . $this->target_id . ']';
			return array(
				'search'       => $p . '[search]',
				'cat'          => $p . '[cat][]',
				'tag'          => $p . '[tag][]',
				'tax_fmt'      => $p . '[tax][%s][]',
				'meta_fmt'     => $p . '[meta][%s]',
				'meta_arr_fmt' => $p . '[meta][%s][]',
			);
		}
		return array(
			'search'       => 'gbqf_search',
			'cat'          => 'gbqf_cat[]',
			'tag'          => 'gbqf_tag[]',
			'tax_fmt'      => 'gbqf_tax[%s][]',
			'meta_fmt'     => 'gbqf_meta[%s]',
			'meta_arr_fmt' => 'gbqf_meta[%s][]',
		);
	}

	/**
	 * The path a filter form should submit to, when that is not the current one.
	 *
	 * A form with no `action` submits to the current path, `/page/2/` of an
	 * archive included, and the filtered set may not have a page 2. This returns
	 * the same path without the page, or '' when the path has none (the form then
	 * keeps no `action`, as before). A path only, so there is no host to forge
	 * (ADR-0002).
	 *
	 * @return string Escaped path, or ''.
	 */
	public function get_form_action() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		$path    = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		$unpaged = preg_replace( self::PAGE_PATH_PATTERN, '/', $path );

		return $unpaged === $path ? '' : esc_url_raw( $unpaged );
	}

	/**
	 * Builds the reset URL for this filter scope.
	 * Scoped: removes only this block's gbqf[target_id] namespace.
	 * Flat:   removes all gbqf_* params.
	 *
	 * Returns '' if $_SERVER['REQUEST_URI'] is unavailable.
	 *
	 * @return string Escaped URL safe for use in href attributes.
	 */
	public function get_reset_url() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		// Origin from home_url(), never HTTP_HOST (ADR-0002). Path from
		// REQUEST_URI alone: it already holds any subdirectory, which
		// home_url( $path ) would add a second time.
		$home        = wp_parse_url( home_url() );
		$origin      = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$current_url = $origin . '/' . ltrim( wp_unslash( $_SERVER['REQUEST_URI'] ), '/' );
		$current_url = html_entity_decode( $current_url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// An archive pages through its path; Reset lands on page 1.
		$current_url = preg_replace( self::PAGE_PATH_PATTERN, '/', $current_url );

		$parsed = wp_parse_url( $current_url );
		parse_str( isset( $parsed['query'] ) ? $parsed['query'] : '', $reset_params );

		// PHP cannot map the target to a Query's uniqueId, so Reset clears every
		// Query pagination key. The frontend narrows this to the target's own key.
		// `paged` is core's own key, which an inheriting Query pages through.
		$page_keys = array_merge(
			preg_grep( self::PAGE_KEY_PATTERN, array_keys( $reset_params ) ),
			isset( $reset_params['paged'] ) ? array( 'paged' ) : array()
		);

		if ( $this->is_scoped ) {
			foreach ( $page_keys as $page_key ) {
				unset( $reset_params[ $page_key ] );
			}
			if ( isset( $reset_params['gbqf'][ $this->target_id ] ) ) {
				unset( $reset_params['gbqf'][ $this->target_id ] );
				if ( empty( $reset_params['gbqf'] ) ) {
					unset( $reset_params['gbqf'] );
				}
			}
			unset( $reset_params['gbqf_acf'] );
			$reset_query = http_build_query( $reset_params, '', '&' );
			return esc_url_raw(
				( isset( $parsed['scheme'] ) ? $parsed['scheme'] : 'https' ) . '://' .
				( isset( $parsed['host'] ) ? $parsed['host'] : '' ) .
				( isset( $parsed['port'] ) ? ':' . $parsed['port'] : '' ) .
				( isset( $parsed['path'] ) ? $parsed['path'] : '/' ) .
				( $reset_query ? '?' . $reset_query : '' )
			);
		}

		return remove_query_arg(
			array_merge(
				array( 'gbqf_search', 'gbqf_cat', 'gbqf_tag', 'gbqf_meta', 'gbqf_tax', 'gbqf_acf' ),
				$page_keys
			),
			$current_url
		);
	}
}
