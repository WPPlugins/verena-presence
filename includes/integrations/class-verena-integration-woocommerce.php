<?php
/**
 * WooCommerce: classic checkout and My Account login, registration and lost password.
 *
 * My Account login and lost password are checked by the WordPress integration's hooks, which WooCommerce runs too.
 *
 * @package Verena
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce.
 */
class Verena_Integration_WooCommerce {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'woocommerce_login_form', array( __CLASS__, 'login_field' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'register_field' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'check_register' ), 99 );
		add_action( 'woocommerce_lostpassword_form', array( __CLASS__, 'lostpassword_field' ) );

		// Not in the order review, which WooCommerce redraws on every change to the checkout.
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'checkout_field' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'check_checkout' ), 99, 2 );

		add_action( 'admin_notices', array( __CLASS__, 'block_checkout_notice' ) );
	}

	/**
	 * My Account login.
	 */
	public static function login_field() {
		if ( Verena_Settings::form_enabled( 'woo_login' ) ) {
			Verena_Widget::render( 'woo_login' );
		}
	}

	/**
	 * My Account registration.
	 */
	public static function register_field() {
		if ( Verena_Settings::form_enabled( 'woo_register' ) ) {
			Verena_Widget::render( 'woo_register' );
		}
	}

	/**
	 * Checks a My Account registration that WooCommerce accepted otherwise. Accounts made at checkout are covered
	 * by the checkout's check.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @return WP_Error
	 */
	public static function check_register( $errors ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked it.
		if ( ! isset( $_POST['woocommerce-register-nonce'] ) || ! Verena_Settings::form_enabled( 'woo_register' ) || $errors->has_errors() ) {
			return $errors;
		}
		$ok = Verena_Widget::verify_post();
		if ( is_wp_error( $ok ) ) {
			$errors->add( 'verena', $ok->get_error_message() );
		}
		return $errors;
	}

	/**
	 * My Account lost password.
	 */
	public static function lostpassword_field() {
		if ( Verena_Settings::form_enabled( 'woo_lostpassword' ) ) {
			Verena_Widget::render( 'woo_lostpassword' );
		}
	}

	/**
	 * Classic checkout.
	 */
	public static function checkout_field() {
		if ( Verena_Settings::form_enabled( 'woo_checkout' ) && ! Verena_Widget::skip_current_user() ) {
			Verena_Widget::render( 'woo_checkout' );
		}
	}

	/**
	 * Checks an order once WooCommerce validated the rest of the checkout.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors so far.
	 */
	public static function check_checkout( $data, $errors ) {
		if ( ! Verena_Settings::form_enabled( 'woo_checkout' ) || Verena_Widget::skip_current_user() || $errors->has_errors() ) {
			return;
		}
		$ok = Verena_Widget::verify_post();
		if ( is_wp_error( $ok ) ) {
			// The id becomes data-id on the notice, which tells the page's script to start a new check.
			$errors->add( 'verena', $ok->get_error_message(), array( 'id' => 'verena' ) );
		}
	}

	/**
	 * The block checkout doesn't run the hooks above: say so on the settings page.
	 */
	public static function block_checkout_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_verena' !== $screen->id || ! Verena_Settings::form_enabled( 'woo_checkout' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		$page = wc_get_page_id( 'checkout' );
		if ( $page > 0 && has_block( 'woocommerce/checkout', $page ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'Your checkout page uses the WooCommerce Checkout block, which Verena doesn\'t support yet. To protect the checkout, use the classic checkout: put the [woocommerce_checkout] shortcode on the checkout page.', 'verena-presence' )
			);
		}
	}
}
