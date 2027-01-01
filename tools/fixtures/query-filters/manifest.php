<?php
/**
 * Query-filters blueprint — manifest (the data contract).
 *
 * Axis: WHICH GenerateBlocks Query Loop a filter block is allowed to touch.
 * That is the subject of [ADR-0001](../../../docs/adr/0001-targeted-scope-default.md)
 * and of security invariant 2 in CONTEXT.md ("no filtering an unconnected
 * loop"), and it is the one thing in this plugin that must not be wrong.
 *
 * The fixture is a single page carrying FOUR Query Loops over the same four
 * posts. They differ only in how (or whether) a filter block claims them, so a
 * difference in the rendered result set is attributable to the TARGETING RULE
 * and nothing else:
 *
 *   control    no filter block anywhere claims it        -> must never filter
 *   unscoped   a filter block with targetId ''           -> not filtered (targeted scope)
 *   scoped     a filter block with targetId = its id     -> must filter
 *   legacy     class gbqf-target-*, no filter block      -> must never filter
 *
 * `Targeting::match()` is the only place the decision is made: a loop is
 * claimed by a registered HTML id, or by a registered target name appearing as
 * one of its classes. The unscoped and legacy loops pin the edges of that rule
 * by measurement rather than by reading the source.
 *
 * Manifest owns DATA. Assertions live in render-surface.sh, because every
 * question here is about a RENDERED result set: the targeting decision happens
 * inside `generateblocks_query_wp_query_args` during a real request, and
 * `Targeting::register()` only runs when a filter block renders. Under
 * wp-cli neither fires, so all four loops are indistinguishable there.
 *
 * REQUIRES GenerateBlocks 2.0+ (the `generateblocks/query` block and the
 * `generateblocks_query_wp_query_args` filter). seed.php asserts it.
 *
 * @package GBQF
 */

