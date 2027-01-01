<?php
/**
 * The ACF adapter for custom fields.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An ACF field, identified by its name.
 *
 * @since Unreleased
 */
final class ACF_Field extends Custom_Field {

	/**
	 * Whether ACF is active and its integration is on.
	 *
	 * @since Unreleased
	 *
	 * @return bool
	 */
	public static function is_available() {
		return Settings::is_acf_enabled() && function_exists( 'acf_get_field' );
	}

	/**
	 * Read an ACF field's label and choices, and settle its control type.
	 *
	 * A true/false field is a Yes/No choice, shown as buttons or else as radios.
	 *
	 * @since Unreleased
	 *
	 * @param string $id           Field name.
	 * @param string $control_type Saved control type.
	 * @return array See Custom_Field::definition().
	 */
	protected function definition( $id, $control_type ) {
		$field        = acf_get_field( $id );
		$control_type = $this->effective_control_type( $field, $control_type );
		$choices      = isset( $field['choices'] ) && is_array( $field['choices'] ) ? $field['choices'] : array();

		if ( isset( $field['type'] ) && 'true_false' === $field['type'] ) {
			$control_type = 'buttons' === $control_type ? 'buttons' : 'radio';
			$choices      = array(
				'1' => __( 'Yes', 'gb-query-filter' ),
				'0' => __( 'No', 'gb-query-filter' ),
			);
		}
		// As for Meta Box: the control adds the one empty choice.
		unset( $choices[''] );

		return array(
			'label'        => ! empty( $field['label'] ) ? $field['label'] : $id,
			'choices'      => $choices,
			'control_type' => $control_type,
		);
	}

	/**
	 * An OR group: an exact and a LIKE clause for each ticked value.
	 *
	 * Each value matches as the stored value or as an entry in a serialized list
	 * (checkbox, multiple select). The request's shape does not say which the
	 * field stores, and a field whose "multiple" setting changed stores both.
	 *
	 * @since Unreleased
	 *
	 * @param array $raw_meta Submitted meta values.
	 * @return array|null
	 */
	public function clause( array $raw_meta ) {
		$group = array( 'relation' => 'OR' );
		foreach ( $this->ticked( $raw_meta ) as $value ) {
			$group[] = array(
				'key'   => $this->id(),
				'value' => $value,
			);
			$group[] = array(
				'key'     => $this->id(),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Matches how WordPress stores array meta values.
				'value'   => serialize( $value ),
				'compare' => 'LIKE',
			);
		}

		return count( $group ) > 1 ? $group : null;
	}

	/**
	 * The fields the editor's picker offers.
	 *
	 * @since Unreleased
	 *
	 * @return array[] `name`, `label`, `type`, and `choices` of each field.
	 */
	public static function editor_fields() {
		$fields = array();
		if ( self::is_available() && function_exists( 'acf_get_field_groups' ) ) {
			$field_groups = acf_get_field_groups();
			foreach ( is_array( $field_groups ) ? $field_groups : array() as $group ) {
				if ( empty( $group['key'] ) ) {
					continue;
				}
				$group_fields = acf_get_fields( $group['key'] );
				foreach ( is_array( $group_fields ) ? $group_fields : array() as $field ) {
					// Layout-only fields hold no value to filter on.
					if ( empty( $field['name'] ) || in_array( $field['type'] ?? '', array( 'tab', 'message', 'accordion' ), true ) ) {
						continue;
					}
					$fields[] = array(
						'name'    => $field['name'],
						'label'   => isset( $field['label'] ) ? $field['label'] : $field['name'],
						'type'    => isset( $field['type'] ) ? $field['type'] : '',
						'choices' => isset( $field['choices'] ) ? $field['choices'] : null,
					);
				}
			}
		}

		return array_values( array_column( $fields, null, 'name' ) );
	}

	/**
	 * Determine the effective control type for an ACF field.
	 *
	 * @since Unreleased
	 *
	 * @param array|false $field       ACF field array.
	 * @param string      $control_sel Saved control type ('auto', 'select', 'radio', 'checkboxes', 'text').
	 * @return string
	 */
	private function effective_control_type( $field, $control_sel ) {
		// If not auto, return the user's choice.
		if ( 'auto' !== $control_sel ) {
			return $control_sel;
		}

		// Auto-detect based on ACF field type.
		if ( ! is_array( $field ) || empty( $field['type'] ) ) {
			return 'text';
		}

		$has_choices = ! empty( $field['choices'] ) && is_array( $field['choices'] );

		switch ( $field['type'] ) {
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

			default:
				return 'text';
		}
	}
}
