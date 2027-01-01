<?php
/**
 * Registers the filter blocks and renders them.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the filter blocks and renders them.
 */
class Blocks {

	/**
	 * Hook block registration and editor assets.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Register the filter block and its frontend and editor scripts.
	 */
	public function register_blocks() {

		wp_register_script(
			'gbqf-frontend',
			GBQF_PLUGIN_URL . 'assets/js/gbqf-frontend.js',
			array(),
			GBQF_VERSION,
			true
		);

		wp_register_style(
			'gbqf-frontend',
			GBQF_PLUGIN_URL . 'assets/css/gbqf-frontend.css',
			array(),
			GBQF_VERSION
		);

		wp_register_style(
			'gbqf-editor',
			GBQF_PLUGIN_URL . 'assets/css/gbqf-editor.css',
			array(),
			GBQF_VERSION
		);

		wp_register_script(
			'gbqf-query-filter-block',
			GBQF_PLUGIN_URL . 'assets/js/gbqf-query-filter-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			GBQF_VERSION,
			true
		);

		// Provide every public taxonomy (built-in ones first, category and post_tag included) to the editor.
		$tax_objects = array_merge(
			get_taxonomies(
				array(
					'public'   => true,
					'_builtin' => true,
				),
				'objects'
			),
			get_taxonomies(
				array(
					'public'   => true,
					'_builtin' => false,
				),
				'objects'
			)
		);

		$taxonomies_for_editor = array();
		foreach ( $tax_objects as $slug => $tax_obj ) {
			$label                   = isset( $tax_obj->labels->name ) ? $tax_obj->labels->name : $slug;
			$taxonomies_for_editor[] = array(
				'slug'  => $slug,
				'label' => $label,
			);
		}

		wp_add_inline_script(
			'gbqf-query-filter-block',
			'window.GBQF_TAXONOMIES = ' . wp_json_encode( $taxonomies_for_editor ) . ';',
			'before'
		);

		register_block_type(
			'gbqf/query-filter',
			array(
				'api_version'     => 3,
				'editor_script'   => 'gbqf-query-filter-block',
				'style'           => 'gbqf-frontend',
				'editor_style'    => array( 'gbqf-frontend', 'gbqf-editor' ),
				'render_callback' => array( $this, 'render_query_filter_block' ),
				'attributes'      => array(
					'targetId'                   => array(
						'type'    => 'string',
						'default' => '',
					),
					'enableSearch'               => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'hideSearchLabel'            => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'enableSearchButton'         => array(
						'type'    => 'boolean',
						'default' => false,
					),
					// Which of icon and text the button shows; an unknown value shows the icon.
					'searchButtonDisplay'        => array(
						'type'    => 'string',
						'default' => 'icon',
					),
					'searchClass'                => array(
						'type'    => 'string',
						'default' => '',
					),
					'enableCategories'           => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'enableTags'                 => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'categoriesControlType'      => array(
						'type'    => 'string',
						'default' => 'checkboxes',
					),
					'tagsControlType'            => array(
						'type'    => 'string',
						'default' => 'checkboxes',
					),
					'extraTaxonomiesControlType' => array(
						'type'    => 'string',
						'default' => 'checkboxes',
					),
					'showCounts'                 => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'limitOptions'               => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'enableAjax'                 => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'enableExtraTaxonomies'      => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'enableApplyButton'          => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'extraTaxonomies'            => array(
						'type'    => 'string',
						'default' => '',
					),
					// Taxonomy filters: [ { slug, controlType } ]. No default on purpose: absent means a
					// block saved before this attribute existed, which falls back to the legacy
					// enableCategories / enableTags / extraTaxonomies attributes above.
					'taxonomies'                 => array(
						'type' => 'array',
					),
					'enableMetaBoxFilter'        => array(
						'type'    => 'boolean',
						'default' => false,
					),
					// One or more Meta Box field IDs, comma-separated.
					'metaBoxFieldId'             => array(
						'type'    => 'string',
						'default' => '',
					),
					// Repeater-style Meta Box fields with control overrides.
					'metaBoxFields'              => array(
						'type'    => 'array',
						'default' => array(),
					),
					'enableAcfFilter'            => array(
						'type'    => 'boolean',
						'default' => false,
					),
					// One or more ACF field names, comma-separated (legacy).
					'acfFieldId'                 => array(
						'type'    => 'string',
						'default' => '',
					),
					// Repeater-style ACF fields with control overrides.
					'acfFields'                  => array(
						'type'    => 'array',
						'default' => array(),
					),
					// Space-separated CSS classes for the `buttons` control and actions.
					'buttonClass'                => array(
						'type'    => 'string',
						'default' => '',
					),
					'applyClass'                 => array(
						'type'    => 'string',
						'default' => '',
					),
					'resetClass'                 => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		$meta_box_enabled = Settings::is_metabox_enabled();

		wp_add_inline_script(
			'gbqf-query-filter-block',
			'window.GBQF_ENABLE_METABOX = ' . ( $meta_box_enabled ? 'true' : 'false' ) . ';',
			'before'
		);

		$acf_enabled = Settings::is_acf_enabled();

		wp_add_inline_script(
			'gbqf-query-filter-block',
			'window.GBQF_ENABLE_ACF = ' . ( $acf_enabled ? 'true' : 'false' ) . ';',
			'before'
		);

		wp_add_inline_script(
			'gbqf-query-filter-block',
			'window.GBQF_SETTINGS_URL = ' . wp_json_encode( admin_url( 'admin.php?page=gb-query-filter' ) ) . ';',
			'before'
		);
	}

	/**
	 * Enqueue editor-only assets.
	 */
	public function enqueue_editor_assets() {
		wp_enqueue_style( 'gbqf-editor' );

		// Provide Meta Box fields to the editor, if Meta Box is active.
		$mb_fields_for_editor = array();
		$meta_box_enabled     = Settings::is_metabox_enabled();

		if ( $meta_box_enabled && function_exists( 'rwmb_get_registry' ) ) {
			$registry = rwmb_get_registry( 'meta_box' );
			if ( $registry && method_exists( $registry, 'all' ) ) {
				foreach ( $registry->all() as $box ) {
					// Not $box->fields: RW_Meta_Box has __get but no __isset, so empty() is always true.
					foreach ( $box->meta_box['fields'] ?? array() as $field ) {
						// Layout-only fields hold no value to filter on.
						if ( empty( $field['id'] ) || in_array( $field['type'] ?? '', array( 'heading', 'divider', 'custom_html', 'button' ), true ) ) {
							continue;
						}
						$id                     = (string) $field['id'];
						$mb_fields_for_editor[] = array(
							'id'   => $id,
							'name' => ! empty( $field['name'] ) ? $field['name'] : $id,
							'type' => $field['type'] ?? '',
						);
					}
				}
			}
		}

		wp_add_inline_script(
			'gbqf-query-filter-block',
			// A field name used in two groups is one meta key; the picker lists it once.
			'window.GBQF_META_FIELDS = ' . wp_json_encode( array_values( array_column( $mb_fields_for_editor, null, 'id' ) ) ) . ';',
			'before'
		);

		// Provide ACF fields to the editor, if ACF is active.
		$acf_fields_for_editor = array();
		$acf_enabled           = Settings::is_acf_enabled();

		if ( $acf_enabled && function_exists( 'acf_get_field_groups' ) ) {
			$field_groups = acf_get_field_groups();
			if ( is_array( $field_groups ) ) {
				foreach ( $field_groups as $group ) {
					if ( empty( $group['key'] ) ) {
						continue;
					}
					$fields = acf_get_fields( $group['key'] );
					if ( is_array( $fields ) && ! empty( $fields ) ) {
						foreach ( $fields as $field ) {
							// Layout-only fields hold no value to filter on.
							if ( empty( $field['name'] ) || in_array( $field['type'] ?? '', array( 'tab', 'message', 'accordion' ), true ) ) {
								continue;
							}
							$acf_fields_for_editor[] = array(
								'name'    => $field['name'],
								'label'   => isset( $field['label'] ) ? $field['label'] : $field['name'],
								'type'    => isset( $field['type'] ) ? $field['type'] : '',
								'choices' => isset( $field['choices'] ) ? $field['choices'] : null,
							);
						}
					}
				}
			}
		}

		wp_add_inline_script(
			'gbqf-query-filter-block',
			'window.GBQF_ACF_FIELDS = ' . wp_json_encode( array_values( array_column( $acf_fields_for_editor, null, 'name' ) ) ) . ';',
			'before'
		);
	}

	/**
	 * Render the Query Filter block.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner content (unused).
	 * @return string Block markup.
	 */
	public function render_query_filter_block( $attributes, $content ) {

		$target_id = isset( $attributes['targetId'] ) ? sanitize_key( $attributes['targetId'] ) : '';
		$params    = new \GBQF\Params( $target_id );

		$enable_search     = array_key_exists( 'enableSearch', $attributes ) ? (bool) $attributes['enableSearch'] : true;
		$hide_search_label = ! empty( $attributes['hideSearchLabel'] );
		$enable_ajax       = array_key_exists( 'enableAjax', $attributes ) ? (bool) $attributes['enableAjax'] : true;
		$enable_apply      = array_key_exists( 'enableApplyButton', $attributes ) ? (bool) $attributes['enableApplyButton'] : false;
		$enable_mb_filter  = array_key_exists( 'enableMetaBoxFilter', $attributes ) ? (bool) $attributes['enableMetaBoxFilter'] : false;
		$mb_field_ids_raw  = isset( $attributes['metaBoxFieldId'] ) ? (string) $attributes['metaBoxFieldId'] : '';
		$mb_fields_attr    = ( isset( $attributes['metaBoxFields'] ) && is_array( $attributes['metaBoxFields'] ) ) ? $attributes['metaBoxFields'] : array();
		$enable_acf_filter = array_key_exists( 'enableAcfFilter', $attributes ) ? (bool) $attributes['enableAcfFilter'] : false;
		$acf_field_ids_raw = isset( $attributes['acfFieldId'] ) ? (string) $attributes['acfFieldId'] : '';
		$acf_fields_attr   = ( isset( $attributes['acfFields'] ) && is_array( $attributes['acfFields'] ) ) ? $attributes['acfFields'] : array();

		// Without AJAX, applying on selection reloads the page on every change (WCAG 3.2.2),
		// and AJAX needs a target to swap. Otherwise the block always gets the Apply button.
		$auto_apply = ! $enable_apply && $enable_ajax && '' !== $target_id;
		$show_apply = ! $auto_apply;

		// Author-supplied style classes (sanitized token strings).
		$button_class = $this->class_tokens( isset( $attributes['buttonClass'] ) ? $attributes['buttonClass'] : '' );
		$apply_class  = $this->class_tokens( isset( $attributes['applyClass'] ) ? $attributes['applyClass'] : '' );
		$reset_extra  = $this->class_tokens( isset( $attributes['resetClass'] ) ? $attributes['resetClass'] : '' );

		wp_enqueue_script( 'gbqf-frontend' );
		wp_enqueue_style( 'gbqf-frontend' );

		if ( Settings::is_debug_enabled() ) {
			wp_add_inline_script( 'gbqf-frontend', 'window.GBQF_DEBUG = true;', 'before' );
		}

		$wrapper = array(
			'class' => 'gbqf-query-filter-block',
		);

		if ( $target_id ) {
			// Two ids, because two jobs: the script finds the Query Loop by the id as the
			// author wrote it (HTML ids are case-sensitive; sanitize_key() lowercases and
			// strips), while the URL namespace stays the sanitized key PHP reads.
			$wrapper['data-gbqf-target-id'] = esc_attr( sanitize_text_field( $attributes['targetId'] ) );
			$wrapper['data-gbqf-scope-id']  = esc_attr( $target_id );
		}

		$wrapper['data-gbqf-auto-apply']  = $auto_apply ? '1' : '0';
		$wrapper['data-gbqf-enable-ajax'] = $enable_ajax ? '1' : '0';

		// -----------------------
		// CURRENT FILTER VALUES
		// -----------------------
		$current_search = $params->get_search();
		$selected_cats  = $params->get_cat_ids();
		$selected_tags  = $params->get_tag_ids();
		$selected_extra = $params->get_tax_terms();
		$raw_meta_arr   = $params->get_meta();

		// -----------------------
		// META BOX FIELD IDS & VALUES (multiple)
		// -----------------------
		// Effective fields: prefer metaBoxFields (with controlType), else fallback to metaBoxFieldId CSV (auto control).
		$effective_mb_fields = array();

		if ( $enable_mb_filter && ! empty( $mb_fields_attr ) ) {
			foreach ( $mb_fields_attr as $entry ) {
				if ( empty( $entry['id'] ) ) {
					continue;
				}
				$effective_mb_fields[] = array(
					'id'          => (string) $entry['id'],
					'controlType' => isset( $entry['controlType'] ) ? (string) $entry['controlType'] : 'auto',
				);
			}
		}

		if ( $enable_mb_filter && empty( $effective_mb_fields ) && '' !== trim( $mb_field_ids_raw ) ) {
			$parts = explode( ',', $mb_field_ids_raw );
			foreach ( $parts as $field_id ) {
				$field_id = trim( $field_id );
				if ( '' === $field_id ) {
					continue;
				}
				$effective_mb_fields[] = array(
					'id'          => $field_id,
					'controlType' => 'auto',
				);
			}
		}

		// Maintain legacy CSV for consistency.
		$mb_field_ids = array();
		foreach ( $effective_mb_fields as $entry ) {
			if ( ! in_array( $entry['id'], $mb_field_ids, true ) ) {
				$mb_field_ids[] = $entry['id'];
			}
		}

		// Selected values for each Meta Box field.
		$selected_mb_values = array();
		foreach ( $mb_field_ids as $field_id ) {
			if ( isset( $raw_meta_arr[ $field_id ] ) ) {
				$selected_mb_values[ $field_id ] = sanitize_text_field(
					is_array( $raw_meta_arr[ $field_id ] )
						? reset( $raw_meta_arr[ $field_id ] )
						: $raw_meta_arr[ $field_id ]
				);
			}
		}

		// -----------------------
		// ACF FIELD NAMES & VALUES (multiple)
		// -----------------------
		// Effective fields: prefer acfFields (with controlType), else fallback to acfFieldId CSV (auto control).
		$effective_acf_fields = array();

		if ( $enable_acf_filter && ! empty( $acf_fields_attr ) ) {
			foreach ( $acf_fields_attr as $entry ) {
				if ( empty( $entry['id'] ) ) {
					continue;
				}
				$effective_acf_fields[] = array(
					'id'          => (string) $entry['id'],
					'controlType' => isset( $entry['controlType'] ) ? (string) $entry['controlType'] : 'auto',
				);
			}
		}

		if ( $enable_acf_filter && empty( $effective_acf_fields ) && '' !== trim( $acf_field_ids_raw ) ) {
			$parts = explode( ',', $acf_field_ids_raw );
			foreach ( $parts as $field_name ) {
				$field_name = trim( $field_name );
				if ( '' === $field_name ) {
					continue;
				}
				$effective_acf_fields[] = array(
					'id'          => $field_name,
					'controlType' => 'auto',
				);
			}
		}

		// Maintain legacy CSV for consistency.
		$acf_field_names = array();
		foreach ( $effective_acf_fields as $entry ) {
			if ( ! in_array( $entry['id'], $acf_field_names, true ) ) {
				$acf_field_names[] = $entry['id'];
			}
		}

		// Selected values for each ACF field (reads from unified $raw_meta_arr).
		$selected_acf_values = array();
		foreach ( $acf_field_names as $field_name ) {
			if ( isset( $raw_meta_arr[ $field_name ] ) ) {
				if ( is_array( $raw_meta_arr[ $field_name ] ) ) {
					// For checkboxes with multiple selections.
					$selected_acf_values[ $field_name ] = array_map( 'sanitize_text_field', $raw_meta_arr[ $field_name ] );
				} else {
					// Single value for select/radio/text.
					$selected_acf_values[ $field_name ] = sanitize_text_field( $raw_meta_arr[ $field_name ] );
				}
			}
		}

		// Taxonomies this block renders a control for, and so the only ones it owns.
		$effective_taxonomies = $this->effective_taxonomies( $attributes );

		// With no target there is no loop to count, and with no taxonomy no option.
		$can_count     = '' !== $target_id && ! empty( $effective_taxonomies );
		$show_counts   = $can_count && ! empty( $attributes['showCounts'] );
		$limit_options = $can_count && ! empty( $attributes['limitOptions'] );

		if ( $show_counts ) {
			$wrapper['data-gbqf-show-counts'] = '1';
		}
		if ( $limit_options ) {
			$wrapper['data-gbqf-limit-options'] = '1';
		}

		$attr_pairs = array();
		foreach ( $wrapper as $k => $v ) {
			$attr_pairs[] = sprintf( '%s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}

		$html = '<div ' . implode( ' ', $attr_pairs ) . '>';

		// -----------------------
		// REGISTER TARGET & FORM FIELD NAME SETUP
		// -----------------------
		// Register this filter block so Targeting knows its scope and field
		// ownership. This runs at FILTER BLOCK render time, and Targeting::match()
		// runs later, at Query Loop render time — so a filter block must appear
		// before its loop in the document or the registry is still empty when
		// the loop asks.
		\GBQF\Targeting::register(
			$target_id,
			array(
				'scoped'        => ! empty( $target_id ),
				'mb_fields'     => $mb_field_ids,
				'acf_fields'    => $acf_field_names,
				'taxonomies'    => array_keys( $effective_taxonomies ),
				'show_counts'   => $show_counts,
				'limit_options' => $limit_options,
			)
		);

		$field_names       = $params->get_field_names();
		$name_search       = $field_names['search'];
		$name_cat          = $field_names['cat'];
		$name_tag          = $field_names['tag'];
		$name_tax_fmt      = $field_names['tax_fmt'];
		$name_meta_fmt     = $field_names['meta_fmt'];
		$name_meta_arr_fmt = $field_names['meta_arr_fmt'];

		// -----------------------
		// RESET URL / ACTIVE?
		// -----------------------
		$reset_url = $params->get_reset_url();

		$has_mb_filter_value = false;
		foreach ( $selected_mb_values as $val ) {
			if ( '' !== $val ) {
				$has_mb_filter_value = true;
				break;
			}
		}

		$has_acf_filter_value = false;
		foreach ( $selected_acf_values as $val ) {
			if ( is_array( $val ) ) {
				// For checkboxes.
				if ( ! empty( $val ) ) {
					$has_acf_filter_value = true;
					break;
				}
			} elseif ( '' !== $val ) {
				$has_acf_filter_value = true;
				break;
			}
		}

		$has_filters =
			( '' !== $current_search ) ||
			! empty( $selected_cats ) ||
			! empty( $selected_tags ) ||
			! empty( $selected_extra ) ||
			$has_mb_filter_value ||
			$has_acf_filter_value;

		// -----------------------
		// TAXONOMY TERMS
		// -----------------------
		// Preload each configured taxonomy's terms; one with none is not rendered.
		$taxonomies_data = array();
		foreach ( $effective_taxonomies as $slug => $control_type ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $slug,
					'hide_empty' => true,
				)
			);
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			$taxonomies_data[ $slug ] = array(
				'label'        => get_taxonomy( $slug )->labels->name ?? $slug,
				'terms'        => $terms,
				'control_type' => $control_type,
			);
		}

		// -----------------------
		// LOAD META BOX FIELD DEFINITIONS (registry + fallback)
		// -----------------------
		$mb_fields_data = array(); // Keyed by field ID: label, has_options, options, selected, control_type.

		if ( $enable_mb_filter && ! empty( $effective_mb_fields ) ) {

			foreach ( $effective_mb_fields as $entry ) {
				$field_id    = $entry['id'];
				$control_sel = isset( $entry['controlType'] ) ? $entry['controlType'] : 'auto';
				$label       = $field_id;
				$has_options = false;
				$options     = array();
				$field       = null;

				// 1) Try Meta Box field registry first (your Meta Box expects at least 2 args).
				if ( function_exists( 'rwmb_get_registry' ) ) {
					$registry = \rwmb_get_registry( 'field' );
					if ( $registry && is_object( $registry ) && method_exists( $registry, 'get' ) ) {
						// Most common object type is "post". If your fields are on terms/users/etc.,
						// this can be adjusted later.
						try {
							$field = $registry->get( $field_id, 'post' );
						} catch ( \Throwable $e ) {
							// Silently fail over to rwmb_get_field_settings().
							$field = null;
						}
					}
				}

				// 2) Fallback to rwmb_get_field_settings if registry gave us nothing useful.
				if ( ! is_array( $field ) && function_exists( 'rwmb_get_field_settings' ) ) {
					$field = \rwmb_get_field_settings( $field_id, array(), null );
				}

				if ( is_array( $field ) ) {
					if ( ! empty( $field['name'] ) ) {
						$label = $field['name'];
					}
					if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
						// An empty choice filters nothing, and the control adds its own.
						$options = $field['options'];
						unset( $options[''] );
						$has_options = ! empty( $options );
					}
				}

				$selected = isset( $selected_mb_values[ $field_id ] )
				? (string) $selected_mb_values[ $field_id ]
				: '';

				$mb_fields_data[ $field_id ] = array(
					'label'        => $label,
					'has_options'  => $has_options,
					'options'      => $options,
					'selected'     => $selected,
					'control_type' => $control_sel,
				);
			}
		}

		// -----------------------
		// LOAD ACF FIELD DEFINITIONS
		// -----------------------
		$acf_fields_data = array(); // Keyed by field name: label, has_choices, choices, selected, control_type, field_type, is_multi.

		if ( $enable_acf_filter && ! empty( $effective_acf_fields ) && function_exists( 'acf_get_field' ) ) {

			foreach ( $effective_acf_fields as $entry ) {
				$field_name  = $entry['id'];
				$control_sel = isset( $entry['controlType'] ) ? $entry['controlType'] : 'auto';
				$label       = $field_name;
				$has_choices = false;
				$choices     = array();
				$field_type  = '';
				$is_multi    = false;

				// Get ACF field definition by field name.
				$field = acf_get_field( $field_name );

				if ( is_array( $field ) ) {
					if ( ! empty( $field['label'] ) ) {
						$label = $field['label'];
					}
					if ( ! empty( $field['type'] ) ) {
						$field_type = $field['type'];
					}
					if ( ! empty( $field['choices'] ) && is_array( $field['choices'] ) ) {
						// As for Meta Box: the control adds the one empty choice.
						$choices = $field['choices'];
						unset( $choices[''] );
						$has_choices = ! empty( $choices );
					}

					// Determine if this is a multi-select field type.
					if ( 'checkbox' === $field_type ) {
						$is_multi = true;
					}
				}

				// Auto-detect control type based on field type.
				$effective_control_type = $this->determine_acf_control_type( $field, $control_sel );

				// Get selected value(s) for this field.
				$selected = isset( $selected_acf_values[ $field_name ] )
					? $selected_acf_values[ $field_name ]
					: '';

				$acf_fields_data[ $field_name ] = array(
					'label'        => $label,
					'has_choices'  => $has_choices,
					'choices'      => $choices,
					'selected'     => $selected,
					'control_type' => $effective_control_type,
					'field_type'   => $field_type,
					'is_multi'     => $is_multi,
				);
			}
		}

		// -----------------------
		// FORM START
		// -----------------------

		// Per-block prefix for every control id in this form.
		//
		// Ids were previously fixed strings ('gbqf_search_input', 'gbqf_cat_12',
		// 'gbqf_mb_colour'), which are only unique while a page carries ONE
		// filter block. Two blocks — the ordinary case for a page with two
		// Query Loops — emitted duplicate ids, and a duplicate id makes every
		// `for` on the page ambiguous: the browser and assistive tech resolve
		// it to the first match, so a label could name a control inside a
		// different filter form. Unique ids are what makes an association
		// mean anything (ADR-0003).
		//
		// A per-request counter rather than the targetId: an unscoped block has
		// no targetId, and two unscoped blocks on one page must still differ.
		// Ids are not documented, styled, or referenced by JS — they exist
		// solely to bind a label to its control — so the value only has to be
		// unique, not stable.
		static $block_seq = 0;
		++$block_seq;
		$cid = 'gbqf' . $block_seq . '_';

		$form_action = $params->get_form_action();
		$html       .= '<form class="gbqf-filter-form" method="get"' . ( '' !== $form_action ? ' action="' . esc_url( $form_action ) . '"' : '' ) . '>';

		// Search field.
		if ( $enable_search ) {
			$html .= '<div class="gbqf-filter-field gbqf-filter-search">';
			// The label is visible unless the author opts out (ADR-0003): a placeholder alone
			// vanishes on typing. A hidden label keeps the placeholder as its visible prompt.
			$search_id = $cid . 'search_input';
			if ( $hide_search_label ) {
				$html       .= '<label for="' . esc_attr( $search_id ) . '" class="screen-reader-text">' . esc_html__( 'Search', 'gb-query-filter' ) . '</label>';
				$placeholder = ' placeholder="' . esc_attr__( 'Search', 'gb-query-filter' ) . '"';
			} else {
				$html       .= $this->field_label( __( 'Search', 'gb-query-filter' ), $search_id, $search_id );
				$placeholder = '';
			}
			$html .= '<input type="text" id="' . esc_attr( $search_id ) . '" name="' . esc_attr( $name_search ) . '" value="' . esc_attr( $current_search ) . '"' . $placeholder . ' />';
			if ( ! empty( $attributes['enableSearchButton'] ) ) {
				$html .= $this->search_button( $attributes );
			}
			$html .= '</div>';
		}

		// Taxonomies, in the order the author listed them. Categories and tags keep their own
		// URL params, classes and ids; every other taxonomy goes through the `tax` namespace.
		foreach ( $taxonomies_data as $slug => $data ) {
			if ( 'category' === $slug ) {
				$field_class = 'gbqf-filter-categories';
				$control_id  = $cid . 'cat';
				$name        = $name_cat;
				$selected    = $selected_cats;
			} elseif ( 'post_tag' === $slug ) {
				$field_class = 'gbqf-filter-tags';
				$control_id  = $cid . 'tag';
				$name        = $name_tag;
				$selected    = $selected_tags;
			} else {
				$field_class = 'gbqf-filter-tax gbqf-filter-tax-' . $slug;
				$control_id  = $cid . 'tax_' . $slug;
				$name        = sprintf( $name_tax_fmt, $slug );
				$selected    = isset( $selected_extra[ $slug ] ) ? (array) $selected_extra[ $slug ] : array();
			}

			$html .= $this->taxonomy_field(
				$field_class,
				$data['label'],
				$control_id,
				$data['terms'],
				$data['control_type'],
				$name,
				$selected,
				$button_class,
				$show_counts || $limit_options ? $slug : ''
			);
		}

		// Meta Box fields: one UI group per field.
		if ( $enable_mb_filter && ! empty( $mb_fields_data ) ) {
			foreach ( $mb_fields_data as $field_id => $field_data ) {
				$label       = $field_data['label'];
				$has_options = $field_data['has_options'];
				$options     = $field_data['options'];
				$selected    = $field_data['selected'];

				$control_type = ! empty( $field_data['control_type'] ) ? $field_data['control_type'] : 'auto';

				// The control is rendered first and reports whether it carries a
				// single id: only the branch that emits `id="$control_id"` sets
				// `$label_for`, so the label below cannot promise an id that no
				// control has. A group branch leaves it empty and the label gets an
				// `id` of its own, which the group's `aria-labelledby` points back
				// at (ADR-0003). A single-control branch must set it, or its control
				// is left unnamed; a group branch must not. Either slip is caught by
				// render-surface.sh section 6, never a silent dangling `for`.
				$control_id = $cid . 'mb_' . $field_id;
				$label_for  = '';
				$control    = '';

				if ( $has_options && ! empty( $options ) ) {

					if ( 'buttons' === $control_type ) {
						$choices = array();
						foreach ( $options as $opt_value => $opt_label ) {
							$choices[ (string) $opt_value ] = is_array( $opt_label ) && isset( $opt_label['label'] ) ? $opt_label['label'] : $opt_label;
						}
						$control .= $this->button_group( $control_id, sprintf( $name_meta_fmt, $field_id ), $choices, (string) $selected, $button_class );
					} elseif ( 'radio' === $control_type ) {
						$control .= '<div class="gbqf-filter-options" role="group" aria-labelledby="' . esc_attr( $control_id . '_label' ) . '">';
						$control .= '<label class="gbqf-filter-option">';
						$control .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_id ) ) . '" value="" ' . checked( $selected, '', false ) . ' />';
						$control .= '<span>' . esc_html__( 'Any', 'gb-query-filter' ) . '</span>';
						$control .= '</label>';

						foreach ( $options as $opt_value => $opt_label ) {
							$opt_value = (string) $opt_value;
							$opt_label = is_array( $opt_label ) && isset( $opt_label['label'] ) ? $opt_label['label'] : $opt_label;
							$control  .= '<label class="gbqf-filter-option">';
							$control  .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_id ) ) . '" value="' . esc_attr( $opt_value ) . '" ' . checked( $selected, $opt_value, false ) . ' />';
							$control  .= '<span>' . esc_html( $opt_label ) . '</span>';
							$control  .= '</label>';
						}

						$control .= '</div>';
					} elseif ( 'text' === $control_type ) {
						$label_for = $control_id;
						$control  .= '<input type="text" id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_id ) ) . '" value="' . esc_attr( $selected ) . '" />';
					} else {
						$label_for = $control_id;
						$control  .= '<select id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_id ) ) . '">';
						$control  .= '<option value="">' . esc_html__( 'Any', 'gb-query-filter' ) . '</option>';

						foreach ( $options as $opt_value => $opt_label ) {
							$opt_value     = (string) $opt_value;
							$opt_label     = is_array( $opt_label ) && isset( $opt_label['label'] ) ? $opt_label['label'] : $opt_label;
							$selected_attr = selected( $selected, $opt_value, false );
							$control      .= '<option value="' . esc_attr( $opt_value ) . '" ' . $selected_attr . '>' . esc_html( $opt_label ) . '</option>';
						}

						$control .= '</select>';
					}
				} else {
					// Fallback: plain text input for this meta key.
					$label_for = $control_id;
					$control  .= '<input type="text" id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_id ) ) . '" value="' . esc_attr( $selected ) . '" />';
				}

				$html .= '<div class="gbqf-filter-field gbqf-filter-metabox gbqf-filter-metabox-' . esc_attr( $field_id ) . '">';
				$html .= $this->field_label( $label, $control_id, $label_for );
				$html .= $control;
				$html .= '</div>';
			}
		}

		// ACF fields: one UI group per field.
		if ( $enable_acf_filter && ! empty( $acf_fields_data ) ) {
			foreach ( $acf_fields_data as $field_name => $field_data ) {
				$label        = $field_data['label'];
				$has_choices  = $field_data['has_choices'];
				$choices      = $field_data['choices'];
				$selected     = $field_data['selected'];
				$control_type = ! empty( $field_data['control_type'] ) ? $field_data['control_type'] : 'auto';
				$field_type   = $field_data['field_type'];
				$is_multi     = $field_data['is_multi'];

				// Same rule as the Meta Box branch above: only a branch that emits
				// the single id sets `$label_for`. true_false, checkboxes and radio
				// render groups and leave it empty (ADR-0003).
				$control_id = $cid . 'acf_' . $field_name;
				$label_for  = '';
				$control    = '';

				// Every group branch below opens with this. Built once so the
				// three cannot drift apart.
				$group_open = '<div class="gbqf-filter-options" role="group" aria-labelledby="'
					. esc_attr( $control_id . '_label' ) . '">';

				// The URL may hold a list whatever the control; one that takes a single value shows the first.
				$selected_one = is_array( $selected ) ? (string) reset( $selected ) : (string) $selected;

				// Handle true/false field with Yes/No options.
				if ( 'true_false' === $field_type && 'buttons' === $control_type ) {
					$control .= $this->button_group(
						$control_id,
						sprintf( $name_meta_fmt, $field_name ),
						array(
							'1' => __( 'Yes', 'gb-query-filter' ),
							'0' => __( 'No', 'gb-query-filter' ),
						),
						$selected_one,
						$button_class
					);
				} elseif ( 'true_false' === $field_type ) {
					$control .= $group_open;
					$control .= '<label class="gbqf-filter-option">';
					$control .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="" ' . checked( $selected_one, '', false ) . ' />';
					$control .= '<span>' . esc_html__( 'Any', 'gb-query-filter' ) . '</span>';
					$control .= '</label>';
					$control .= '<label class="gbqf-filter-option">';
					$control .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="1" ' . checked( $selected_one, '1', false ) . ' />';
					$control .= '<span>' . esc_html__( 'Yes', 'gb-query-filter' ) . '</span>';
					$control .= '</label>';
					$control .= '<label class="gbqf-filter-option">';
					$control .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="0" ' . checked( $selected_one, '0', false ) . ' />';
					$control .= '<span>' . esc_html__( 'No', 'gb-query-filter' ) . '</span>';
					$control .= '</label>';
					$control .= '</div>';
				} elseif ( $has_choices && ! empty( $choices ) ) {
					// Field has predefined choices.

					if ( 'buttons' === $control_type ) {
						$control .= $this->button_group( $control_id, sprintf( $name_meta_fmt, $field_name ), array_map( 'strval', $choices ), $selected_one, $button_class );
					} elseif ( 'checkboxes' === $control_type ) {
						// Multiple checkbox selections.
						$selected_array = (array) $selected;
						$control       .= $group_open;

						foreach ( $choices as $choice_value => $choice_label ) {
							$choice_value = (string) $choice_value;
							$is_checked   = in_array( $choice_value, $selected_array, true );
							$control     .= '<label class="gbqf-filter-option">';
							$control     .= '<input type="checkbox" name="' . esc_attr( sprintf( $name_meta_arr_fmt, $field_name ) ) . '" value="' . esc_attr( $choice_value ) . '" ' . checked( $is_checked, true, false ) . ' />';
							$control     .= '<span>' . esc_html( $choice_label ) . '</span>';
							$control     .= '</label>';
						}

						$control .= '</div>';
					} elseif ( 'radio' === $control_type ) {
						// Radio button group.
						$control .= $group_open;
						$control .= '<label class="gbqf-filter-option">';
						$control .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="" ' . checked( $selected_one, '', false ) . ' />';
						$control .= '<span>' . esc_html__( 'Any', 'gb-query-filter' ) . '</span>';
						$control .= '</label>';

						foreach ( $choices as $choice_value => $choice_label ) {
							$choice_value = (string) $choice_value;
							$control     .= '<label class="gbqf-filter-option">';
							$control     .= '<input type="radio" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="' . esc_attr( $choice_value ) . '" ' . checked( $selected_one, $choice_value, false ) . ' />';
							$control     .= '<span>' . esc_html( $choice_label ) . '</span>';
							$control     .= '</label>';
						}

						$control .= '</div>';
					} elseif ( 'text' === $control_type ) {
						// Text input (user choice override).
						$label_for = $control_id;
						$control  .= '<input type="text" id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="' . esc_attr( $selected_one ) . '" />';
					} else {
						// Default: select dropdown.
						$label_for = $control_id;
						$control  .= '<select id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '">';
						$control  .= '<option value="">' . esc_html__( 'Any', 'gb-query-filter' ) . '</option>';

						foreach ( $choices as $choice_value => $choice_label ) {
							$choice_value  = (string) $choice_value;
							$selected_attr = selected( $selected_one, $choice_value, false );
							$control      .= '<option value="' . esc_attr( $choice_value ) . '" ' . $selected_attr . '>' . esc_html( $choice_label ) . '</option>';
						}

						$control .= '</select>';
					}
				} else {
					// No choices: fallback to text input.
					$label_for = $control_id;
					$control  .= '<input type="text" id="' . esc_attr( $control_id ) . '" name="' . esc_attr( sprintf( $name_meta_fmt, $field_name ) ) . '" value="' . esc_attr( $selected_one ) . '" />';
				}

				$html .= '<div class="gbqf-filter-field gbqf-filter-acf gbqf-filter-acf-' . esc_attr( $field_name ) . '">';
				$html .= $this->field_label( $label, $control_id, $label_for );
				$html .= $control;
				$html .= '</div>';
			}
		}

		// Actions.
		$html .= '<div class="gbqf-filter-actions">';

		if ( $show_apply ) {
			$apply_attr = '' !== $apply_class ? ' class="' . esc_attr( $apply_class ) . '"' : '';
			$html      .= '<button type="submit"' . $apply_attr . '>' . esc_html__( 'Apply', 'gb-query-filter' ) . '</button>';
		}

		if ( $reset_url ) {
			$reset_class = trim( 'gbqf-filter-reset ' . $reset_extra );
			if ( ! $has_filters ) {
				$reset_class .= ' is-hidden';
			}
			$html .= ' <a class="' . esc_attr( $reset_class ) . '" href="' . esc_url( $reset_url ) . '">';
			$html .= esc_html__( 'Reset', 'gb-query-filter' );
			$html .= '</a>';
		}

		$html .= '</div>'; // .gbqf-filter-actions

		$html .= '</form>'; // .gbqf-filter-form

		// The live region sits outside the form and outside the swapped Query Loop, and
		// is in the DOM from page load: a region added together with its text is often
		// not announced. The script fills it after an AJAX swap, or after it refreshes
		// the options of an Apply form; the attributes are what it says then, the first
		// only when the loop supplies no count.
		$can_refresh = $show_apply && ( $show_counts || $limit_options );

		if ( $enable_ajax || $can_refresh ) {
			$updated = $can_refresh ? ' data-gbqf-options-updated="' . esc_attr__( 'Filter options updated', 'gb-query-filter' ) . '"' : '';
			$html   .= '<div class="gbqf-status screen-reader-text" role="status" data-gbqf-fallback="' . esc_attr__( 'Results updated', 'gb-query-filter' ) . '"' . $updated . '></div>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Build the Search button beside the search input.
	 *
	 * A plain submit button: the form's own submit handling covers AJAX and no-JS.
	 * Icon only keeps "Search" as screen reader text, so it is always the name.
	 *
	 * @since Unreleased
	 *
	 * @param array $attributes Block attributes.
	 * @return string Button element.
	 */
	protected function search_button( $attributes ) {
		$display = isset( $attributes['searchButtonDisplay'] ) ? $attributes['searchButtonDisplay'] : 'icon';
		$classes = $this->class_tokens( isset( $attributes['searchClass'] ) ? $attributes['searchClass'] : '' );
		$icon    = '<svg class="gbqf-search-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>';
		$text    = esc_html__( 'Search', 'gb-query-filter' );

		if ( 'text' === $display ) {
			$label = $text;
		} elseif ( 'both' === $display ) {
			$label = $icon . ' ' . $text;
		} else {
			$label = $icon . '<span class="screen-reader-text">' . $text . '</span>';
		}

		$class_attr = '' !== $classes ? ' class="' . esc_attr( $classes ) . '"' : '';

		return '<button type="submit"' . $class_attr . '>' . $label . '</button>';
	}

	/**
	 * Resolve the block's taxonomy filters to slug => control type, in display order.
	 *
	 * Reads the `taxonomies` attribute when present. A block saved before it existed has
	 * only the legacy enableCategories / enableTags / enableExtraTaxonomies attributes, and
	 * those map onto the same list (categories, tags, then extras), so old content renders
	 * unchanged. Unknown taxonomies, duplicates and unknown control types are dropped.
	 *
	 * @since 0.6.0
	 *
	 * @param array $attributes Block attributes.
	 * @return string[] Taxonomy slug => 'checkboxes' | 'select' | 'buttons'.
	 */
	protected function effective_taxonomies( $attributes ) {
		if ( isset( $attributes['taxonomies'] ) && is_array( $attributes['taxonomies'] ) ) {
			$entries = $attributes['taxonomies'];
		} else {
			$entries = array();
			if ( ! empty( $attributes['enableCategories'] ) ) {
				$entries[] = array(
					'slug'        => 'category',
					'controlType' => isset( $attributes['categoriesControlType'] ) ? $attributes['categoriesControlType'] : '',
				);
			}
			if ( ! empty( $attributes['enableTags'] ) ) {
				$entries[] = array(
					'slug'        => 'post_tag',
					'controlType' => isset( $attributes['tagsControlType'] ) ? $attributes['tagsControlType'] : '',
				);
			}
			if ( ! empty( $attributes['enableExtraTaxonomies'] ) && ! empty( $attributes['extraTaxonomies'] ) ) {
				foreach ( explode( ',', (string) $attributes['extraTaxonomies'] ) as $slug ) {
					// Categories and tags have their own legacy toggles; they were never extras.
					if ( in_array( trim( strtolower( $slug ) ), array( 'category', 'post_tag' ), true ) ) {
						continue;
					}
					$entries[] = array(
						'slug'        => $slug,
						'controlType' => isset( $attributes['extraTaxonomiesControlType'] ) ? $attributes['extraTaxonomiesControlType'] : '',
					);
				}
			}
		}

		$taxonomies = array();
		foreach ( $entries as $entry ) {
			$slug = is_array( $entry ) && isset( $entry['slug'] ) ? sanitize_key( $entry['slug'] ) : '';
			if ( '' === $slug || isset( $taxonomies[ $slug ] ) || ! taxonomy_exists( $slug ) ) {
				continue;
			}
			$control_type = isset( $entry['controlType'] ) ? (string) $entry['controlType'] : '';

			$taxonomies[ $slug ] = in_array( $control_type, array( 'select', 'buttons' ), true ) ? $control_type : 'checkboxes';
		}

		return $taxonomies;
	}

	/**
	 * Build a field label: `for` when a single control carries the id, else an id of its own.
	 *
	 * @param string $label      Visible label text.
	 * @param string $control_id Base control id; the label id derives from it.
	 * @param string $label_for  Id of the single labellable control, or '' for a group.
	 * @return string Label element.
	 */
	protected function field_label( $label, $control_id, $label_for ) {
		$attr = '' !== $label_for
			? 'for="' . esc_attr( $label_for ) . '"'
			: 'id="' . esc_attr( $control_id . '_label' ) . '"';

		return '<label ' . $attr . ' class="gbqf-filter-label">' . esc_html( $label ) . '</label>';
	}

	/**
	 * Reduce free text to a space-separated list of safe class tokens.
	 *
	 * Authors paste GenerateBlocks class names, often with the leading dot of a
	 * selector. Each token loses that dot and goes through `sanitize_html_class`;
	 * tokens that sanitize to nothing are dropped.
	 *
	 * @param mixed $value Raw attribute value.
	 * @return string Sanitized classes, space-separated; '' when none survive.
	 */
	protected function class_tokens( $value ) {
		$tokens = array();
		foreach ( preg_split( '/\s+/', is_string( $value ) ? trim( $value ) : '', -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
			$token = sanitize_html_class( ltrim( $token, '.' ) );
			if ( '' !== $token ) {
				$tokens[] = $token;
			}
		}
		return implode( ' ', $tokens );
	}

	/**
	 * Render a single-select group of styled radios, with a leading "Any".
	 *
	 * Native radios inside labels (not `aria-pressed` buttons), so keyboard,
	 * labelling and the no-JS submit come for free (ADR-0003). The group is named
	 * by the field label whose id is `$control_id . '_label'`. The option class goes
	 * on every label; the selected look is CSS only (`:has(input:checked)`).
	 *
	 * @param string   $control_id Block-scoped control id; the label id derives from it.
	 * @param string   $name       Input name.
	 * @param string[] $choices    Option value => label, without "Any".
	 * @param string   $selected   Selected value; '' selects "Any".
	 * @param string   $button_class Sanitized option class tokens.
	 * @return string Group markup.
	 */
	protected function button_group( $control_id, $name, $choices, $selected, $button_class ) {
		$html = '<div class="gbqf-filter-buttons" role="group" aria-labelledby="' . esc_attr( $control_id . '_label' ) . '">';

		$choices = array( '' => __( 'Any', 'gb-query-filter' ) ) + $choices;
		foreach ( $choices as $value => $text ) {
			$is_checked = (string) $value === $selected;
			$classes    = trim( 'gbqf-filter-option gbqf-filter-button ' . $button_class );

			$html .= '<label class="' . esc_attr( $classes ) . '">';
			$html .= '<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . checked( $is_checked, true, false ) . ' />';
			$html .= '<span>' . esc_html( $text ) . '</span>';
			$html .= '</label>';
		}

		return $html . '</div>';
	}

	/**
	 * Render one taxonomy field: a select, a set of checkboxes, or a button group.
	 *
	 * A select is one control, so its label points at it with `for`. A checkbox set
	 * or button group is a group of inputs with no single control to point at, so
	 * the label gets an `id` and the wrapper is a `role="group"` named by it
	 * (ADR-0003). `$control_id` is the select's id and the stem of every checkbox
	 * id and of the label id.
	 *
	 * @since Unreleased Added `$counted_taxonomy`.
	 *
	 * @param string $field_class   Classes after `gbqf-filter-field` on the wrapper.
	 * @param string $label         Visible label text.
	 * @param string $control_id    Block-scoped control id, unique per block.
	 * @param array  $terms         WP_Term objects.
	 * @param string $control_type  'select', 'checkboxes' or 'buttons'.
	 * @param string $name          Input name.
	 * @param int[]  $selected_ids  Selected term ids.
	 * @param string $button_class  Sanitized option class tokens for `buttons`.
	 * @param string $counted_taxonomy Taxonomy slug whose options the script updates from the loop's counts, or ''.
	 * @return string Field markup.
	 */
	protected function taxonomy_field( $field_class, $label, $control_id, $terms, $control_type, $name, $selected_ids, $button_class, $counted_taxonomy = '' ) {
		$is_select = 'select' === $control_type;
		$counted   = '' !== $counted_taxonomy ? ' data-gbqf-taxonomy="' . esc_attr( $counted_taxonomy ) . '"' : '';

		$html  = '<div class="' . esc_attr( 'gbqf-filter-field ' . $field_class ) . '"' . $counted . '>';
		$html .= $this->field_label( $label, $control_id, $is_select ? $control_id : '' );

		if ( 'buttons' === $control_type ) {
			// Single-select: the first id in the URL is the one shown as active.
			$choices = array();
			foreach ( $terms as $term ) {
				$choices[ (string) (int) $term->term_id ] = $term->name;
			}
			$html .= $this->button_group( $control_id, $name, $choices, empty( $selected_ids ) ? '' : (string) reset( $selected_ids ), $button_class );
		} elseif ( $is_select ) {
			$html .= '<select id="' . esc_attr( $control_id ) . '" name="' . esc_attr( $name ) . '">';
			$html .= '<option value="">' . esc_html__( 'Any', 'gb-query-filter' ) . '</option>';
			foreach ( $terms as $term ) {
				$term_id  = (int) $term->term_id;
				$selected = in_array( $term_id, $selected_ids, true ) ? 'selected' : '';
				$html    .= '<option value="' . esc_attr( $term_id ) . '" ' . $selected . '>' . esc_html( $term->name ) . '</option>';
			}
			$html .= '</select>';
		} else {
			$html .= '<div class="gbqf-filter-options" role="group" aria-labelledby="' . esc_attr( $control_id . '_label' ) . '">';
			foreach ( $terms as $term ) {
				$term_id  = (int) $term->term_id;
				$field_id = $control_id . '_' . $term_id;

				$html .= '<label for="' . esc_attr( $field_id ) . '" class="gbqf-filter-option">';
				$html .= '<input type="checkbox" id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $term_id ) . '" ' . checked( in_array( $term_id, $selected_ids, true ), true, false ) . ' />';
				$html .= '<span>' . esc_html( $term->name ) . '</span>';
				$html .= '</label>';
			}
			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Determine the effective control type for an ACF field.
	 *
	 * @param array|null $field ACF field array.
	 * @param string     $control_sel User-selected control type ('auto', 'select', 'radio', 'checkboxes', 'text').
	 * @return string Effective control type to use.
	 */
	protected function determine_acf_control_type( $field, $control_sel ) {
		// If not auto, return the user's choice.
		if ( 'auto' !== $control_sel ) {
			return $control_sel;
		}

		// Auto-detect based on ACF field type.
		if ( ! is_array( $field ) || empty( $field['type'] ) ) {
			return 'text';
		}

		$field_type  = $field['type'];
		$has_choices = ! empty( $field['choices'] ) && is_array( $field['choices'] );

		switch ( $field_type ) {
			case 'select':
			case 'button_group':
				return $has_choices ? 'select' : 'text';

			case 'checkbox':
				return $has_choices ? 'checkboxes' : 'text';

			case 'radio':
			case 'true_false':
				return $has_choices ? 'radio' : 'text';

			case 'taxonomy':
			case 'post_object':
			case 'relationship':
			case 'user':
				return 'select';

			case 'date_picker':
			case 'date_time_picker':
			case 'time_picker':
			case 'number':
			case 'range':
			case 'text':
			case 'textarea':
			case 'email':
			case 'url':
			case 'password':
			default:
				return 'text';
		}
	}
}