return array(

	/*
	 * v2 adds the `classmatch` loop. Every v1 loop is claimed (or not) by HTML
	 * ID, which hides a whole half of the rule: `Targeting` matches by
	 * registered id OR by the registered targetId appearing as a class, and
	 * only the class half can make the matched TARGET KEY differ from the
	 * loop's own id. That difference is what decides which URL namespace
	 * Params reads, so v1 could not see it at all.
	 */

	/*
	 * v3 adds CUSTOM FIELD ownership. v1 and v2 only ever filtered on `search`,
	 * which every filter block renders unconditionally and which no block
	 * "owns" — so they could not see the second half of what a Target carries.
	 *
	 * A Target is a claimed loop PLUS the field lists that block owns
	 * (`mb_fields()`, `acf_fields()`), and `Filters::get_meta_filters()` /
	 * `get_acf_filters()` skip any key not in those lists. That skip is an
	 * ownership rule in the same family as the targeting rule: block A's
	 * namespace must not become a way to filter on a field block A never
	 * declared. Nothing exercised it until v3.
	 *
	 * It also re-tests the v2 class-match defect on a second axis. Both
	 * `scope_id()` and the field lists come off the matched target key; v2
	 * proved the scope travels, and this proves the FIELDS travel with it.
	 */

	/*
	 * v5 adds TAXONOMY FIELD labeling, on its own page (`taxonomy`, below). The
	 * category, tag and extra-taxonomy controls were never rendered by any
	 * fixture, so how they are NAMED — a checkbox set needs a group name, a select
	 * needs a `<label for>` — was unmeasured.
	 *
	 * v6 adds the `buttons` control, on its own page (`buttons`, below).
	 *
	 * v7 adds the `taxonomies` attribute, on its own page (`taxlist`, below).
	 *
	 * v8 adds the search label, on its own page (`searchlabel`, below).
	 *
	 * v9 adds PRESET MERGING and TAXONOMY OWNERSHIP, on their own page
	 * (`presets`, below).
	 *
	 * v10 adds the ACF `checkbox` field `gbqf_finish` and its own page (`acfmulti`,
	 * below), for issue #12: values ticked on one ACF checkbox field are ORed.
	 *
	 * v11 adds the inherited-query archive (`archive`, below): a Query block with
	 * "inherit query from template" on, which GenerateBlocks never builds with
	 * `generateblocks_query_wp_query_args`.
	 *
	 * v12 adds the Meta Box multi-value field `gbqf_tone` and an ACF `checkbox`
	 * choice whose value is `0`, both on the `acfmulti` page, for issue #16.
	 *
	 * v13 adds the mixed-case target id page (`casetarget`, below), for issue #13.
	 *
	 * v14 adds the browser smoke run's basics page (`basics`, below).
	 *
	 * v15 adds the search-button page (`searchbutton`, below).
	 *
	 * v16 adds the apply-mode page (`applymode`, below), for issue #18.
	 *
	 * v17 adds the result-counts page (`counts`, below), for FW-10.
	 * v18 turns result counts on for the archive's claimed block (`archive`).
	 * v19 adds the `limit` and `empty` loops to `counts`, for limitOptions (FW-10).
	 * v20 adds the `apply` and `noajax` loops to `counts`, for the refresh before Apply (FW-10).
	 * v21 saves the `counts` limitOptions loops without the attribute and the others
	 * with it off, now that it is on by default (FW-10).
	 * v22 adds the custom field controls page (`controls`, below), for FW-8.
	 * v23 adds the `idle` loop, two posts kept apart from the other loops, and a
	 * third-level term to `counts`, for FW-17.
	 */
	'version'       => 23,

	/*
	 * Composes on core-structures for the `department` taxonomy alone (the v5
	 * taxonomy page). min_version 1: core-structures defines `department` and
	 * assigns its terms to posts from its first version.
	 */
	'composes_on'   => array(
		'blueprint'   => 'core-structures',
		'min_version' => 1,
	),

	// Structures this blueprint reads but does not define, each keyed to its owner.
	'uses'          => array(
		'taxonomies' => array( 'department' => 'core-structures' ),
	),

	/*
	 * A dedicated category, so the loops can select exactly these four posts
	 * and nothing a sibling blueprint happens to have seeded.
	 */
	'category'      => array(
		'slug' => 'gbqf-fixture',
		'name' => 'GBQF Fixture',
	),

	/*
	 * Four posts with unmistakable, single-word-distinct titles. Search is the
	 * filter under test because it is the one control every filter block
	 * renders by default (`enableSearch` defaults true), so the fixture needs
	 * no taxonomy or custom-field setup to exercise the targeting rule.
	 *
	 * 'Bravo' is the search term used throughout: it appears in exactly one
	 * title, and as a substring of no other.
	 */

	/*
	 * v3 adds `meta` per post: the Meta Box field `gbqf_color` and the ACF field
	 * `gbqf_size`, stored as plain post meta under their own names (which is
	 * what both integrations query on).
	 *
	 * The values are chosen so each filter yields a DISTINCT row count, because
	 * the harness reads counts and nothing else:
	 *
	 *   no filter          -> 4
	 *   search=Bravo       -> 1   (one title matches)
	 *   gbqf_color=red     -> 2   (alpha, charlie)
	 *   gbqf_size=large    -> 2   (bravo, charlie)
	 *
	 * 2 is deliberately not 1 and not 4: a field filter that silently fell back
	 * to "no filter" would read as 4, and one that collapsed onto the search
	 * would read as 1. Neither can be mistaken for a working field filter.
	 *
	 * The two fields also cut ACROSS each other — {alpha,charlie} vs
	 * {bravo,charlie} overlap in one post but neither contains the other — so a
	 * result that mixed the two up cannot land on the right count by accident.
	 */
	'posts'         => array(
		array(
			'slug'      => 'gbqf-alpha',
			'title'     => 'GBQF Alpha',
			'meta'      => array(
				'gbqf_color'  => 'red',
				'gbqf_size'   => 'small',
				'gbqf_finish' => array( 'matte' ),
			),
			'meta_rows' => array( 'gbqf_tone' => array( 'warm' ) ),
		),

		/*
		 * v3.1. `_gbqf_undeclared` is the probe for §9's hardest case, and it
		 * is deliberately unlike the other two: no filter block declares it, no
		 * integration registers it as a field, and its `_` prefix makes it a
		 * PROTECTED key — the class WordPress hides from the REST API precisely
		 * because it is not meant to be public.
		 *
		 * It exists on exactly one post, so a filter that honoured it would
		 * return 1 row for the correct value and 0 for a wrong one. That
		 * difference is the whole finding: it is a value oracle, letting an
		 * unauthenticated visitor confirm or deny arbitrary meta values by
		 * watching the row count. Both must return 4.
		 */
		array(
			'slug'      => 'gbqf-bravo',
			'title'     => 'GBQF Bravo',
			'meta'      => array(
				'gbqf_color'       => 'blue',
				'gbqf_size'        => 'large',
				'gbqf_finish'      => array( 'gloss', '0' ),
				'_gbqf_undeclared' => 'zulu',
			),
			'meta_rows' => array( 'gbqf_tone' => array( 'cool' ) ),
		),
		array(
			'slug'      => 'gbqf-charlie',
			'title'     => 'GBQF Charlie',
			'meta'      => array(
				'gbqf_color'  => 'red',
				'gbqf_size'   => 'large',
				'gbqf_finish' => array( 'matte', 'satin' ),
			),
			'meta_rows' => array( 'gbqf_tone' => array( 'warm', 'neutral' ) ),
		),
		array(
			'slug'      => 'gbqf-delta',
			'title'     => 'GBQF Delta',
			'meta'      => array(
				'gbqf_color'  => 'blue',
				'gbqf_size'   => 'small',
				'gbqf_finish' => array( 'satin' ),
			),
			'meta_rows' => array( 'gbqf_tone' => array( 'neutral' ) ),
		),
	),

	/*
	 * v10. `gbqf_finish` is an ACF `checkbox` field, so each post stores an ARRAY
	 * (WordPress serializes it, which is what the `LIKE` clauses match). The
	 * values are chosen so OR and AND read as different counts, and so do the two
	 * ways of getting OR wrong:
	 *
	 *   alpha [matte]   bravo [gloss]   charlie [matte, satin]   delta [satin]
	 *
	 *   request                       OR (holds)   AND (issue #12)
	 *   matte                         2            2
	 *   matte + gloss                 3            0
	 *   matte + satin                 3            1   (charlie carries both: one row)
	 *   matte + gloss, size=large     2            0   (large is bravo, charlie)
	 *
	 * The last row also pins the other half of the rule: ORing the field's values
	 * must not OR the field with `gbqf_size`. Doing that returns 3.
	 *
	 * v12 (issue #16). Two more rows on the same page, each wrong in a way the rows
	 * above cannot see.
	 *
	 * `gbqf_tone` is a Meta Box `checkbox_list`, which stores one meta ROW per value
	 * (`meta_rows` on a post, written with add_post_meta, not one serialized array):
	 *
	 *   alpha [warm]   bravo [cool]   charlie [warm, neutral]   delta [neutral]
	 *
	 *   request                          OR (holds)   first value only (issue #16)
	 *   warm                             2            2
	 *   warm + cool                      3            2
	 *   cool + warm                      3            1
	 *   warm + neutral                   3            2   (charlie carries both: one row)
	 *   warm + cool, size=large          2            1   (large is bravo, charlie)
	 *
	 * `gbqf_finish` has a choice whose value is `0`, carried by bravo alone. A value
	 * of "0" is falsy, so a filter that drops falsy values reads it as ticking
	 * nothing:
	 *
	 *   request                       holds        drops "0" (issue #16)
	 *   0                             1            4   (no filter)
	 *   matte + 0                     3            2
	 */

	/*
	 * Field definitions. schema.php registers these — Meta Box via
	 * `rwmb_meta_boxes`, ACF via `acf_add_local_field_group()` — from this one
	 * declaration, so the registered field and the seeded values cannot drift.
	 *
	 * Both are `select` field types with explicit choices, but the two filter
	 * blocks render them with DIFFERENT control shapes on purpose (see
	 * `filter_blocks` below): the Meta Box field as a single <select>, the ACF
	 * field as a radio group.
	 *
	 * That split is what makes §6 meaningful. The two shapes get their
	 * accessible name by different mechanisms — `<label for>` pointing at the
	 * control's id, versus `role="group"` + `aria-labelledby` pointing back at
	 * the label — so a fixture rendering only one of them leaves the other's
	 * code path unmeasured.
	 */
	'fields'        => array(
		'mb'        => array(
			'id'      => 'gbqf_color',
			'name'    => 'GBQF Color',
			'type'    => 'select',
			'options' => array(
				'red'  => 'Red',
				'blue' => 'Blue',
			),
		),
		'acf'       => array(
			// ACF needs a stable field KEY, not just a name. Hardcoded rather
			// than generated: acf_add_local_field_group() upserts on the key,
			// so a changing key would orphan a group on every seed.
			'key'     => 'field_gbqf_size',
			'name'    => 'gbqf_size',
			'label'   => 'GBQF Size',
			'type'    => 'select',
			'choices' => array(
				'small' => 'Small',
				'large' => 'Large',
			),
		),
		// v10. An ACF checkbox: multi-value, stored as a serialized array.
		'acf_multi' => array(
			'key'     => 'field_gbqf_finish',
			'name'    => 'gbqf_finish',
			'label'   => 'GBQF Finish',
			'type'    => 'checkbox',
			'choices' => array(
				'matte' => 'Matte',
				'gloss' => 'Gloss',
				'satin' => 'Satin',
				// v12. A falsy choice value, for the array filter that drops it.
				'0'     => 'None',
			),
		),
		// v12. A Meta Box checkbox list: multi-value, one meta row per value.
		'mb_multi'  => array(
			'id'      => 'gbqf_tone',
			'name'    => 'GBQF Tone',
			'type'    => 'checkbox_list',
			'options' => array(
				'warm'    => 'Warm',
				'cool'    => 'Cool',
				'neutral' => 'Neutral',
			),
		),
		// v22. Rendered only on the controls page; no post stores a value for them.
		// The two selects define their own empty choice, and the text fields and the
		// true/false field have no choices.
		'mb_empty'  => array(
			'id'      => 'gbqf_shape',
			'name'    => 'GBQF Shape',
			'type'    => 'select',
			'options' => array(
				''       => 'Pick a shape',
				'round'  => 'Round',
				'square' => 'Square',
			),
		),
		'mb_text'   => array(
			'id'      => 'gbqf_note',
			'name'    => 'GBQF Note',
			'type'    => 'text',
			'options' => array(),
		),
		'acf_empty' => array(
			'key'     => 'field_gbqf_style',
			'name'    => 'gbqf_style',
			'label'   => 'GBQF Style',
			'type'    => 'select',
			'choices' => array(
				''      => 'Pick a style',
				'plain' => 'Plain',
				'fancy' => 'Fancy',
			),
		),
		'acf_bool'  => array(
			'key'     => 'field_gbqf_flag',
			'name'    => 'gbqf_flag',
			'label'   => 'GBQF Flag',
			'type'    => 'true_false',
			'choices' => array(),
		),
		'acf_text'  => array(
			'key'     => 'field_gbqf_memo',
			'name'    => 'gbqf_memo',
			'label'   => 'GBQF Memo',
			'type'    => 'text',
			'choices' => array(),
		),
	),

	'page'          => array(
		'slug'  => 'gbqf-targeting',
		'title' => 'GBQF targeting matrix',
	),

	/*
	 * Per-loop identity. `marker` is emitted into each loop item's text ahead
	 * of {{post_title}}, so the harness can attribute a rendered row to its
	 * loop with a plain string count and never has to parse HTML — four loops
	 * with identical item markup would otherwise be uncountable in a flat body.
	 *
	 * `id` is set BOTH as the block's htmlAttributes.id (what GBQF reads, via
	 * attributes) and on the saved wrapper element (what the browser sees).
	 * They must agree; a divergence between them is its own bug class and is
	 * not what this fixture is measuring.
	 */
	'loops'         => array(
		'control'    => array(
			'id'     => 'gbqf-loop-control',
			'marker' => 'GBQFX-CONTROL',
			'class'  => '',
			'expect' => 'never filtered — no filter block names it (ADR-0001, invariant 2)',
		),
		'unscoped'   => array(
			'id'     => 'gbqf-loop-unscoped',
			'marker' => 'GBQFX-UNSCOPED',
			'class'  => '',
			'expect' => 'not filtered under targeted scope — an unscoped filter block registers target key \'\', which no non-empty block id can match',
		),
		'scoped'     => array(
			'id'     => 'gbqf-loop-scoped',
			'marker' => 'GBQFX-SCOPED',
			'class'  => '',
			'expect' => 'filtered by its own scoped params only',
		),
		'legacy'     => array(
			'id'     => 'gbqf-loop-legacy',
			'marker' => 'GBQFX-LEGACY',
			'class'  => 'gbqf-target-orphan',
			'expect' => 'never filtered — the gbqf-target- prefix claims nothing; only a registered id or target name does',
		),

		/*
		 * v2. Claimed by CLASS, and deliberately carrying an HTML id that is
		 * NOT the target name.
		 *
		 * That gap is the whole point. A filter block registers targetId
		 * 'gbqf-alias' and renders its form fields as gbqf[gbqf-alias][...].
		 * The loop matches because 'gbqf-alias' is one of its classes — but its
		 * own id is 'gbqf-loop-classmatch'. If the code that picks the Params
		 * scope re-derives an id from the LOOP instead of using the matched
		 * TARGET KEY, it reads gbqf[gbqf-loop-classmatch][...], which nothing
		 * ever writes, and the filter silently does nothing.
		 *
		 * Every v1 loop matched by id, where the two happen to be equal, so
		 * this is the first fixture that can tell them apart.
		 */
		'classmatch' => array(
			'id'     => 'gbqf-loop-classmatch',
			'marker' => 'GBQFX-CLASSMATCH',
			'class'  => 'gbqf-alias',
			'target' => 'gbqf-alias',
			'expect' => 'filtered by its target\'s scoped params — Params reads the matched target key, not the loop id',
		),
	),

	/*
	 * The filter blocks. Only two exist: one unscoped, one scoped. The control
	 * and legacy loops are deliberately UNCLAIMED — that is what makes them
	 * tests of invariant 2 rather than tests of the happy path.
	 *
	 * enableAjax is false throughout. The AJAX path re-derives targeting in JS
	 * (assets/js/gbqf-frontend.js), and this blueprint is measuring the PHP
	 * rule; leaving AJAX on would let a JS-side decision colour a PHP-side
	 * result.
	 *
	 * v3 gives two of the blocks DISJOINT field ownership — the scoped block
	 * owns only the Meta Box field, the class-matching block owns only the ACF
	 * field, and neither owns the other's. The disjointness is the test: both
	 * fields live in the same `[meta]` namespace within a block's own scope, so
	 * the ONLY thing that can stop `gbqf[gbqf-loop-scoped][meta][gbqf_size]`
	 * from filtering is the ownership check in `Filters::get_meta_filters()` /
	 * `get_acf_filters()`. If those lists were dropped, ignored, or taken off
	 * the wrong target, an unowned field would filter and the harness sees it.
	 *
	 * Splitting them MB-vs-ACF rather than giving each block a different MB
	 * field also means each integration is covered once, and the ACF one rides
	 * on the class-matched block — so it re-proves the v2 fix on the field axis.
	 */
	'filter_blocks' => array(
		array( 'target_id' => '' ),
		array(
			'target_id' => 'gbqf-loop-scoped',
			'mb_field'  => 'gbqf_color',
		),
		// v2. Names a CLASS on the classmatch loop, never an HTML id on the
		// page — so it can only ever be matched by the class rule.
		// v3. Owns the ACF field, and no Meta Box field.
		array(
			'target_id'   => 'gbqf-alias',
			'acf_field'   => 'gbqf_size',
			// v3.1. RADIO, not a select — deliberately the other control shape.
			//
			// A select is a single control with an id, so its label carries a
			// `for`. A radio set is a GROUP of inputs with no single id, so its
			// name has to come from `role="group"` + `aria-labelledby`. Those
			// are two different code paths and two different ways to be wrong,
			// and pinning both fields to select left the group path unrendered
			// — §6 then reported "no bare labels" about a page that never
			// exercised the branch which emits them.
			//
			// The filter still works identically: a radio set posts the same
			// single parameter name, so §8's row count is unaffected.
			'acf_control' => 'radio',
		),
	),

	/*
	 * v5. The taxonomy page: filter blocks only, no loop.
	 *
	 * Labeling is a property of the rendered FORM, so nothing here needs a loop
	 * to filter. A page of its own is what lets the controls render at all: they
	 * emit a checkbox per term on the site, which would be noise in the targeting
	 * page's body, where the harness counts strings.
	 *
	 * Two blocks, one per control shape — a checkbox SET is a group of inputs
	 * named by `role="group"`, a SELECT is one input named by `<label for>`, and
	 * the two are different code paths with different ways to be wrong. Both
	 * blocks on one page is also what makes the id-uniqueness check meaningful.
	 *
	 * `tags` are seeded onto the four fixture posts (the tag control renders only
	 * terms that have a post). `category` already does, via the fixture category.
	 *
	 * `extra` is NOT ours: `department` is registered and seeded by the
	 * core-structures blueprint (bws-gb-dynamic-tags-extensions), which this
	 * blueprint otherwise composes on nothing of. It is borrowed for the TAXONOMY
	 * ONLY, so the extra-taxonomy branch renders — verify.php fails by name if it
	 * is absent. Nothing here may assign it a term: core-structures' own term
	 * counts are a baseline of theirs, and site-views hides posts that carry one.
	 */
	'taxonomy'      => array(
		'page'   => array(
			'slug'  => 'gbqf-taxonomy',
			'title' => 'GBQF taxonomy labels',
		),
		'tags'   => array(
			'gbqf-tag-one' => array(
				'name'  => 'GBQF Tag One',
				'posts' => array( 'gbqf-alpha', 'gbqf-bravo' ),
			),
			'gbqf-tag-two' => array(
				'name'  => 'GBQF Tag Two',
				'posts' => array( 'gbqf-charlie', 'gbqf-delta' ),
			),
		),
		'extra'  => 'department',
		'blocks' => array( 'checkboxes', 'select' ),
	),

	/*
	 * v6. The buttons page: one filter block, Categories only, `buttons`.
	 *
	 * Its own page for the same reason as `taxonomy`: a radio per term is noise
	 * on the targeting page, and the taxonomy page's checks count labels and
	 * ids per stem, which a third block would double. The class attributes are
	 * seeded DIRTY (leading dots, a quote, angle brackets) because the check is
	 * on what the sanitizer leaves: `fx-btn evilx` for the button class.
	 */
	'buttons'       => array(
		'page'  => array(
			'slug'  => 'gbqf-buttons',
			'title' => 'GBQF buttons control',
		),
		'attrs' => array(
			'targetId'              => '',
			'enableSearch'          => false,
			'enableCategories'      => true,
			'categoriesControlType' => 'buttons',
			'enableApplyButton'     => true,
			'enableAjax'            => false,
			'buttonClass'           => ' .fx-btn  evil"<x> ',
			'applyClass'            => '.fx-apply',
		),
	),

	/*
	 * v7. The taxonomy-list page: one filter block driven by the `taxonomies`
	 * attribute, no loop.
	 *
	 * The list is chosen so each rule is observable on its own:
	 *   - tags BEFORE categories, so display order is the list's order, not the
	 *     legacy categories-then-tags order;
	 *   - tags as `select`, categories as `buttons`: control type is per taxonomy;
	 *   - an unregistered slug and a repeated `category`: both dropped, so exactly
	 *     one Categories field renders.
	 * The LEGACY attributes are seeded to contradict the list (categories on, as
	 * a checkbox set). Once `taxonomies` is present they must be ignored, so a
	 * checkbox set here means the fallback fired when it should not have.
	 */
	'taxlist'       => array(
		'page'  => array(
			'slug'  => 'gbqf-taxlist',
			'title' => 'GBQF taxonomy list',
		),
		'attrs' => array(
			'targetId'              => '',
			'enableSearch'          => false,
			'enableAjax'            => false,
			'taxonomies'            => array(
				array(
					'slug'        => 'post_tag',
					'controlType' => 'select',
				),
				array(
					'slug'        => 'category',
					'controlType' => 'buttons',
				),
				array(
					'slug'        => 'gbqf-no-such-taxonomy',
					'controlType' => 'checkboxes',
				),
				array(
					'slug'        => 'category',
					'controlType' => 'checkboxes',
				),
			),
			'enableCategories'      => true,
			'categoriesControlType' => 'checkboxes',
			'enableTags'            => true,
			'tagsControlType'       => 'checkboxes',
		),
	),

	/*
	 * v8. The search-label page: two filter blocks, search only, no loop.
	 *
	 * The first leaves `hideSearchLabel` unset, the second sets it. A block that
	 * omits an attribute equal to its registered default is exactly what an
	 * existing block looks like after upgrade, so the first block is also the
	 * upgrade case: it must get the visible label. Placeholder-as-label is the
	 * defect (issue #6), so the assertions count each shape across the page and a
	 * visible-label block that kept its placeholder shows up as an extra one.
	 */
	'searchlabel'   => array(
		'page'   => array(
			'slug'  => 'gbqf-searchlabel',
			'title' => 'GBQF search label',
		),
		'blocks' => array(
			array(
				'targetId'     => '',
				'enableSearch' => true,
				'enableAjax'   => false,
			),
			array(
				'targetId'        => '',
				'enableSearch'    => true,
				'enableAjax'      => false,
				'hideSearchLabel' => true,
			),
		),
	),

	/*
	 * v16. The apply-mode page: four search blocks, no loop (issue #18). A block
	 * applies on selection only when AJAX can run, which needs AJAX on AND a
	 * target ID; otherwise it renders the Apply button. Each block's `applyClass`
	 * is its marker, printed only on its own Apply button.
	 *
	 *   block         AJAX  target  Apply saved  auto-apply  Apply button
	 *   fx-am-off     off   yes     no           0           yes
	 *   fx-am-nolink  on    no      no           0           yes
	 *   fx-am-ajax    on    yes     no           1           no
	 *   fx-am-apply   on    yes     yes          0           yes
	 *
	 * Ignoring AJAX gives `off` no button; ignoring the target gives `nolink` none.
	 */
	'applymode'     => array(
		'page'   => array(
			'slug'  => 'gbqf-applymode',
			'title' => 'GBQF apply mode',
		),
		'blocks' => array(
			array(
				'targetId'   => 'gbqf-am-off',
				'enableAjax' => false,
				'applyClass' => 'fx-am-off',
			),
			array(
				'targetId'   => '',
				'applyClass' => 'fx-am-nolink',
			),
			array(
				'targetId'   => 'gbqf-am-ajax',
				'applyClass' => 'fx-am-ajax',
			),
			array(
				'targetId'          => 'gbqf-am-apply',
				'enableApplyButton' => true,
				'applyClass'        => 'fx-am-apply',
			),
		),
	),

	/*
	 * v22. The controls page: every custom field control, no loop. One filter block
	 * per control type, each holding every field in `mb` and `acf`, because a block
	 * shows a field with one control type only. Targets are `ctl-<type>`.
	 *
	 * The control each cell renders:
	 *
	 *   block       color   note  shape   size      finish    style     flag     memo
	 *   auto        select  text  select  select    checkbox  select    radio    text
	 *   select      select  text  select  select    select    select    radio    text
	 *   radio       radio   text  radio   radio     radio     radio     radio    text
	 *   buttons     buttons text  buttons buttons   buttons   buttons   buttons  text
	 *   checkboxes  select  text  select  checkbox  checkbox  checkbox  radio    text
	 *   text        text    text  text    text      text      text      radio    text
	 *
	 * Meta Box has no checkboxes control, so a saved `checkboxes` renders a select.
	 *
	 * `extra` holds two more blocks: `ctl-legacy` has only the comma-separated
	 * attributes (with a blank and a repeated entry), and `ctl-dup` lists one field
	 * twice, where the second control type wins.
	 */
	'controls'      => array(
		'page'  => array(
			'slug'  => 'gbqf-controls',
			'title' => 'GBQF custom field controls',
		),
		'types' => array( 'auto', 'select', 'radio', 'buttons', 'checkboxes', 'text' ),
		'mb'    => array( 'gbqf_color', 'gbqf_note', 'gbqf_shape' ),
		'acf'   => array( 'gbqf_size', 'gbqf_finish', 'gbqf_style', 'gbqf_flag', 'gbqf_memo' ),
		'extra' => array(
			array(
				'targetId'            => 'ctl-legacy',
				'enableSearch'        => false,
				'enableAjax'          => false,
				'enableMetaBoxFilter' => true,
				'metaBoxFieldId'      => 'gbqf_color, ,gbqf_shape,gbqf_color',
				'enableAcfFilter'     => true,
				'acfFieldId'          => 'gbqf_finish, gbqf_flag',
			),
			array(
				'targetId'            => 'ctl-dup',
				'enableSearch'        => false,
				'enableAjax'          => false,
				'enableMetaBoxFilter' => true,
				'metaBoxFields'       => array(
					array(
						'id'          => 'gbqf_color',
						'controlType' => 'radio',
					),
					array(
						'id'          => 'gbqf_shape',
						'controlType' => 'radio',
					),
					array(
						'id'          => 'gbqf_color',
						'controlType' => 'text',
					),
				),
			),
		),
	),

	/*
	 * v15. The search-button page: six filter blocks, no loop. Buttons the page
	 * should carry: 4 (icon by default, text, icon and text, and an unknown
	 * display treated as icon). The first block leaves the toggle unset and the
	 * last has search off, so 5 or 6 means one of them grew a button. `searchClass`
	 * is seeded dirty and must render as "fx-search evilx".
	 */
	'searchbutton'  => array(
		'page'   => array(
			'slug'  => 'gbqf-searchbutton',
			'title' => 'GBQF search button',
		),
		'blocks' => array(
			array(
				'targetId'   => '',
				'enableAjax' => false,
			),
			array(
				'targetId'           => '',
				'enableAjax'         => false,
				'enableSearchButton' => true,
			),
			array(
				'targetId'            => '',
				'enableAjax'          => false,
				'enableSearchButton'  => true,
				'searchButtonDisplay' => 'text',
			),
			array(
				'targetId'            => '',
				'enableAjax'          => false,
				'enableSearchButton'  => true,
				'searchButtonDisplay' => 'both',
				'searchClass'         => '.fx-search evil"<x>',
			),
			array(
				'targetId'            => '',
				'enableAjax'          => false,
				'enableSearchButton'  => true,
				'searchButtonDisplay' => 'huge',
			),
			array(
				'targetId'           => '',
				'enableAjax'         => false,
				'enableSearch'       => false,
				'enableSearchButton' => true,
			),
		),
	),

	/*
	 * v13. The case-target page: one filter block whose `targetId` has capitals
	 * and a dot, no loop (issue #13).
	 *
	 * PHP reduces the id with sanitize_key() for its registry and URL namespace
	 * ('gbqf-casetarget'), but the browser looks the loop up by the id as the
	 * author wrote it. So the block must render BOTH: the author's value in
	 * `data-gbqf-target-id` (the DOM lookup) and the key in `data-gbqf-scope-id`
	 * (the URL scope), and its fields must keep writing gbqf[<key>][...].
	 */
	'casetarget'    => array(
		'page'  => array(
			'slug'  => 'gbqf-casetarget',
			'title' => 'GBQF case target',
		),
		'raw'   => 'Gbqf-Case.Target',
		'key'   => 'gbqf-casetarget',
		'block' => array(
			'targetId'     => 'Gbqf-Case.Target',
			'enableSearch' => true,
			'enableAjax'   => false,
		),
	),

	/*
	 * v9. The presets page: five loops, each with its own scoped filter block.
	 *
	 * Security invariant 1 says a URL filter must not override a loop's preset
	 * filters, so a filter can only ever NARROW a loop. The first four loops each
	 * carry a preset that narrows them, set the way it reaches GBQF in practice:
	 *
	 *   tag     `tag__in` in the loop's own query (a stand-in for any plugin
	 *           that sets it; WordPress ORs a merged list)
	 *   search  `s` in the loop's own query (GenerateBlocks' Search parameter)
	 *   taxor   a `tax_query` with relation OR, added by schema.php on
	 *           `generateblocks_query_wp_query_args` just below GBQF's
	 *           priority, the way another plugin would
	 *   metaor  the same for `meta_query`
	 *
	 * Each request asks for something OUTSIDE the preset. Merged into the
	 * preset's own list or OR group it widens the loop; ANDed beside it, it
	 * narrows. The counts differ, so the harness tells the two apart:
	 *
	 *   loop    base  request            AND (holds)  merged (widens)
	 *   tag     2     tag = tag-two      0            4
	 *   search  1     search = GBQF      1            4
	 *   taxor   2     tax[post_tag] =    0            4
	 *                 tag-two
	 *   metaor  2     gbqf_size = small  1            3
	 *
	 * `owned` has no preset. Its block owns only `category`, so a tag in its
	 * namespace, by either URL route, must be ignored: 4 rows, where a working
	 * tag filter shows 2 (security invariant 3, extended to taxonomies).
	 *
	 * The tags are the v5 ones: tag-one on alpha and bravo, tag-two on charlie
	 * and delta. `search` relies on `gbqf_preserve_search` being on, its default.
	 */
	'presets'       => array(
		'page'  => array(
			'slug'  => 'gbqf-presets',
			'title' => 'GBQF preset merging',
		),
		'loops' => array(
			'tag'    => array(
				'id'     => 'gbqf-loop-preset-tag',
				'uid'    => 'gbqfprt0',
				'marker' => 'GBQFX-PRESET-TAG',
				// `tag__in` by id, which seed.php resolves from these slugs.
				// Not `tag_slug__in`: WordPress turns that into its own tax
				// clause, so GBQF never sees a `tag__in` to merge into.
				'tag_in' => array( 'gbqf-tag-one' ),
				'query'  => array(),
				'block'  => array(
					'taxonomies' => array(
						array(
							'slug'        => 'post_tag',
							'controlType' => 'checkboxes',
						),
					),
				),
			),
			'search' => array(
				'id'     => 'gbqf-loop-preset-search',
				'uid'    => 'gbqfprs0',
				'marker' => 'GBQFX-PRESET-SEARCH',
				'query'  => array( 's' => 'Alpha' ),
				'block'  => array( 'enableSearch' => true ),
			),
			'taxor'  => array(
				'id'     => 'gbqf-loop-preset-taxor',
				'uid'    => 'gbqfpro0',
				'marker' => 'GBQFX-PRESET-TAXOR',
				'query'  => array(),
				'block'  => array(
					'taxonomies' => array(
						array(
							'slug'        => 'post_tag',
							'controlType' => 'checkboxes',
						),
					),
				),
			),
			'metaor' => array(
				'id'     => 'gbqf-loop-preset-metaor',
				'uid'    => 'gbqfprm0',
				'marker' => 'GBQFX-PRESET-METAOR',
				'query'  => array(),
				'block'  => array(
					'enableAcfFilter' => true,
					'acfFields'       => array(
						array(
							'id'          => 'gbqf_size',
							'controlType' => 'auto',
						),
					),
				),
			),
			'owned'  => array(
				'id'     => 'gbqf-loop-owned-cat',
				'uid'    => 'gbqfpow0',
				'marker' => 'GBQFX-OWNED-CAT',
				'query'  => array(),
				'block'  => array(
					'taxonomies' => array(
						array(
							'slug'        => 'category',
							'controlType' => 'checkboxes',
						),
					),
				),
			),
		),
	),

	/*
	 * v10. The ACF checkboxes page: one loop and one scoped filter block that owns
	 * `gbqf_finish` (a checkbox set) and `gbqf_size` (a select). Its own page, so
	 * the counts above are not tangled with the targeting page's.
	 */
	'acfmulti'      => array(
		'page'  => array(
			'slug'  => 'gbqf-acfmulti',
			'title' => 'GBQF ACF checkboxes',
		),
		'loop'  => array(
			'id'     => 'gbqf-loop-acfmulti',
			'uid'    => 'gbqfacm0',
			'marker' => 'GBQFX-ACFMULTI',
		),
		'block' => array(
			'targetId'            => 'gbqf-loop-acfmulti',
			'enableSearch'        => false,
			'enableAjax'          => false,
			'enableMetaBoxFilter' => true,
			'metaBoxFields'       => array(
				array(
					'id'          => 'gbqf_tone',
					'controlType' => 'auto',
				),
			),
			'enableAcfFilter'     => true,
			'acfFields'           => array(
				array(
					'id'          => 'gbqf_finish',
					'controlType' => 'checkboxes',
				),
				array(
					'id'          => 'gbqf_size',
					'controlType' => 'auto',
				),
			),
		),
	),

	/*
	 * v11. The inherited-query archive: Query blocks that inherit the template's
	 * query, on the fixture category's archive (`url`).
	 *
	 * `page` holds the markup and is never visited: schema.php prints its content
	 * in the footer of the archive, because the test theme's archive template has
	 * no Query block to carry one. It also sets the archive to `per_page` posts, so
	 * the four posts span two pages and a filtered set that fits on one shows no
	 * page numbers.
	 *
	 *   loop     claimed by                      page numbers
	 *   claimed  a block naming it (search+color) yes
	 *   control  nothing                          no
	 *
	 *   request on the archive        claimed   page numbers
	 *   no filter                     3         yes (2 pages)
	 *   search = Bravo                1         no (1 page)
	 *   gbqf_color = red              2         no (1 page)
	 *
	 * 3 is the first archive page, so it differs from 1 and 2; and an unfiltered
	 * main query that is merely reused (no filter applied) reads 3 for every
	 * request. The control sits beside the claimed loop, so a filter that leaked
	 * past its target, or a swapped query never restored, shows as 1 or 2 there.
	 */
	'archive'       => array(
		'page'     => array(
			'slug'  => 'gbqf-archive-inherit',
			'title' => 'GBQF inherited query markup',
		),
		'url'      => 'category/gbqf-fixture',
		'per_page' => 3,
		'claimed'  => array(
			'id'     => 'gbqf-loop-inherit',
			'uid'    => 'gbqfinh0',
			'marker' => 'GBQFX-INHERIT',
			'block'  => array(
				'enableSearch'        => true,
				'enableCategories'    => true,
				'showCounts'          => true,
				'enableMetaBoxFilter' => true,
				'metaBoxFields'       => array(
					array(
						'id'          => 'gbqf_color',
						'controlType' => 'auto',
					),
				),
			),
		),
		'control'  => array(
			'id'     => 'gbqf-loop-inherit-control',
			'uid'    => 'gbqfinc0',
			'marker' => 'GBQFX-INHERIT-CTL',
		),
	),

	/*
	 * v4. The paging page: one PAGINATED loop and an AJAX filter block.
	 *
	 * Four posts at one per page is four pages, so page 3 exists unfiltered but
	 * not after `search=Bravo` narrows the set to a single row. A filter change
	 * that keeps `query-{uid}-page=3` therefore renders an empty loop — the
	 * stale-page defect this page exists to pin. `uid` is also the Query's
	 * pagination key suffix (query-{uid}-page) and its gb-query-{uid} class.
	 */
	'paging'        => array(
		'page'         => array(
			'slug'  => 'gbqf-paging',
			'title' => 'GBQF paging',
		),
		'id'           => 'gbqf-loop-paging',
		'uid'          => 'gbqfpag0',
		'marker'       => 'GBQFX-PAGING',
		'per_page'     => 1,
		'filter_block' => array(
			'target_id' => 'gbqf-loop-paging',
			'ajax'      => true,
		),
	),

	/*
	 * v14. The basics page, for the browser smoke run (tools/browser-smoke): two
	 * AJAX filter blocks, each with a `gbqf_color` select and its own loop of the
	 * four posts. `auto` applies on change; `apply` has the Apply button. Only the
	 * browser reads it.
	 *
	 *   color on one loop   holds   filter ignored   leaks to the other loop
	 *   none                4       4                4 and 4
	 *   red                 2       4                2 and 2
	 *   blue                2       4                2 and 2
	 *
	 * Red is alpha and charlie, blue is bravo and delta, so the titles differ.
	 */
	'basics'        => array(
		'page'  => array(
			'slug'  => 'gbqf-basics',
			'title' => 'GBQF basics',
		),
		'loops' => array(
			'auto'  => array(
				'id'     => 'gbqf-loop-basics-auto',
				'uid'    => 'gbqfbau0',
				'marker' => 'GBQFX-BASICS-AUTO',
				'apply'  => false,
			),
			'apply' => array(
				'id'     => 'gbqf-loop-basics-apply',
				'uid'    => 'gbqfbap0',
				'marker' => 'GBQFX-BASICS-APPLY',
				'apply'  => true,
			),
		),
	),

	/*
	 * v17: result counts (render-surface.sh section 22, browser smoke case K).
	 *
	 * Its own post type, so no other page's row count moves. Term names are the
	 * slugs in title case. `dogs` is a child of `animals` and `town` of `north`:
	 * a parent counts its children's posts too (animals and north 5, where
	 * direct posts give 2).
	 *
	 * Posts: category / tag / topic / gbqf_color
	 *   Kilo One    animals / red  / north / red
	 *   Kilo Two    dogs    / blue / town  / blue
	 *   Lima Three  dogs    / red  / town  / red
	 *   Lima Four   animals / blue / north / blue
	 *   Lima Five   dogs    / blue / town  / red
	 *   Mike Six    no terms               / blue   (v23, `apart`)
	 *   Mike Seven                 / ash   / blue   (v23, `apart`)
	 *
	 * `ash` is a child of `town` whose name sorts before both of its ancestors, so
	 * a list in name order cannot pass for one in tree order. No loop shows Mike
	 * Seven, which only keeps the term from being empty.
	 */
	'counts'        => array(
		'page'      => array(
			'slug'  => 'gbqf-counts',
			'title' => 'GBQF result counts',
		),
		'post_type' => 'gbqf_item',
		'taxonomy'  => 'gbqf_topic',
		// Slug => [ taxonomy, name, parent slug ]. Parents come first.
		'terms'     => array(
			'cnt-animals' => array( 'category', 'Cnt Animals', '' ),
			'cnt-dogs'    => array( 'category', 'Cnt Dogs', 'cnt-animals' ),
			'cnt-red'     => array( 'post_tag', 'Cnt Red', '' ),
			'cnt-blue'    => array( 'post_tag', 'Cnt Blue', '' ),
			'cnt-north'   => array( 'gbqf_topic', 'Cnt North', '' ),
			'cnt-town'    => array( 'gbqf_topic', 'Cnt Town', 'cnt-north' ),
			'cnt-ash'     => array( 'gbqf_topic', 'Ash', 'cnt-town' ),
		),
		// Slug => [ title, term slugs, color ].
		'posts'     => array(
			'gbqf-cnt-1' => array( 'Kilo One', array( 'cnt-animals', 'cnt-red', 'cnt-north' ), 'red' ),
			'gbqf-cnt-2' => array( 'Kilo Two', array( 'cnt-dogs', 'cnt-blue', 'cnt-town' ), 'blue' ),
			'gbqf-cnt-3' => array( 'Lima Three', array( 'cnt-dogs', 'cnt-red', 'cnt-town' ), 'red' ),
			'gbqf-cnt-4' => array( 'Lima Four', array( 'cnt-animals', 'cnt-blue', 'cnt-north' ), 'blue' ),
			'gbqf-cnt-5' => array( 'Lima Five', array( 'cnt-dogs', 'cnt-blue', 'cnt-town' ), 'red' ),
			'gbqf-cnt-6' => array( 'Mike Six', array(), 'blue' ),
			'gbqf-cnt-7' => array( 'Mike Seven', array( 'cnt-ash' ), 'blue' ),
		),
		// Posts only on a loop that names them; `posts` => null leaves them out.
		'apart'     => array( 'gbqf-cnt-6', 'gbqf-cnt-7' ),

		/*
		 * Each loop: `block` is the filter block's taxonomies ([] = no filter
		 * block at all), `counts` turns showCounts on, `limit` limitOptions (on by omitting it), `apply` the Apply button, `posts` is the loop's own
		 * preset (null = all but `apart`), `query` extra loop query args. schema.php
		 * drops Lima Five from the `late` loop from a hook that runs after GBQF.
		 */
		'loops'     => array(
			'main'   => array(
				'id'     => 'gbqf-loop-cnt-main',
				'uid'    => 'gbqfcnm0',
				'marker' => 'GBQFX-CNT-MAIN',
				'block'  => array(
					'category'   => 'checkboxes',
					'post_tag'   => 'select',
					'gbqf_topic' => 'buttons',
				),
				'counts' => true,
				'ajax'   => true,
				'color'  => true,
				'posts'  => null,
				'query'  => array( 'posts_per_page' => 2 ),
			),
			'preset' => array(
				'id'     => 'gbqf-loop-cnt-preset',
				'uid'    => 'gbqfcnp0',
				'marker' => 'GBQFX-CNT-PRESET',
				'block'  => array( 'category' => 'checkboxes' ),
				'counts' => true,
				'posts'  => array( 'gbqf-cnt-1', 'gbqf-cnt-2', 'gbqf-cnt-3' ),
				'query'  => array(),
			),
			'late'   => array(
				'id'     => 'gbqf-loop-cnt-late',
				'uid'    => 'gbqfcnl0',
				'marker' => 'GBQFX-CNT-LATE',
				'block'  => array(
					'category'   => 'checkboxes',
					'post_tag'   => 'checkboxes',
					'gbqf_topic' => 'checkboxes',
				),
				'counts' => true,
				'posts'  => null,
				'query'  => array(),
			),
			'offset' => array(
				'id'     => 'gbqf-loop-cnt-offset',
				'uid'    => 'gbqfcno0',
				'marker' => 'GBQFX-CNT-OFFSET',
				'block'  => array( 'category' => 'checkboxes' ),
				'counts' => true,
				'posts'  => null,
				'query'  => array( 'offset' => 1 ),
			),
			'off'    => array(
				'id'     => 'gbqf-loop-cnt-off',
				'uid'    => 'gbqfcnf0',
				'marker' => 'GBQFX-CNT-OFF',
				'block'  => array( 'category' => 'checkboxes' ),
				'counts' => false,
				'posts'  => null,
				'query'  => array(),
			),
			'limit'  => array(
				'id'     => 'gbqf-loop-cnt-limit',
				'uid'    => 'gbqfcnx0',
				'marker' => 'GBQFX-CNT-LIMIT',
				'block'  => array(
					'category'   => 'checkboxes',
					'post_tag'   => 'select',
					'gbqf_topic' => 'buttons',
				),
				'counts' => false,
				'limit'  => true,
				'ajax'   => true,
				'color'  => true,
				// Mike Six has no terms: without it Animals and North are on every post.
				'posts'  => array( 'gbqf-cnt-1', 'gbqf-cnt-4', 'gbqf-cnt-6' ),
				'query'  => array(),
			),
			'empty'  => array(
				'id'     => 'gbqf-loop-cnt-empty',
				'uid'    => 'gbqfcne0',
				'marker' => 'GBQFX-CNT-EMPTY',
				'block'  => array(
					'category'   => 'checkboxes',
					'post_tag'   => 'select',
					'gbqf_topic' => 'buttons',
				),
				'counts' => false,
				'limit'  => true,
				'ajax'   => true,
				'color'  => true,
				'posts'  => null,
				'query'  => array( 's' => 'gbqf-matches-nothing' ),
			),
			'apply'  => array(
				'id'     => 'gbqf-loop-cnt-apply',
				'uid'    => 'gbqfcna0',
				'marker' => 'GBQFX-CNT-APPLY',
				'block'  => array(
					'category' => 'checkboxes',
					'post_tag' => 'select',
				),
				'counts' => true,
				'limit'  => true,
				'ajax'   => true,
				'apply'  => true,
				'color'  => true,
				'posts'  => null,
				'query'  => array(),
			),
			'noajax' => array(
				'id'     => 'gbqf-loop-cnt-noajax',
				'uid'    => 'gbqfcnj0',
				'marker' => 'GBQFX-CNT-NOAJAX',
				'block'  => array(
					'category' => 'checkboxes',
					'post_tag' => 'select',
				),
				'counts' => true,
				'limit'  => true,
				'ajax'   => false,
				'apply'  => true,
				'color'  => true,
				'posts'  => null,
				'query'  => array(),
			),

			/*
			 * v23. Every post is in Dogs and Town, so Animals and North hold every
			 * post too: neither of those filters can narrow the loop. Tags can.
			 */
			'idle'   => array(
				'id'     => 'gbqf-loop-cnt-idle',
				'uid'    => 'gbqfcni0',
				'marker' => 'GBQFX-CNT-IDLE',
				'block'  => array(
					'category'   => 'checkboxes',
					'post_tag'   => 'buttons',
					'gbqf_topic' => 'select',
				),
				'counts' => true,
				'limit'  => true,
				'ajax'   => true,
				'color'  => true,
				'posts'  => array( 'gbqf-cnt-2', 'gbqf-cnt-3', 'gbqf-cnt-5' ),
				'query'  => array(),
			),
			'none'   => array(
				'id'     => 'gbqf-loop-cnt-none',
				'uid'    => 'gbqfcnn0',
				'marker' => 'GBQFX-CNT-NONE',
				'block'  => array(),
				'counts' => false,
				'posts'  => null,
				'query'  => array(),
			),
		),
	),
);
