<?php
/**
 * Value object for a claimed Query Loop.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Query Loop that a filter block has claimed, together with what that filter
 * block owns.
 *
 * Immutable. Constructed only by {@see Targeting}; there is no reason for
 * anything else to make one, and making one by hand would assert a claim that
 * no filter block actually registered.
 *
 * THE SCOPE ID IS THE POINT. `scope_id()` returns the key the matching filter
 * block REGISTERED — never the Query Loop's own HTML id. The two are equal when
 * the match was by HTML id, and differ when it was by class:
 *
 *     filter block targetId  'my-projects'   -> form writes gbqf[my-projects][…]
 *     loop html id           'projects-grid'
 *     loop class list        '… my-projects' -> matched by class
 *
 * Reading the loop's id there produces `gbqf[projects-grid][…]`, a namespace
 * nothing writes, and the filter silently does nothing. That was a real defect
 * (fixed in 0.4.0, covered by tools/fixtures/query-filters section 5), and it
 * existed because the caller re-derived identity instead of being told it.
 * Holding the key here is what stops that returning: callers have no id-deriving
 * function in reach, so they cannot get it wrong.
 *
 * An empty scope id means FLAT mode — `Params` reads the `gbqf_*` params rather
 * than a `gbqf[…]` namespace. Targeting returns that in exactly one situation;
 * see {@see Targeting::match()}.
 */
final class Target {

	/**
	 * Registered target key. Empty string for flat/unscoped mode.
	 *
	 * @var string
	 */
	private $scope_id;

	/**
	 * Meta Box field IDs owned by the matching filter block.
	 *
	 * @var string[]
	 */
	private $mb_fields;

	/**
	 * ACF field names owned by the matching filter block.
	 *
	 * @var string[]
	 */
	private $acf_fields;

	/**
	 * Taxonomy slugs owned by the matching filter block.
	 *
	 * @var string[]
	 */
	private $taxonomies;

	/**
	 * Whether the matching filter block shows result counts.
	 *
	 * @var bool
	 */
	private $show_counts;

	/**
	 * Whether the matching filter block removes or disables options with no results.
	 *
	 * @var bool
	 */
	private $limit_options;

	/**
	 * Build a Target. Called by Targeting only.
	 *
	 * @since 0.6.0 Added `$taxonomies`.
	 * @since Unreleased Added `$show_counts` and `$limit_options`.
	 *
	 * @param string   $scope_id   Registered target key, or '' for flat mode.
	 * @param string[] $mb_fields  Meta Box field IDs owned by the filter block.
	 * @param string[] $acf_fields ACF field names owned by the filter block.
	 * @param string[] $taxonomies Taxonomy slugs owned by the filter block.
	 * @param bool     $show_counts Whether the filter block shows result counts.
	 * @param bool     $limit_options Whether it removes or disables options with no results.
	 */
	public function __construct( $scope_id, array $mb_fields = array(), array $acf_fields = array(), array $taxonomies = array(), $show_counts = false, $limit_options = false ) {
		$this->scope_id      = (string) $scope_id;
		$this->mb_fields     = $mb_fields;
		$this->acf_fields    = $acf_fields;
		$this->taxonomies    = $taxonomies;
		$this->show_counts   = (bool) $show_counts;
		$this->limit_options = (bool) $limit_options;
	}

	/**
	 * The URL namespace this Target's filter state lives in.
	 *
	 * Pass straight to Params: non-empty selects scoped mode, '' selects flat.
	 *
	 * @return string
	 */
	public function scope_id() {
		return $this->scope_id;
	}

	/**
	 * Meta Box field IDs the matching filter block owns.
	 *
	 * Empty means the block owns none, so none is filterable (security
	 * invariant 3 in CONTEXT.md).
	 *
	 * @return string[]
	 */
	public function mb_fields() {
		return $this->mb_fields;
	}

	/**
	 * ACF field names the matching filter block owns. Empty means none; see
	 * {@see mb_fields()}.
	 *
	 * @return string[]
	 */
	public function acf_fields() {
		return $this->acf_fields;
	}

	/**
	 * Taxonomy slugs the matching filter block owns: the taxonomies it renders a
	 * control for. Empty means none; see {@see mb_fields()}.
	 *
	 * @since 0.6.0
	 *
	 * @return string[]
	 */
	public function taxonomies() {
		return $this->taxonomies;
	}

	/**
	 * Whether the matching filter block shows result counts.
	 *
	 * @since Unreleased
	 *
	 * @return bool
	 */
	public function show_counts() {
		return $this->show_counts;
	}

	/**
	 * Whether the matching filter block removes or disables options with no results.
	 *
	 * @since Unreleased
	 *
	 * @return bool
	 */
	public function limit_options() {
		return $this->limit_options;
	}
}
