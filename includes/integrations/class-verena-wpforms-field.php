<?php
/**
 * The WPForms field.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * "Verena human check" in the WPForms builder.
 */
class Verena_WPForms_Field extends WPForms_Field {

	/**
	 * Sets the field up.
	 */
	public function init() {
		$this->name  = __( 'Verena human check', 'verena-presence' );
		$this->type  = 'verena';
		$this->icon  = 'fa-shield';
		$this->order = 500;
		$this->group = 'standard';
	}

	/**
	 * Options in the builder.
	 *
	 * @param array $field Field.
	 */
	public function field_options( $field ) {
		$this->field_option( 'basic-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'label', $field );
		$this->field_element(
			'row',
			$field,
			array(
				'slug'    => 'verena_gate',
				'content' => $this->field_element(
					'label',
					$field,
					array(
						'slug'    => 'verena_gate',
						'value'   => __( 'Gate slug (optional)', 'verena-presence' ),
						'tooltip' => __( 'One entry per device: make the gate in the Verena dashboard.', 'verena-presence' ),
					),
					false
				) . $this->field_element(
					'text',
					$field,
					array(
						'slug'  => 'verena_gate',
						'value' => $field['verena_gate'] ?? '',
					),
					false
				),
			)
		);
		$this->field_option( 'basic-options', $field, array( 'markup' => 'close' ) );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'open' ) );
		$this->field_option( 'label_hide', $field );
		$this->field_option( 'css', $field );
		$this->field_option( 'advanced-options', $field, array( 'markup' => 'close' ) );
	}

	/**
	 * Preview in the builder.
	 *
	 * @param array $field Field.
	 */
	public function field_preview( $field ) {
		$this->field_preview_option( 'label', $field );
		echo '<div style="max-width:380px;height:88px;border:1px dashed #c3c4c7;border-radius:8px;display:flex;align-items:center;padding:0 16px;color:#50575e">'
			. esc_html__( 'Verena: visitors confirm they are a real person here.', 'verena-presence' ) . '</div>';
	}

	/**
	 * The field on the page.
	 *
	 * @param array $field      Field.
	 * @param array $deprecated Unused.
	 * @param array $form_data  Form.
	 */
	public function field_display( $field, $deprecated, $form_data ) {
		if ( Verena_Widget::skip_current_user() ) {
			return;
		}
		Verena_Widget::render( 'wpforms-' . (int) $form_data['id'], array( 'gate' => $field['verena_gate'] ?? '' ) );
	}

	/**
	 * What the entry keeps: that the check passed, never the token.
	 *
	 * @param int   $field_id     Field id.
	 * @param mixed $field_submit Submitted value.
	 * @param array $form_data    Form.
	 */
	public function format( $field_id, $field_submit, $form_data ) {
		wpforms()->obj( 'process' )->fields[ $field_id ] = array(
			'name'  => sanitize_text_field( $form_data['fields'][ $field_id ]['label'] ?? $this->name ),
			'value' => __( 'Verified', 'verena-presence' ),
			'id'    => absint( $field_id ),
			'type'  => $this->type,
		);
	}
}
