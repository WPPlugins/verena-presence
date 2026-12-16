<?php
/**
 * WPForms: the "Verena human check" field.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * WPForms.
 */
class Verena_Integration_WPForms {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'load_field' ), 20 ); // Where WPForms makes its own fields.
		add_action( 'wpforms_process', array( __CLASS__, 'check' ), 99, 3 );
	}

	/**
	 * The field class extends WPForms', so it's loaded once WPForms is, on init like its own fields.
	 */
	public static function load_field() {
		if ( class_exists( 'WPForms_Field' ) ) {
			require_once __DIR__ . '/class-verena-wpforms-field.php';
			new Verena_WPForms_Field();
		}
	}

	/**
	 * Checks a submission once WPForms validated its fields.
	 *
	 * @param array $fields    Fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form.
	 */
	public static function check( $fields, $entry, $form_data ) {
		$form_id  = (int) ( $form_data['id'] ?? 0 );
		$field_id = null;
		$gate     = '';
		foreach ( (array) ( $form_data['fields'] ?? array() ) as $field ) {
			if ( 'verena' === ( $field['type'] ?? '' ) ) {
				$field_id = $field['id'];
				$gate     = (string) ( $field['verena_gate'] ?? '' );
				break;
			}
		}
		if ( null === $field_id || Verena_Widget::skip_current_user() ) {
			return;
		}
		$process = wpforms()->obj( 'process' );
		if ( ! empty( $process->errors[ $form_id ] ) ) {
			return;
		}
		$ok = Verena_Widget::verify_post( array( 'gate' => $gate ) );
		if ( is_wp_error( $ok ) ) {
			$process->errors[ $form_id ][ $field_id ] = $ok->get_error_message();
		}
	}
}
