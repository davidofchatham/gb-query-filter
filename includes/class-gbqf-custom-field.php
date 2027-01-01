<?php
/**
 * A custom field a filter block offers as a filter.
 *
 * @package GBQF
 */

namespace GBQF;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What one Meta Box or ACF field is: its label, choices, control type, selected
 * values, and match rule. One subclass per plugin; no markup.
 *
 * The fields a filter block lists are the ones it owns. They travel on the
 * Target, so a field that is not on it cannot filter (security invariant 3).
 *
 * @since Unreleased
 */
abstract class Custom_Field {

	/**
	 * Field id: a Meta Box field id or an ACF field name.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Label, choices and control type, as definition() returns them.
	 *
	 * @var array
	 */
	private $definition;

	/**
	 * Read the field's definition from its plugin.
	 *
	 * @since Unreleased
	 *
	 * @param string $id           Field id.
	 * @param string $control_type Saved control type.
	 */
	public function __construct( $id, $control_type ) {
		$this->id         = (string) $id;
		$this->definition = $this->definition( $this->id, (string) $control_type );
	}

	/**
	 * Read a field's definition from its plugin.
	 *
	 * @since Unreleased
	 *
	 * @param string $id           Field id.
	 * @param string $control_type Saved control type.
	 * @return array `label`, `choices` (value => label, without an empty one), and `control_type`.
	 */
	abstract protected function definition( $id, $control_type );

	/**
	 * The meta_query clause for the submitted values.
	 *
	 * @since Unreleased
	 *
	 * @param array $raw_meta Submitted meta values, as Params::get_meta() returns them.
	 * @return array|null Null when the request does not filter on this field.
	 */
	abstract public function clause( array $raw_meta );

	/**
	 * The field id.
	 *
	 * @since Unreleased
	 *
	 * @return string
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * The visible label.
	 *
	 * @since Unreleased
	 *
	 * @return string
	 */
	public function label() {
		return $this->definition['label'];
	}

	/**
	 * The choices.
	 *
	 * @since Unreleased
	 *
	 * @return array Value => label, without an empty one.
	 */
	public function choices() {
		return $this->definition['choices'];
	}

	/**
	 * The control to render. A field without choices is a text input whatever was saved.
	 *
	 * @since Unreleased
	 *
	 * @return string
	 */
	public function control_type() {
		return empty( $this->definition['choices'] ) ? 'text' : $this->definition['control_type'];
	}

	/**
	 * The submitted values, sanitized, as a list whatever shape they arrived in.
	 *
	 * @since Unreleased
	 *
	 * @param array $raw_meta Submitted meta values.
	 * @return string[]
	 */
	public function selected( array $raw_meta ) {
		return isset( $raw_meta[ $this->id ] )
			? array_values( array_map( 'sanitize_text_field', (array) $raw_meta[ $this->id ] ) )
			: array();
	}

	/**
	 * The submitted values with empty ones dropped.
	 *
	 * Only an empty string is dropped: "0" is a real value, and a truthiness test
	 * such as array_filter() without a callback loses it.
	 *
	 * @since Unreleased
	 *
	 * @param array $raw_meta Submitted meta values.
	 * @return string[]
	 */
	public function ticked( array $raw_meta ) {
		return array_values( array_filter( $this->selected( $raw_meta ), 'strlen' ) );
	}

	/**
	 * The available fields a filter block lists, Meta Box before ACF, each in its
	 * saved order. A field is available only when its plugin is active and its
	 * integration is on. A name listed in both integrations is the Meta Box field.
	 *
	 * @since Unreleased
	 *
	 * @param array $attributes Filter block attributes.
	 * @return Custom_Field[]
	 */
	public static function from_attributes( array $attributes ) {
		$fields = array();
		if ( Meta_Box_Field::is_available() ) {
			foreach ( self::listed( $attributes, 'enableMetaBoxFilter', 'metaBoxFields', 'metaBoxFieldId' ) as $id => $control_type ) {
				$fields[ $id ] = new Meta_Box_Field( $id, $control_type );
			}
		}
		if ( ACF_Field::is_available() ) {
			foreach ( self::listed( $attributes, 'enableAcfFilter', 'acfFields', 'acfFieldId' ) as $id => $control_type ) {
				if ( ! isset( $fields[ $id ] ) ) {
					$fields[ $id ] = new ACF_Field( $id, $control_type );
				}
			}
		}

		return array_values( $fields );
	}

	/**
	 * Resolve one integration's field filters to field id => control type, in display order.
	 *
	 * Prefers the list attribute; a block saved before it existed has only the
	 * comma-separated one, whose fields get the automatic control. A field listed
	 * twice keeps its first position and its last control type. The editor script
	 * translates the comma-separated list too (csvToFields) and must agree.
	 *
	 * @since Unreleased
	 *
	 * @param array  $attributes   Block attributes.
	 * @param string $enabled_attr Name of the integration's on/off attribute.
	 * @param string $list_attr    Name of the `[ { id, controlType } ]` attribute.
	 * @param string $csv_attr     Name of the legacy comma-separated attribute.
	 * @return string[] Field id => control type. PHP makes a numeric id an int key.
	 */
	private static function listed( $attributes, $enabled_attr, $list_attr, $csv_attr ) {
		if ( empty( $attributes[ $enabled_attr ] ) ) {
			return array();
		}

		$fields = array();
		if ( isset( $attributes[ $list_attr ] ) && is_array( $attributes[ $list_attr ] ) ) {
			foreach ( $attributes[ $list_attr ] as $entry ) {
				if ( ! empty( $entry['id'] ) ) {
					$fields[ (string) $entry['id'] ] = isset( $entry['controlType'] ) ? (string) $entry['controlType'] : 'auto';
				}
			}
		}

		if ( empty( $fields ) && isset( $attributes[ $csv_attr ] ) ) {
			foreach ( explode( ',', (string) $attributes[ $csv_attr ] ) as $field_id ) {
				$field_id = trim( $field_id );
				if ( '' !== $field_id ) {
					$fields[ $field_id ] = 'auto';
				}
			}
		}

		return $fields;
	}
}
