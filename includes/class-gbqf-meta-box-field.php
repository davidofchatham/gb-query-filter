<?php
/**
 * The Meta Box adapter for custom fields.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Meta Box field.
 *
 * @since Unreleased
 */
final class Meta_Box_Field extends Custom_Field {

	/**
	 * Whether Meta Box is active and its integration is on.
	 *
	 * @since Unreleased
	 *
	 * @return bool
	 */
	public static function is_available() {
		return Settings::is_metabox_enabled() && function_exists( 'rwmb_get_registry' );
	}

	/**
	 * Read a Meta Box field's label and choices.
	 *
	 * @since Unreleased
	 *
	 * @param string $id           Field id.
	 * @param string $control_type Saved control type.
	 * @return array See Custom_Field::definition().
	 */
	protected function definition( $id, $control_type ) {
		$field = null;

		// 1) Try the Meta Box field registry first; its get() also takes an object type.
		if ( function_exists( 'rwmb_get_registry' ) ) {
			$registry = \rwmb_get_registry( 'field' );
			if ( $registry && is_object( $registry ) && method_exists( $registry, 'get' ) ) {
				// Most common object type is "post". If your fields are on terms/users/etc.,
				// this can be adjusted later.
				try {
					$field = $registry->get( $id, 'post' );
				} catch ( \Throwable $e ) {
					// Silently fail over to rwmb_get_field_settings().
					$field = null;
				}
			}
		}

		// 2) Fallback to rwmb_get_field_settings if registry gave us nothing useful.
		if ( ! is_array( $field ) && function_exists( 'rwmb_get_field_settings' ) ) {
			$field = \rwmb_get_field_settings( $id, array(), null );
		}

		$choices = array();
		foreach ( isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array() as $value => $label ) {
			$choices[ $value ] = is_array( $label ) && isset( $label['label'] ) ? $label['label'] : $label;
		}
		// An empty choice filters nothing, and the control adds its own.
		unset( $choices[''] );

		return array(
			'label'        => ! empty( $field['name'] ) ? $field['name'] : $id,
			'choices'      => $choices,
			// The editor offers no checkboxes for a Meta Box field (FW-14).
			'control_type' => 'checkboxes' === $control_type ? 'select' : $control_type,
		);
	}

	/**
	 * One exact clause, or one IN clause for several ticked values.
	 *
	 * Meta Box stores each value of a multi-value field as its own meta row, so
	 * a post with any of the ticked values shows.
	 *
	 * @since Unreleased
	 *
	 * @param array $raw_meta Submitted meta values.
	 * @return array|null
	 */
	public function clause( array $raw_meta ) {
		$values = $this->ticked( $raw_meta );
		if ( empty( $values ) ) {
			return null;
		}

		if ( is_array( $raw_meta[ $this->id() ] ) ) {
			return array(
				'key'     => $this->id(),
				'value'   => $values,
				'compare' => 'IN',
			);
		}

		return array(
			'key'   => $this->id(),
			'value' => $values[0],
		);
	}

	/**
	 * The fields the editor's picker offers.
	 *
	 * @since Unreleased
	 *
	 * @return array[] `id`, `name`, and `type` of each field.
	 */
	public static function editor_fields() {
		$fields = array();
		if ( self::is_available() ) {
			$registry = \rwmb_get_registry( 'meta_box' );
			if ( $registry && method_exists( $registry, 'all' ) ) {
				foreach ( $registry->all() as $box ) {
					// Not $box->fields: RW_Meta_Box has __get but no __isset, so empty() is always true.
					foreach ( $box->meta_box['fields'] ?? array() as $field ) {
						// Layout-only fields hold no value to filter on.
						if ( empty( $field['id'] ) || in_array( $field['type'] ?? '', array( 'heading', 'divider', 'custom_html', 'button' ), true ) ) {
							continue;
						}
						$id       = (string) $field['id'];
						$fields[] = array(
							'id'   => $id,
							'name' => ! empty( $field['name'] ) ? $field['name'] : $id,
							'type' => $field['type'] ?? '',
						);
					}
				}
			}
		}

		// A field name used in two groups is one meta key; the picker lists it once.
		return array_values( array_column( $fields, null, 'id' ) );
	}
}
