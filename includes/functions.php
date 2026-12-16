<?php
/**
 * Functions for themes and other plugins.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * The human check, for a form of your own: put it inside the <form>.
 *
 * @param array $args Optional: `form` (a name for this form), `gate` (a gate slug), `echo` (default true).
 * @return string HTML.
 */
function verena_widget( array $args = array() ) {
	$args = array_merge(
		array(
			'form' => 'custom',
			'gate' => '',
			'echo' => true,
		),
		$args
	);
	$html = Verena_Widget::html( $args['form'], array( 'gate' => $args['gate'] ) );
	if ( $args['echo'] ) {
		echo wp_kses( $html, Verena_Widget::allowed_html() );
	}
	return $html;
}

/**
 * Checks the human check posted with the current request.
 *
 *     $ok = verena_verify_request();
 *     if ( is_wp_error( $ok ) ) { wp_die( $ok->get_error_message() ); }
 *
 * @param array $args Optional: `gate` (the slug the token must be for).
 * @return true|WP_Error
 */
function verena_verify_request( array $args = array() ) {
	return Verena_Widget::verify_post( $args );
}

/**
 * Checks a token you got some other way, e.g. in a JSON request.
 *
 * @param string $token Proof token.
 * @param array  $args  Optional: `gate`.
 * @return array{valid: bool, code?: string, entry?: string, repeat?: bool}
 */
function verena_verify_token( $token, array $args = array() ) {
	return Verena_Verifier::verify( $token, $args );
}
